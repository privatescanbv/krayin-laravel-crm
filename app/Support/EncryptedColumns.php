<?php

namespace App\Support;

/**
 * Alle kolommen die met APP_KEY versleuteld zijn. `crm:encrypt-data` zet precies deze om; een kolom
 * die hier ontbreekt is na een sleutelwissel onleesbaar.
 */
final class EncryptedColumns
{
    /** @var array<string, list<string>> */
    public const COLUMNS = [
        'persons'                => ['national_identification_number', 'password', 'insurance_policy_number'],
        'leads'                  => ['national_identification_number'],
        'ai_summary_generations' => ['raw_response'],
        'gvl_form_answers'       => ['answers'],
        'insurance_histories'    => ['old_value', 'new_value'],
        'orders'                 => ['insurance_reimbursement'],
    ];
}
