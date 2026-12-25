<?php

declare(strict_types=1);

namespace UAMSWeb\AudioPronunciationPlayback\Tags;

use Illuminate\Support\Facades\View;
use Statamic\Tags\Tags;
use UAMSWeb\AudioPronunciationPlayback\Pronunciations;

/**
 * The play control: `{{ pronunciation_playback text="Siobhan" ipa="ʃɪˈvɔːn" }}`.
 *
 * It renders a native audio player for the cached recording of the text spoken
 * as the IPA says, and nothing when there is no recording. It never calls the
 * speech engine, so a page request costs one file lookup.
 */
final class PronunciationPlayback extends Tags
{
    /**
     * @var string The tag's handle in Antlers.
     */
    protected static $handle = 'pronunciation_playback';

    /**
     * Render the control, or nothing.
     *
     * Parameters: `text` and `ipa` (both required), and `label` (the player's
     * accessible name; defaults to `Pronunciation of <text>`).
     *
     * @return string The control's markup, or an empty string when a parameter is blank or no audio is cached.
     */
    public function index(): string
    {
        // Read the input the host gave
        $text = $this->parameter('text');
        $ipa = $this->parameter('ipa');

        // Render nothing without both
        if ($text === '' || $ipa === '') {
            return '';
        }

        // Render nothing until the audio exists
        $audio = app(Pronunciations::class)->find($text, $ipa);
        if ($audio === null) {
            return '';
        }

        // Render the player from the add-on's own view file, which needs no host view lookup
        return View::file(dirname(__DIR__, 2).'/resources/views/play.blade.php', [
            'url' => route('audio-pronunciation-playback.audio', ['key' => $audio->key]),
            'type' => $audio->contentType,
            'label' => $this->parameter('label') ?: "Pronunciation of {$text}",
        ])->render();
    }

    /**
     * A string parameter, trimmed, or an empty string when it is absent or not a string.
     *
     * @param  string  $name  The parameter's name.
     * @return string The trimmed value.
     */
    private function parameter(string $name): string
    {
        $value = $this->params->get($name);

        return is_string($value) ? trim($value) : '';
    }
}
