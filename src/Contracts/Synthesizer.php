<?php

declare(strict_types=1);

namespace UAMSWeb\AudioPronunciationPlayback\Contracts;

use UAMSWeb\AudioPronunciationPlayback\SynthesizedAudio;

/**
 * Turns a text and its phonetic form into spoken audio.
 *
 * An engine adapter implements this. The add-on names no engine: it asks the
 * adapter named in configuration, and tests give it a fake.
 */
interface Synthesizer
{
    /**
     * The engine's name, which is part of the cache key, so switching engines
     * never serves one engine's audio for another's.
     *
     * @return non-empty-string The engine name, such as `fake`.
     */
    public function name(): string;

    /**
     * Synthesize the text, spoken as its phonetic form says.
     *
     * @param  string  $text  The text being pronounced.
     * @param  string  $phonetic  The text's IPA transcription, or SSML phoneme markup.
     * @param  string  $voice  The engine's voice name.
     * @return SynthesizedAudio The audio bytes and their content type.
     *
     * @throws \RuntimeException When the engine cannot produce audio.
     */
    public function synthesize(string $text, string $phonetic, string $voice): SynthesizedAudio;
}
