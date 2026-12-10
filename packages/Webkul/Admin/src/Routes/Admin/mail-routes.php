<?php

use App\Http\Controllers\Admin\MailEmailLlmController;
use App\Http\Middleware\ProtectAuditActivities;
use Illuminate\Support\Facades\Route;
use Webkul\Admin\Http\Controllers\Mail\EmailController;
use Webkul\Admin\Http\Controllers\Mail\TagController;

Route::prefix('mail')->middleware(ProtectAuditActivities::class.':activity_id')->group(function () {
    Route::controller(MailEmailLlmController::class)->group(function () {
        Route::post('{id}/llm-sender-extraction', 'runSenderExtraction')
            ->name('admin.mail.llm_sender_extraction');
        Route::post('{id}/apply-suggestion', 'applySuggestion')
            ->name('admin.mail.apply_suggestion');
    });

    Route::controller(EmailController::class)->group(function () {
        // Specific routes must come FIRST, before any catch-all routes
        Route::get('mailboxes', 'getMailboxes')->name('admin.mail.mailboxes');

        Route::get('templates', 'get')->name('admin.mail.templates');

        Route::get('template-content', 'getTemplateContent')->name('admin.mail.template_content');

        Route::post('template-content-body', 'getTemplateContentBody')->name('admin.mail.template_content_body');

        Route::post('template-content-subject', 'getTemplateContentSubject')->name('admin.mail.template_content_subject');

        Route::post('create', 'store')->name('admin.mail.store');

        Route::put('edit/{id}', 'update')->name('admin.mail.update');

        Route::put('update-status/{id}', 'updateStatus')->name('admin.mail.update_status');

        Route::get('attachment-download/{id?}', 'download')->name('admin.mail.attachment_download');

        Route::post('mass-update', 'massUpdate')->name('admin.mail.mass_update');

        Route::post('mass-destroy', 'massDestroy')->name('admin.mail.mass_delete');

        Route::post('move/{id}', 'move')->name('admin.mail.move');

        Route::post('mark-processed/{id}', 'markProcessed')->name('admin.mail.mark_processed');

        Route::post('detach-thread/{id}', 'detachFromThread')->name('admin.mail.detach_thread');

        Route::post('inbound-parse', 'inboundParse')->name('admin.mail.inbound_parse')->withoutMiddleware('user');

        // Catch-all routes must come last
        Route::get('{route}/{id}', 'view')->name('admin.mail.view');

        Route::delete('{id}', 'destroy')->name('admin.mail.delete');

        Route::get('{route?}', 'index')->name('admin.mail.index');
    });

    Route::controller(TagController::class)->prefix('{id}/tags')->group(function () {
        Route::post('', 'attach')->name('admin.mail.tags.attach');

        Route::delete('', 'detach')->name('admin.mail.tags.detach');
    });
});
