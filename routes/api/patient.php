<?php

use App\Http\Controllers\Api\PatientAccessController;
use App\Http\Controllers\Api\PatientActionController;
use App\Http\Controllers\Api\PatientAddressBookController;
use App\Http\Controllers\Api\PatientAppointmentController;
use App\Http\Controllers\Api\PatientConversationController;
use App\Http\Controllers\Api\PatientCounterController;
use App\Http\Controllers\Api\PatientDocumentController;
use App\Http\Controllers\Api\PatientEmailChangeController;
use App\Http\Controllers\Api\PatientFileUploadController;
use App\Http\Controllers\Api\PatientForgotPasswordController;
use App\Http\Controllers\Api\PatientFormController;
use App\Http\Controllers\Api\PatientInfoCardController;
use App\Http\Controllers\Api\PatientMandateController;
use App\Http\Controllers\Api\PatientMandateInvitationController;
use App\Http\Controllers\Api\PatientNawController;
use App\Http\Controllers\Api\PatientNotificationController;
use App\Http\Controllers\Api\PatientPasswordController;
use App\Http\Controllers\Api\PatientPreferenceController;
use App\Http\Controllers\Api\PatientSalesController;
use App\Http\Controllers\Api\PatientShareController;
use App\Http\Controllers\Api\PatientShareLinkController;
use App\Http\Controllers\Api\PersonActivityController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Patient-portal API routes
|--------------------------------------------------------------------------
|
| Loaded from routes/api.php inside the shared `log.api.http` + `api.key` group
| (X-API-KEY, or a Keycloak Bearer token that must match {id}).
|
*/

// Patient unauthenticated-flow routes (API-key only; no patient token available yet)
Route::post('patient/forgot-password', [PatientForgotPasswordController::class, 'store'])
    ->middleware('throttle:patient-forgot-password')
    ->name('api.patient.forgot-password');

// Password reset with a portal reset token (API-key only; successor of patient/{id}/password/reset, which stays for the current portal)
Route::post('patient/password/reset', [PatientPasswordController::class, 'resetByToken'])
    ->middleware('throttle:patient-forgot-password')
    ->name('api.patient.password.reset-by-token');

/*
| Recipient of a share (ticket PatientPortaal 26): no account and no login, a link token plus a one-time code. Called by
| the server of the patient portal with the API key only: the path is outside api/patient/*, so ApiKeyAuth refuses a
| Bearer token. POST everywhere: link token, code and access token stay out of URLs and logs.
*/
Route::prefix('share-links')->name('api.share-links.')->group(function (): void {
    Route::post('code', [PatientShareLinkController::class, 'code'])->name('code');
    Route::post('verify', [PatientShareLinkController::class, 'verify'])->name('verify');
    Route::post('documents', [PatientShareLinkController::class, 'documents'])->name('documents.index');
    Route::post('documents/{documentId}/view', [PatientShareLinkController::class, 'view'])->whereNumber('documentId')->name('documents.view');
    Route::post('documents/{documentId}/download', [PatientShareLinkController::class, 'download'])->whereNumber('documentId')->name('documents.download');
});

