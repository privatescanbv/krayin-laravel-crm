<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nooit twee formulieren van hetzelfde type op een anamnese, en maximaal een open formulier per
 * patient en type. Bestaande dubbelen blijven staan (duplicate_seq > 0, geen open_slot).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('anamnesis_gvl_forms')->whereNull('gvl_form_type')->update(['gvl_form_type' => 'privatescan']);

        Schema::table('anamnesis_gvl_forms', function (Blueprint $table) {
            $table->unsignedSmallInteger('duplicate_seq')->default(0);
            $table->string('open_slot')->nullable();
        });

        $this->markExistingDuplicates();
        $this->fillOpenSlots();

        Schema::table('anamnesis_gvl_forms', function (Blueprint $table) {
            $table->string('gvl_form_type')->default('privatescan')->nullable(false)->change();
            $table->unique(['anamnesis_id', 'gvl_form_type', 'duplicate_seq'], 'anamnesis_gvl_forms_type_unique');
            $table->unique('open_slot');

            // Een anamnese met formulieren mag niet stilzwijgend verdwijnen: dat wiste ze zonder logregel.
            $table->dropForeign(['anamnesis_id']);
            $table->foreign('anamnesis_id')->references('id')->on('anamnesis')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('anamnesis_gvl_forms', function (Blueprint $table) {
            $table->dropForeign(['anamnesis_id']);
            $table->foreign('anamnesis_id')->references('id')->on('anamnesis')->cascadeOnDelete();
            // MySQL heeft een eigen index op anamnesis_id nodig (die bestaat al) voor de unieke weg kan.
            $table->dropUnique('anamnesis_gvl_forms_type_unique');
            $table->dropUnique(['open_slot']);
            $table->dropColumn(['duplicate_seq', 'open_slot']);
            $table->string('gvl_form_type')->nullable()->default(null)->change();
        });
    }

    private function markExistingDuplicates(): void
    {
        DB::table('anamnesis_gvl_forms')
            ->select('anamnesis_id', 'gvl_form_type')
            ->groupBy('anamnesis_id', 'gvl_form_type')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->each(function (object $group) {
                DB::table('anamnesis_gvl_forms')
                    ->where('anamnesis_id', $group->anamnesis_id)
                    ->where('gvl_form_type', $group->gvl_form_type)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->pluck('id')
                    ->each(fn (int $id, int $position) => DB::table('anamnesis_gvl_forms')
                        ->where('id', $id)
                        ->update(['duplicate_seq' => $position]));
            });
    }

    private function fillOpenSlots(): void
    {
        $taken = [];

        DB::table('anamnesis_gvl_forms as f')
            ->join('anamnesis as a', 'a.id', '=', 'f.anamnesis_id')
            ->whereNotNull('a.person_id')
            ->where('f.duplicate_seq', 0)
            ->where(fn ($query) => $query->whereNull('f.gvl_form_status')->orWhere('f.gvl_form_status', '!=', 'completed'))
            ->orderByDesc('f.created_at')
            ->orderByDesc('f.id')
            ->get(['f.id', 'f.gvl_form_type', 'a.person_id'])
            ->each(function (object $row) use (&$taken) {
                $slot = $row->person_id.':'.$row->gvl_form_type;

                if (isset($taken[$slot])) {
                    return;
                }

                $taken[$slot] = true;
                DB::table('anamnesis_gvl_forms')->where('id', $row->id)->update(['open_slot' => $slot]);
            });
    }
};
