<?php

use App\Http\Controllers\Api\PatientActionController;
use App\Http\Controllers\Api\PatientAppointmentController;
use App\Http\Controllers\Api\PatientConversationController;
use App\Http\Controllers\Api\PatientCounterController;
use App\Http\Controllers\Api\PatientDocumentController;
use App\Http\Controllers\Api\PatientFileUploadController;
use App\Http\Controllers\Api\PatientForgotPasswordController;
use App\Http\Controllers\Api\PatientFormController;
use App\Http\Controllers\Api\PatientNawController;
use App\Http\Controllers\Api\PatientNotificationController;
use App\Http\Controllers\Api\PatientPasswordController;
use App\Http\Controllers\Api\PatientPreferenceController;
use App\Http\Controllers\Api\PatientSalesController;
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

// Patient routes (Keycloak Bearer token must match {id}; API key callers are service-to-service)
Route::prefix('patient/{id}')
    ->middleware(['patient.self:id', 'throttle:patient'])
    ->group(function () {
        // Person patient messages, by keycloak user id
        Route::get('messages', [PersonActivityController::class, 'index']);
        Route::post('messages', [PersonActivityController::class, 'store']);
        Route::put('messages/mark_as_read', [PersonActivityController::class, 'markAsRead']);
        Route::post('messages/read', [PersonActivityController::class, 'markReadUpTo'])
            ->name('api.patient.messages.read');
        Route::get('message-categories', [PersonActivityController::class, 'categories'])
            ->name('api.patient.message-categories.index');
        Route::get('conversations', [PatientConversationController::class, 'index'])
            ->name('api.patient.conversations.index');
        Route::post('conversations', [PatientConversationController::class, 'store'])
            ->name('api.patient.conversations.store');

        // Patient counters (menu badges): unread messages + future appointments
        Route::get('counters', PatientCounterController::class)
            ->name('api.patient.counters');
        // Dashboard of the new portal (ticket PatientPortaal 16); counters stays unchanged for the current portal
        Route::get('dashboard', [PatientCounterController::class, 'dashboard'])
            ->name('api.patient.dashboard');

        // Patient appointments (derived from Orders), by keycloak user id
        Route::get('appointments', [PatientAppointmentController::class, 'index']);
        Route::get('appointments/{appointmentId}', [PatientAppointmentController::class, 'show'])
            ->name('api.patient.appointments.show');
        Route::post('appointments/{appointmentId}/requests', [PatientAppointmentController::class, 'storeRequest'])
            ->middleware('patient.stub')
            ->name('api.patient.appointments.requests.store');

        // Patient sales (trajecten); stub with fixed data, see PatientSalesController
        Route::get('sales', [PatientSalesController::class, 'index'])
            ->middleware('patient.stub')
            ->name('api.patient.sales.index');
        Route::get('sales/{saleId}', [PatientSalesController::class, 'show'])
            ->middleware('patient.stub')
            ->name('api.patient.sales.show');
        Route::get('sales/{saleId}/timeline', [PatientSalesController::class, 'timeline'])
            ->middleware('patient.stub')
            ->name('api.patient.sales.timeline');

        // Patient forms and actions; stubs with fixed data (tickets PatientPortaal 14, 15)
        Route::get('forms', [PatientFormController::class, 'index'])
            ->middleware('patient.stub')
            ->name('api.patient.forms.index');
        Route::get('actions', [PatientActionController::class, 'index'])
            ->middleware('patient.stub')
            ->name('api.patient.actions.index');

        // Patient documents (derived from Orders -> Activities type=file)
        Route::get('documents', [PatientDocumentController::class, 'index'])
            ->name('api.patient.documents.index');
        Route::post('documents', [PatientFileUploadController::class, 'store'])
            ->name('api.patient.documents.store');
        Route::post('documents/{documentId}/read', [PatientDocumentController::class, 'markAsRead'])
            ->name('api.patient.documents.read');
        Route::get('documents/{documentId}/download', [PatientDocumentController::class, 'download'])
            ->name('api.patient.documents.download');
        Route::get('document-types', [PatientDocumentController::class, 'types'])
            ->name('api.patient.document-types.index');

        // Patient notifications
        Route::get('notifications', [PatientNotificationController::class, 'index'])
            ->name('api.patient.notifications.index');
        Route::post('notifications/read', [PatientNotificationController::class, 'markManyAsRead'])
            ->name('api.patient.notifications.read-many');
        Route::post('notifications/{notificationId}/dismiss', [PatientNotificationController::class, 'dismiss'])
            ->whereNumber('notificationId')
            ->name('api.patient.notifications.dismiss');
        Route::post('notifications/{notificationId}/read', [PatientNotificationController::class, 'markAsRead'])
            ->name('api.patient.notifications.read');

        // Patient NAW (personal details + address)
        Route::get('naw', [PatientNawController::class, 'show'])
            ->name('api.patient.naw.show');
        Route::put('naw', [PatientNawController::class, 'update'])
            ->name('api.patient.naw.update');

        // Patient details (successor of naw, ticket PatientPortaal 13)
        Route::get('details', [PatientNawController::class, 'showDetails'])
            ->name('api.patient.details.show');
        Route::patch('details', [PatientNawController::class, 'updateDetails'])
            ->name('api.patient.details.update');
        Route::post('details/correction-requests', [PatientNawController::class, 'requestCorrection'])
            ->name('api.patient.details.correction-requests.store');

        // Patient password
        Route::put('password', [PatientPasswordController::class, 'update'])
            ->name('api.patient.password.update');
        Route::post('password/reset', [PatientPasswordController::class, 'reset'])
            ->name('api.patient.password.reset');

        // Patient preferences
        Route::get('preferences', [PatientPreferenceController::class, 'index'])
            ->name('api.patient.preferences.index');
        Route::put('preferences', [PatientPreferenceController::class, 'update'])
            ->name('api.patient.preferences.update');
    });
