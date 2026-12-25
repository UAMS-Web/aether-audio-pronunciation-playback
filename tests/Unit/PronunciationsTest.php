<?php

declare(strict_types=1);

use UAMSWeb\AudioPronunciationPlayback\AudioCache;
use UAMSWeb\AudioPronunciationPlayback\CachedAudio;
use UAMSWeb\AudioPronunciationPlayback\Contracts\Synthesizer;
use UAMSWeb\AudioPronunciationPlayback\Pronunciations;
use UAMSWeb\AudioPronunciationPlayback\SynthesizedAudio;
use UAMSWeb\AudioPronunciationPlayback\Synthesizers\FakeSynthesizer;

/**
 * Making audio synthesizes once and caches; finding never calls the engine.
 *
 * @command  vendor/bin/pest tests/Unit/PronunciationsTest.php
 */
beforeEach(function (): void {
    // Give each test its own directory and a fake engine that counts its calls
    $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'apb-service-'.uniqid('', true);
    $this->engine = new FakeSynthesizer;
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
 * A service over the test's directory and fake engine.
 *
 * @param  string  $voice  The voice name.
 * @param  string  $engineName  The configured engine name.
 * @param  ?Synthesizer  $engine  The engine, or null for none.
 * @return Pronunciations The service.
 */
function pronunciationsFor(string $directory, ?Synthesizer $engine, string $voice = 'voice-a', string $engineName = 'fake'): Pronunciations
{
    return new Pronunciations(new AudioCache($directory), fn (): ?Synthesizer => $engine, $engineName, $voice);
}

it('synthesizes on a miss and hands the engine the text, the IPA and the voice', function (): void {
    // Make audio with nothing cached
    $audio = pronunciationsFor($this->directory, $this->engine)->make('Siobhan', 'ʃɪˈvɔːn');

    // Expect one engine call, and its bytes on disk
    expect($this->engine->calls)->toBe(1)
        ->and(file_get_contents($audio->path))->toBe('fake-audio|voice-a|Siobhan|ʃɪˈvɔːn')
        ->and($audio->contentType)->toBe('audio/mpeg');
});

it('serves a hit from the cache without calling the engine again', function (): void {
    // Make the same audio twice
    $service = pronunciationsFor($this->directory, $this->engine);
    $first = $service->make('Siobhan', 'ʃɪˈvɔːn');
    $second = $service->make('Siobhan', 'ʃɪˈvɔːn');

    // Expect one engine call and one file
    expect($this->engine->calls)->toBe(1)
        ->and($second->path)->toBe($first->path);
});

it('serves a hit to a new service over the same directory, as a later request would', function (): void {
    // Make audio with one service, then ask a second service with a fresh engine
    pronunciationsFor($this->directory, $this->engine)->make('Siobhan', 'ʃɪˈvɔːn');
    $later = new FakeSynthesizer;
    pronunciationsFor($this->directory, $later)->make('Siobhan', 'ʃɪˈvɔːn');

    // Expect the later engine never called
    expect($later->calls)->toBe(0);
});

it('makes new audio when the IPA, the text, the voice or the engine name changes', function (): void {
    // Make audio, then make it again with one part changed each time
    pronunciationsFor($this->directory, $this->engine)->make('Siobhan', 'ʃɪˈvɔːn');
    pronunciationsFor($this->directory, $this->engine)->make('Siobhan', 'ʃɪˈvɔn');
    pronunciationsFor($this->directory, $this->engine)->make('Siobhán', 'ʃɪˈvɔːn');
    pronunciationsFor($this->directory, $this->engine, 'voice-b')->make('Siobhan', 'ʃɪˈvɔːn');
    pronunciationsFor($this->directory, $this->engine, engineName: 'other')->make('Siobhan', 'ʃɪˈvɔːn');

    // Expect five syntheses and five files, and the first input still cached under its own key
    expect($this->engine->calls)->toBe(5)
        ->and(glob($this->directory.DIRECTORY_SEPARATOR.'*'))->toHaveCount(5)
        ->and(pronunciationsFor($this->directory, $this->engine)->find('Siobhan', 'ʃɪˈvɔːn'))->not->toBeNull();
});

it('regenerates an entry that is empty on disk', function (): void {
    // Make audio, then empty its file
    $service = pronunciationsFor($this->directory, $this->engine);
    $audio = $service->make('Siobhan', 'ʃɪˈvɔːn');
    file_put_contents($audio->path, '');

    // Expect find to miss, and make to synthesize again and restore the bytes
    expect($service->find('Siobhan', 'ʃɪˈvɔːn'))->toBeNull();
    $service->make('Siobhan', 'ʃɪˈvɔːn');
    expect($this->engine->calls)->toBe(2)
        ->and(file_get_contents($audio->path))->toBe('fake-audio|voice-a|Siobhan|ʃɪˈvɔːn');
});

it('finds without calling the engine, and finds nothing before audio is made', function (): void {
    // Look up audio that was never made
    $service = pronunciationsFor($this->directory, $this->engine);

    // Expect a miss and no engine call
    expect($service->find('Siobhan', 'ʃɪˈvɔːn'))->toBeNull()
        ->and($this->engine->calls)->toBe(0);
});

it('reports a missing engine only when audio must be made', function (): void {
    // Build a service with no engine
    $service = pronunciationsFor($this->directory, null, engineName: '');

    // Expect finding to work, and making to say what to configure
    expect($service->find('Siobhan', 'ʃɪˈvɔːn'))->toBeNull()
        ->and(fn (): CachedAudio => $service->make('Siobhan', 'ʃɪˈvɔːn'))->toThrow(LogicException::class, 'No speech engine is configured');
});

it('does not call the engine for a cached entry even when no engine is configured', function (): void {
    // Make audio with an engine, then ask a service with none
    pronunciationsFor($this->directory, $this->engine)->make('Siobhan', 'ʃɪˈvɔːn');
    $audio = pronunciationsFor($this->directory, null)->make('Siobhan', 'ʃɪˈvɔːn');

    // Expect the cached file back
    expect($audio->contentType)->toBe('audio/mpeg');
});

it('lets an engine failure through and caches nothing', function (): void {
    // Build an engine that fails
    $failing = new class implements Synthesizer
    {
        public function name(): string
        {
            return 'failing';
        }

        public function synthesize(string $text, string $phonetic, string $voice): SynthesizedAudio
        {
            throw new RuntimeException('the engine is down');
        }
    };

    // Expect the failure to reach the caller, and no file to be left
    expect(fn (): CachedAudio => pronunciationsFor($this->directory, $failing)->make('Siobhan', 'ʃɪˈvɔːn'))
        ->toThrow(RuntimeException::class, 'the engine is down')
        ->and(glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: [])->toBe([]);
});
