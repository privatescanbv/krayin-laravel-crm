<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A contact a patient saved to pick a recipient from (ticket PatientPortaal 24). A contact never gives access and says
 * nothing about whether the address has an account. A mandate keeps its own copy of the name and address, so changing
 * or deleting a contact never changes who has access.
 *
 * @mixin IdeHelperPatientAddressBookContact
 */
class PatientAddressBookContact extends Model
{
    protected $fillable = ['person_id', 'name', 'email'];

    public function openMandates(): HasMany
    {
        return $this->hasMany(PatientMandate::class, 'address_book_contact_id')->open()->orderBy('id');
    }
}
