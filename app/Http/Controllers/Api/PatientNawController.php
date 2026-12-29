<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActivityType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientCorrectionRequest;
use App\Http\Requests\Api\PatientDetailsUpdateRequest;
use App\Models\Address;
use App\Services\ContactValidationRules;
use App\Services\PersonKeycloakService;
use App\Support\AddressSupport;
use App\Support\EmailNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Person;

class PatientNawController extends Controller
{
    public const LOGIN_EMAIL_LOCKED = 'Het e-mailadres waarmee u inlogt, kunt u hier niet wijzigen of verwijderen. Wijzig het met een wijzigingsverzoek voor uw e-mailadres; u krijgt dan een bevestigingslink op het nieuwe adres.';

    public const LOGIN_EMAIL_UNVERIFIED = 'Uw e-mailadressen kunnen nu niet worden gecontroleerd. U kunt een adres toevoegen, maar nu geen adres verwijderen of wijzigen. Probeer het later opnieuw.';

    /**
     * Fields a patient may change via PATCH details (ticket PatientPortaal 13).
     */
    private const EDITABLE_FIELDS = ['phones', 'emails', 'address', 'general_practitioner', 'emergency_contact'];

    public function __construct(
        private readonly ActivityRepository $activityRepository,
        private readonly PersonKeycloakService $personKeycloakService,
    ) {}

    /**
     * Personal details of the patient, with the fields the patient may change. Successor of GET naw.
     *
     * @group Patient details
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField editable_fields string[] Fields the patient may change via PATCH details. Others go via a correction request.
     * @responseField login_email string|null Login address of the portal account. Changes only via POST email-change-requests; PATCH details must keep it in `emails`. Null without account or when it cannot be checked.
     *
     * @response 200 scenario="Success" {"data":{"name":"Jan van Berg","salutation":"Dhr.","first_name":"Jan","lastname_prefix":"van","last_name":"Berg","married_name_prefix":null,"married_name":null,"initials":"J.","date_of_birth":"1985-03-15","gender":"Man","phones":[{"value":"+31612345678","label":"eigen","is_default":true}],"emails":[{"value":"jan@example.com","label":"eigen","is_default":true}],"login_email":"jan@example.com","address":{"street":"Hoofdstraat","house_number":"1","house_number_suffix":null,"postal_code":"1234AB","city":"Amsterdam","state":null,"country":"Nederland"},"address_warnings":[],"general_practitioner":{"name":"Dr. de Vries","practice":"Huisartsenpraktijk Centrum","phone":"+31201234567"},"emergency_contact":{"name":"Anna van Berg","relationship":"Partner","phone":"+31687654321"},"editable_fields":["phones","emails","address","general_practitioner","emergency_contact"],"updated_at":"2026-12-15T10:00:00+01:00"}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function showDetails(Request $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);

        return response()->json(['data' => $this->formatDetails($person)]);
    }

    /**
     * Change contact details, address, general practitioner or emergency contact. Only the fields sent change.
     * Core data (name, date of birth, gender) is refused: use POST details/correction-requests.
     *
     * @group Patient details
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @bodyParam phones object[] Phone numbers; exactly one is_default. Same format as GET.
     * @bodyParam emails object[] Email addresses; exactly one is_default. Same format as GET. Must keep `login_email`; change that with POST email-change-requests.
     * @bodyParam address object Address. Same format as GET.
     * @bodyParam general_practitioner object General practitioner `{name, practice, phone}`.
     * @bodyParam emergency_contact object Emergency contact `{name, relationship, phone}`.
     *
     * @response 200 scenario="Success" Same body as GET details.
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     * @response 422 scenario="Login address left out or replaced" {"message":"Het e-mailadres waarmee u inlogt, kunt u hier niet wijzigen of verwijderen. Wijzig het met een wijzigingsverzoek voor uw e-mailadres; u krijgt dan een bevestigingslink op het nieuwe adres.","errors":{"emails":["Het e-mailadres waarmee u inlogt, kunt u hier niet wijzigen of verwijderen. Wijzig het met een wijzigingsverzoek voor uw e-mailadres; u krijgt dan een bevestigingslink op het nieuwe adres."]}}
     * @response 422 scenario="Core field sent" {"message":"The first name field is prohibited.","errors":{"first_name":["The first name field is prohibited."]}}
     */
    public function updateDetails(PatientDetailsUpdateRequest $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);

        $validated = $request->validated();
        $personData = array_merge(
            array_intersect_key($validated, array_flip(['phones', 'emails'])),
            $request->contactPersonColumns(),
        );

        if (isset($personData['emails'])) {
            $personData['emails'] = $this->normalizeEmails($personData['emails']);
            $this->assertLoginEmailKept($person, $personData['emails']);
        }

        if ($personData !== []) {
            $person->fill($personData)->save();
        }

