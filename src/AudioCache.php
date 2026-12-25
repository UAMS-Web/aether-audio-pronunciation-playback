<?php

declare(strict_types=1);

namespace UAMSWeb\AudioPronunciationPlayback;

use InvalidArgumentException;
use RuntimeException;

/**
 * Audio files on disk, one per key.
 *
 * The key is a hash of everything that decides what the audio sounds like (the
 * text, its phonetic form, the voice and the engine), so a changed pronunciation
 * is a new file and an unchanged one is never synthesized twice. A file that is
 * missing, unreadable or empty counts as a miss, so the caller regenerates it.
 */
final class AudioCache
{
    /**
     * The file extension for each content type the cache stores.
     *
     * @var array<string, string>
     */
    public const array EXTENSIONS = [
        'audio/mpeg' => 'mp3',
        'audio/ogg' => 'ogg',
        'audio/wav' => 'wav',
        'audio/webm' => 'webm',
    ];

    /**
     * @param  string  $directory  The directory the files are kept in; created on the first write.
     */
    public function __construct(private readonly string $directory) {}

    /**
     * The key for an input, a 64-character lowercase hex SHA-256.
     *
     * @param  string  $text  The text being pronounced.
     * @param  string  $phonetic  The text's IPA transcription, or SSML phoneme markup.
     * @param  string  $voice  The voice name.
     * @param  string  $engine  The engine name.
     * @return string The cache key.
     */
    public static function key(string $text, string $phonetic, string $voice, string $engine): string
    {
        // Hash the parts as a JSON list, so no separator can make two inputs collide
        return hash('sha256', json_encode([$text, $phonetic, $voice, $engine], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Whether a string is shaped like a key.
     *
     * @param  string  $key  The string to check.
     * @return bool True for 64 lowercase hex characters.
     */
    public static function isKey(string $key): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/', $key) === 1;
    }

    /**
     * The cached file for a key, if one is there and readable.
     *
     * @param  string  $key  The cache key.
     * @return ?CachedAudio The file, or null when there is none, or it is unreadable or empty.
     */
    public function find(string $key): ?CachedAudio
    {
        // A string that is not a key names no file, so it cannot reach outside the directory
        if (! self::isKey($key)) {
            return null;
        }

        // Look for the key under each extension the cache writes
        foreach (self::EXTENSIONS as $contentType => $extension) {
            $path = $this->pathFor($key, $extension);

            // An empty or unreadable file is a miss, not an error
            if (is_file($path) && is_readable($path) && filesize($path) > 0) {
                return new CachedAudio($key, $path, $contentType);
            }
        }

        return null;
    }

    /**
     * Write audio under a key.
     *
     * The file is written beside its final name and renamed into place, so a
     * reader never sees half a file.
     *
     * @param  string  $key  The cache key.
     * @param  SynthesizedAudio  $audio  The audio to keep.
     * @return CachedAudio The stored file.
     *
     * @throws InvalidArgumentException When the key is malformed, the audio is empty or its content type is not one the cache stores.
     * @throws RuntimeException When the directory or file cannot be written.
     */
    public function store(string $key, SynthesizedAudio $audio): CachedAudio
    {
        // Refuse a key that is not a key, empty audio and a content type with no extension
        if (! self::isKey($key)) {
            throw new InvalidArgumentException('The cache key must be 64 lowercase hex characters.');
        }
        if ($audio->bytes === '') {
            throw new InvalidArgumentException('The audio to cache is empty.');
        }
        $extension = self::EXTENSIONS[$audio->contentType] ?? null;
        if ($extension === null) {
            throw new InvalidArgumentException("The content type {$audio->contentType} is not one the cache stores: ".implode(', ', array_keys(self::EXTENSIONS)).'.');
        }

        // Create the directory on the first write. The failing calls below return false and are
        // checked, so their PHP warnings are silenced: under Laravel a warning becomes an
        // ErrorException, which would replace the RuntimeException this method documents.
        if (! is_dir($this->directory)) {
            // A concurrent writer may create the directory between the check and the call, which is not a failure.
            // Treating that race as one is the only difference the `||` mutant makes, and no test can force it.
            // @pest-mutate-ignore: BooleanAndToBooleanOr
            if (! @mkdir($this->directory, 0755, true) && ! is_dir($this->directory)) {
                throw new RuntimeException("The audio cache directory {$this->directory} cannot be created.");
            }
        }

        // Write to a temporary name, then rename into place
        $path = $this->pathFor($key, $extension);
        // @pest-mutate-ignore: IncrementInteger, DecrementInteger
        $temporary = sprintf('%s.%s.tmp', $path, bin2hex(random_bytes(6)));
        if (@file_put_contents($temporary, $audio->bytes) === false) {
            throw new RuntimeException("The audio cache file {$temporary} cannot be written.");
        }
        if (! @rename($temporary, $path)) {
            unlink($temporary);
            throw new RuntimeException("The audio cache file {$path} cannot be put in place.");
        }

        return new CachedAudio($key, $path, $audio->contentType);
    }

    /**
     * The file name for a key and an extension, inside the cache directory.
     *
     * @param  string  $key  The cache key.
     * @param  string  $extension  The file extension, without a dot.
     * @return string The path.
     */
    private function pathFor(string $key, string $extension): string
    {
        // Built with `sprintf`, so no mutant can turn the path into a relative one and write outside the directory
        return sprintf('%s%s%s.%s', $this->directory, DIRECTORY_SEPARATOR, $key, $extension);
    }
}
