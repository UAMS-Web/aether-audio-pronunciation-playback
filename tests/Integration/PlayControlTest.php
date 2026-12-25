<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Statamic\Facades\Antlers;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UAMSWeb\AudioPronunciationPlayback\AudioCache;
use UAMSWeb\AudioPronunciationPlayback\Contracts\Synthesizer;
use UAMSWeb\AudioPronunciationPlayback\Pronunciations;
use UAMSWeb\AudioPronunciationPlayback\Synthesizers\FakeSynthesizer;

/**
 * The play control renders a native player for cached audio and nothing
 * otherwise, and the route serves the cached file by its key.
 *
 * @command  vendor/bin/pest tests/Integration/PlayControlTest.php
 */
beforeEach(function (): void {
    // Give each test its own cache directory and the fake engine, so parallel workers never share files
    $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'apb-control-'.uniqid('', true);
    Config::set('audio-pronunciation-playback.cache_path', $this->directory);
    Config::set('audio-pronunciation-playback.engine', 'fake');
    app()->forgetInstance(AudioCache::class);
    app()->forgetInstance(Pronunciations::class);
});

afterEach(function (): void {
    // Remove what the test wrote
    foreach (glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
        unlink($file);
    }
    if (is_dir($this->directory)) {
        rmdir($this->directory);
    }
});

/**
 * Render the control the way a template does.
 *
 * The third argument marks the template trusted, as a view file is: Antlers
 * runs no tag in an untrusted string, so without it every render is empty.
 *
 * @param  string  $parameters  The tag's parameters, as written in Antlers.
 * @return string The rendered markup.
 */
function renderPlayControl(string $parameters): string
{
    return trim((string) Antlers::parse('{{ pronunciation_playback '.$parameters.' }}', [], true));
}

it('renders nothing when no audio is cached, and never calls the engine to make some', function (): void {
    // Render the control with nothing cached
    $html = renderPlayControl('text="Siobhan" ipa="ʃɪˈvɔːn"');

    // Expect no markup and no file
    expect($html)->toBe('')
        ->and(glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [])->toBe([]);
});

it('renders a native player that loads nothing until played, once audio is cached', function (): void {
    // Make the audio, then render the control
    $audio = app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn');
    $html = renderPlayControl('text="Siobhan" ipa="ʃɪˈvɔːn"');

    // Expect a player pointing at the route, with the file's type, no preload and an accessible name
    expect($html)->toContain('<audio class="pronunciation-playback" controls preload="none"')
        ->and($html)->toContain('aria-label="Pronunciation of Siobhan"')
        ->and($html)->toContain('src="'.route('audio-pronunciation-playback.audio', ['key' => $audio->key]).'"')
        ->and($html)->toContain('type="audio/mpeg"');
});

it('takes its accessible name from the label parameter', function (): void {
    // Make the audio, then render with a label
    app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn');
    $html = renderPlayControl('text="Siobhan" ipa="ʃɪˈvɔːn" label="Hear it"');

    // Expect the label as the accessible name
    expect($html)->toContain('aria-label="Hear it"');
});

it('escapes the text and the label it prints', function (): void {
    // Make audio for a text that is markup, then render it
    app(Pronunciations::class)->make('<b>x</b>', 'ɛks');
    $html = renderPlayControl('text="<b>x</b>" ipa="ɛks"');

    // Expect the markup escaped in the accessible name
    expect($html)->toContain('aria-label="Pronunciation of &lt;b&gt;x&lt;/b&gt;"')
        ->and($html)->not->toContain('<b>x</b>');
});

it('renders nothing when the text or the IPA is blank', function (string $parameters): void {
    // Make audio so a blank parameter, not a miss, is what stops the render
    app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn');

    // Expect nothing rendered
    expect(renderPlayControl($parameters))->toBe('');
})->with([
    'no text' => ['ipa="ʃɪˈvɔːn"'],
    'no ipa' => ['text="Siobhan"'],
    'blank text' => ['text="  " ipa="ʃɪˈvɔːn"'],
    'blank ipa' => ['text="Siobhan" ipa="  "'],
]);

it('renders nothing for audio made under a different voice', function (): void {
    // Make audio under one voice, then ask under another
    app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn');
    Config::set('audio-pronunciation-playback.voice', 'another-voice');
    app()->forgetInstance(Pronunciations::class);

    // Expect no markup
    expect(renderPlayControl('text="Siobhan" ipa="ʃɪˈvɔːn"'))->toBe('');
});

it('names no person or profile in its markup, route or public names', function (): void {
    // Make the audio and render the control
    $audio = app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn');
    $html = renderPlayControl('text="Siobhan" ipa="ʃɪˈvɔːn"');
    $names = $html.route('audio-pronunciation-playback.audio', ['key' => $audio->key]);

    // Expect no word for a person or a profile page
    expect(strtolower($names))->not->toContain('person')
        ->and(strtolower($names))->not->toContain('profile')
        ->and(strtolower($names))->not->toContain('name-');
});

