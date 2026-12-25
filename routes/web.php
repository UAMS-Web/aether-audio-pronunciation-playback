<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use UAMSWeb\AudioPronunciationPlayback\Http\Controllers\AudioController;

// A cached recording, by its content-addressed key
Route::get('pronunciation-audio/{key}', AudioController::class)
    ->where('key', '[a-f0-9]{64}')
    ->name('audio-pronunciation-playback.audio');
