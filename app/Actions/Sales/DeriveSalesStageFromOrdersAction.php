<?php

namespace App\Actions\Sales;

use App\Enums\ActivityStatus;
use App\Enums\PipelineDefaultKeys;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\StageTransitionAttributes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Lead\Models\Stage;

/**
 * PrivateScan only: the Sales status follows its linked orders (#770).
 *
 * - no orders: status unchanged
 * - at least one open order (not won/lost, or unknown stage): back to the default open stage when closed
 * - all orders closed: won when at least one order is won, otherwise lost
 *
 * Runs after the order write is committed and locks the sales row, so concurrent order closes end in the
 * status that matches all saved orders. A real transition writes exactly one append-only audit record in the
 * same transaction. It never touches orders, forms or signatures: the "Sales verloren" clean-up is skipped.
 */
class DeriveSalesStageFromOrdersAction
{
    /**
     * @var array<int, true> sales ids whose status is being changed by this action right now
     */
    private static array $applying = [];

    public function __construct(private readonly ActivityRepository $activityRepository) {}

    /**
     * Whether the current save of this sales is an automatic transition (observer skips clean-up and its own log).
     */
    public static function isApplying(int $salesLeadId): bool
    {
        return isset(self::$applying[$salesLeadId]);
    }

    /**
     * Schedules the derivation for after the surrounding transaction commits (immediately when there is none).
     * The actor and channel are captured now, while the request/command context is still known.
     */
    public function dispatchFor(?int $salesLeadId, Order $order, ?int $previousOrderStageId): void
    {
        if (! $salesLeadId || self::isApplying($salesLeadId)) {
            return;
        }

        $context = [
            'order_id'                => $order->id,
            'order_number'            => (string) $order->order_number,
            'order_stage_id_old'      => $previousOrderStageId,
            'order_stage_id_new'      => $order->pipeline_stage_id,
            'actor'                   => $this->resolveActor(),
            'channel'                 => $this->resolveChannel(),
            'correlation_id'          => $this->correlationId(),
        ];

        DB::afterCommit(fn () => $this->execute($salesLeadId, $context));
    }

    /**
     * @param  array{order_id: int, order_number: string, order_stage_id_old: int|null, order_stage_id_new: int|null, actor: array{type: string, id: int|null, name: string}, channel: string, correlation_id: string}  $context
     */
    public function execute(int $salesLeadId, array $context): void
    {
        DB::transaction(function () use ($salesLeadId, $context) {
            $sales = SalesLead::query()->lockForUpdate()->find($salesLeadId);

            if (! $sales || ! $sales->getDepartment()?->isPrivatescan()) {
                return;
            }

            $stages = $this->privatescanSalesStages();

            if (! $stages->has($sales->pipeline_stage_id)) {
                // Not in the PrivateScan Sales pipeline (e.g. moved manually): leave it alone.
                return;
            }

            $target = $this->targetStage($sales, $stages);

            if (! $target || (int) $target->id === (int) $sales->pipeline_stage_id) {
                return;
            }

            $this->transition($sales, $stages->get($sales->pipeline_stage_id), $target, $context);
        }, 3);
    }

    /**
     * @param  Collection<int, Stage>  $stages
     */
    private function targetStage(SalesLead $sales, Collection $stages): ?Stage
    {
        $orderStages = Order::query()
            ->where('sales_lead_id', $sales->id)
            ->with('stage')
            ->get()
            ->map(fn (Order $order) => $order->stage);

        if ($orderStages->isEmpty()) {
            return null;
        }

        // Missing or unknown order stage counts as open.
        $hasOpenOrder = $orderStages->contains(fn (?Stage $stage) => ! $stage || ! StageTransitionAttributes::isWonOrLost($stage));

        if ($hasOpenOrder) {
            $current = $stages->get($sales->pipeline_stage_id);

            return StageTransitionAttributes::isWonOrLost($current)
                ? $stages->first(fn (Stage $stage) => $stage->is_default)
                : null;
        }

        return $orderStages->contains(fn (Stage $stage) => $stage->is_won)
            ? $stages->first(fn (Stage $stage) => $stage->is_won)
            : $stages->first(fn (Stage $stage) => $stage->is_lost);
    }

