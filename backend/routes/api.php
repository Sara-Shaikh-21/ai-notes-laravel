<?php

use App\Http\Controllers\Api\NoteController;
use Illuminate\Support\Facades\Route;

// Must be registered before the apiResource's GET notes/{note} route,
// otherwise "search" would be captured as a {note} route parameter.
Route::get('notes/search', [NoteController::class, 'search'])
    ->middleware('throttle:ai');

Route::post('notes/{note}/summary', [NoteController::class, 'summary'])
    ->middleware('throttle:ai');

Route::apiResource('notes', NoteController::class);
