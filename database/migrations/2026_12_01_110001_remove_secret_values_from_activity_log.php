<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Het wijzigingslogboek bewaarde oude en nieuwe (versleutelde) BSN's en portaalwachtwoorden. Alleen
 * die waarden worden gewist; wie, wanneer en welk veld blijft staan. Niet terug te draaien.
 */
return new class extends Migration
{
    private const SECRET_ATTRIBUTES = ['national_identification_number', 'password'];

    public function up(): void
    {
        $cleared = 0;

        DB::table('activities')
            ->select(['id', 'additional'])
            ->where(fn ($query) => $query
                ->where('additional', 'like', '%national_identification_number%')
                ->orWhere('additional', 'like', '%password%'))
            ->chunkById(500, function (Collection $rows) use (&$cleared) {
                foreach ($rows as $row) {
                    $data = json_decode($row->additional, true);

                    // Oudere regels zijn dubbel gecodeerd.
                    $isDoubleEncoded = is_string($data);
                    $data = $isDoubleEncoded ? json_decode($data, true) : $data;

                    if (! is_array($data) || ! in_array($data['attribute'] ?? null, self::SECRET_ATTRIBUTES, true)) {
                        continue;
                    }

                    foreach (['old', 'new'] as $side) {
                        if (isset($data[$side])) {
                            $data[$side] = ['value' => null, 'label' => 'verborgen'];
                        }
                    }

                    $json = json_encode($data);
                    $json = $isDoubleEncoded ? json_encode($json) : $json;

                    if ($json !== $row->additional) {
                        DB::table('activities')->where('id', $row->id)->update(['additional' => $json]);
                        $cleared++;
                    }
                }
            });

        Log::info('Waarden van BSN en portaalwachtwoord uit het logboek gewist', ['rows' => $cleared]);
    }

    public function down(): void
    {
        // De gewiste waarden zijn weg.
    }
};
