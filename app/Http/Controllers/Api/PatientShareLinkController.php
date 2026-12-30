<?php

namespace App\Http\Controllers\Api;

use App\Enums\PatientAccessEvent;
use App\Enums\PatientAccessOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PatientShareLinkAccessRequest;
use App\Http\Requests\Api\PatientShareLinkCodeRequest;
use App\Http\Requests\Api\PatientShareLinkVerifyRequest;
use App\Models\PatientShare;
use App\Services\PatientPortal\PatientMandateService;
use App\Services\PatientPortal\PatientShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Webkul\Activity\Models\File as ActivityFile;

/**
 * The recipient of a share (ticket PatientPortaal 26), without account or login. Called by the server of the patient
 * portal with the API key only (a Bearer token is refused); tokens and the code are always in the body. Every call
 * checks the share, the access, the document, its publication, the type allowlist and the actions again. Revoked,
 * expired and unknown links give the same answers. Rules in {@see PatientShareService}.
 */
class PatientShareLinkController extends Controller
{
    public function __construct(private readonly PatientShareService $shares) {}

    /**
     * Ask for a one-time code for a share link.
     *
     * The code (6 digits, valid 10 minutes, single use) goes only to the address the patient shared with; an address in
     * the request is ignored. The answer is always the same 202, also for an unknown, revoked or expired link, so it
     * never tells whether a link exists or shows document names. A new code makes the previous one invalid. Max 5
     * requests per link per hour (429).
     *
     * @group Patient share links
     *
     * @response 202 scenario="Always, when the link works the code is mailed" {"message":"Als deze link geldig is, is er een code verstuurd naar het e-mailadres waarmee is gedeeld."}
     * @response 401 scenario="No API key (a Bearer token is not accepted)" {"error":"Unauthorized","message":"This endpoint requires a valid X-API-KEY"}
     * @response 429 scenario="More than 5 requests for this link in an hour" {"message":"U hebt te vaak een code aangevraagd. Probeer het over een uur opnieuw."}
     */
    public function code(PatientShareLinkCodeRequest $request): JsonResponse
    {
        $this->shares->requestCode($request->validated('token'));

        return response()->json(['message' => 'Als deze link geldig is, is er een code verstuurd naar het e-mailadres waarmee is gedeeld.'], 202);
    }

    /**
     * Check the one-time code and get an access token.
     *
     * The access token is valid 30 minutes (never beyond the end of the share) and replaces an earlier one; the code is
     * then used. A wrong, used or expired code gives the same 422; after 5 wrong attempts the code stops working and a
     * new code is needed. An unknown, revoked or expired link: 404.
     *
     * @group Patient share links
     *
     * @responseField data.access_token string Send it in the body of the document calls; never in a URL.
     * @responseField data.access_expires_at string ISO 8601, Europe/Amsterdam.
     * @responseField data.valid_until string End of the share (ISO 8601, Europe/Amsterdam).
     * @responseField data.actions string[] view, and optionally download.
     *
     * @response 200 scenario="Correct code" {"data":{"access_token":"fictief-toegangstoken-64-tekens","access_expires_at":"2027-01-04T10:30:00+01:00","valid_until":"2027-01-11T10:00:00+01:00","actions":["view","download"]}}
     * @response 404 scenario="Unknown, revoked or expired link" {"message":"Not Found"}
     * @response 422 scenario="Wrong, used or expired code, or too many attempts" {"message":"De code is onjuist, al gebruikt of verlopen. Vraag een nieuwe code aan.","errors":{"code":["De code is onjuist, al gebruikt of verlopen. Vraag een nieuwe code aan."]}}
     */
    public function verify(PatientShareLinkVerifyRequest $request): JsonResponse
    {
        $result = $this->shares->verify($request->validated('token'), $request->validated('code'));
        $timezone = config('app.timezone');

        return response()->json(['data' => [
            'access_token'      => $result['access_token'],
            'access_expires_at' => $result['access_expires_at']->setTimezone($timezone)->toIso8601String(),
            'valid_until'       => $result['share']->valid_until->setTimezone($timezone)->toIso8601String(),
            'actions'           => $result['share']->actions,
        ]]);
    }

