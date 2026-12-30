<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthorizePatientMandate;
use App\Http\Middleware\ResolvePatientPerson;
use App\Http\Requests\Api\PatientInfoCardReadRequest;
use App\Http\Requests\Api\PatientInfoCardRequest;
use App\Models\SalesLead;
use App\Services\InfoCards\InfoCardUnreadableException;
use App\Services\InfoCards\PublishedInfoCard;
use App\Services\PatientPortal\PatientInfoCardService;
use App\Services\PatientPortal\PatientSaleAccess;
use App\Services\PatientPortal\PatientSaleContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Webkul\Contact\Models\Person;

/**
 * Info cards of a sale (dossier) in the patient portal (ticket #789): the cards linked to the orders of the sale in
 * the CRM (#282), always the latest publication, with read status and read registration. Every call checks the access
 * to the sale, the link and the publication again; nothing is cached.
 *
 * Read status (`read_status`), per patient, sale and language:
 * - `unread`: never registered as read in this language.
 * - `read`: the current version was registered, or only editorial publications (no relevant change) followed.
 * - `updated`: a relevant publication followed the last registered version; register the current version to clear it.
 */
class PatientInfoCardController extends Controller
{
    public function __construct(
        private readonly PatientInfoCardService $infoCards,
        private readonly PatientSaleContextService $saleContext,
    ) {}

    /**
     * List the info cards of a sale: the published cards linked to its orders, each once with every linking order.
     *
     * Language: `locale`, else the preferred language of the patient, else nl. Without a publication in that language
     * the first published one of nl, en, de is given with `language_fallback` true. Drafts and earlier versions are never
     * offered; a card without any publication, or no longer linked to an order of the sale, is left out.
     *
     * Delegates use patient/me/mandates/{mandateId}/info-cards (scope dossier); the sale of the mandate is used.
     *
     * @group Patient info cards
     *
     * @urlParam id string required The Keycloak user ID of the patient (route patient/{id}; on patient/me the token decides). Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     *
     * @responseField data[].card_id integer Stable id of the card; the same for every language and version.
     * @responseField data[].name string Title of the card (as on the pdf).
     * @responseField data[].template string Layout: privatescan or herniapoli.
     * @responseField data[].version_id integer Id of the published version shown; send it with POST info-cards/{cardId}/read.
     * @responseField data[].version integer Version number within the language, from 1.
     * @responseField data[].language string Language of the content: nl, en or de.
     * @responseField data[].requested_language string Language that was asked for (locale, preferred language or nl).
     * @responseField data[].language_fallback boolean True when the requested language has no publication and another language is shown.
     * @responseField data[].published_at string ISO 8601 UTC (Z) moment of publication of this version.
     * @responseField data[].orders integer[] Ids of the orders of this sale the card is linked to.
     * @responseField data[].read_status string unread, read or updated.
     * @responseField data[].last_read_version integer|null Last version registered as read in this language; null when never read.
     * @responseField data[].last_read_at string|null ISO 8601 UTC (Z) moment of the last registration of that version.
     * @responseField data[].pdf_url string Path of GET info-cards/{cardId}/pdf for this card, sale and language.
     *
     * @response 200 scenario="Two cards, one updated after reading" {"data":[{"card_id":12,"name":"Voorbereiding MRI","template":"privatescan","version_id":9002,"version":2,"language":"nl","requested_language":"nl","language_fallback":false,"published_at":"2026-12-02T09:30:00Z","orders":[501,502],"read_status":"updated","last_read_version":1,"last_read_at":"2026-11-20T08:15:00Z","pdf_url":"/api/patient/me/info-cards/12/pdf?sale_id=101&locale=nl"},{"card_id":14,"name":"Na de operatie","template":"herniapoli","version_id":9010,"version":1,"language":"nl","requested_language":"nl","language_fallback":false,"published_at":"2026-12-01T10:00:00Z","orders":[502],"read_status":"unread","last_read_version":null,"last_read_at":null,"pdf_url":"/api/patient/me/info-cards/14/pdf?sale_id=101&locale=nl"}]}
     * @response 200 scenario="German requested, only Dutch published" {"data":[{"card_id":14,"name":"Na de operatie","template":"herniapoli","version_id":9010,"version":1,"language":"nl","requested_language":"de","language_fallback":true,"published_at":"2026-12-01T10:00:00Z","orders":[502],"read_status":"unread","last_read_version":null,"last_read_at":null,"pdf_url":"/api/patient/me/info-cards/14/pdf?sale_id=101&locale=nl"}]}
     * @response 401 scenario="No, invalid or expired token (or an API key on patient/me)" {"error":"Invalid Keycloak token","message":"The provided Keycloak access token is invalid or expired"}
     * @response 403 scenario="Clinic/CRM account, or a delegate without the dossier right" {"message":"Forbidden"}
     * @response 404 scenario="Unknown or non-numeric sale, a sale of another patient, or an ended mandate" {"message":"Not Found"}
     * @response 422 scenario="sale_id missing, or an unknown locale" {"message":"The locale field is invalid.","errors":{"locale":["The selected locale is invalid."]}}
     */
    public function index(PatientInfoCardRequest $request): JsonResponse
    {
        [$patient, $sale, $language] = $this->context($request);
        $cards = $this->infoCards->cardsForSale($sale, $language);
        $statuses = $this->infoCards->readStatuses($patient, $sale, array_column($cards, 'publication'));

        return response()->json([
            'data' => array_map(fn (array $card) => $this->present($request, $sale, $language, $card, $statuses), $cards),
        ]);
    }

