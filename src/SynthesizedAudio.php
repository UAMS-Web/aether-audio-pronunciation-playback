<?php

declare(strict_types=1);

namespace UAMSWeb\AudioPronunciationPlayback;

/**
 * Audio an engine produced: the bytes and their content type.
 */
final readonly class SynthesizedAudio
{
    /**
     * @param  string  $bytes  The encoded audio.
     * @param  string  $contentType  The audio's media type, such as `audio/mpeg`.
     */
    public function __construct(
        public string $bytes,
        public string $contentType,
    ) {}
}