it('serves the cached file with its content type, a long cache lifetime and nosniff', function (): void {
    // Make the audio, then request it by its key
    $audio = app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn');
    $response = $this->get(route('audio-pronunciation-playback.audio', ['key' => $audio->key]));

    // Expect the file's bytes with the headers set
    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('audio/mpeg')
        ->and($response->headers->get('Cache-Control'))->toContain('immutable')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->baseResponse)->toBeInstanceOf(BinaryFileResponse::class)
        ->and($response->baseResponse instanceof BinaryFileResponse ? $response->baseResponse->getFile()->getRealPath() : null)->toBe(realpath($audio->path))
        ->and(file_get_contents($audio->path))->toBe('fake-audio|default|Siobhan|ʃɪˈvɔːn');
});

it('answers 404 for a key that names no file, and for a string that is not a key', function (string $path): void {
    $this->get('/pronunciation-audio/'.$path)->assertNotFound();
})->with([
    'an unknown key' => [str_repeat('a', 64)],
    'a short key' => ['abc'],
    'a path' => ['..%2F..%2F.env'],
]);

it('answers 404 for a key whose file is empty', function (): void {
    // Make the audio, then empty its file
    $audio = app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn');
    file_put_contents($audio->path, '');

    // Expect 404
    $this->get(route('audio-pronunciation-playback.audio', ['key' => $audio->key]))->assertNotFound();
});

it('resolves the engine named in configuration, and reports a name that is not configured only when making', function (): void {
    // Name an engine that is not in `engines`
    Config::set('audio-pronunciation-playback.engine', 'missing');
    app()->forgetInstance(Pronunciations::class);
    $service = app(Pronunciations::class);

    // Expect finding to work, and making to name the engine
    expect($service->find('Siobhan', 'ʃɪˈvɔːn'))->toBeNull()
        ->and(fn () => $service->make('Siobhan', 'ʃɪˈvɔːn'))->toThrow(InvalidArgumentException::class, 'engine `missing` is not in `engines`');
});

it('refuses an engine class that is not a synthesizer', function (): void {
    // Map an engine name to a class that does not implement the contract
    Config::set('audio-pronunciation-playback.engines', ['odd' => stdClass::class]);
    Config::set('audio-pronunciation-playback.engine', 'odd');
    app()->forgetInstance(Pronunciations::class);

    // Expect the refusal to name the class
    expect(fn () => app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn'))
        ->toThrow(InvalidArgumentException::class, 'The audio-pronunciation-playback engine `odd` (stdClass) does not implement '.Synthesizer::class.'.');
});

it('makes nothing when no engine is configured', function (): void {
    // Configure no engine
    Config::set('audio-pronunciation-playback.engine');
    app()->forgetInstance(Pronunciations::class);

    // Expect making to say what to configure
    expect(fn () => app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn'))
        ->toThrow(LogicException::class, 'No speech engine is configured');
});

it('ships the fake engine in the default engines, and no engine by default', function (): void {
    // Read the config file's defaults
    /** @var array{engine: ?string, engines: array<string, class-string>, voice: string, cache_path: string} $defaults */
    $defaults = require dirname(__DIR__, 2).'/config/audio-pronunciation-playback.php';

    // Expect no engine selected, the fake available, and a voice and a cache path set
    expect($defaults['engine'])->toBeNull()
        ->and($defaults['engines'])->toBe(['fake' => FakeSynthesizer::class])
        ->and($defaults['voice'])->not->toBe('')
        ->and($defaults['cache_path'])->not->toBe('');
});

it('refuses a setting that is not a non-empty string', function (): void {
    // Blank the voice
    Config::set('audio-pronunciation-playback.voice', '');
    app()->forgetInstance(Pronunciations::class);

    // Expect the refusal to name the setting
    expect(fn () => app(Pronunciations::class))->toThrow(InvalidArgumentException::class, '`voice` setting');
});

it('renders nothing for a blank parameter even when audio exists for the blank value', function (string $text, string $ipa, string $parameters): void {
    // Make audio for the blank value itself, so only the parameter check can stop the render
    app(Pronunciations::class)->make($text, $ipa);

    // Expect nothing rendered
    expect(renderPlayControl($parameters))->toBe('');
})->with([
    'blank text' => ['', 'ʃɪˈvɔːn', 'text="" ipa="ʃɪˈvɔːn"'],
    'blank ipa' => ['Siobhan', '', 'text="Siobhan" ipa=""'],
]);

it('trims the parameters before looking the audio up', function (): void {
    // Make audio under the trimmed values
    app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn');

    // Expect a player for padded parameters
    expect(renderPlayControl('text="  Siobhan " ipa=" ʃɪˈvɔːn  "'))->toContain('<audio');
});