    /**
     * The shared documents the recipient can open now.
     *
     * Only the documents of this share that are still published and of an allowed type; nothing else of the patient or
     * the dossier. `view_url` and `download_url` are POST routes with the access token in the body; `download_url` is
     * null without the download action.
     *
     * @group Patient share links
     *
     * @responseField meta.from string Name of the patient who shared.
     *
     * @response 200 scenario="Success" {"data":[{"id":456,"title":"MRI-verslag","file_name":"mri-verslag.pdf","mime_type":"application/pdf","size":245678,"view_url":"https://crm.example.test/api/share-links/documents/456/view","download_url":"https://crm.example.test/api/share-links/documents/456/download"}],"meta":{"from":"Fictieve Patiënt","actions":["view","download"],"valid_until":"2027-01-11T10:00:00+01:00"}}
     * @response 404 scenario="Unknown or expired access token, or a revoked or expired share" {"message":"Not Found"}
     */
    public function documents(PatientShareLinkAccessRequest $request): JsonResponse
    {
        $share = $this->shares->shareForAccess($request->validated('access_token'));
        $files = $this->shares->availableFiles($share);
        $this->shares->recordAccess($share, PatientAccessEvent::Viewed, PatientAccessOutcome::Success, ['category' => PatientShareService::OBJECT_SHARE, 'id' => $share->id]);

        return response()->json([
            'data' => $files->map(fn (ActivityFile $file) => $this->document($share, $file))->values()->all(),
            'meta' => [
                'from'        => (string) $share->person->name,
                'actions'     => $share->actions,
                'valid_until' => $share->valid_until->setTimezone(config('app.timezone'))->toIso8601String(),
            ],
        ]);
    }

    /**
     * Open a shared document inline (Content-Disposition inline).
     *
     * @group Patient share links
     *
     * @urlParam documentId integer required The document id of POST share-links/documents. Example: 456
     *
     * @response 404 scenario="Not in this share, no longer published or allowed, or access ended" {"message":"Not Found"}
     */
    public function view(PatientShareLinkAccessRequest $request, int $documentId): StreamedResponse
    {
        return $this->stream($request, $documentId, PatientAccessEvent::Viewed);
    }

    /**
     * Download a shared document (Content-Disposition attachment); only with the download action.
     *
     * @group Patient share links
     *
     * @urlParam documentId integer required The document id of POST share-links/documents. Example: 456
     *
     * @response 403 scenario="The share does not allow download (recorded as refused)" {"message":"Forbidden"}
     * @response 404 scenario="Not in this share, no longer published or allowed, or access ended" {"message":"Not Found"}
     */
    public function download(PatientShareLinkAccessRequest $request, int $documentId): StreamedResponse
    {
        return $this->stream($request, $documentId, PatientAccessEvent::Downloaded);
    }

    private function stream(PatientShareLinkAccessRequest $request, int $documentId, PatientAccessEvent $event): StreamedResponse
    {
        $share = $this->shares->shareForAccess($request->validated('access_token'));
        $file = $this->shares->availableFile($share, $documentId, $event);
        $object = ['category' => PatientMandateService::OBJECT_DOCUMENT, 'id' => $file->id];
        $download = $event === PatientAccessEvent::Downloaded;

        if (! $share->allows($download ? PatientShare::ACTION_DOWNLOAD : PatientShare::ACTION_VIEW)) {
            $this->shares->recordAccess($share, $event, PatientAccessOutcome::Denied, $object);
            abort(403);
        }

        $disk = $file->resolveDisk() ?? abort(404);
        $this->shares->recordAccess($share, $event, PatientAccessOutcome::Success, $object);
        $name = basename($file->path);

        return $download
            ? Storage::disk($disk)->download($file->path, $name)
            : Storage::disk($disk)->response($file->path, $name, [], 'inline');
    }

    /**
     * @return array<string, mixed>
     */
    private function document(PatientShare $share, ActivityFile $file): array
    {
        $disk = $file->resolveDisk();
        $mimeType = 'application/octet-stream';
        $size = 0;

        if ($disk !== null) {
            try {
                $mimeType = Storage::disk($disk)->mimeType($file->path) ?: $mimeType;
                $size = Storage::disk($disk)->size($file->path) ?? 0;
            } catch (Throwable) {
                // Metadata only; the document stays listed.
            }
        }

        return [
            'id'           => $file->id,
            'title'        => (string) ($file->activity?->title ?: $file->name),
            'file_name'    => (string) $file->name,
            'mime_type'    => (string) $mimeType,
            'size'         => $size,
            'view_url'     => route('api.share-links.documents.view', ['documentId' => $file->id]),
            'download_url' => $share->allows(PatientShare::ACTION_DOWNLOAD) ? route('api.share-links.documents.download', ['documentId' => $file->id]) : null,
        ];
    }
}
