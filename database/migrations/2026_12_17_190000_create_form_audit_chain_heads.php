<?php

use App\Services\Anamnesis\FormAuditChain;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Keteneindpunten van de formulier-auditregels (#732) in core_config, zodat ook de eerste regel van elke keten via
 * dezelfde rijvergrendeling wordt vastgelegd (core_config.code heeft geen unieke sleutel).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (FormAuditChain::CHAINS as $chain) {
            $head = FormAuditChain::genesisHead($chain);

            if (DB::table('core_config')->where('code', $head['code'])->exists()) {
                continue;
            }

            DB::table('core_config')->insert([...$head, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('core_config')->where('code', 'like', FormAuditChain::HEAD_PREFIX.'%')->delete();
    }
};
