<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientSharesIndexRequest;
use App\Http\Requests\Api\PatientShareStoreRequest;
use App\Http\Resources\PatientShareResource;
use App\Http\Resources\PatientSharesCollection;
use App\Services\PatientPortal\PatientShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shares of the logged-in patient (ticket PatientPortaal 26). Rules in {@see PatientShareService}.
 */
class PatientShareController extends Controller
{
    public function __construct(private readonly PatientShareService $shares) {}

    /**
     * Shares the patient made, newest first, including revoked and expired ones.
     *
     * A share gives a self-chosen recipient view (and optionally download) of single documents, without an account. Which
     * documents can be shared: `GET documents`, field `is_shareable` (now only published reports, type key `report`).
     * Per document `available` is false once it can no longer be opened through the share (publication or type
     * withdrawn, file deleted); the share and its history stay.
     *
     * Internal deeplink versus share link: the `download_url` of `GET documents` is a normal link for someone who already
     * has access (the patient, or a delegate within the mandate); it creates no share and no right, and another patient
     * gets 404. A share link (in the invitation mail) points to the right of one recipient and only works through the
     * `share-links` routes with a one-time code.
     *
     * @group Patient shares
     *
     * @responseField data[].recipient object `{name, email, contact_id}`: the recipient as given when sharing.
     * @responseField data[].purpose string|null Why the patient shared; null with `purpose_unreadable` true when it is stored but cannot be read.
     * @responseField data[].actions string[] view, and optionally download.
     * @responseField data[].documents object[] `{id, label, sale_id, available}`. `id` is the document id of GET documents (the shared version).
     * @responseField data[].granted_at string ISO 8601, Europe/Amsterdam.
     * @responseField data[].confirmed_at string When the patient confirmed sharing.
     * @responseField data[].valid_until string End of the share (ISO 8601, Europe/Amsterdam); at most 7 days after granting.
     * @responseField data[].status string active, revoked or expired.
     * @responseField data[].revoked_at string|null When the patient revoked the share.
     *
     * @response 200 scenario="Success" {"data":[{"id":31,"recipient":{"name":"Fictieve Huisarts","email":"huisarts@example.com","contact_id":null},"purpose":"Bespreken bij de huisarts","purpose_unreadable":false,"actions":["view","download"],"documents":[{"id":456,"label":"MRI-verslag","sale_id":101,"available":true},{"id":457,"label":"Onderzoeksrapport","sale_id":101,"available":true}],"granted_at":"2027-01-04T10:00:00+01:00","confirmed_at":"2027-01-04T10:00:00+01:00","valid_until":"2027-01-11T10:00:00+01:00","status":"active","status_label":"Actief","revoked_at":null}],"meta":{"current_page":1,"per_page":15,"total":1}}
     * @response 200 scenario="Success (empty)" {"data":[],"meta":{"current_page":1,"per_page":15,"total":0}}
     * @response 401 scenario="No bearer token (an API key is not accepted)" {"error":"Unauthorized"}
     * @response 422 scenario="Unknown status" {"message":"The selected status is invalid.","errors":{"status":["The selected status is invalid."]}}
     */
    public function index(PatientSharesIndexRequest $request): JsonResponse
    {
        $paginator = $this->shares->listFor(ResolvePatientPerson::person($request), $request->validated())->appends($request->query());

        return PatientSharesCollection::fromPaginator($paginator, $paginator->getCollection())->response();
    }

    /**
     * One share of the patient.
     *
     * @group Patient shares
     *
     * @urlParam shareId integer required Example: 31
     *
     * @response 200 scenario="Success" {"data":{"id":31,"recipient":{"name":"Fictieve Huisarts","email":"huisarts@example.com","contact_id":null},"purpose":"Bespreken bij de huisarts","purpose_unreadable":false,"actions":["view","download"],"documents":[{"id":456,"label":"MRI-verslag","sale_id":101,"available":true}],"granted_at":"2027-01-04T10:00:00+01:00","confirmed_at":"2027-01-04T10:00:00+01:00","valid_until":"2027-01-11T10:00:00+01:00","status":"active","status_label":"Actief","revoked_at":null}}
     * @response 404 scenario="Unknown, or a share of another patient" {"message":"Not Found"}
     */
    public function show(Request $request, string $shareId): PatientShareResource
    {
        return new PatientShareResource($this->shares->findOwn(ResolvePatientPerson::person($request), $shareId));
    }

