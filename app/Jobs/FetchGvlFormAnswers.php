<?php

namespace App\Jobs;

use App\Services\Anamnesis\GvlFormAnswerService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class FetchGvlFormAnswers implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly string $formId) {}

    /**
     * Een fout wordt niet doorgegooid: de queue draait synchroon en mag de webhook niet laten mislukken.
     * Het uurlijkse commando anamnesis:fetch-form-answers probeert het opnieuw.
     */
    public function handle(GvlFormAnswerService $answers): void
    {
        try {
            $answers->fetch($this->formId);
        } catch (Throwable $exception) {
            Log::warning('FetchGvlFormAnswers: ophalen mislukt', [
                'form_id' => $this->formId,
                'error'   => $exception->getMessage(),
            ]);
        }
    }
}
