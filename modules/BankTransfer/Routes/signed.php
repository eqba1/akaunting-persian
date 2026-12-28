<?php

use Illuminate\Support\Facades\Route;

Route::signed('bank-transfer', function () {
    Route::get('invoices/{invoice}', 'Payment@show')->name('invoices.show');
    Route::post('invoices/{invoice}/submit', 'Payment@submit')->middleware('throttle:bank-transfer-submit')->name('invoices.submit');
    // Issued as a temporary signed URL (see Payment::receiptUrl), so it expires.
    Route::get('submissions/{submission}/receipt', 'Payment@receipt')->name('submissions.receipt');
});
