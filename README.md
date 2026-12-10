# PraisonAI Slot Poll (`mod_praisonslotpoll`)

A modern, accessible Moodle activity module for scheduling group sessions, office hours, tutorials, vivas, and team meetings via time-slot availability polls — built for **Moodle 4.5 LTS through Moodle 5.3 LTS** and **PHP 8.1–8.4**.

## Key Features

- **Time-slot availability voting**: Teachers define candidate date/time slots (with optional labels, locations, and per-slot capacity limits); students vote for one or multiple slots and can retract votes while open.
- **Timezone-aware formatting**: Every time slot is stored as a UTC Unix timestamp and displayed in each user's configured Moodle timezone.
- **Group isolation**: Full support for `NOGROUPS`, `SEPARATEGROUPS`, and `VISIBLEGROUPS` across voting, results, reports, exports, and notifications.
- **One-click slot confirmation**: Confirm the winning slot with an optional note, automatically create or update a Moodle course/group calendar event, and dispatch idempotent notifications via Moodle Messaging (`popup` and `email`) using adhoc background tasks.
- **Reopen & safe slot editing**: Reopen a confirmed poll cleanly (removing the linked calendar event) and protect voted/confirmed slots from silent timestamp edits while allowing soft-archiving.
- **Calendar & iCalendar (`.ics`) export**: Native Moodle Calendar integration plus RFC 5545 `.ics` download for the confirmed session.
- **Safe CSV / Dataformat export**: Export participant availability matrices with automatic CSV formula neutralization (`=`, `+`, `-`, `@`, `\t`, `\r`).
- **Activity completion & important dates**: Custom completion rule ("Vote in this slot poll") and Moodle Activity Dates API integration.
- **Optional Moodle Core AI integration**: Uses Moodle's native `\core_ai\manager` (when enabled and accepted by the user) to draft confirmation notes or summarize anonymous availability counts without sending student PII.
- **GDPR Privacy API & Backup/Restore 2**: Complete personal data export/deletion and Moodle 2 course backup/restore support.

## Requirements

- Moodle **4.5 LTS** (`2024100700`) through **5.3 LTS** (`503`)
- PHP **8.1**, **8.2**, **8.3**, or **8.4**

## Installation

### From ZIP / Moodle Plugins Directory

1. Download the release archive (`praisonslotpoll.zip`).
2. In Moodle, navigate to **Site administration → Plugins → Install plugins** and upload the ZIP, or extract it to `<moodle-webroot>/mod/praisonslotpoll` (`public/mod/praisonslotpoll` on Moodle 5.1+).
3. Visit **Site administration → Notifications** (or run `php admin/cli/upgrade.php --non-interactive`) to complete installation.

### Via Composer (Moodle 5.2+)

```bash
composer require praisonai/moodle-mod_praisonslotpoll
```

## License

Copyright (c) 2026 Mervin Praison.

Licensed under the [GNU General Public License v3.0 or later](LICENSE).
