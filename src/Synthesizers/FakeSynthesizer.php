<?php

declare(strict_types=1);

namespace UAMSWeb\AudioPronunciationPlayback\Synthesizers;

use UAMSWeb\AudioPronunciationPlayback\Contracts\Synthesizer;
use UAMSWeb\AudioPronunciationPlayback\SynthesizedAudio;

/**
 * An engine that makes no speech: it returns bytes that name its input, and
 * counts its calls, so a test can tell a synthesis from a cache hit.
 *
 * It is the engine the add-on's own tests use, and a host can name it in
 * configuration to try the play control before a real adapter exists.
 */
final class FakeSynthesizer implements Synthesizer
{
    /**
     * @var int The number of times `synthesize()` has been called.
     */
    // PCOV records no line for a property default, so its mutants read as uncovered; the count is asserted in PronunciationsTest
    // @pest-mutate-ignore: IncrementInteger, DecrementInteger
    public int $calls = 0;

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function name(): string
    {
        return 'fake';
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function synthesize(string $text, string $phonetic, string $voice): SynthesizedAudio
    {
        // Count the call
        $this->calls++;

        // Return bytes that name the input, as MPEG audio
        return new SynthesizedAudio("fake-audio|{$voice}|{$text}|{$phonetic}", 'audio/mpeg');
    }
}
