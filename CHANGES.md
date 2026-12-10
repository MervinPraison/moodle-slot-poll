# Changelog

All notable changes to **PraisonAI Slot Poll (`mod_praisonslotpoll`)** are documented in this file.

## [2.0.2] - 2026-12-10

### Fixed
- Removed redundant manual activity intro rendering from `view_page` so Moodle 4.5–5.3 `activity_header` no longer displays the poll description twice.

### Changed
- Simplified public repository URL to `https://github.com/MervinPraison/moodle-slot-poll` and Composer package name to `praisonai/moodle-slot-poll` with explicit `extra.installer-name = "praisonslotpoll"` for `moodle/composer-installer`.

## [2.0.1] - 2026-12-10

### Security
- Enforced strict group authorization in `manager::confirm_slot()` and `manager::reopen_poll()`, rejecting negative group IDs, validating `SEPARATEGROUPS` membership, and scoping group-only slot confirmations so they never broadcast across the whole course.
- Added `manager::can_user_see_confirmed_slot()` and enforced `SEPARATEGROUPS` visibility across iCalendar (`.ics`) exports, Activity Dates API (`dates`), and activity rendering.
- Added `manager::can_user_vote_in_group()` to require group membership for group-scoped voting (including `VISIBLEGROUPS`) and prevent cross-group capacity bypasses on global options.
- Hardened `ai_helper::draft_confirmation_note()` and `ai_helper::summarize_availability()` with poll-state checks, group authorization, option-group scoping, and group-filtered tallies.
- Hardened Moodle Calendar callbacks (`mod_praisonslotpoll_core_calendar_is_event_visible` and `mod_praisonslotpoll_core_calendar_provide_event_action`) with `mod_praisonslotpoll:view` capability checks, `SEPARATEGROUPS` enforcement, completion-expected filtering, and group-aware action URLs.
- Fixed GDPR Privacy API handling and backup/restore PII hygiene so backups without user data omit `confirmedby` annotations and restores without user data clear confirmation metadata and skip archived slots.
- Added Unicode (`/u`) flag to CSV formula-injection neutralization (`neutralize_csv_cell()`).

### Fixed
- Prevented fatal exceptions on stale or manually deleted calendar events by verifying `{event}` ownership before calling `\calendar_event::load()` across `manager` and `lib.php`.
- Preserved slot `groupid` on form edits via hidden `optiongroupid`, froze and protected confirmed slots against deletion/disabling in `mod_form` and `sync_options()`, validated timestamps, field lengths (255 chars), and capacity reductions below current votes, wrapped `praisonslotpoll_update_instance()` in a delegated transaction, and refreshed linked calendar events on edit.
- Scoped vote diffs in `cast_votes()` to active group-visible options so archived or other-group votes are never wiped, hardened empty-selection handling, added per-`(poll, user)` locking to prevent double-submit races, and excluded deleted users from vote tallies.
- Guarded `send_confirmation_notifications` against stale queued confirmations using `timeconfirmed` and filtered course-wide recipients to `$cm->groupingid` when a grouping is configured.
- Improved WCAG 2.1 AA accessibility across views, forms, and templates.

### Changed
- Updated `composer.json` to require `"php": ">=8.1"` and `"moodle/composer-installer": "*"`, removed legacy `composer/installers`, and added `support` issue/source metadata.

## [2.0.0] - 2026-12-10

### Added
- Full Moodle 4.5 LTS – 5.3 LTS (`[405, 503]`) and PHP 8.1 – 8.4 compatibility, including Moodle 5.1+ `/public/` webroot support.
- Four-table XMLDB schema (`praisonslotpoll`, `praisonslotpoll_options`, `praisonslotpoll_votes`, `praisonslotpoll_notifs`) with idempotent notification tracking and soft-archiving for voted slots.
- Multi-slot and single-slot availability voting with transactional concurrency locking for per-slot capacity limits and vote retraction.
- Group-aware (`NOGROUPS`, `SEPARATEGROUPS`, `VISIBLEGROUPS`) voting, results, reports, exports, and notifications.
- Teacher slot confirmation with optional Moodle Calendar event creation/updates, adhoc notification delivery (`slotconfirmed`), poll reopening, and RFC 5545 `.ics` export.
- CSV formula neutralization on exported availability reports.
- Optional Moodle Core AI (`\core_ai\manager`) helper for drafting confirmation notes and summarizing anonymous availability counts without exposing student PII.
- Custom completion rule (`completionvote`), Activity Dates API (`\mod_praisonslotpoll\dates`), Course Reset support, and comprehensive Moodle Events.
- Composer `moodle-mod` package metadata (`composer.json`) and clean `git archive` packaging rules (`.gitattributes`).
