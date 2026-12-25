<?php

declare(strict_types=1);

use UAMSWeb\AudioPronunciationPlayback\AudioCache;
use UAMSWeb\AudioPronunciationPlayback\CachedAudio;
use UAMSWeb\AudioPronunciationPlayback\SynthesizedAudio;

/**
 * The disk cache keeps one file per key, and treats a missing, empty or
 * unreadable file as a miss.
 *
 * @command  vendor/bin/pest tests/Unit/AudioCacheTest.php
 */
beforeEach(function (): void {
    // Give each test its own directory, so parallel workers never share one
    $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'apb-cache-'.uniqid('', true);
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

it('derives the same key for the same input and a different key when any part changes', function (): void {
    // Derive a key and the keys with one part changed each
    $key = AudioCache::key('Siobhan', 'ʃɪˈvɔːn', 'voice-a', 'engine-a');
    $changed = [
        AudioCache::key('Siobhan!', 'ʃɪˈvɔːn', 'voice-a', 'engine-a'),
        AudioCache::key('Siobhan', 'ʃɪˈvɔːn2', 'voice-a', 'engine-a'),
        AudioCache::key('Siobhan', 'ʃɪˈvɔːn', 'voice-b', 'engine-a'),
        AudioCache::key('Siobhan', 'ʃɪˈvɔːn', 'voice-a', 'engine-b'),
    ];

    // Expect the same input to repeat the key, and each change to move it
    expect(AudioCache::key('Siobhan', 'ʃɪˈvɔːn', 'voice-a', 'engine-a'))->toBe($key)
        ->and(AudioCache::isKey($key))->toBeTrue()
        ->and($changed)->each->not->toBe($key)
        ->and(array_unique($changed))->toHaveCount(4);
});

it('keeps parts apart so two inputs that join to the same string get different keys', function (): void {
    // Move a character across the boundary between two parts
    expect(AudioCache::key('ab', 'c', 'v', 'e'))->not->toBe(AudioCache::key('a', 'bc', 'v', 'e'));
});

it('recognizes a key only when it is 64 lowercase hex characters', function (string $candidate, bool $expected): void {
    expect(AudioCache::isKey($candidate))->toBe($expected);
})->with([
    'a real key' => [str_repeat('a1', 32), true],
    'too short' => [str_repeat('a', 63), false],
    'too long' => [str_repeat('a', 65), false],
    'uppercase' => [str_repeat('A', 64), false],
    'not hex' => [str_repeat('g', 64), false],
    'a path' => ['../'.str_repeat('a', 61), false],
    'a trailing newline' => [str_repeat('a', 64)."\n", false],
    'empty' => ['', false],
]);

it('misses before anything is stored, and hits after', function (): void {
    // Look up a key in a directory that does not exist yet
    $cache = new AudioCache($this->directory);
    $key = AudioCache::key('t', 'p', 'v', 'e');
    expect($cache->find($key))->toBeNull();

    // Store audio under it
    $stored = $cache->store($key, new SynthesizedAudio('bytes', 'audio/mpeg'));

    // Expect the same file back, with its content type
    $found = $cache->find($key);
    expect($found)->not->toBeNull()
        ->and($found?->key)->toBe($key)
        ->and($found?->contentType)->toBe('audio/mpeg')
        ->and($found?->path)->toBe($stored->path)
        ->and(file_get_contents($stored->path))->toBe('bytes');
});

it('stores each content type it knows under its own extension and finds it again', function (string $contentType, string $extension): void {
    // Store audio of this type
    $cache = new AudioCache($this->directory);
    $key = AudioCache::key($contentType, 'p', 'v', 'e');
    $stored = $cache->store($key, new SynthesizedAudio('bytes', $contentType));

    // Expect the extension to follow the type, and the lookup to report the type back
    expect(pathinfo($stored->path, PATHINFO_EXTENSION))->toBe($extension)
        ->and($cache->find($key)?->contentType)->toBe($contentType);
})->with([
    'mp3' => ['audio/mpeg', 'mp3'],
    'ogg' => ['audio/ogg', 'ogg'],
    'wav' => ['audio/wav', 'wav'],
    'webm' => ['audio/webm', 'webm'],
]);

it('treats an empty file as a miss, so the caller regenerates it', function (): void {
    // Leave an empty file where the audio should be
    $cache = new AudioCache($this->directory);
    $key = AudioCache::key('t', 'p', 'v', 'e');
    mkdir($this->directory, 0755, true);
    touch($this->directory.DIRECTORY_SEPARATOR.$key.'.mp3');

    // Expect a miss, not an error
    expect($cache->find($key))->toBeNull();
});

it('treats a directory in the file position as a miss', function (): void {
    // Put a directory where the audio file should be
    $cache = new AudioCache($this->directory);
    $key = AudioCache::key('t', 'p', 'v', 'e');
    mkdir($this->directory.DIRECTORY_SEPARATOR.$key.'.mp3', 0755, true);

    // Expect a miss, not an error
    expect($cache->find($key))->toBeNull();

    // Remove the directory so the cleanup can empty the cache directory
    rmdir($this->directory.DIRECTORY_SEPARATOR.$key.'.mp3');
});

it('finds nothing for a string that is not a key, so a lookup cannot leave the directory', function (): void {
    // Plant a file one level above the cache directory
    $cache = new AudioCache($this->directory);
    mkdir($this->directory, 0755, true);

    // Expect a path-shaped key to find nothing, whatever is on disk
    expect($cache->find('../escape'))->toBeNull();
});

it('replaces the file when the same key is stored again', function (): void {
    // Store, then store different bytes under the same key
    $cache = new AudioCache($this->directory);
    $key = AudioCache::key('t', 'p', 'v', 'e');
    $cache->store($key, new SynthesizedAudio('first', 'audio/mpeg'));
    $second = $cache->store($key, new SynthesizedAudio('second', 'audio/mpeg'));

    // Expect the new bytes, and no temporary file left behind
    expect(file_get_contents($second->path))->toBe('second')
        ->and(glob($this->directory.DIRECTORY_SEPARATOR.'*'))->toHaveCount(1);
});

it('refuses audio it cannot store', function (string $key, string $bytes, string $contentType, string $message): void {
    // Expect the store to refuse, naming the cause
    expect(fn (): CachedAudio => new AudioCache($this->directory)->store($key, new SynthesizedAudio($bytes, $contentType)))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a malformed key' => ['not-a-key', 'bytes', 'audio/mpeg', 'must be 64 lowercase hex'],
    'empty audio' => [str_repeat('a', 64), '', 'audio/mpeg', 'is empty'],
    'an unknown content type' => [str_repeat('a', 64), 'bytes', 'text/html', 'text/html is not one the cache stores'],
]);

it('reports a directory it cannot create', function (): void {
    // Make a file where the cache directory should be
    $blocker = sys_get_temp_dir().DIRECTORY_SEPARATOR.'apb-blocker-'.uniqid('', true);
    touch($blocker);

    // Expect the store to say the directory cannot be created
    try {
        expect(fn (): CachedAudio => new AudioCache($blocker.DIRECTORY_SEPARATOR.'inside')->store(str_repeat('a', 64), new SynthesizedAudio('b', 'audio/mpeg')))
            ->toThrow(RuntimeException::class, 'cannot be created');
    } finally {
        unlink($blocker);
    }
});

it('derives a key that matches an independently written hash, with accented text kept as written', function (): void {
    // Hash the JSON list by hand, with the characters unescaped
    $expected = hash('sha256', '["Siobhán","ʃ","default","fake"]');

    // Expect the same key
    expect(AudioCache::key('Siobhán', 'ʃ', 'default', 'fake'))->toBe($expected);
});

it('finds nothing for a path that climbs out of the directory, even when a file is there', function (): void {
    // Put a readable file beside the cache directory
    mkdir($this->directory);
    $outside = $this->directory.DIRECTORY_SEPARATOR.'escape.mp3';
    file_put_contents($outside, 'secret');
    mkdir($this->directory.DIRECTORY_SEPARATOR.'cache');

    // Expect the lookup to refuse the path and not return the file
    try {
        expect(new AudioCache($this->directory.DIRECTORY_SEPARATOR.'cache')->find('../escape'))->toBeNull();
    } finally {
        rmdir($this->directory.DIRECTORY_SEPARATOR.'cache');
    }
});

it('finds a file of a single byte', function (): void {
    // Store the smallest audio the cache accepts
    $cache = new AudioCache($this->directory);
    $key = str_repeat('c', 64);
    $cache->store($key, new SynthesizedAudio('x', 'audio/mpeg'));

    // Expect a hit
    expect($cache->find($key))->toBeInstanceOf(CachedAudio::class);
});

it('names every content type it stores when it refuses another', function (): void {
    // Expect the whole message, with the list of types
    expect(fn (): CachedAudio => new AudioCache($this->directory)->store(str_repeat('a', 64), new SynthesizedAudio('b', 'text/html')))
        ->toThrow(InvalidArgumentException::class, 'The content type text/html is not one the cache stores: audio/mpeg, audio/ogg, audio/wav, audio/webm.');
});

it('creates a directory several levels deep, and creates it readable by others', function (): void {
    // Create with no umask so the requested mode shows
    $previous = umask(0);
    $deep = $this->directory.DIRECTORY_SEPARATOR.'a'.DIRECTORY_SEPARATOR.'b';

    try {
        $stored = new AudioCache($deep)->store(str_repeat('d', 64), new SynthesizedAudio('bytes', 'audio/ogg'));
    } finally {
        umask($previous);
    }

    // Expect the file in place and, off Windows, the mode asked for
    expect(is_file($stored->path))->toBeTrue()
        ->and(PHP_OS_FAMILY === 'Windows' || (fileperms($deep) & 0777) === 0755)->toBeTrue();

    // Remove the nested directories
    unlink($stored->path);
    rmdir($deep);
    rmdir($this->directory.DIRECTORY_SEPARATOR.'a');
});

it('reports a file it cannot write when the directory refuses new files', function (): void {
    // Make a directory that exists and takes no new file
    mkdir($this->directory);
    chmod($this->directory, 0555);

    // A platform or user that ignores the mode (Windows, root) cannot make the write fail, so stop there
    $probe = $this->directory.DIRECTORY_SEPARATOR.'probe';
    if (@file_put_contents($probe, 'x') !== false) {
        unlink($probe);
        chmod($this->directory, 0755);
        expect(is_file($probe))->toBeFalse();

        return;
    }

    // Expect a RuntimeException naming the write, and no file left behind
    try {
        expect(fn (): CachedAudio => new AudioCache($this->directory)->store(str_repeat('e', 64), new SynthesizedAudio('b', 'audio/mpeg')))
            ->toThrow(RuntimeException::class, 'cannot be written');
    } finally {
        chmod($this->directory, 0755);
    }
});

it('removes its temporary file and says so when the final name is taken by a directory', function (): void {
    // Put a directory where the audio file would go
    mkdir($this->directory);
    $key = str_repeat('f', 64);
    mkdir($this->directory.DIRECTORY_SEPARATOR.$key.'.mp3');

    // Expect the failure to be reported
    try {
        expect(fn (): CachedAudio => new AudioCache($this->directory)->store($key, new SynthesizedAudio('b', 'audio/mpeg')))
            ->toThrow(RuntimeException::class, 'cannot be put in place')
            ->and(glob($this->directory.DIRECTORY_SEPARATOR.'*.tmp'))->toBe([]);
    } finally {
        rmdir($this->directory.DIRECTORY_SEPARATOR.$key.'.mp3');
    }
});
