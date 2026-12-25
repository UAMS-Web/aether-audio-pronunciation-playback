<?php

declare(strict_types=1);

namespace UAMSWeb\AudioPronunciationPlayback;

use Illuminate\Contracts\Foundation\Application;
use InvalidArgumentException;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Tags\Tags;
use UAMSWeb\AudioPronunciationPlayback\Contracts\Synthesizer;
use UAMSWeb\AudioPronunciationPlayback\Tags\PronunciationPlayback;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The tags the add-on registers.
     *
     * @var list<class-string<Tags>>
     */
    // PCOV records no line for a property default; the tag's registration is asserted in PlayControlTest
    // @pest-mutate-ignore: RemoveArrayItem
    protected $tags = [
        PronunciationPlayback::class,
    ];

    /**
     * The views' namespace, as in `view('audio-pronunciation-playback::play')`.
     *
     * @var string
     */
    protected $viewNamespace = 'audio-pronunciation-playback';

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // The one marker below removes all four item mutants, for that one reason.
    // check-mutate-ignore-breadth reports a marker that removes more than one, so it is recorded
    // in tests/mutate-ignore-breadth.baseline.json; remove that entry when the marker goes.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Bind the cache and the pronunciation service to the add-on's configuration.
     *
     * Both read the configuration when first resolved, not here, because
     * Statamic merges the add-on's config file after registering.
     */
    #[\Override]
    public function register(): void
    {
        // The cache reads its directory from config
        $this->app->singleton(AudioCache::class, fn (): AudioCache => new AudioCache(self::setting('cache_path')));

        // The service builds the configured engine only when audio must be made
        $this->app->singleton(Pronunciations::class, fn (Application $app): Pronunciations => new Pronunciations(
            $app->make(AudioCache::class),
            fn (): ?Synthesizer => self::engine($app),
            self::engineName(),
            self::setting('voice'),
        ));
    }

    /**
     * The configured engine's name, or an empty string when none is configured.
     *
     * @return string The name, which is part of every cache key.
     */
    private static function engineName(): string
    {
        $name = config('audio-pronunciation-playback.engine');

        return is_string($name) ? $name : '';
    }

    /**
     * A string setting of the add-on.
     *
     * @param  string  $key  The setting's key in the add-on's config file.
     * @return string The setting's value.
     *
     * @throws InvalidArgumentException When the setting is not a string.
     */
    private static function setting(string $key): string
    {
        $value = config("audio-pronunciation-playback.{$key}");

        return is_string($value) && $value !== ''
            ? $value
            : throw new InvalidArgumentException("The audio-pronunciation-playback `{$key}` setting must be a non-empty string.");
    }

    /**
     * The configured engine, or null when none is configured.
     *
     * @param  Application  $app  The application.
     * @return ?Synthesizer The engine.
     *
     * @throws InvalidArgumentException When the name is not in `engines`, or its class is not a synthesizer.
     */
    private static function engine(Application $app): ?Synthesizer
    {
        // No engine is a valid setting
        $name = self::engineName();
        if ($name === '') {
            return null;
        }

        // Look the name up among the engines the host knows
        $engines = config('audio-pronunciation-playback.engines');
        $class = is_array($engines) ? ($engines[$name] ?? null) : null;
        if (! is_string($class)) {
            throw new InvalidArgumentException("The audio-pronunciation-playback engine `{$name}` is not in `engines`.");
        }

        // Build it, and refuse a class that is not a synthesizer
        $engine = $app->make($class);
        if (! $engine instanceof Synthesizer) {
            throw new InvalidArgumentException("The audio-pronunciation-playback engine `{$name}` ({$class}) does not implement ".Synthesizer::class.'.');
        }

        return $engine;
    }
}
