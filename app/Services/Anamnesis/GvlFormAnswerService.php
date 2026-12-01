<?php

namespace App\Services\Anamnesis;

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\AnamnesisGvlForm;
use App\Models\GvlFormAnswer;
use App\Services\FormService;
use App\Support\Anamnesis\FormAnswerMap;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Het enige schrijfpad naar gvl_form_answers. Logt nooit antwoorden.
 */
class GvlFormAnswerService
{
    public function __construct(
        private readonly FormService $formService,
        private readonly GvlAuditLogger $auditLogger,
    ) {}

    /**
     * Haalt de antwoorden van een voltooid GVL- of narcoseformulier op en bewaart alleen de gekoppelde vragen.
     *
     * @return bool of er antwoorden zijn bewaard
     */
    public function fetch(string $formId): bool
    {
        $link = $this->completedLinks()->where('gvl_form_id', $formId)->first();

        if ($link === null) {
            return false;
        }

        $form = $this->formService->getFormAnswers((int) $formId);

        if (($form['status'] ?? null) !== FormStatus::Completed->value) {
            return false;
        }

        $answers = collect($form['fields'] ?? [])
            ->only(FormAnswerMap::storedKeys())
            ->map(fn (array $field) => (string) ($field[1] ?? ''))
            ->all();

        $stored = GvlFormAnswer::updateOrCreate(
            ['gvl_form_id' => $formId],
            ['form_type' => $link->gvl_form_type, 'answers' => $answers, 'fetched_at' => now()],
        );

        if ($stored->wasRecentlyCreated) {
            $this->auditLogger->log($link, 'antwoorden opgehaald');
        }

        return true;
    }

    /**
     * Ids van voltooide formulieren waarvan de antwoorden nog ontbreken.
     *
     * @return list<string>
     */
    public function missingFormIds(?int $days = null): array
    {
        return $this->completedLinks()
            ->whereNotIn('gvl_form_id', GvlFormAnswer::query()->select('gvl_form_id'))
            ->when($days !== null, fn (Builder $query) => $query->where('completed_at', '>=', now()->subDays($days)))
            ->distinct()
            ->orderBy('gvl_form_id')
            ->pluck('gvl_form_id')
            ->all();
    }

    /**
     * Verwijdert antwoorden waar geen koppeling meer naar verwijst. Koppelingen die met hun anamnese
     * door de database worden verwijderd geven geen model-event, vandaar ook deze opruimronde.
     */
    public function prune(?string $formId = null): int
    {
        $orphans = GvlFormAnswer::query()
            ->when($formId !== null, fn (Builder $query) => $query->where('gvl_form_id', $formId))
            ->whereNotIn('gvl_form_id', AnamnesisGvlForm::query()->whereNotNull('gvl_form_id')->select('gvl_form_id'));

        $ids = $orphans->pluck('gvl_form_id')->all();

        if ($ids === []) {
            return 0;
        }

        GvlFormAnswer::whereIn('gvl_form_id', $ids)->delete();
        Log::info('GvlFormAnswerService: antwoorden verwijderd', ['form_ids' => $ids]);

        return count($ids);
    }

    private function completedLinks(): Builder
    {
        return AnamnesisGvlForm::query()
            ->whereNotNull('gvl_form_id')
            ->where('gvl_form_status', FormStatus::Completed)
            ->whereIn('gvl_form_type', FormType::gvlValues());
    }
}
