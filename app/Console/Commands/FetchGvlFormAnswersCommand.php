<?php

namespace App\Console\Commands;

use App\Services\Anamnesis\GvlFormAnswerService;
use App\Services\FormService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class FetchGvlFormAnswersCommand extends Command
{
    protected $signature = 'anamnesis:fetch-form-answers
        {--days= : Alleen formulieren die in de laatste N dagen zijn voltooid}
        {--dry-run : Alleen tellen wat er opgehaald zou worden}';

    protected $description = 'Haal ontbrekende antwoorden van voltooide GVL- en narcoseformulieren op en ruim verweesde op.';

    public function handle(GvlFormAnswerService $answers, FormService $formService): int
    {
        if (! $formService->isConfigured()) {
            $this->error('FORMS_API_TOKEN is not configured, skipping run.');

            return self::FAILURE;
        }

        $days = $this->option('days');
        $ids = $answers->missingFormIds($days === null ? null : (int) $days);

        if ($this->option('dry-run')) {
            $this->line('Op te halen: '.count($ids));

            return self::SUCCESS;
        }

        $fetched = 0;
        $failed = [];

        foreach ($ids as $id) {
            try {
                $fetched += (int) $answers->fetch($id);
            } catch (Throwable $exception) {
                $failed[$id] = $exception->getMessage();
            }
        }

        $removed = $answers->prune();

        $this->line(sprintf('Opgehaald: %d, mislukt: %d, verwijderd: %d', $fetched, count($failed), $removed));

        if ($failed !== []) {
            Log::warning('anamnesis:fetch-form-answers: ophalen mislukt', ['errors' => $failed]);
        }

        // Losse missers zijn normaal; lukt er niets, dan is de Forms-app onbereikbaar.
        return $failed !== [] && $fetched === 0 ? self::FAILURE : self::SUCCESS;
    }
}
