<?php

use Illuminate\Support\Facades\Route;

/**
 * '{company_id}/invoice-numbers' prefix, 'admin' middleware, names 'invoice-numbers.*'.
 * Permissions: Settings → read/update-invoice-numbers-settings (update also checked in the form request).
 */
Route::admin('invoice-numbers', function () {
    Route::get('settings', 'Settings@edit')->name('settings.edit');
    Route::post('settings', 'Settings@update')->name('settings.update');
});