    /**
     * One info card of a sale with its content: the same fields as the list plus the HTML content of the published
     * version. Content is cleaned of scripts, event handlers and javascript: links. Content that cannot be decrypted is
     * null with `content_unreadable` true, never empty. Reading has no side effects: register reading with POST read.
     *
     * @group Patient info cards
     *
     * @urlParam id string required The Keycloak user ID of the patient (route patient/{id}). Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam cardId integer required The card_id of GET info-cards. Example: 12
     *
     * @responseField data.content string|null HTML of the published version (safe subset); null when content_unreadable.
     * @responseField data.content_unreadable boolean True when the stored content cannot be read; show a general message.
     *
     * @response 200 scenario="Success" {"data":{"card_id":12,"name":"Voorbereiding MRI","template":"privatescan","version_id":9002,"version":2,"language":"nl","requested_language":"nl","language_fallback":false,"published_at":"2026-12-02T09:30:00Z","orders":[501,502],"read_status":"updated","last_read_version":1,"last_read_at":"2026-11-20T08:15:00Z","pdf_url":"/api/patient/me/info-cards/12/pdf?sale_id=101&locale=nl","content":"<p>Neem geen metalen voorwerpen mee.</p>","content_unreadable":false}}
     * @response 200 scenario="Content cannot be read" {"data":{"card_id":12,"name":"Voorbereiding MRI","template":"privatescan","version_id":9002,"version":2,"language":"nl","requested_language":"nl","language_fallback":false,"published_at":"2026-12-02T09:30:00Z","orders":[501],"read_status":"unread","last_read_version":null,"last_read_at":null,"pdf_url":"/api/patient/me/info-cards/12/pdf?sale_id=101&locale=nl","content":null,"content_unreadable":true}}
     * @response 401 scenario="No, invalid or expired token" {"error":"Invalid Keycloak token","message":"The provided Keycloak access token is invalid or expired"}
     * @response 403 scenario="Clinic/CRM account, or a delegate without the dossier right" {"message":"Forbidden"}
     * @response 404 scenario="Unknown sale or sale of another patient; card not linked to an order of the sale (or unlinked), only a draft, or unknown" {"message":"Not Found"}
     * @response 422 scenario="sale_id missing, or an unknown locale" {"message":"The sale id field is required.","errors":{"sale_id":["The sale id field is required."]}}
     */
    public function show(PatientInfoCardRequest $request, string $cardId): JsonResponse
    {
        [$patient, $sale, $language] = $this->context($request);
        $card = $this->infoCards->cardForSale($sale, $cardId, $language) ?? abort(404);
        $statuses = $this->infoCards->readStatuses($patient, $sale, [$card['publication']]);

        return response()->json(['data' => $this->present($request, $sale, $language, $card, $statuses) + [
            'content'            => $card['publication']->content,
            'content_unreadable' => $card['publication']->contentUnreadable,
        ]]);
    }

