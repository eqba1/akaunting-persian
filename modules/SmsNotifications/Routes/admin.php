<?php

use Illuminate\Support\Facades\Route;

/**
 * '{company_id}/sms-notifications' prefix, 'admin' middleware, names 'sms-notifications.*'.
 * Permissions: Settings → *-sms-notifications-settings, Messages → *-sms-notifications-messages.
 * The test send and message actions also check update permission in their form requests / controller.
 */
Route::admin('sms-notifications', function () {
    Route::get('calendar', 'Calendar@month')->name('calendar');
    Route::get('compact', 'Calendar@compactView')->name('compact');
    Route::post('compact/due', 'PhoneDue@add')->name('compact.due.add');
    Route::patch('compact/due/{id}', 'PhoneDue@move')->whereNumber('id')->name('compact.due.move');
    Route::get('calendar/manager', 'Calendar@rule')->name('calendar.rule.edit');
    Route::post('calendar/manager', 'Calendar@saveRule')->name('calendar.rule');

    Route::get('settings', 'Settings@edit')->name('settings.edit');
    Route::post('settings', 'Settings@update')->name('settings.update');
    Route::post('settings/test', 'Settings@test')->middleware('throttle:sms-notifications-test')->name('settings.test');

    // Texts of every automatic SMS (Settings permissions; method names map to read/update).
    Route::get('templates', 'Settings@templates')->name('templates.edit');
    Route::post('templates', 'Settings@saveTemplates')->name('templates.update');

    Route::get('messages', 'Messages@index')->name('messages.index');
    Route::patch('messages/{message}/refresh', 'Messages@refresh')->name('messages.refresh');
    Route::patch('messages/{message}/retry', 'Messages@retry')->name('messages.retry');
});