/*
| Logged-in patient routes, registered twice with the same controllers (ticket PatientPortaal 04):
| - patient/me/*  : Keycloak Bearer token only; the patient is the token subject. An API key gets 401.
| - patient/{id}/*: Bearer token that must match {id} (patient.self), or X-API-KEY (service-to-service,
|                   e.g. the document download of the current portal). Stays until the current portal is gone.
| `patient.person` puts the Person on the request (CRM user without person: 403, unknown: 404);
| `patient.throttle` limits per resolved patient.
| The me group comes first, otherwise {id} would match "me".
*/
$patientRoutes = function (): void {
    // Person patient messages, by keycloak user id
    Route::get('messages', [PersonActivityController::class, 'index'])
        ->name('messages.index');
    Route::post('messages', [PersonActivityController::class, 'store'])
        ->name('messages.store');
    Route::put('messages/mark_as_read', [PersonActivityController::class, 'markAsRead'])
        ->name('messages.mark-as-read');
    Route::post('messages/read', [PersonActivityController::class, 'markReadUpTo'])
        ->name('messages.read');
    Route::get('message-categories', [PersonActivityController::class, 'categories'])
        ->name('message-categories.index');
    Route::get('conversations', [PatientConversationController::class, 'index'])
        ->name('conversations.index');
    Route::post('conversations', [PatientConversationController::class, 'store'])
        ->name('conversations.store');

    // Patient counters (menu badges): unread messages + future appointments
    Route::get('counters', PatientCounterController::class)
        ->name('counters');
    // Dashboard of the new portal (ticket PatientPortaal 16); counters stays unchanged for the current portal
    Route::get('dashboard', [PatientCounterController::class, 'dashboard'])
        ->name('dashboard');

    // Patient appointments (derived from Orders), by keycloak user id
    Route::get('appointments', [PatientAppointmentController::class, 'index'])
        ->name('appointments.index');
    Route::get('appointments/{appointmentId}', [PatientAppointmentController::class, 'show'])
        ->name('appointments.show');
    Route::post('appointments/{appointmentId}/requests', [PatientAppointmentController::class, 'storeRequest'])
        ->name('appointments.requests.store');

    // Patient sales (trajecten) and the sale timeline (ticket PatientPortaal 20)
    Route::get('sales', [PatientSalesController::class, 'index'])
        ->name('sales.index');
    Route::get('sales/{saleId}', [PatientSalesController::class, 'show'])
        ->name('sales.show');
    Route::get('sales/{saleId}/timeline', [PatientSalesController::class, 'timeline'])
        ->name('sales.timeline');
    // Context of one sale (dossier): access, modules and actions (ticket PatientPortaal 22). No dossiers route: a dossier is a sale.
    Route::get('sales/{saleId}/context', [PatientSalesController::class, 'context'])
        ->name('sales.context');

    // Patient forms (ticket PatientPortaal 14) and open actions (ticket 15)
    Route::get('forms', [PatientFormController::class, 'index'])
        ->name('forms.index');
    Route::get('actions', [PatientActionController::class, 'index'])
        ->name('actions.index');

    // Patient documents (derived from Orders -> Activities type=file)
    Route::get('documents', [PatientDocumentController::class, 'index'])
        ->name('documents.index');
    Route::post('documents', [PatientFileUploadController::class, 'store'])
        ->name('documents.store');
    // whereNumber: a non-numeric id is an unknown document (404), not a TypeError (500).
    Route::post('documents/{documentId}/read', [PatientDocumentController::class, 'markAsRead'])
        ->whereNumber('documentId')
        ->name('documents.read');
    Route::get('documents/{documentId}/download', [PatientDocumentController::class, 'download'])
        ->whereNumber('documentId')
        ->name('documents.download');
    Route::get('document-types', [PatientDocumentController::class, 'types'])
        ->name('document-types.index');

    // Info cards of a sale (ticket #789): published cards linked to its orders, read status and read registration
    Route::get('info-cards', [PatientInfoCardController::class, 'index'])
        ->name('info-cards.index');
    Route::get('info-cards/{cardId}', [PatientInfoCardController::class, 'show'])
        ->whereNumber('cardId')
        ->name('info-cards.show');
    Route::get('info-cards/{cardId}/pdf', [PatientInfoCardController::class, 'pdf'])
        ->whereNumber('cardId')
        ->name('info-cards.pdf');
    Route::post('info-cards/{cardId}/read', [PatientInfoCardController::class, 'read'])
        ->whereNumber('cardId')
        ->name('info-cards.read');

    // Patient notifications
    Route::get('notifications', [PatientNotificationController::class, 'index'])
        ->name('notifications.index');
    Route::post('notifications/read', [PatientNotificationController::class, 'markManyAsRead'])
        ->name('notifications.read-many');
    Route::post('notifications/{notificationId}/dismiss', [PatientNotificationController::class, 'dismiss'])
        ->whereNumber('notificationId')
        ->name('notifications.dismiss');
    Route::post('notifications/{notificationId}/read', [PatientNotificationController::class, 'markAsRead'])
        ->whereNumber('notificationId')
        ->name('notifications.read');

    // Patient NAW (personal details + address)
    Route::get('naw', [PatientNawController::class, 'show'])
        ->name('naw.show');
    Route::put('naw', [PatientNawController::class, 'update'])
        ->name('naw.update');

    // Patient details (successor of naw, ticket PatientPortaal 13)
    Route::get('details', [PatientNawController::class, 'showDetails'])
        ->name('details.show');
    Route::patch('details', [PatientNawController::class, 'updateDetails'])
        ->name('details.update');
    Route::post('details/correction-requests', [PatientNawController::class, 'requestCorrection'])
        ->name('details.correction-requests.store');

    // Patient password
    Route::put('password', [PatientPasswordController::class, 'update'])
        ->name('password.update');

    // Login address of the portal account (ticket PatientPortaal 30): Bearer of the patient only, never the API key and
    // not in the delegate group. POST, also for verify: the token stays out of URLs and logs.
    Route::middleware('patient.bearer')->group(function (): void {
        Route::post('email-change-requests', [PatientEmailChangeController::class, 'store'])
            ->name('email-change-requests.store');
        Route::get('email-change-requests/current', [PatientEmailChangeController::class, 'current'])
            ->name('email-change-requests.current');
        Route::post('email-change-requests/verify', [PatientEmailChangeController::class, 'verify'])
            ->name('email-change-requests.verify');
        Route::post('email-change-requests/{requestId}/cancel', [PatientEmailChangeController::class, 'cancel'])
            ->name('email-change-requests.cancel');
    });

    // Patient preferences
    Route::get('preferences', [PatientPreferenceController::class, 'index'])
        ->name('preferences.index');
    Route::put('preferences', [PatientPreferenceController::class, 'update'])
        ->name('preferences.update');
};

