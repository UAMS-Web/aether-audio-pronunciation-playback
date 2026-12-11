<?php

declare(strict_types=1);

use Statamic\Facades\Addon;
use UAMSWeb\AudioPronunciationPlayback\ServiceProvider;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/audio-pronunciation-playback');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'audio-pronunciation-playback-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/audio-pronunciation-playback.php')])
        ->and(array_values($paths))->toBe([config_path('audio-pronunciation-playback.php')]);
});
