<?php

use App\Services\Anamnesis\GvlFormAnswerService;
use App\Services\FormService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * Eenmalig de antwoorden van alle al voltooide GVL- en narcoseformulieren ophalen. Het uurlijkse
 * commando kijkt maar 7 dagen terug. Is de Forms-app onbereikbaar, dan faalt de migratie en
 * draait ze bij de volgende start opnieuw.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Verse installatie of omgeving zonder Forms-app: niets te halen.
        if (app(GvlFormAnswerService::class)->missingFormIds() === [] || ! app(FormService::class)->isConfigured()) {
            return;
        }

        if (Artisan::call('anamnesis:fetch-form-answers') !== 0) {
            throw new RuntimeException('Geen enkel formulier opgehaald: '.trim(Artisan::output()));
        }

        echo Artisan::output();
    }

    public function down(): void
    {
        // De tabelmigratie verwijdert de antwoorden.
    }
};
