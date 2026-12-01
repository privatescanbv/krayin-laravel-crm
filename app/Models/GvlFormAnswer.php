<?php

namespace App\Models;

use App\Enums\FormType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Kopie van de antwoorden uit de Forms-app die nodig zijn om met de anamnese te vergelijken.
 *
 * @mixin IdeHelperGvlFormAnswer
 */
class GvlFormAnswer extends Model
{
    use HasFactory;

    protected $fillable = [
        'gvl_form_id',
        'form_type',
        'answers',
        'fetched_at',
    ];

    protected $casts = [
        'form_type'  => FormType::class,
        'answers'    => 'encrypted:array',
        'fetched_at' => 'immutable_datetime',
    ];

    protected $hidden = ['answers'];
}
