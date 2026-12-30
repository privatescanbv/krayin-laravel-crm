<?php

use App\Http\Controllers\Admin\InfoCardController;
use Illuminate\Support\Facades\Route;
use Webkul\Admin\Http\Controllers\Products\ActivityController;
use Webkul\Admin\Http\Controllers\Products\ProductController;
use Webkul\Admin\Http\Controllers\Products\ProductGroupController;
use Webkul\Admin\Http\Controllers\Products\TagController;

Route::group(['middleware' => ['user']], function () {
    Route::controller(ProductController::class)->prefix('products')->group(function () {
        Route::get('', 'index')->name('admin.products.index');

        Route::get('create', 'create')->name('admin.products.create');

        Route::post('create', 'store')->name('admin.products.store');

        Route::get('edit/{id}', 'edit')->name('admin.products.edit');

        Route::put('edit/{id}', 'update')->name('admin.products.update');

        Route::get('search', 'search')->name('admin.products.search');

        Route::get('{id}/name', 'getNameById')->name('admin.products.name_by_id');

        Route::delete('{id}', 'destroy')->name('admin.products.delete');

        Route::post('mass-destroy', 'massDestroy')->name('admin.products.mass_delete');

        Route::controller(TagController::class)->prefix('{id}/tags')->group(function () {
            Route::post('', 'attach')->name('admin.products.tags.attach');

            Route::delete('', 'detach')->name('admin.products.tags.detach');
        });
    });

    Route::controller(ProductGroupController::class)->prefix('productgroups')->group(function () {
        Route::get('/', 'index')->name('admin.productgroups.index');
        Route::get('create', 'create')->name('admin.productgroups.create');
        Route::post('create', 'store')->name('admin.productgroups.store');
        Route::get('edit/{id}', 'edit')->name('admin.productgroups.edit');
        Route::put('edit/{id}', 'update')->name('admin.productgroups.update');
        Route::get('search', 'search')->name('admin.productgroups.search');
        Route::delete('{id}', 'destroy')->name('admin.productgroups.delete');
    });

    /**
     * Info cards (ticket #282). No delete: cards are never removed.
     */
    Route::controller(InfoCardController::class)->prefix('info-cards')->group(function () {
        Route::get('', 'index')->name('admin.info_cards.index');
        Route::get('create', 'create')->name('admin.info_cards.create');
        Route::post('create', 'store')->name('admin.info_cards.store');

        Route::where(['id' => '[0-9]{1,18}', 'versionId' => '[0-9]{1,18}', 'language' => 'nl|de|en'])->group(function () {
            Route::get('{id}', 'show')->name('admin.info_cards.show');
            Route::get('{id}/edit', 'edit')->name('admin.info_cards.edit');
            Route::put('{id}/edit', 'update')->name('admin.info_cards.update');
            Route::post('{id}/languages', 'storeVariant')->name('admin.info_cards.variants.store');
            Route::get('{id}/languages/{language}/edit', 'editVariant')->name('admin.info_cards.variants.edit');
            Route::put('{id}/languages/{language}/edit', 'updateVariant')->name('admin.info_cards.variants.update');
            Route::post('{id}/languages/{language}/publish', 'publish')->name('admin.info_cards.publish');
            Route::get('{id}/languages/{language}/preview', 'preview')->name('admin.info_cards.preview');
            Route::get('{id}/languages/{language}/pdf', 'pdf')->name('admin.info_cards.pdf');
            Route::get('{id}/versions/{versionId}', 'version')->name('admin.info_cards.version');
        });
    });
});
