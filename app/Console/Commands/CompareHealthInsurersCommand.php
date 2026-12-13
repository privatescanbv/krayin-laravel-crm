<?php

namespace App\Console\Commands;

use App\Support\Insurance\HealthInsurerStarterList;
use Illuminate\Console\Command;

/**
 * Repeatable comparison of the source snapshot (database/data/health-insurers-source.json) with the
 * starter list: counts, missing entries, explained exceptions and duplicate keys.
 */
class CompareHealthInsurersCommand extends Command
{
    protected $signature = 'crm:compare-health-insurers {--source= : Path to another source snapshot} {--strict : Fail while the source is not verified against a dated public source}';

    protected $description = 'Vergelijk de bron van zorgverzekeraars met de startlijst (aantallen, ontbrekend, uitzonderingen, dubbele sleutels).';

    public function handle(): int
    {
        $path = $this->option('source') ?: database_path('data/health-insurers-source.json');
        $source = json_decode((string) file_get_contents($path), true);

        if (! is_array($source) || ! isset($source['entries'])) {
            $this->error('Bronbestand niet te lezen: '.$path);

            return self::FAILURE;
        }

        $starter = collect(HealthInsurerStarterList::entries());
        $starterKeys = $starter->map(fn (array $entry) => HealthInsurerStarterList::normalize($entry['name']));

        $entries = collect($source['entries']);
        $inScope = $entries->filter(fn (array $entry) => ($entry['active'] ?? false) && ($entry['basic'] ?? false));
        $excepted = $entries->reject(fn (array $entry) => ($entry['active'] ?? false) && ($entry['basic'] ?? false));

        $missing = $inScope->filter(fn (array $entry) => ! $starterKeys->contains(HealthInsurerStarterList::normalize($entry['name'])));
        $extra = $starter->filter(fn (array $entry) => ! $inScope->contains(fn (array $other) => HealthInsurerStarterList::normalize($other['name']) === HealthInsurerStarterList::normalize($entry['name'])));
        $duplicates = $starterKeys->duplicates()->count() + $starter->pluck('code')->duplicates()->count();
        $unconfirmed = $entries->filter(fn (array $entry) => ($entry['status'] ?? null) === 'unconfirmed');
        $verified = ($source['verified_online'] ?? false) && filled($source['as_of'] ?? null);
        $unexplained = $excepted->filter(fn (array $entry) => blank($entry['exception'] ?? null));

        $this->line('Bron: '.$source['source'].' (peildatum bron: '.($source['as_of'] ?? null ?: 'ONBEKEND').', samengesteld op '.($source['compiled_on'] ?? 'onbekend').', geverifieerd tegen openbare bron: '.($verified ? 'ja' : 'NEE').')');
        if (! $verified) {
            $this->warn('De bron is niet gedateerd en niet geverifieerd tegen Zorginstituut Nederland of Vektis: deze vergelijking toont alleen dat startlijst en eigen snapshot overeenkomen.');
        }
        $this->table(['Controle', 'Aantal'], [
            ['Vermeldingen in bron', $entries->count()],
            ['In scope (actief, basisverzekering)', $inScope->count()],
            ['Startlijst', $starter->count()],
            ['In scope maar ontbreekt in startlijst', $missing->count()],
            ['In startlijst maar niet in scope van de bron', $extra->count()],
            ['Onbevestigd (bevestigen of afwijzen tegen de bron)', $unconfirmed->count()],
            ['Verklaarde uitzonderingen', $excepted->count() - $unexplained->count()],
            ['Onverklaarde uitzonderingen', $unexplained->count()],
            ['Dubbele sleutels (naam of code)', $duplicates],
        ]);

        $unconfirmed->each(fn (array $entry) => $this->warn(' - onbevestigd: '.$entry['name']));
        $excepted->each(fn (array $entry) => $this->line(' - uitzondering: '.$entry['name'].' ('.($entry['exception'] ?? 'GEEN REDEN').')'));
        $missing->each(fn (array $entry) => $this->error(' - ontbreekt: '.$entry['name']));
        $extra->each(fn (array $entry) => $this->error(' - niet in bron: '.$entry['name']));

        return $missing->isEmpty() && $extra->isEmpty() && $unexplained->isEmpty() && $duplicates === 0 && ($verified || ! $this->option('strict')) ? self::SUCCESS : self::FAILURE;
    }
}
