<?php

declare(strict_types=1);

namespace UAMSWeb\AudioPronunciationPlayback\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UAMSWeb\AudioPronunciationPlayback\AudioCache;
use UAMSWeb\AudioPronunciationPlayback\CachedAudio;

/**
 * Serves a cached recording by its key.
 */
final class AudioController
{
    /**
     * Stream the file, or answer 404 when the key names none.
     *
     * The key is a hash of its content's inputs, so the file under it never
     * changes and browsers may keep it for good.
     *
     * @param  AudioCache  $cache  The audio cache.
     * @param  string  $key  The cache key from the URL.
     * @return BinaryFileResponse The audio file.
     */
    public function __invoke(AudioCache $cache, string $key): BinaryFileResponse
    {
        // Answer 404 when no readable file is cached under the key
        $audio = $cache->find($key);
        abort_if(! $audio instanceof CachedAudio, 404);

        // Stream the file as an immutable asset
        return response()->file($audio->path, [
            'Content-Type' => $audio->contentType,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
