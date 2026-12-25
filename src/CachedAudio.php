<?php

declare(strict_types=1);

namespace UAMSWeb\AudioPronunciationPlayback;

/**
 * An audio file in the cache.
 */
final readonly class CachedAudio
{
    /**
     * @param  string  $key  The cache key the file is stored under.
     * @param  string  $path  The file's absolute path.
     * @param  string  $contentType  The file's media type, such as `audio/mpeg`.
     */
    public function __construct(
        public string $key,
        public string $path,
        public string $contentType,
    ) {}
}
