<?php

use Illuminate\Support\Facades\Route;
use Webkul\Admin\Http\Controllers\ConfigurationController;
use Webkul\Admin\Http\Controllers\HomeHeroController;

/**
 * Configuration routes.
 */
Route::get('configuration/search', [ConfigurationController::class, 'search'])->name('admin.configuration.search');

// Declared before the generic configuration/{slug?}/{slug2?} screens.
Route::controller(HomeHeroController::class)->prefix('configuration/home-hero')->group(function () {
    Route::get('', 'edit')->name('admin.configuration.home_hero.edit');

    Route::post('', 'update')->name('admin.configuration.home_hero.update');

    Route::get('products', 'products')->name('admin.configuration.home_hero.products');
});

Route::controller(ConfigurationController::class)->prefix('configuration/{slug?}/{slug2?}')->group(function () {

    Route::get('', 'index')->name('admin.configuration.index');

    Route::post('', 'store')->name('admin.configuration.store');

    Route::get('{path}', 'download')->name('admin.configuration.download');
});
