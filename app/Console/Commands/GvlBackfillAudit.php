<?php

namespace App\Console\Commands;

use App\Models\AnamnesisGvlForm;
use App\Services\Anamnesis\GvlAuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;

class GvlBackfillAudit extends Command
{
    protected $signature = 'gvl:backfill-audit {--dry-run : Tel alleen, schrijf niets}';

    protected $description = 'Leg koppelingen zonder aanmaak-logregel alsnog vast, met de oorspronkelijke datum en gebruiker.';

    public function handle(GvlAuditLogger $logger): int
    {
        $written = 0;

        AnamnesisGvlForm::query()->chunkById(200, function ($forms) use ($logger, &$written) {
            foreach ($forms as $form) {
                $isLogged = Activity::query()
                    ->where('additional->gvl_form_record_id', $form->id)
                    ->where(fn ($query) => $query
                        ->where('title', 'like', '% aangemaakt:%')
                        ->orWhere('title', 'like', '% overgenomen:%')
                        ->orWhere('title', 'like', '% achteraf vastgelegd:%'))
                    ->exists();

                if ($isLogged) {
                    continue;
                }

                if ($this->option('dry-run')) {
                    $written++;

                    continue;
                }

                $form->auditNote = sprintf(
                    'Koppeling bestond al sinds %s (gebruiker %s); achteraf vastgelegd.',
                    $form->created_at?->format('d-m-Y H:i') ?? 'onbekend',
                    $form->creator?->name ?? 'onbekend',
                );

                DB::transaction(function () use ($logger, $form, &$written) {
                    $activity = $logger->log($form, 'achteraf vastgelegd');

                    if ($activity === null) {
                        return;
                    }

                    // Op de oorspronkelijke plek in de tijdlijn zetten.
                    DB::table('activities')->where('id', $activity->id)->update([
                        'created_at' => $form->created_at ?? $activity->created_at,
                        'user_id'    => $form->creator?->id,
                    ]);

                    $written++;
                });
            }
        });

        $this->info($this->option('dry-run')
            ? "{$written} koppeling(en) zonder logregel."
            : "{$written} logregel(s) vastgelegd.");

        return self::SUCCESS;
    }
}
