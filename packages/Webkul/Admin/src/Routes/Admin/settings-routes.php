<?php

use App\Http\Controllers\Admin\Settings\Clinic\ActivityController;
use App\Http\Controllers\Admin\Settings\Clinic\EmailController;
use App\Http\Controllers\Admin\Settings\Clinic\PartnerProductController;
use App\Http\Controllers\Admin\Settings\ClinicController;
use App\Http\Controllers\Admin\Settings\ClinicDepartmentController;
use App\Http\Controllers\Admin\Settings\DepartmentController;
use App\Http\Controllers\Admin\Settings\DocumentTypeController;
use App\Http\Controllers\Admin\Settings\ImportLogController;
use App\Http\Controllers\Admin\Settings\ImportRunController;
use App\Http\Controllers\Admin\Settings\MarketingCampaignController;
use App\Http\Controllers\Admin\Settings\PatientMessageCategoryController;
use App\Http\Controllers\Admin\Settings\ProductTypeController;
use App\Http\Controllers\Admin\Settings\ResourceController;
use App\Http\Controllers\Admin\Settings\AssessmentOutcomeController;
use App\Http\Controllers\Admin\Settings\HealthInsurerController;
use App\Http\Controllers\Admin\Settings\AuditLogController;
use App\Http\Controllers\Admin\Settings\LostReasonController;
use App\Http\Controllers\Admin\Settings\ResourceTypeController;
use App\Http\Controllers\Admin\Settings\ShiftController;
use App\Http\Controllers\Admin\ImpersonationController;
use Illuminate\Support\Facades\Route;
use Webkul\Admin\Http\Controllers\Settings\AttributeController;
use Webkul\Admin\Http\Controllers\Settings\DataTransfer\ImportController;
use Webkul\Admin\Http\Controllers\Settings\EmailTemplateController;
use Webkul\Admin\Http\Controllers\Settings\GroupController;
use Webkul\Admin\Http\Controllers\Settings\Marketing\EventController;
use Webkul\Admin\Http\Controllers\Settings\PipelineController;
use Webkul\Admin\Http\Controllers\Settings\RoleController;
use Webkul\Admin\Http\Controllers\Settings\SettingController;
use Webkul\Admin\Http\Controllers\Settings\SourceController;
use Webkul\Admin\Http\Controllers\Settings\TagController;
use Webkul\Admin\Http\Controllers\Settings\TypeController;
use Webkul\Admin\Http\Controllers\Settings\UserController;
use Webkul\Admin\Http\Controllers\Settings\WebhookController;
use Webkul\Admin\Http\Controllers\Settings\WorkflowController;

/**
 * Settings routes.
 */
