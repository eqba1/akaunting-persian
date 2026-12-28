<?php

use Illuminate\Support\Facades\Route;

/**
 * Model Context Protocol endpoint; 'mcp' middleware and prefix applied.
 *
 * @see \App\Providers\Route::mapMcpRoutes
 * @see \App\Http\Controllers\Mcp\Server
 */

Route::post('/', 'Mcp\Server@handle')->name('mcp');
Route::get('/', 'Mcp\Server@stream')->name('mcp.stream');
Route::delete('/', 'Mcp\Server@terminate')->name('mcp.terminate');
