# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-12-11: Started from the add-on template (repository setup)

**Decision.** This repository started from `UAMS-Web/statamic-addon-template` at `541fc6d`. The package is `uams-web/audio-pronunciation-playback` and the namespace is `UAMSWeb\AudioPronunciationPlayback`, the form for an add-on outside the Aether ecosystem. It has no `LICENSE`, and `composer.json` has no `license` field.

**Why.** When the names were chosen the repository was named `audio-pronunciation-playback`, with no `aether-` prefix, so the namespace takes no `Aether` level. The repository has since been renamed `aether-audio-pronunciation-playback`; the package and namespace names did not change. The license waits on the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`.

**Rejected.** An `UAMSWeb\Aether\` namespace: it is for add-ons in the Aether ecosystem. Copying a license from an existing add-on: legal has not decided which license applies.

**Companion.** `UAMS-Web/aether-audio-pronunciation-playback#2`.

## 2026-12-14: Hold `statamic/cms` at 6.43.x (#17)

**Decision.** `composer.lock` returns to `statamic/cms` `v6.43.2`, and `config.audit.ignore` in `composer.json` lists the three advisories that affect it. `.github/dependabot.yml` keeps ignoring `>= 6.44.0`.

**Why.** The hold decided on 2026-12-02 (`UAMS-Web/uams-statamic#1523`) waits on the Statamic Forms 2.0 questions, and the add-on template ignores the same three advisories.

**Rejected.** Lifting the hold here and keeping `6.44.3`, which `UAMS-Web/aether-audio-pronunciation-playback#10` had moved to without weighing the hold.

**Companion.** `UAMS-Web/aether-audio-pronunciation-playback#17`.

## 2026-12-14: Require `statamic/cms` `^6.43.2` (#14)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`, and the lowest-version CI leg tests `6.43.2`.

**Why.** The repository owner decided that every repository raises its floor to `^6.43.2`.

**Rejected.** Keeping `^6.35`.

**Companion.** `UAMS-Web/aether-audio-pronunciation-playback#14`.
