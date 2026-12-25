<?php

declare(strict_types=1);

use UAMSWeb\AudioPronunciationPlayback\Synthesizers\FakeSynthesizer;

/*
|--------------------------------------------------------------------------
| Add-on configuration
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle (the package name without its vendor: `audio-pronunciation-playback`), so
| `config('audio-pronunciation-playback.some_key')` reads it. The host publishes it
| to its own `config/` directory with:
|
|     php artisan vendor:publish --tag=audio-pronunciation-playback-config
|
| Every setting has a default that is safe to leave unset: with no `engine`, the
| add-on plays audio that is already cached and makes none.
|
*/

return [

    // The engine that makes audio from a text and its IPA. A name from `engines` below, or
    // null for none: the play control then renders only audio that is already cached, and
    // making audio throws. The engine's name is part of every cache key, so changing it
    // makes new audio and leaves the old files alone.
    'engine' => null,

    // The engines this host knows: a name mapped to a class that implements
    // `UAMSWeb\AudioPronunciationPlayback\Contracts\Synthesizer`. An adapter package adds
    // its own entry here. `fake` makes placeholder bytes, not speech, and is for trying
    // the control before a real engine exists.
    'engines' => [
        'fake' => FakeSynthesizer::class,
    ],

    // The voice the engine speaks with, in the engine's own terms. Part of every cache key.
    'voice' => 'default',

    // The directory the audio files are kept in, created on the first write. It must be
    // writable by the application. Audio is public once the control renders it, so keep
    // nothing else here.
    'cache_path' => storage_path('app/pronunciation-audio'),

];
