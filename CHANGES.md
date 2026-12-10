# Changelog

All notable changes to **PraisonAI Slot Poll (`mod_praisonslotpoll`)** are documented in this file.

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
