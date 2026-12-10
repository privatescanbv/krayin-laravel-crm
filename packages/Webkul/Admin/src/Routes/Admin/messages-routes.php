<?php

use App\Http\Controllers\Api\PatientMessageController;
use App\Http\Middleware\ProtectAuditActivities;
use Illuminate\Support\Facades\Route;

Route::controller(PatientMessageController::class)->prefix('messages')->middleware(ProtectAuditActivities::class.':activity_id')->group(function () {
    Route::post('create', 'store')->name('admin.messages.store');

});