/*
| Mandates (ticket PatientPortaal 23) and address book (ticket 24): Bearer token only, never with the API key, because
| only the patient gives, accepts or ends access. `mandate-access` is what a delegate may call for the patient: only
| these routes, each within its scope and the one sale of the mandate. A new patient route is closed to delegates
| until it is added here.
*/
Route::prefix('patient/me')
    ->name('api.patient.me.')
    ->middleware(['patient.person', 'patient.throttle'])
    ->group(function (): void {
        Route::get('mandates', [PatientMandateController::class, 'index'])->name('mandates.index');
        Route::post('mandates/invitations', [PatientMandateController::class, 'store'])->name('mandates.invitations.store');
        Route::post('mandates/invitations/{mandateId}/resend', [PatientMandateController::class, 'resend'])->name('mandates.invitations.resend');
        Route::post('mandates/invitations/{mandateId}/cancel', [PatientMandateController::class, 'cancel'])->name('mandates.invitations.cancel');
        Route::get('mandates/{mandateId}', [PatientMandateController::class, 'show'])->name('mandates.show');
        Route::patch('mandates/{mandateId}', [PatientMandateController::class, 'update'])->name('mandates.update');
        Route::post('mandates/{mandateId}/revoke', [PatientMandateController::class, 'revoke'])->name('mandates.revoke');

        // POST, also to view: the token stays out of URLs and logs.
        Route::post('mandate-invitations/show', [PatientMandateInvitationController::class, 'show'])->name('mandate-invitations.show');
        Route::post('mandate-invitations/accept', [PatientMandateInvitationController::class, 'accept'])->name('mandate-invitations.accept');
        Route::post('mandate-invitations/decline', [PatientMandateInvitationController::class, 'decline'])->name('mandate-invitations.decline');

        // Current access and access history (ticket PatientPortaal 25): the patient only, never for a delegate.
        Route::get('access', [PatientAccessController::class, 'index'])->name('access.index');
        Route::get('access-history', [PatientAccessController::class, 'history'])->name('access-history.index');

        // Shares (ticket PatientPortaal 26): the patient only, never with the API key and never for a delegate.
        Route::middleware('patient.bearer')->group(function (): void {
            Route::get('shares', [PatientShareController::class, 'index'])->name('shares.index');
            Route::post('shares', [PatientShareController::class, 'store'])->name('shares.store');
            Route::get('shares/{shareId}', [PatientShareController::class, 'show'])->name('shares.show');
            Route::post('shares/{shareId}/revoke', [PatientShareController::class, 'revoke'])->name('shares.revoke');
        });

        Route::get('address-book', [PatientAddressBookController::class, 'index'])->name('address-book.index');
        Route::post('address-book', [PatientAddressBookController::class, 'store'])->name('address-book.store');
        Route::patch('address-book/{contactId}', [PatientAddressBookController::class, 'update'])->name('address-book.update');
        Route::delete('address-book/{contactId}', [PatientAddressBookController::class, 'destroy'])->name('address-book.destroy');

        Route::prefix('mandates/{mandateId}')->name('mandate-access.')->group(function (): void {
            Route::get('sales/{saleId}/context', [PatientSalesController::class, 'context'])->middleware('patient.mandate')->name('sales.context');

            // Payment status and outstanding amount in sales/{saleId} only with the financial right (read only); no payment routes.
            Route::middleware('patient.mandate:dossier')->group(function (): void {
                Route::get('sales/{saleId}', [PatientSalesController::class, 'show'])->name('sales.show');
                Route::get('sales/{saleId}/timeline', [PatientSalesController::class, 'timeline'])->name('sales.timeline');
                Route::get('appointments', [PatientAppointmentController::class, 'index'])->name('appointments.index');
                Route::get('appointments/{appointmentId}', [PatientAppointmentController::class, 'show'])->name('appointments.show');
                Route::get('forms', [PatientFormController::class, 'index'])->name('forms.index');
                Route::get('actions', [PatientActionController::class, 'index'])->name('actions.index');
                Route::get('info-cards', [PatientInfoCardController::class, 'index'])->name('info-cards.index');
                Route::get('info-cards/{cardId}', [PatientInfoCardController::class, 'show'])->whereNumber('cardId')->name('info-cards.show');
                Route::get('info-cards/{cardId}/pdf', [PatientInfoCardController::class, 'pdf'])->whereNumber('cardId')->name('info-cards.pdf');
            });

            Route::get('documents', [PatientDocumentController::class, 'index'])->middleware('patient.mandate:documents')->name('documents.index');
            Route::get('documents/{documentId}/download', [PatientDocumentController::class, 'download'])->whereNumber('documentId')->middleware('patient.mandate:documents')->name('documents.download');
            Route::post('documents', [PatientFileUploadController::class, 'store'])->middleware('patient.mandate:documents,act')->name('documents.store');

            Route::get('conversations', [PatientConversationController::class, 'index'])->middleware('patient.mandate:messages')->name('conversations.index');
            Route::post('conversations', [PatientConversationController::class, 'store'])->middleware('patient.mandate:messages,act')->name('conversations.store');
            Route::get('messages', [PersonActivityController::class, 'index'])->middleware('patient.mandate:messages')->name('messages.index');
            Route::post('messages', [PersonActivityController::class, 'store'])->middleware('patient.mandate:messages,act')->name('messages.store');

            Route::post('info-cards/{cardId}/read', [PatientInfoCardController::class, 'read'])->whereNumber('cardId')->middleware('patient.mandate:dossier,act')->name('info-cards.read');
        });
    });

Route::prefix('patient/me')
    ->name('api.patient.me.')
    ->middleware(['patient.person', 'patient.throttle'])
    ->group($patientRoutes);

Route::prefix('patient/{id}')
    ->name('api.patient.')
    ->middleware(['patient.self:id', 'patient.person', 'patient.throttle'])
    ->group(function () use ($patientRoutes) {
        $patientRoutes();

        // Reset with a portal reset token (API key only); successor is patient/password/reset, so not under patient/me.
        Route::post('password/reset', [PatientPasswordController::class, 'reset'])
            ->name('password.reset');
    });
