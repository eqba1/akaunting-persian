<?php

use Illuminate\Support\Facades\Route;

/**
 * '{company_id}/bank-transfer' prefix, 'admin' middleware, names 'bank-transfer.*'.
 * Only the review of declarations lives here: card numbers come from the seller accounts
 * (Receipts & Payments > Bank accounts) and each invoice decides whether card-to-card is offered.
 * Submissions → read/update-bank-transfer-submissions (markApproved/markRefused map to update).
 */
Route::admin('bank-transfer', function () {
    Route::get('submissions', 'Submissions@index')->name('submissions.index');
    Route::get('submissions/{submission}', 'Submissions@show')->name('submissions.show');
    Route::patch('submissions/{submission}/approve', 'Submissions@markApproved')->name('submissions.approve');
    Route::patch('submissions/{submission}/reject', 'Submissions@markRefused')->name('submissions.reject');
    Route::get('submissions/{submission}/receipt', 'Submissions@receipt')->name('submissions.receipt');
});
