<?php

namespace App\Support\Anamnesis;

use App\Enums\FormType;

/**
 * Welke vraag uit de patientformulieren hoort bij welk anamneseveld.
 *
 * De vragen zijn niet even breed, dus elke bron heeft een soort:
 *  - SAME:    zelfde vraag; ja en nee zeggen allebei iets.
 *  - NARROW:  smallere vraag; alleen ja zegt iets.
 *  - BROAD:   bredere vraag; alleen nee zegt iets.
 */
final class FormAnswerMap
{
    public const SAME = 'same';

    public const NARROW = 'narrow';

    public const BROAD = 'broad';

    public const LABELS = [
        'metals'              => 'Metaal',
        'medications'         => 'Medicatie',
        'glaucoma'            => 'Glaucoom',
        'claustrophobia'      => 'Claustrofobisch',
        'dormicum'            => 'Rustgevend',
        'heart_surgery'       => 'Hartoperatie',
        'implant'             => 'Implantaat',
        'surgeries'           => 'Operaties',
        'hereditary_heart'    => 'Hartafwijking',
        'hereditary_vascular' => 'Hart-/vaatziekten',
        'hereditary_tumors'   => 'Kanker familie',
        'allergies'           => 'Allergieën',
        'heart_problems'      => 'Hartproblemen',
        'smoking'             => 'Rookt',
        'diabetes'            => 'Diabetes',
        'infectious_disease'  => 'Infectieziekte (HIV/Hepatitis)',
        'digestive_problems'  => 'Spijsverteringsklachten',
        'back_problems'       => 'Kan stil liggen',
        'active'              => 'Beweegt regelmatig',
        'height'              => 'Lengte (cm)',
        'weight'              => 'Gewicht (kg)',
    ];

    /** Getalvelden: [veld => sleutel in beide formulieren]. */
    public const NUMBERS = ['height' => 'lengte', 'weight' => 'gewicht'];

    /**
     * @return array<string, array<string, array<string, array{0: string, 1: string|null}>>>
     *                                                                                       veld => formuliertype => antwoordsleutel => [soort, toelichtingsleutel]
     */
    public static function questions(): array
    {
        $gvl = FormType::PrivateScan->value;
        $narcose = FormType::HerniaNarcoseForm->value;
        $narcoseQuestion = fn (string $key, string $kind, bool $hasNote = true): array => [
            'step2n_'.$key => [$kind, $hasNote ? 'step2n_'.$key.'_beschrijving' : null],
        ];

        return [
            'metals' => [
                $gvl => ['step3_heeft_metaal' => [self::SAME, 'step3_metaal_beschrijving']],
            ],
            'implant' => [
                $gvl => [
                    'step3_heeft_pacemaker'   => [self::NARROW, 'step3_pacemaker_beschrijving'],
                    'step3_heeft_stent'       => [self::NARROW, 'step3_stent_beschrijving'],
                    'step3_heeft_hartkleppen' => [self::NARROW, 'step3_hartkleppen_beschrijving'],
                ],
                $narcose => $narcoseQuestion('implantaten', self::BROAD),
            ],
            'medications' => [
                $gvl => [
                    'step2_gebruikt_medicatie'  => [self::SAME, 'step2_medicatie_beschrijving'],
                    'step3_gebruikt_metformine' => [self::NARROW, 'step3_metformine_beschrijving'],
                ],
                $narcose => [
                    ...$narcoseQuestion('medicatie', self::NARROW),
                    ...$narcoseQuestion('pijnstillers', self::NARROW),
                ],
            ],
            'glaucoma' => [
                $gvl     => ['step3_glaucoom' => [self::SAME, null]],
                $narcose => $narcoseQuestion('ogen', self::BROAD),
            ],
            'claustrophobia' => [
                $gvl => ['step3_claustrofobisch' => [self::SAME, 'step3_claustrofobisch_beschrijving']],
            ],
            'dormicum' => [
                $gvl => ['step3_wil_rustgevend' => [self::SAME, 'step3_rustgevend_beschrijving']],
            ],
            'heart_surgery' => [
                $gvl => ['step3_gehad_katheterisatie' => [self::SAME, 'step3_katheterisatie_beschrijving']],
            ],
            'surgeries' => [
                $gvl => ['step2_geopereerd' => [self::SAME, 'step2_geopereerd_beschrijving']],
            ],
            'heart_problems' => [
                $narcose => $narcoseQuestion('hart_bloedsomloop', self::BROAD),
            ],
            'back_problems' => [
                $gvl => ['step3_kan_stil_liggen' => [self::SAME, 'step3_stil_liggen_beschrijving']],
            ],
            'allergies' => [
                $gvl => [
                    'step2_heeft_allergieen'  => [self::SAME, 'step2_allergieen_beschrijving'],
                    'step3_allergisch_jodium' => [self::NARROW, null],
                ],
                $narcose => $narcoseQuestion('allergies', self::SAME),
            ],
            'digestive_problems' => [
                $narcose => $narcoseQuestion('slokdarm_maag_darm', self::SAME),
            ],
            'hereditary_vascular' => [
                $gvl => ['step2_familie_hartvaat' => [self::SAME, 'step2_familie_hartvaat_beschrijving']],
            ],
            'hereditary_tumors' => [
                $gvl => ['step2_familie_kanker' => [self::SAME, 'step2_familie_kanker_beschrijving']],
            ],
            'hereditary_heart' => [],
            'smoking'          => [
                $gvl     => ['step2_rookt' => [self::SAME, 'step2_roken_beschrijving']],
                $narcose => $narcoseQuestion('rookt', self::SAME),
            ],
            'diabetes' => [
                $gvl     => ['step2_diabetes' => [self::SAME, null]],
                $narcose => $narcoseQuestion('stofwisselingziekte', self::BROAD),
            ],
            'infectious_disease' => [
                $gvl     => ['step2_infectieziekte' => [self::SAME, 'step2_infectieziekte_beschrijving']],
                $narcose => $narcoseQuestion('infectieziekte', self::BROAD, false),
            ],
            'active' => [
                $narcose => $narcoseQuestion('regelmatig_sport', self::SAME),
            ],
        ];
    }

    /**
     * De enige sleutels die uit de Forms-app bewaard worden (dataminimalisatie).
     *
     * @return list<string>
     */
    public static function storedKeys(): array
    {
        $keys = array_values(self::NUMBERS);

        foreach (self::questions() as $types) {
            foreach ($types as $questions) {
                foreach ($questions as $key => [, $noteKey]) {
                    array_push($keys, $key, ...array_filter([$noteKey]));
                }
            }
        }

        return array_values(array_unique($keys));
    }
}
