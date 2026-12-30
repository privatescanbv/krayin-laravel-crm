<?php

namespace App\Http\Controllers\Admin\Contacts;

use App\Services\PatientPortal\PatientMandateService;
use App\Services\PatientPortal\PatientShareService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\User;

/**
 * "Gedeelde toegang" on the person page (ticket #795): a staff member ends a mandate, an invitation or a share of the
 * patient on behalf of the patient. Only through the services, so the locks, rules and logbook are the same as in the
 * portal. A staff member never gives, extends or shares access. The route requires `contacts.persons.edit`.
 */
class PersonSharedAccessController
{
    /** In every confirmation: only on the request of the patient. */
    public const CONFIRMATION = 'Controleer eerst of je de patiënt zelf aan de lijn hebt.';

    public function __construct(
        private readonly PatientMandateService $mandates,
        private readonly PatientShareService $shares,
    ) {}

    public function revokeMandate(int $id, string $mandateId): RedirectResponse
    {
        $person = Person::query()->findOrFail($id);

        return $this->end($person, 'De machtiging is ingetrokken.',
            fn (User $staff) => $this->mandates->revokeByStaff($person, $mandateId, $staff));
    }

    public function cancelMandate(int $id, string $mandateId): RedirectResponse
    {
        $person = Person::query()->findOrFail($id);

        return $this->end($person, 'De uitnodiging is geannuleerd.',
            fn (User $staff) => $this->mandates->cancelByStaff($person, $mandateId, $staff));
    }

    public function revokeShare(int $id, string $shareId): RedirectResponse
    {
        $person = Person::query()->findOrFail($id);

        return $this->end($person, 'De gedeelde link is ingetrokken.',
            fn (User $staff) => $this->shares->revokeByStaff($person, $shareId, $staff));
    }

    /**
     * Back to the same screen; a state that changed in the meantime (409, e.g. an invitation accepted meanwhile) is a
     * message there, not an error page. Not found stays a 404.
     *
     * @param  Closure(User): mixed  $action
     */
    private function end(Person $person, string $success, Closure $action): RedirectResponse
    {
        /** @var User $staff */
        $staff = auth()->guard('user')->user();

        try {
            $action($staff);
            session()->flash('success', $success);
        } catch (HttpException $exception) {
            throw_unless($exception->getStatusCode() === 409, $exception);
            session()->flash('error', $exception->getMessage());
        }

        return redirect()->to(route('admin.contacts.persons.view', $person->id).'#gedeelde-toegang');
    }
}
