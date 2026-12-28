<?php

use Illuminate\Support\Facades\Route;

Route::portal('bank-transfer', function () {
    Route::get('invoices/{invoice}', 'Payment@show')->name('invoices.show');
    Route::post('invoices/{invoice}/submit', 'Payment@submit')->middleware('throttle:bank-transfer-submit')->name('invoices.submit');
    Route::get('submissions/{submission}/receipt', 'Payment@receipt')->name('submissions.receipt');
});
