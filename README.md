# Audio Pronunciation Playback

A Statamic add-on that plays a recording of how a word or name is pronounced. The host gives the add-on a text and its IPA transcription, and the add-on synthesizes the recording once through a speech engine, keeps it on disk, and renders a play control for it. The text can be anything with a known pronunciation: a person's name on their profile page is the first example, and a place, a department or a program works the same way.

The add-on holds the play control, the disk cache, the configuration and the contract a speech engine implements. It ships no engine: choosing one is tracked in [`UAMS-Web/aether-audio-pronunciation-playback#34`](https://github.com/UAMS-Web/aether-audio-pronunciation-playback/issues/34), and its adapter in [`UAMS-Web/aether-audio-pronunciation-playback#35`](https://github.com/UAMS-Web/aether-audio-pronunciation-playback/issues/35). The feature as a whole is tracked in [`UAMS-Web/aether-audio-pronunciation-playback#1`](https://github.com/UAMS-Web/aether-audio-pronunciation-playback/issues/1).

## Requirements

This add-on needs PHP 8.4 or later and Statamic 6.43.2 or later, matching `composer.json`.

## Installation

```bash
composer require uams-web/audio-pronunciation-playback
```

## Usage

Place the control in a template, giving it the text and its IPA:

```antlers
{{ pronunciation_playback text="Siobhan" ipa="ʃɪˈvɔːn" }}
```

It renders a native audio player that loads nothing until played, and renders nothing at all when no recording is cached for that text, IPA, voice and engine. It never calls the speech engine, so a page request costs one file lookup. An optional `label` parameter sets the player's accessible name, which defaults to `Pronunciation of <text>`.

Recordings are made ahead of the page request, not during it. From code, ask the service to make one (a host does this when it saves the text or its IPA):

```php
use UAMSWeb\AudioPronunciationPlayback\Pronunciations;

app(Pronunciations::class)->make('Siobhan', 'ʃɪˈvɔːn');
```

`make()` returns the cached file when there is one, and otherwise synthesizes through the configured engine and keeps the result. A changed text, IPA, voice or engine is a new recording, and an unchanged one is never synthesized twice. A cached file that is missing, empty or unreadable is made again.

Recordings are served from `pronunciation-audio/<key>`, where the key is a SHA-256 of the inputs. The route answers `404` for any other path.

## Configuration

Publish the config file with `php artisan vendor:publish --tag=audio-pronunciation-playback-config`. Every setting has a default that is safe to leave unset:

| Setting | Default | Meaning |
| --- | --- | --- |
| `engine` | `null` | The engine that makes recordings, a name from `engines`. With `null`, the control plays recordings that are already cached and `make()` throws. |
| `engines` | `fake` | Engine names mapped to classes that implement the `Synthesizer` contract. An adapter package adds its own entry. |
| `voice` | `default` | The voice the engine speaks with, in the engine's own terms. |
| `cache_path` | `storage/app/pronunciation-audio` | The directory the recordings are kept in. Recordings are public once the control renders them. |

The `fake` engine makes placeholder bytes, not speech, so a host can try the control before a real engine exists.

## Writing an engine adapter

An adapter implements `UAMSWeb\AudioPronunciationPlayback\Contracts\Synthesizer`: a `name()`, which is part of every cache key, and `synthesize($text, $phonetic, $voice)`, which returns a `SynthesizedAudio` of the audio bytes and a content type. The cache stores `audio/mpeg`, `audio/ogg`, `audio/wav` and `audio/webm`. The adapter throws a `RuntimeException` when it cannot produce audio, and the add-on caches nothing for that call.

## Development

Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md).

The gate is `composer ci`, and the script tests are `npm run test:scripts`. Run `composer install` before `npm ci`, because `@statamic/cms` is a `file:` link into `vendor/`.
