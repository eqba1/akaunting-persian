<?php

use Illuminate\Support\Facades\Route;

/**
 * 'signed' middleware and prefix applied to all routes
 *
 * @see \App\Providers\Route::mapSignedRoutes
 * @see \modules\OfflinePayments\Routes\signed.php for module example
 */

Route::get('invoices/{invoice}', 'Portal\Invoices@signed')->name('signed.invoices.show');
Route::get('invoices/{invoice}/print', 'Portal\Invoices@printInvoice')->name('signed.invoices.print');
Route::get('invoices/{invoice}/pdf', 'Portal\Invoices@pdfInvoice')->name('signed.invoices.pdf');
Route::post('invoices/{invoice}/payment', 'Portal\Invoices@payment')->name('signed.invoices.payment');
Route::post('invoices/{invoice}/confirm', 'Portal\Invoices@confirm')->name('signed.invoices.confirm');
Route::get('invoices/{invoice}/finish', 'Portal\Invoices@finish')->name('signed.invoices.finish');
Route::post('invoices/{invoice}/cancel', 'Portal\Invoices@cancelByCustomer')->middleware('throttle:5,1')->name('signed.invoices.cancel');
Route::get('invoices/{invoice}/payment-requests', 'Portal\InvoicePaymentRequests@form')->name('signed.invoices.payment-requests.show');
Route::post('invoices/{invoice}/payment-requests', 'Portal\InvoicePaymentRequests@submit')->middleware('throttle:10,1')->name('signed.invoices.payment-requests.submit');

Route::get('payments/{payment}', 'Portal\Payments@signed')->name('signed.payments.show');
Route::get('payments/{payment}/print', 'Portal\Payments@printPayment')->name('signed.payments.print');
Route::get('payments/{payment}/pdf', 'Portal\Payments@pdfPayment')->name('signed.payments.pdf');

// Ids and template are path segments: the signature covers the path, not the query string.
Route::get('postal-labels/{ids}/pdf/{template?}', 'Sales\PostalLabels@signedPdf')->where(['ids' => '[0-9]+(,[0-9]+)*', 'template' => '[a-z]+'])->name('signed.postal-labels.pdf');
