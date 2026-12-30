<?php

use App\Http\Controllers\Admin\Contacts\PersonLeadsController;
use App\Http\Controllers\Admin\Contacts\PersonSharedAccessController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\Settings\Clinic\EmailController;
use Illuminate\Support\Facades\Route;
use Webkul\Admin\Http\Controllers\Contact\OrganizationController;
use Webkul\Admin\Http\Controllers\Contact\Persons\ActivityController;
use Webkul\Admin\Http\Controllers\Contact\Persons\DuplicateController;
use Webkul\Admin\Http\Controllers\Contact\Persons\PersonController;
use Webkul\Admin\Http\Controllers\Contact\Persons\TagController;

Route::prefix('contacts')->group(function () {
    /**
     * Persons routes.
     */
    Route::controller(PersonController::class)->prefix('persons')->group(function () {
        Route::get('', 'index')->name('admin.contacts.persons.index');

        Route::get('create', 'create')->name('admin.contacts.persons.create');

        Route::post('create', 'store')->name('admin.contacts.persons.store');

        Route::get('view/{id}', 'show')->name('admin.contacts.persons.view');

        Route::get('edit/{id}', 'edit')->name('admin.contacts.persons.edit');

        Route::put('edit/{id}', 'update')->name('admin.contacts.persons.update');

        Route::get('search', 'search')->name('admin.contacts.persons.search');

        Route::post('suggest', 'suggest')->name('admin.contacts.persons.suggest');

        Route::get('searchByLead/{lead}', 'searchByLead')->name('admin.contacts.persons.searchbylead');
        // Single-person variant, query params lead_id & person_id
        Route::get('searchByLead', 'searchByLeadSingle')->name('admin.contacts.persons.searchbylead_single');

        Route::post('portal/{id}', 'createPortalAccount')->name('admin.contacts.persons.portal.create');
        Route::delete('portal/{id}', 'deletePortalAccount')->name('admin.contacts.persons.portal.delete');

        Route::middleware(['throttle:100,60'])->delete('{id}', 'destroy')->name('admin.contacts.persons.delete');

        Route::post('mass-destroy', 'massDestroy')->name('admin.contacts.persons.mass_delete');

        Route::post('{person}/impersonate', [ImpersonationController::class, 'impersonate'])
            ->name('admin.contacts.persons.impersonate');

        Route::get('{person}/impersonate-and-open-form', [ImpersonationController::class, 'impersonateAndOpenForm'])
            ->name('admin.contacts.persons.impersonate-and-open-form');

        /**
         * Gedeelde toegang (ticket #795): end a mandate, invitation or share on behalf of the patient.
         */
        Route::controller(PersonSharedAccessController::class)->prefix('{id}/shared-access')->whereNumber('id')
            ->middleware('bouncer.permission:contacts.persons.edit')->group(function () {
                Route::post('mandates/{mandateId}/revoke', 'revokeMandate')->name('admin.contacts.persons.shared_access.mandates.revoke');
                Route::post('mandates/{mandateId}/cancel', 'cancelMandate')->name('admin.contacts.persons.shared_access.mandates.cancel');
                Route::post('shares/{shareId}/revoke', 'revokeShare')->name('admin.contacts.persons.shared_access.shares.revoke');
            });

        /**
         * Leads datagrid (embedded in person view).
         */
        Route::get('{id}/leads', [PersonLeadsController::class, 'index'])->name('admin.contacts.persons.leads.index');

        /**
         * Tag routes.
         */
        Route::controller(TagController::class)->prefix('{id}/tags')->group(function () {
            Route::post('', 'attach')->name('admin.contacts.persons.tags.attach');

            Route::delete('', 'detach')->name('admin.contacts.persons.tags.detach');
        });
        // Persons Emails
        Route::controller(EmailController::class)->prefix('{id}/emails')->group(function () {
            Route::post('', 'store')->name('admin.contacts.persons.emails.store');
            Route::delete('', 'detach')->name('admin.contacts.persons.emails.detach');
        });

        /**
         * Activity routes.
         */
        Route::controller(ActivityController::class)->prefix('{id}/activities')->group(function () {
            Route::get('', 'index')->name('admin.contacts.persons.activities.index');
            Route::post('', 'store')->name('admin.contacts.persons.activities.store');
        });

        /**
         * Duplicate routes.
         */
        Route::controller(DuplicateController::class)->prefix('{id}/duplicates')->group(function () {
            Route::get('', 'index')->name('admin.contacts.persons.duplicates.index');

            Route::get('check', 'checkDuplicates')->name('admin.contacts.persons.duplicates.check');

            Route::get('get', 'getDuplicates')->name('admin.contacts.persons.duplicates.get');

            Route::post('merge', 'merge')->name('admin.contacts.persons.duplicates.merge');

            Route::post('false-positive', 'markFalsePositive')->name('admin.contacts.persons.duplicates.false_positive');

            Route::delete('false-positive', 'unmarkFalsePositive')->name('admin.contacts.persons.duplicates.false_positive.destroy');

            Route::get('unmerge', 'unmergeConfirm')->name('admin.contacts.persons.duplicates.unmerge.confirm');

            Route::post('unmerge', 'unmerge')->name('admin.contacts.persons.duplicates.unmerge');
        });
    });

    Route::post('impersonation/stop', [ImpersonationController::class, 'stop'])
        ->name('admin.contacts.impersonation.stop');

    /**
     * Organization routes.
     */
    Route::controller(OrganizationController::class)->prefix('organizations')->group(function () {
        Route::get('', 'index')->name('admin.contacts.organizations.index');

        Route::get('search', 'search')->name('admin.contacts.organizations.search');

        Route::get('create', 'create')->name('admin.contacts.organizations.create');

        Route::post('create', 'store')->name('admin.contacts.organizations.store');

        Route::get('view/{id}', 'show')->name('admin.contacts.organizations.view');

        Route::get('edit/{id?}', 'edit')->name('admin.contacts.organizations.edit');

        Route::put('edit/{id}', 'update')->name('admin.contacts.organizations.update');

        Route::delete('{id}', 'destroy')->name('admin.contacts.organizations.delete');

        Route::put('mass-destroy', 'massDestroy')->name('admin.contacts.organizations.mass_delete');
    });
});
