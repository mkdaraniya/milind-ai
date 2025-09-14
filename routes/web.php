<?php

use App\Http\Controllers\AiController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn() => redirect()->route('ai.index'));
Route::get('/ai', [AiController::class, 'index'])->name('ai.index');
Route::post('/ai/ask', [AiController::class, 'ask'])->name('ai.ask'); // non-stream fallback
Route::post('/ai/stream-ask', [AiController::class, 'streamAsk'])->name('ai.stream.ask'); // streaming
Route::post('/ai/clear-history', [AiController::class, 'clearHistory'])->name('ai.clear.history');