    /**
     * Share one or more documents with a self-chosen recipient.
     *
     * Only documents with `is_shareable` true in `GET documents` (published reports of this patient); anything else, also
     * by a direct call (not published, hidden type, other type, own upload, purchase invoice, document of another
     * patient, unknown id) gives 422 on `document_ids.N`. The recipient can be anyone (GP, specialist, partner, family
     * member); no portal account is made. The recipient gets a neutral mail (no title, type or number of documents) with
     * a link that works until `valid_until`; opening it needs a one-time code mailed to the same address.
     *
     * Idempotent: the same request (same recipient address, documents and actions, and the same `valid_until` when given)
     * while that share is active returns it with 200, without a second mail. Max 20 documents per share and 10 new shares
     * per day.
     *
     * Contract of the portal page (built by the supplier): the mail links to `{portal web_url}/gedeeld?token=…`
     * (path configurable). That page posts the token to `POST share-links/code`, asks the recipient for the code, posts
     * both to `POST share-links/verify` and then uses the access token for the documents. Viewing cannot prevent a
     * recipient from saving what is shown; downloaded files cannot be taken back after a revoke.
     *
     * @group Patient shares
     *
     * @response 201 scenario="Shared" {"data":{"id":31,"recipient":{"name":"Fictieve Huisarts","email":"huisarts@example.com","contact_id":null},"purpose":"Bespreken bij de huisarts","purpose_unreadable":false,"actions":["view","download"],"documents":[{"id":456,"label":"MRI-verslag","sale_id":101,"available":true},{"id":457,"label":"Onderzoeksrapport","sale_id":101,"available":true}],"granted_at":"2027-01-04T10:00:00+01:00","confirmed_at":"2027-01-04T10:00:00+01:00","valid_until":"2027-01-11T10:00:00+01:00","status":"active","status_label":"Actief","revoked_at":null}}
     * @response 200 scenario="Same request for an active share: that share, no second mail" {"data":{"id":31,"recipient":{"name":"Fictieve Huisarts","email":"huisarts@example.com","contact_id":null},"purpose":"Bespreken bij de huisarts","purpose_unreadable":false,"actions":["view","download"],"documents":[{"id":456,"label":"MRI-verslag","sale_id":101,"available":true},{"id":457,"label":"Onderzoeksrapport","sale_id":101,"available":true}],"granted_at":"2027-01-04T10:00:00+01:00","confirmed_at":"2027-01-04T10:00:00+01:00","valid_until":"2027-01-11T10:00:00+01:00","status":"active","status_label":"Actief","revoked_at":null}}
     * @response 401 scenario="No bearer token (an API key is not accepted)" {"error":"Unauthorized"}
     * @response 422 scenario="Document that cannot be shared" {"message":"Dit document kan niet worden gedeeld.","errors":{"document_ids.1":["Dit document kan niet worden gedeeld."]}}
     * @response 422 scenario="Not confirmed" {"message":"Bevestig dat u deze documenten wilt delen.","errors":{"confirmed":["Bevestig dat u deze documenten wilt delen."]}}
     * @response 422 scenario="End beyond 7 days or in the past" {"message":"Kies een einddatum van vandaag tot uiterlijk 7 dagen vanaf nu.","errors":{"valid_until":["Kies een einddatum van vandaag tot uiterlijk 7 dagen vanaf nu."]}}
     * @response 429 scenario="Too many shares today" {"message":"U hebt vandaag het maximale aantal keren gedeeld."}
     */
    public function store(PatientShareStoreRequest $request): JsonResponse
    {
        $result = $this->shares->create(ResolvePatientPerson::person($request), $request->validated());

        return (new PatientShareResource($result['share']))->response()->setStatusCode($result['created'] ? 201 : 200);
    }

    /**
     * Revoke a share at once: the link, an open code and current access stop working. Files the recipient already
     * downloaded cannot be taken back. Repeating gives the same answer without a new logbook record.
     *
     * @group Patient shares
     *
     * @urlParam shareId integer required Example: 31
     *
     * @response 200 scenario="Revoked" {"data":{"id":31,"recipient":{"name":"Fictieve Huisarts","email":"huisarts@example.com","contact_id":null},"purpose":"Bespreken bij de huisarts","purpose_unreadable":false,"actions":["view","download"],"documents":[{"id":456,"label":"MRI-verslag","sale_id":101,"available":true}],"granted_at":"2027-01-04T10:00:00+01:00","confirmed_at":"2027-01-04T10:00:00+01:00","valid_until":"2027-01-11T10:00:00+01:00","status":"revoked","status_label":"Ingetrokken","revoked_at":"2027-01-05T09:00:00+01:00"}}
     * @response 404 scenario="Unknown, or a share of another patient" {"message":"Not Found"}
     */
    public function revoke(Request $request, string $shareId): PatientShareResource
    {
        return new PatientShareResource($this->shares->revoke(ResolvePatientPerson::person($request), $shareId));
    }
}