    /**
     * @param  array{order_id: int, order_number: string, order_stage_id_old: int|null, order_stage_id_new: int|null, actor: array{type: string, id: int|null, name: string}, channel: string, correlation_id: string}  $context
     */
    private function transition(SalesLead $sales, Stage $from, Stage $to, array $context): void
    {
        $old = [
            'closed_at'   => $sales->closed_at?->toDateString(),
            'lost_reason' => $sales->getRawOriginal('lost_reason'),
        ];

        self::$applying[$sales->id] = true;

        try {
            $sales->update([
                'pipeline_stage_id' => $to->id,
                'closed_at'         => StageTransitionAttributes::resolveClosedAt($to, null),
                'lost_reason'       => StageTransitionAttributes::resolveLostReason($to, null),
            ]);
        } finally {
            unset(self::$applying[$sales->id]);
        }

        $this->audit($sales, $from, $to, $old, $context);
    }

    /**
     * One append-only record: status ids and labels, closing metadata and the order handling that caused it.
     * Same title/shape as the regular status log, so the timeline and "in fase sinds" keep working.
     *
     * @param  array{closed_at: string|null, lost_reason: string|null}  $old
     * @param  array{order_id: int, order_number: string, order_stage_id_old: int|null, order_stage_id_new: int|null, actor: array{type: string, id: int|null, name: string}, channel: string, correlation_id: string}  $context
     */
    private function audit(SalesLead $sales, Stage $from, Stage $to, array $old, array $context): void
    {
        Activity::recordAudit(fn () => $this->activityRepository->createSystem([
            'title'         => 'Status gewijzigd',
            'status'        => ActivityStatus::DONE,
            'user_id'       => $context['actor']['type'] === 'user' ? $context['actor']['id'] : null,
            'sales_lead_id' => $sales->id,
            'additional'    => [
                'audit'          => Activity::AUDIT_SALES_AUTO_STAGE,
                'automatic'      => true,
                'reason'         => 'Automatisch afgeleid uit de gekoppelde orders',
                'action'         => 'updated',
                'channel'        => $context['channel'],
                'actor'          => $context['actor'],
                'occurred_at'    => now()->utc()->toIso8601String(),
                'correlation_id' => $context['correlation_id'],
                'sales_lead_id'  => $sales->id,
                'order'          => [
                    'id'           => $context['order_id'],
                    'order_number' => $context['order_number'],
                    'stage_id_old' => $context['order_stage_id_old'],
                    'stage_id_new' => $context['order_stage_id_new'],
                ],
                'link'           => route('admin.orders.view', $context['order_id']),
                'link_label'     => 'Automatisch bijgewerkt na order '.$context['order_number'],
                'attribute'      => 'Status',
                'old'            => ['value' => $from->id, 'label' => $from->name],
                'new'            => ['value' => $to->id, 'label' => $to->name],
                'closed_at'      => ['old' => $old['closed_at'], 'new' => $sales->closed_at?->toDateString()],
                'lost_reason'    => ['old' => $old['lost_reason'], 'new' => $sales->getRawOriginal('lost_reason')],
            ],
        ]));
    }

    /**
     * @return Collection<int, Stage> PrivateScan Sales stages keyed by id
     */
    private function privatescanSalesStages(): Collection
    {
        return Stage::query()
            ->where('lead_pipeline_id', PipelineDefaultKeys::PIPELINE_PRIVATESCAN_SALES_ID->value)
            ->get()
            ->keyBy('id');
    }

    /**
     * The employee who handled the order, otherwise an explicit system actor (never a fallback user).
     *
     * @return array{type: string, id: int|null, name: string}
     */
    private function resolveActor(): array
    {
        $user = auth()->guard('user')->user();

        if ($user) {
            return ['type' => 'user', 'id' => (int) $user->getAuthIdentifier(), 'name' => (string) $user->name];
        }

        if (app()->runningInConsole()) {
            $command = $_SERVER['argv'][1] ?? 'artisan';

            return ['type' => 'system', 'id' => null, 'name' => 'console:'.$command];
        }

        return ['type' => 'system', 'id' => null, 'name' => 'system:'.$this->resolveChannel()];
    }

    private function resolveChannel(): string
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return 'console';
        }

        return request()->is('api/*') ? 'api' : 'web';
    }

    /**
     * Correlates the audit record with the order handling: the API request id when present, else one id per request.
     */
    private function correlationId(): string
    {
        $request = request();

        $id = $request->attributes->get('api_http_request_id')
            ?? $request->attributes->get('sales_auto_stage_correlation_id');

        if (! $id) {
            $id = (string) Str::uuid();
            $request->attributes->set('sales_auto_stage_correlation_id', $id);
        }

        return (string) $id;
    }
}
