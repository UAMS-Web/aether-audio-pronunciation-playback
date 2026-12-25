<?php

declare(strict_types=1);

namespace UAMSWeb\AudioPronunciationPlayback;

use Closure;
use LogicException;
use UAMSWeb\AudioPronunciationPlayback\Contracts\Synthesizer;

/**
 * Finds or makes the audio for a text and its phonetic form.
 *
 * Finding reads the cache and never calls the engine, so a page request that
 * only plays audio costs one file lookup. Making synthesizes through the
 * configured engine when the cache has no file, and keeps the result.
 */
final readonly class Pronunciations
{
    /**
     * @param  AudioCache  $cache  Where the audio is kept.
     * @param  Closure(): ?Synthesizer  $synthesizer  Builds the configured engine, or returns null when none is configured. It runs only when audio must be made, so a misconfigured engine never breaks a page that only plays cached audio.
     * @param  string  $engine  The configured engine name, which is part of every key; empty when none is configured.
     * @param  string  $voice  The voice name.
     */
    public function __construct(
        private AudioCache $cache,
        private Closure $synthesizer,
        private string $engine,
        private string $voice,
    ) {}

    /**
     * The cache key for a text and its phonetic form under the configured voice and engine.
     *
     * @param  string  $text  The text being pronounced.
     * @param  string  $phonetic  The text's IPA transcription, or SSML phoneme markup.
     * @return string The cache key.
     */
    public function key(string $text, string $phonetic): string
    {
        return AudioCache::key($text, $phonetic, $this->voice, $this->engine);
    }

    /**
     * The cached audio, without calling the engine.
     *
     * @param  string  $text  The text being pronounced.
     * @param  string  $phonetic  The text's IPA transcription, or SSML phoneme markup.
     * @return ?CachedAudio The cached file, or null when there is none.
     */
    public function find(string $text, string $phonetic): ?CachedAudio
    {
        return $this->cache->find($this->key($text, $phonetic));
    }

    /**
     * The audio, synthesized and cached when the cache has none.
     *
     * @param  string  $text  The text being pronounced.
     * @param  string  $phonetic  The text's IPA transcription, or SSML phoneme markup.
     * @return CachedAudio The cached file.
     *
     * @throws LogicException When the cache has no file and no engine is configured.
     * @throws \InvalidArgumentException When the configured engine name is not one of `engines`.
     * @throws \RuntimeException When the engine fails or the file cannot be written.
     */
    public function make(string $text, string $phonetic): CachedAudio
    {
        // Return the cached file when there is one, with no engine call
        $cached = $this->find($text, $phonetic);
        if ($cached instanceof CachedAudio) {
            return $cached;
        }

        // Without an engine there is nothing to synthesize with
        $synthesizer = ($this->synthesizer)();
        if (! $synthesizer instanceof Synthesizer) {
            throw new LogicException('No speech engine is configured: set `engine` in config/audio-pronunciation-playback.php.');
        }

        // Synthesize and keep the result
        return $this->cache->store($this->key($text, $phonetic), $synthesizer->synthesize($text, $phonetic, $this->voice));
    }
}
