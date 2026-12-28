<?php

use Illuminate\Support\Facades\Route;

/**
 * 'admin' middleware and 'cheques' prefix applied to all routes (including names)
 *
 * @see \App\Providers\Route::register
 */

Route::admin('cheques', function () {
    Route::get('/', 'Process@index')->name('process');

    Route::get('overview', 'Overview@index')->name('overview');

    Route::resource('vouchers', 'Vouchers')->only(['index', 'create', 'store', 'show', 'destroy']);

    Route::get('cheques/search', 'Cheques@search')->name('cheques.search');
    Route::get('cheques/export', 'Cheques@export')->name('cheques.export');
    Route::get('cheques/print', 'Cheques@printList')->name('cheques.print');
    Route::get('cheques/{cheque}/print', 'Cheques@printCheque')->name('cheques.print-cheque');
    Route::post('cheques/{cheque}/operations', 'Cheques@operate')->name('cheques.operate');
    Route::post('cheques/{cheque}/undo', 'Cheques@undo')->name('cheques.undo');
    Route::resource('cheques', 'Cheques')->only(['index', 'show']);

    Route::post('cheque-books/leaves/{leaf}/void', 'ChequeBooks@voidLeaf')->name('cheque-books.void-leaf');
    Route::resource('cheque-books', 'ChequeBooks')->only(['index', 'create', 'store', 'show', 'destroy']);

    Route::get('bank-details', 'BankDetails@index')->name('bank-details.index');
    Route::get('bank-details/new', 'BankDetails@newAccount')->name('bank-details.create');
    Route::post('bank-details', 'BankDetails@storeAccount')->name('bank-details.store');
    Route::get('bank-details/{account}/edit', 'BankDetails@edit')->name('bank-details.edit');
    Route::patch('bank-details/{account}', 'BankDetails@update')->name('bank-details.update');
});