        if (isset($validated['address'])) {
            $this->saveAddress($person, $validated['address']);
        }

        return response()->json(['data' => $this->formatDetails($person->refresh())]);
    }

    /**
     * Ask the team to correct core data the patient cannot change (name, date of birth, gender).
     * Creates one task on the patient in the werkvoorraad.
     *
     * @group Patient details
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @response 201 scenario="Created" {"data":{"id":"321"}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     * @response 422 scenario="Validation error" {"message":"The message field is required."}
     */
    public function requestCorrection(PatientCorrectionRequest $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);

        $validated = $request->validated();

        $task = $this->activityRepository->create([
            'type'        => ActivityType::TASK,
            'title'       => 'Correctieverzoek persoonsgegevens',
            'comment'     => 'Velden: '.implode(', ', $validated['fields'])."\n\n".$validated['message'],
            'is_done'     => false,
            'person_id'   => $person->id,
            'schedule_to' => now(),
        ]);

        return response()->json(['data' => ['id' => (string) $task->id]], 201);
    }

    /**
     * Get NAW data for a patient.
     *
     * @group Patient NAW
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @response 200 scenario="Success" {"name":"Jan van Berg","salutation":"Dhr.","first_name":"Jan","lastname_prefix":"van","last_name":"Berg","married_name_prefix":null,"married_name":null,"initials":"J.","date_of_birth":"1985-03-15","gender":"Man","phones":[{"value":"+31612345678","label":"eigen","is_default":true}],"emails":[{"value":"jan@example.com","label":"eigen","is_default":true}],"login_email":"jan@example.com","address":{"street":"Hoofdstraat","house_number":"1","house_number_suffix":null,"postal_code":"1234AB","city":"Amsterdam","state":null,"country":"Nederland"}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     */
    public function show(Request $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);

        return response()->json($this->formatResponse($person));
    }

    /**
     * Update NAW data for a patient.
     *
     * @group Patient NAW
     *
     * @urlParam id string required The Keycloak user ID of the patient. Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @bodyParam salutation string Salutation. Allowed values: Dhr., Mevr. Example: Dhr.
     * @bodyParam first_name string First name. Example: Jan
     * @bodyParam lastname_prefix string Lastname prefix (tussenvoegsel). Example: van
     * @bodyParam last_name string Last name. Example: Berg
     * @bodyParam married_name_prefix string Married name prefix. Example: de
     * @bodyParam married_name string Married name. Example: Vries
     * @bodyParam initials string Initials. Example: J.
     * @bodyParam date_of_birth string Date of birth (Y-m-d). Example: 1985-03-15
     * @bodyParam gender string Gender. Allowed values: Man, Vrouw, Anders. Example: Man
     * @bodyParam phones array List of phone numbers. Exactly one entry must have is_default set to true.
     * @bodyParam phones[].value string required Phone number (E.164). Example: +31612345678
     * @bodyParam phones[].label string required Label. Allowed values: eigen, relatie, anders. Example: eigen
     * @bodyParam phones[].is_default boolean Whether this is the default number. Example: true
     * @bodyParam emails array List of email addresses. Exactly one entry must have is_default set to true.
     * @bodyParam emails[].value string required Email address. Example: jan@example.com
     * @bodyParam emails[].label string required Label. Allowed values: eigen, relatie, anders. Example: eigen
     * @bodyParam emails[].is_default boolean Whether this is the default email. Example: true
     * @bodyParam address object Address data.
     * @bodyParam address.street string Street name. Example: Hoofdstraat
     * @bodyParam address.house_number string House number. Example: 1
     * @bodyParam address.house_number_suffix string House number suffix. Example: A
     * @bodyParam address.postal_code string Postal code. Example: 1234AB
     * @bodyParam address.city string City. Example: Amsterdam
     * @bodyParam address.state string State / province. Example: Noord-Holland
     * @bodyParam address.country string Country. Example: Nederland
     *
     * @response 200 scenario="Success" {"name":"Jan van Berg","salutation":"Dhr.","first_name":"Jan","lastname_prefix":"van","last_name":"Berg","married_name_prefix":null,"married_name":null,"initials":"J.","date_of_birth":"1985-03-15","gender":"Man","phones":[{"value":"+31612345678","label":"eigen","is_default":true}],"emails":[{"value":"jan@example.com","label":"eigen","is_default":true}],"login_email":"jan@example.com","address":{"street":"Hoofdstraat","house_number":"1","house_number_suffix":null,"postal_code":"1234AB","city":"Amsterdam","state":null,"country":"Nederland"}}
     * @response 403 scenario="Caller is not a patient (e.g. a clinic-portal account)" {"message":"Forbidden"}
     * @response 404 scenario="Patient not found" {"message":"Not Found"}
     * @response 422 scenario="Validation error" {"message":"The given data was invalid."}
     * @response 422 scenario="Login address left out or replaced" {"message":"Het e-mailadres waarmee u inlogt, kunt u hier niet wijzigen of verwijderen. Wijzig het met een wijzigingsverzoek voor uw e-mailadres; u krijgt dan een bevestigingslink op het nieuwe adres.","errors":{"emails":["Het e-mailadres waarmee u inlogt, kunt u hier niet wijzigen of verwijderen. Wijzig het met een wijzigingsverzoek voor uw e-mailadres; u krijgt dan een bevestigingslink op het nieuwe adres."]}}
     */
    public function update(Request $request): JsonResponse
    {
        $person = ResolvePatientPerson::person($request);

        $isNewAddress = is_null($person->address);

        $validated = $request->validate(array_merge(
            ['first_name' => 'nullable|string|max:255', 'last_name' => 'nullable|string|max:255'],
            ContactValidationRules::personalNameRules(),
            ContactValidationRules::strictPhoneRules(),
            ContactValidationRules::strictEmailRules(),
            ContactValidationRules::addressRulesForPerson($isNewAddress),
        ));

        if (isset($validated['emails'])) {
            $validated['emails'] = $this->normalizeEmails($validated['emails']);
            $this->assertLoginEmailKept($person, $validated['emails']);
        }

        $personFields = ['salutation', 'first_name', 'lastname_prefix', 'last_name', 'married_name_prefix', 'married_name', 'initials', 'date_of_birth', 'gender', 'phones', 'emails'];
        $personData = array_intersect_key($validated, array_flip($personFields));

        if (! empty($personData)) {
            $person->fill($personData);
            $person->save();
        }

        if (isset($validated['address'])) {
            $this->saveAddress($person, $validated['address']);
            $person->refresh();
        }

        return response()->json($this->formatResponse($person));
    }

    /**
     * The login address of the portal account changes only through an email change request (ticket PatientPortaal 30):
     * leaving it out or replacing it gives 422 on `emails`. Other addresses may change. When Keycloak cannot be asked,
     * no existing address may be removed. The same list as GET returned always passes.
     *
     * @param  array<int, array<string, mixed>>  $emails
     */
    private function assertLoginEmailKept(Person $person, array $emails): void
    {
        if ($person->hasPortalAccount() && $this->personKeycloakService->emailsChanged($person->emails, $emails)) {
            $this->personKeycloakService->assertPortalEmailPreserved($person, $emails, self::LOGIN_EMAIL_LOCKED, self::LOGIN_EMAIL_UNVERIFIED);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $emails
     * @return array<int, array<string, mixed>>
     */
    private function normalizeEmails(array $emails): array
    {
        return array_map(function ($email) {
            if (isset($email['value'])) {
                $email['value'] = EmailNormalizer::normalize($email['value']) ?? $email['value'];
            }

            return $email;
        }, $emails);
    }

    /**
     * @param  array<string, mixed>  $addressData
     */
    private function saveAddress(Person $person, array $addressData): void
    {
        if ($person->address) {
            $person->address->update($addressData);

            return;
        }

        $address = Address::create($addressData);
        $person->address_id = $address->id;
        $person->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDetails(Person $person): array
    {
        return array_merge($this->formatResponse($person), [
            'general_practitioner' => [
                'name'     => $person->general_practitioner_name,
                'practice' => $person->general_practitioner_practice,
                'phone'    => $person->general_practitioner_phone,
            ],
            'emergency_contact' => [
                'name'         => $person->emergency_contact_name,
                'relationship' => $person->emergency_contact_relationship,
                'phone'        => $person->emergency_contact_phone,
            ],
            'editable_fields' => self::EDITABLE_FIELDS,
            'updated_at'      => $person->updated_at?->toIso8601String(),
        ]);
    }

    private function formatResponse(Person $person): array
    {
        $address = $person->address;

        return [
            'name'                => $person->name,
            'salutation'          => $person->salutation?->value,
            'first_name'          => $person->first_name,
            'lastname_prefix'     => $person->lastname_prefix,
            'last_name'           => $person->last_name,
            'married_name_prefix' => $person->married_name_prefix,
            'married_name'        => $person->married_name,
            'initials'            => $person->initials,
            'date_of_birth'       => $person->date_of_birth?->format('Y-m-d'),
            'gender'              => $person->gender?->value,
            'phones'              => $person->phones ?? [],
            'emails'              => $person->emails ?? [],
            // Address of the portal account in Keycloak; null without account or when Keycloak cannot be asked.
            'login_email'         => $this->personKeycloakService->getAccountEmail($person),
            'address'             => $address ? [
                'street'              => $address->street,
                'house_number'        => $address->house_number,
                'house_number_suffix' => $address->house_number_suffix,
                'postal_code'         => $address->postal_code,
                'city'                => $address->city,
                'state'               => $address->state,
                'country'             => $address->country,
            ] : null,
            'address_warnings'    => AddressSupport::warnings($address),
        ];
    }
}