    /**
     * PDF of the published version of one info card, in the layout of the CRM (template and the link to the general
     * terms). The same language choice as the list. Does not register reading.
     *
     * @group Patient info cards
     *
     * @urlParam id string required The Keycloak user ID of the patient (route patient/{id}). Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam cardId integer required The card_id of GET info-cards. Example: 12
     *
     * @response 200 scenario="PDF (application/pdf, attachment infokaart-{cardId}-v{version}-{language}.pdf)" %PDF-1.7 ...
     * @response 403 scenario="Clinic/CRM account, or a delegate without the dossier right" {"message":"Forbidden"}
     * @response 404 scenario="Unknown sale or sale of another patient; card not linked, only a draft, or unknown" {"message":"Not Found"}
     * @response 422 scenario="sale_id missing, or an unknown locale" {"message":"The sale id field is required.","errors":{"sale_id":["The sale id field is required."]}}
     * @response 503 scenario="Stored content cannot be read" {"message":"Deze infokaart is op dit moment niet beschikbaar. Probeer het later opnieuw."}
     */
    public function pdf(PatientInfoCardRequest $request, string $cardId): Response|JsonResponse
    {
        [, $sale, $language] = $this->context($request);

        try {
            $result = $this->infoCards->pdfForSale($sale, $cardId, $language) ?? abort(404);
        } catch (InfoCardUnreadableException) {
            return response()->json(['message' => PatientInfoCardService::MESSAGE_UNAVAILABLE], 503);
        }

        $publication = $result['publication'];

        return response($result['pdf'], 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"infokaart-{$publication->cardId}-v{$publication->version}-{$publication->language}.pdf\"",
            'Cache-Control'       => 'private, no-store',
        ]);
    }

    /**
     * Register that the current published version of a card was read (opened and marked as read in the portal). Not
     * proof of understanding or consent. Records patient, actor (patient or delegate), sale, version and moment (UTC);
     * earlier registrations stay. The same registration again gives 200 without a second one. Only the current version
     * counts: a version that was replaced in the meantime gives 409 with the current one and registers nothing, so a
     * newer version is never marked as read by itself. Delegates need the dossier right and may act.
     *
     * @group Patient info cards
     *
     * @urlParam id string required The Keycloak user ID of the patient (route patient/{id}). Example: 3f0b2d3e-5e1d-4c0f-9c0c-1b2f3a4b5c6d
     * @urlParam cardId integer required The card_id of GET info-cards. Example: 12
     *
     * @response 201 scenario="Registered" {"data":{"card_id":12,"name":"Voorbereiding MRI","template":"privatescan","version_id":9002,"version":2,"language":"nl","requested_language":"nl","language_fallback":false,"published_at":"2026-12-02T09:30:00Z","orders":[501,502],"read_status":"read","last_read_version":2,"last_read_at":"2026-12-03T14:00:00Z","pdf_url":"/api/patient/me/info-cards/12/pdf?sale_id=101&locale=nl"}}
     * @response 200 scenario="Already registered (no second registration)" {"data":{"card_id":12,"name":"Voorbereiding MRI","template":"privatescan","version_id":9002,"version":2,"language":"nl","requested_language":"nl","language_fallback":false,"published_at":"2026-12-02T09:30:00Z","orders":[501,502],"read_status":"read","last_read_version":2,"last_read_at":"2026-12-03T14:00:00Z","pdf_url":"/api/patient/me/info-cards/12/pdf?sale_id=101&locale=nl"}}
     * @response 403 scenario="Clinic/CRM account, or a delegate without the dossier right or without the right to act" {"message":"Forbidden"}
     * @response 404 scenario="Unknown sale or sale of another patient; card not linked, only a draft, or unknown" {"message":"Not Found"}
     * @response 409 scenario="version_id is not the current version" {"message":"Er is een nieuwere versie van deze infokaart. Open de actuele versie en registreer die als gelezen.","current":{"version_id":9003,"version":3,"language":"nl"}}
     * @response 409 scenario="Stored content cannot be read; nothing registered" {"message":"Deze infokaart is op dit moment niet beschikbaar. Probeer het later opnieuw."}
     * @response 422 scenario="version_id of another card or language, sale_id or version_id missing, or an unknown locale" {"message":"Deze versie hoort niet bij deze infokaart in deze taal.","errors":{"version_id":["Deze versie hoort niet bij deze infokaart in deze taal."]}}
     */
    public function read(PatientInfoCardReadRequest $request, string $cardId): JsonResponse
    {
        [$patient, $sale, $language] = $this->context($request);
        $mandate = AuthorizePatientMandate::mandate($request);
        $actor = $mandate?->recipient ?? $patient;

        $result = $this->infoCards->registerRead($patient, $sale, $cardId, (int) $request->validated('version_id'), $language, $actor, $mandate);
        $card = $result['card'];

        return match ($result['outcome']) {
            PatientInfoCardService::READ_NOT_FOUND  => abort(404),
            PatientInfoCardService::READ_UNREADABLE => response()->json(['message' => PatientInfoCardService::MESSAGE_UNAVAILABLE], 409),
            PatientInfoCardService::READ_STALE      => response()->json([
                'message' => PatientInfoCardService::MESSAGE_STALE_VERSION,
                'current' => [
                    'version_id' => $card['publication']->versionId,
                    'version'    => $card['publication']->version,
                    'language'   => $card['publication']->language,
                ],
            ], 409),
            default => response()->json(
                ['data' => $this->present($request, $sale, $language, $card, $this->infoCards->readStatuses($patient, $sale, [$card['publication']]))],
                $result['outcome'] === PatientInfoCardService::READ_CREATED ? 201 : 200,
            ),
        };
    }

    /**
     * The patient, the sale (one of the patient, or the sale of the mandate) and the requested language. An unknown sale
     * and a sale of someone else give the same 404; a delegate without the dossier scope is refused by the middleware.
     *
     * @return array{0: Person, 1: SalesLead, 2: string}
     */
    private function context(PatientInfoCardRequest $request): array
    {
        $patient = ResolvePatientPerson::person($request);
        $access = $this->saleContext->accessFor($patient, (string) $request->validated('sale_id'), AuthorizePatientMandate::mandate($request)) ?? abort(404);
        abort_unless($access['access']->allows(PatientSaleAccess::SCOPE_DOSSIER), 403);

        return [$patient, $access['sale'], $request->validated('locale') ?? $patient->preferred_language?->value ?? 'nl'];
    }

    /**
     * @param  array{publication: PublishedInfoCard, orders: list<int>}  $card
     * @param  array<int, array{read_status: string, last_read_version: int|null, last_read_at: string|null}>  $statuses
     * @return array<string, mixed>
     */
    private function present(Request $request, SalesLead $sale, string $requestedLanguage, array $card, array $statuses): array
    {
        $publication = $card['publication'];
        [$routePrefix, $routeParameters] = PatientSaleContextService::routeGroup($request, ['cardId']);

        return [
            'card_id'            => $publication->cardId,
            'name'               => $publication->cardName,
            'template'           => $publication->template,
            'version_id'         => $publication->versionId,
            'version'            => $publication->version,
            'language'           => $publication->language,
            'requested_language' => $requestedLanguage,
            'language_fallback'  => $publication->language !== $requestedLanguage,
            'published_at'       => $publication->publishedAt->utc()->toIso8601ZuluString(),
            'orders'             => $card['orders'],
        ] + $statuses[$publication->cardId] + [
            'pdf_url' => route($routePrefix.'info-cards.pdf', $routeParameters + [
                'cardId'  => $publication->cardId,
                'sale_id' => $sale->id,
                'locale'  => $publication->language,
            ], false),
        ];
    }
}
