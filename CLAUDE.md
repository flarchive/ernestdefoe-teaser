# Teaser (ernestdefoe/teaser)

Flarum 2 extension, id `ernestdefoe-teaser`, namespace `ErnestDefoe\Teaser\`. MIT.

## What this extension is

Premium tags without a paywall. Discussions in a premium tag stay in every list, title included.
Everyone outside a hand-assigned Premium group (guests and search engines alike, no crawler branch)
gets only the first 2–5 lines of the first post, fading into an editable box (heading, message,
check-mark bullets, a main and an optional second button, separate guest and member copy). No
replies, no replying. Admins, the group and `teaser.bypass` (moderators, by migration) see all.

Started by Karl (Link Robins) as `linkrobins/lr-teaser` for a customer; Ernest took it over and
renamed it here with Karl's OK (2026-12-07). The private Forgejo repo `linkrobins/lr-teaser` is
the old home; this repo carries its history.

The hiding is server-side and allow-listed: post visibility scope, Formatter render hook, an API
middleware allow-list, page-head scrub, notification filter, a realtime decorator and a forceDeny
reply policy. README "Does the content leak?" lists every path. Keep the leak tests green.

## Workflow

- Push to Forgejo (origin); CI runs every lane. No GitHub mirror (GH_REPO) until the first release,
  which Ernest approves after testing on dev. Commit subjects `feat:` / `fix:`.
- Local checks: `composer test:unit`, `DB_DRIVER=sqlite composer test:setup && composer test:integration`,
  `composer analyse:phpstan`, and in `js/`: `npm run check-typings && npm run format-check && npm run build`.
- Before the first release: `ship-check` and `pre-floxum`.
- Rules and traps: `~/claude-memory/rules.md`.
