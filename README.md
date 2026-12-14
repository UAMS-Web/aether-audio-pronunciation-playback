# Audio Pronunciation Playback

A Statamic add-on that plays a recording of how a person's name is pronounced, from a control on their profile page. The recording is synthesized once from the person's IPA transcription and cached.

The add-on is at its start: the repository holds the template's scaffold and no feature code yet. The feature is tracked in [`UAMS-Web/aether-audio-pronunciation-playback#1`](https://github.com/UAMS-Web/aether-audio-pronunciation-playback/issues/1).

## Requirements

This add-on needs PHP 8.4 or later and Statamic 6.43.2 or later, matching `composer.json`.

## Installation

```bash
composer require uams-web/audio-pronunciation-playback
```

## Development

Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md).

The gate is `composer ci`, and the script tests are `npm run test:scripts`. Run `composer install` before `npm ci`, because `@statamic/cms` is a `file:` link into `vendor/`.