Route::prefix('settings')->group(function () {
    /**
     * Settings main display page.
     */
    Route::get('', [SettingController::class, 'index'])->name('admin.settings.index');

    /**
     * Groups routes.
     */
    Route::controller(GroupController::class)->prefix('groups')->group(function () {
        Route::get('', 'index')->name('admin.settings.groups.index');

        Route::post('create', 'store')->name('admin.settings.groups.store');

        Route::get('edit/{id}', 'edit')->name('admin.settings.groups.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.groups.update');

        Route::delete('{id}', 'destroy')->name('admin.settings.groups.delete');
    });

    /**
     * Clinic routes.
     */
    Route::controller(ClinicController::class)->prefix('clinics')->group(function () {
        Route::get('', 'index')->name('admin.clinics.index');
        Route::get('create', 'create')->name('admin.clinics.create');
        Route::post('create', 'store')->name('admin.clinics.store');
        Route::get('view/{id}', 'view')->name('admin.clinics.view');
        Route::get('edit/{id}', 'edit')->name('admin.clinics.edit');
        Route::put('edit/{id}', 'update')->name('admin.clinics.update');
        Route::get('search', 'search')->name('admin.clinics.search');
        Route::get('{id}/afb-person-documents/{personDocumentId}/download', 'downloadAfbDocument')
            ->name('admin.clinics.afb_person_documents.download');
        // Some datagrid actions may send DELETE to base path; support both
        Route::delete('', 'destroy')->name('admin.clinics.bulk_delete');
        Route::delete('{id}', 'destroy')->name('admin.clinics.delete');

        // Clinic Activities
        Route::controller(ActivityController::class)->prefix('{id}/activities')->group(function () {
            Route::get('', 'index')->name('admin.clinics.activities.index');
            Route::post('', 'store')->name('admin.clinics.activities.store');
        });

        // Clinic Emails
        Route::controller(EmailController::class)->prefix('{id}/emails')->group(function () {
            Route::post('', 'store')->name('admin.clinics.emails.store');
            Route::delete('', 'detach')->name('admin.clinics.emails.detach');
        });

        // Clinic Partner Products
        Route::controller(PartnerProductController::class)->prefix('{id}/partner-products')->group(function () {
            Route::get('', 'index')->name('admin.clinics.partner_products.index');
            Route::delete('{partner_product_id}', 'destroy')->name('admin.clinics.partner_products.delete');
        });
    });

    /**
     * Clinic Department routes.
     */
    Route::controller(ClinicDepartmentController::class)->prefix('clinic-departments')->group(function () {
        Route::get('', 'index')->name('admin.clinic_departments.index');
        Route::get('search', 'search')->name('admin.clinic_departments.search');
        Route::get('create', 'create')->name('admin.clinic_departments.create');
        Route::post('create', 'store')->name('admin.clinic_departments.store');
        Route::get('edit/{id}', 'edit')->name('admin.clinic_departments.edit');
        Route::put('edit/{id}', 'update')->name('admin.clinic_departments.update');
        Route::delete('', 'destroy')->name('admin.clinic_departments.bulk_delete');
        Route::delete('{id}', 'destroy')->name('admin.clinic_departments.delete');
    });

    /**
     * Department routes.
     */
    Route::controller(DepartmentController::class)->prefix('departments')->group(function () {
        Route::get('search', 'search')->name('admin.departments.search');
    });

    /**
     * Product Type routes.
     */
    Route::controller(ProductTypeController::class)->prefix('product-types')->group(function () {
        Route::get('', 'index')->name('admin.settings.product_types.index');
        Route::get('create', 'create')->name('admin.settings.product_types.create');
        Route::post('create', 'store')->name('admin.settings.product_types.store');
        Route::get('edit/{id}', 'edit')->name('admin.settings.product_types.edit');
        Route::put('edit/{id}', 'update')->name('admin.settings.product_types.update');
        Route::get('search', 'search')->name('admin.settings.product_types.search');
        Route::delete('', 'destroy')->name('admin.settings.product_types.bulk_delete');
        Route::delete('{id}', 'destroy')->name('admin.settings.product_types.delete');
    });

    /**
     * Document Type routes.
     */
    Route::controller(DocumentTypeController::class)->prefix('document-types')->group(function () {
        Route::get('', 'index')->name('admin.settings.document_types.index');
        Route::get('create', 'create')->name('admin.settings.document_types.create');
        Route::post('create', 'store')->name('admin.settings.document_types.store');
        Route::get('edit/{id}', 'edit')->name('admin.settings.document_types.edit');
        Route::put('edit/{id}', 'update')->name('admin.settings.document_types.update');
        Route::get('search', 'search')->name('admin.settings.document_types.search');
        Route::delete('', 'destroy')->name('admin.settings.document_types.bulk_delete');
        Route::delete('{id}', 'destroy')->name('admin.settings.document_types.delete');
    });

    /**
     * Patient portal chat categories (no delete: deactivate instead).
     */
    Route::controller(PatientMessageCategoryController::class)->prefix('patient-message-categories')->group(function () {
        Route::get('', 'index')->name('admin.settings.patient_message_categories.index');
        Route::get('create', 'create')->name('admin.settings.patient_message_categories.create');
        Route::post('create', 'store')->name('admin.settings.patient_message_categories.store');
        Route::get('edit/{id}', 'edit')->where('id', '[0-9]{1,18}')->name('admin.settings.patient_message_categories.edit');
        Route::put('edit/{id}', 'update')->where('id', '[0-9]{1,18}')->name('admin.settings.patient_message_categories.update');
    });

    /**
     * Import Runs routes.
     */
    Route::controller(ImportRunController::class)->prefix('import-runs')->group(function () {
        Route::get('', 'index')->name('admin.settings.import-runs.index');
        Route::get('view/{id}', 'view')->name('admin.settings.import-runs.view');
        Route::delete('', 'destroy')->name('admin.settings.import-runs.bulk_delete');
        Route::delete('{id}', 'destroy')->name('admin.settings.import-runs.delete');
    });

    /**
     * Import Logs routes.
     */
    Route::controller(ImportLogController::class)->prefix('import-logs')->group(function () {
        Route::get('', 'index')->name('admin.settings.import-logs.index');
        Route::get('view/{id}', 'view')->name('admin.settings.import-logs.view');
        Route::delete('', 'destroy')->name('admin.settings.import-logs.bulk_delete');
        Route::delete('{id}', 'destroy')->name('admin.settings.import-logs.delete');
    });

    /**
     * Assessment outcome ("Uitkomst beoordeling") routes.
     */
    Route::controller(AssessmentOutcomeController::class)->prefix('assessment-outcomes')->group(function () {
        Route::get('', 'index')->name('admin.settings.assessment_outcomes.index');
        Route::get('create', 'create')->name('admin.settings.assessment_outcomes.create');
        Route::post('create', 'store')->name('admin.settings.assessment_outcomes.store');
        Route::get('edit/{id}', 'edit')->name('admin.settings.assessment_outcomes.edit');
        Route::put('edit/{id}', 'update')->name('admin.settings.assessment_outcomes.update');
        Route::put('reorder', 'reorder')->name('admin.settings.assessment_outcomes.reorder');
        Route::delete('{id}', 'destroy')->name('admin.settings.assessment_outcomes.delete');
    });

    /**
     * Lost reason routes (global admin only, no delete).
     */
    Route::controller(LostReasonController::class)->prefix('lost-reasons')->group(function () {
        Route::get('', 'index')->name('admin.settings.lost_reasons.index');
        Route::get('create', 'create')->name('admin.settings.lost_reasons.create');
        Route::post('create', 'store')->name('admin.settings.lost_reasons.store');
        Route::get('edit/{id}', 'edit')->where('id', '[0-9]{1,18}')->name('admin.settings.lost_reasons.edit');
        Route::put('edit/{id}', 'update')->where('id', '[0-9]{1,18}')->name('admin.settings.lost_reasons.update');
    });

    /**
     * Health insurers (separate permission "Zorgverzekeraars beheren", no delete).
     */
    Route::controller(HealthInsurerController::class)->prefix('health-insurers')->group(function () {
        Route::get('', 'index')->name('admin.settings.health_insurers.index');
        Route::get('create', 'create')->name('admin.settings.health_insurers.create');
        Route::post('create', 'store')->name('admin.settings.health_insurers.store');
        Route::get('edit/{id}', 'edit')->where('id', '[0-9]{1,18}')->name('admin.settings.health_insurers.edit');
        Route::put('edit/{id}', 'update')->where('id', '[0-9]{1,18}')->name('admin.settings.health_insurers.update');
        Route::post('{id}/deactivate', 'deactivate')->where('id', '[0-9]{1,18}')->name('admin.settings.health_insurers.deactivate');
        Route::post('{id}/activate', 'activate')->where('id', '[0-9]{1,18}')->name('admin.settings.health_insurers.activate');
    });

    /**
     * Logboek: all system activities, including the restricted audit records (global admins only, read only).
     */
    Route::get('audit-log', [AuditLogController::class, 'index'])->name('admin.settings.audit_log.index');

    /**
     * Resource Type routes.
     */
    Route::controller(ResourceTypeController::class)->prefix('resource-types')->group(function () {
        Route::get('', 'index')->name('admin.settings.resource_types.index');
        Route::get('create', 'create')->name('admin.settings.resource_types.create');
        Route::post('create', 'store')->name('admin.settings.resource_types.store');
        Route::get('edit/{id}', 'edit')->name('admin.settings.resource_types.edit');
        Route::put('edit/{id}', 'update')->name('admin.settings.resource_types.update');
        Route::get('search', 'search')->name('admin.settings.resource_types.search');
        Route::delete('', 'destroy')->name('admin.settings.resource_types.bulk_delete');
        Route::delete('{id}', 'destroy')->name('admin.settings.resource_types.delete');
    });

    /**
     * Resource routes.
     */
    Route::controller(ResourceController::class)->prefix('resources')->group(function () {
        Route::get('', 'index')->name('admin.settings.resources.index');
        Route::get('filter-by-clinics', 'filterByClinics')->name('admin.settings.resources.filter_by_clinics');
        Route::get('create', 'create')->name('admin.settings.resources.create');
        Route::post('create', 'store')->name('admin.settings.resources.store');
        Route::get('edit/{id}', 'edit')->name('admin.settings.resources.edit');
        Route::put('edit/{id}', 'update')->name('admin.settings.resources.update');
        Route::delete('', 'destroy')->name('admin.settings.resources.bulk_delete');
        Route::delete('{id}', 'destroy')->name('admin.settings.resources.delete');

        // Nested: Resource Shifts
        Route::controller(ShiftController::class)->prefix('{resourceId}/shifts')->group(function () {
            Route::get('', 'index')->name('admin.settings.resources.shifts.index');
            Route::get('create', 'create')->name('admin.settings.resources.shifts.create');
            Route::post('create', 'store')->name('admin.settings.resources.shifts.store');
            Route::get('edit/{id}', 'edit')->name('admin.settings.resources.shifts.edit');
            Route::put('edit/{id}', 'update')->name('admin.settings.resources.shifts.update');
            Route::delete('', 'destroy')->name('admin.settings.resources.shifts.bulk_delete');
            Route::delete('{id}', 'destroy')->name('admin.settings.resources.shifts.delete');
        });

        // Resource bekijken (visual schedule)
        Route::get('{id}/view', [ResourceController::class, 'show'])
            ->name('admin.settings.resources.show');
    });

    /**
     * Type routes.
     */
    Route::controller(TypeController::class)->prefix('types')->group(function () {
        Route::get('', 'index')->name('admin.settings.types.index');

        Route::post('create', 'store')->name('admin.settings.types.store');

        Route::get('edit/{id?}', 'edit')->name('admin.settings.types.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.types.update');

        Route::delete('{id}', 'destroy')->name('admin.settings.types.delete');
    });

    /**
     * Roles routes.
     */
    Route::controller(RoleController::class)->prefix('roles')->group(function () {
        Route::get('', 'index')->name('admin.settings.roles.index');

        Route::get('create', 'create')->name('admin.settings.roles.create');

        Route::post('create', 'store')->name('admin.settings.roles.store');

        Route::get('edit/{id}', 'edit')->name('admin.settings.roles.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.roles.update');

        Route::delete('{id}', 'destroy')->name('admin.settings.roles.delete');
    });

    /**
     * Workflows Routes.
     */
    Route::controller(WorkflowController::class)->prefix('workflows')->group(function () {
        Route::get('', 'index')->name('admin.settings.workflows.index');

        Route::get('create', 'create')->name('admin.settings.workflows.create');

        Route::post('create', 'store')->name('admin.settings.workflows.store');

        Route::get('edit/{id?}', 'edit')->name('admin.settings.workflows.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.workflows.update');

        Route::delete('{id}', 'destroy')->name('admin.settings.workflows.delete');
    });

    /**
     * Webhook Routes.
     */
    Route::controller(WebhookController::class)->prefix('webhooks')->group(function () {
        Route::get('', 'index')->name('admin.settings.webhooks.index');

        Route::get('create', 'create')->name('admin.settings.webhooks.create');

        Route::post('create', 'store')->name('admin.settings.webhooks.store');

        Route::get('edit/{id?}', 'edit')->name('admin.settings.webhooks.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.webhooks.update');

        Route::delete('{id}', 'destroy')->name('admin.settings.webhooks.delete');
    });

    /**
     * Tags Routes.
     */
    Route::controller(TagController::class)->prefix('tags')->group(function () {
        Route::get('', 'index')->name('admin.settings.tags.index');

        Route::post('create', 'store')->name('admin.settings.tags.store');

        Route::get('edit/{id}', 'edit')->name('admin.settings.tags.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.tags.update');

        Route::get('search', 'search')->name('admin.settings.tags.search');

        Route::delete('{id}', 'destroy')->name('admin.settings.tags.delete');

        Route::post('mass-destroy', 'massDestroy')->name('admin.settings.tags.mass_delete');
    });

    /**
     * Users Routes.
     */
    Route::controller(UserController::class)->prefix('users')->group(function () {
        Route::get('', 'index')->name('admin.settings.users.index');

        Route::get('view/{id}', 'view')->name('admin.settings.users.view');

        Route::get('{id}/activities', 'activities')->whereNumber('id')->name('admin.settings.users.activities.index');

        Route::get('create', 'create')->name('admin.settings.users.create');

        Route::post('create', 'store')->name('admin.settings.users.store');

        Route::get('edit/{id?}', 'edit')->name('admin.settings.users.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.users.update');

        Route::get('search', 'search')->name('admin.settings.users.search');

        Route::post('{id}/impersonate', [ImpersonationController::class, 'impersonateUser'])->name('admin.settings.users.impersonate');

        Route::delete('{id}', 'destroy')->name('admin.settings.users.delete');

        Route::post('mass-update', 'massUpdate')->name('admin.settings.users.mass_update');

        Route::post('mass-destroy', 'massDestroy')->name('admin.settings.users.mass_delete');
    });

    /**
     * Pipelines Routes.
     */
    Route::controller(PipelineController::class)->prefix('pipelines')->group(function () {
        Route::get('', 'index')->name('admin.settings.pipelines.index');

        Route::get('create', 'create')->name('admin.settings.pipelines.create');

        Route::post('create', 'store')->name('admin.settings.pipelines.store');

        Route::get('edit/{id?}', 'edit')->name('admin.settings.pipelines.edit');

        Route::post('edit/{id}', 'update')->name('admin.settings.pipelines.update');

        Route::delete('{id}', 'destroy')->name('admin.settings.pipelines.delete');
    });

    /**
     * Sources Routes.
     */
    Route::controller(SourceController::class)->prefix('sources')->group(function () {
        Route::get('', 'index')->name('admin.settings.sources.index');

        Route::post('create', 'store')->name('admin.settings.sources.store');

        Route::get('edit/{id?}', 'edit')->name('admin.settings.sources.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.sources.update');

        Route::delete('{id}', 'destroy')->name('admin.settings.sources.delete');
    });

    /**
     * Attributes Routes.
     */
    Route::controller(AttributeController::class)->prefix('attributes')->group(function () {
        Route::get('', 'index')->name('admin.settings.attributes.index');

        Route::get('check-unique-validation', 'checkUniqueValidation')->name('admin.settings.attributes.check_unique_validation');

        Route::get('create', 'create')->name('admin.settings.attributes.create');

        Route::post('create', 'store')->name('admin.settings.attributes.store');

        Route::get('edit/{id}', 'edit')->name('admin.settings.attributes.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.attributes.update');

        Route::get('lookup/{lookup?}', 'lookup')->name('admin.settings.attributes.lookup');

        Route::get('lookup-entity/{lookup?}', 'lookupEntity')->name('admin.settings.attributes.lookup_entity');

        Route::delete('{id}', 'destroy')->name('admin.settings.attributes.delete');

        Route::get('{id}/options', 'getAttributeOptions')->name('admin.settings.attributes.options');

        Route::post('mass-update', 'massUpdate')->name('admin.settings.attributes.mass_update');

        Route::post('mass-destroy', 'massDestroy')->name('admin.settings.attributes.mass_delete');

        Route::get('download', 'download')->name('admin.settings.attributes.download');
    });

    /**
     * Email Templates Routes.
     */
    Route::controller(EmailTemplateController::class)->prefix('email-templates')->group(function () {
        Route::get('', 'index')->name('admin.settings.email_templates.index');

        Route::get('create', 'create')->name('admin.settings.email_templates.create');

        Route::post('create', 'store')->name('admin.settings.email_templates.store');

        Route::get('edit/{id?}', 'edit')->name('admin.settings.email_templates.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.email_templates.update');

        Route::delete('{id}', 'destroy')->name('admin.settings.email_templates.delete');
    });

    /**
     * Folders Routes.
     */
    Route::controller(\Webkul\Admin\Http\Controllers\Settings\FolderController::class)->prefix('folders')->group(function () {
        Route::get('', 'index')->name('admin.settings.folders.index');

        Route::get('create', 'create')->name('admin.settings.folders.create');

        Route::post('create', 'store')->name('admin.settings.folders.store');

        Route::get('edit/{id}', 'edit')->name('admin.settings.folders.edit');

        Route::put('edit/{id}', 'update')->name('admin.settings.folders.update');

        Route::delete('{id}', 'destroy')->name('admin.settings.folders.delete');

        Route::post('mass-destroy', 'massDestroy')->name('admin.settings.folders.mass_delete');
    });

    /**
     * Events Routes.
     */
    Route::group(['prefix' => 'marketing'], function () {
        Route::controller(EventController::class)->prefix('events')->group(function () {
            Route::get('', 'index')->name('admin.settings.marketing.events.index');

            Route::post('create', 'store')->name('admin.settings.marketing.events.store');

            Route::put('{id}', 'update')->name('admin.settings.marketing.events.update');

            Route::delete('{id}', 'destroy')->name('admin.settings.marketing.events.delete');

            Route::post('mass-destroy', 'massDestroy')->name('admin.settings.marketing.events.mass_delete');
        });

        Route::controller(MarketingCampaignController::class)->prefix('campaigns')->group(function () {
            Route::get('', 'index')->name('admin.settings.marketing.campaigns.index');

            Route::get('create', 'create')->name('admin.settings.marketing.campaigns.create');
            Route::post('create', 'store')->name('admin.settings.marketing.campaigns.store');

            Route::get('edit/{id}', 'edit')->name('admin.settings.marketing.campaigns.edit');
            Route::put('edit/{id}', 'update')->name('admin.settings.marketing.campaigns.update');

            Route::delete('{id}', 'destroy')->name('admin.settings.marketing.campaigns.delete');

            Route::post('mass-destroy', 'massDestroy')->name('admin.settings.marketing.campaigns.mass_delete');
        });
    });

    Route::prefix('data-transfer')->group(function () {
        /**
         * Import routes.
         */
        Route::controller(ImportController::class)->prefix('imports')->group(function () {
            Route::get('', 'index')->name('admin.settings.data_transfer.imports.index');

            Route::get('create', 'create')->name('admin.settings.data_transfer.imports.create');

            Route::post('create', 'store')->name('admin.settings.data_transfer.imports.store');

            Route::get('edit/{id}', 'edit')->name('admin.settings.data_transfer.imports.edit');

            Route::put('update/{id}', 'update')->name('admin.settings.data_transfer.imports.update');

            Route::delete('destroy/{id}', 'destroy')->name('admin.settings.data_transfer.imports.delete');

            Route::get('import/{id}', 'import')->name('admin.settings.data_transfer.imports.import');

            Route::get('validate/{id}', 'validateImport')->name('admin.settings.data_transfer.imports.validate');

            Route::get('start/{id}', 'start')->name('admin.settings.data_transfer.imports.start');

            Route::get('link/{id}', 'link')->name('admin.settings.data_transfer.imports.link');

            Route::get('index/{id}', 'indexData')->name('admin.settings.data_transfer.imports.index_data');

            Route::get('stats/{id}/{state?}', 'stats')->name('admin.settings.data_transfer.imports.stats');

            Route::get('download-sample/{sample?}', 'downloadSample')->name('admin.settings.data_transfer.imports.download_sample');

            Route::get('download/{id}', 'download')->name('admin.settings.data_transfer.imports.download');

            Route::get('download-error-report/{id}', 'downloadErrorReport')->name('admin.settings.data_transfer.imports.download_error_report');
        });
    });
});
