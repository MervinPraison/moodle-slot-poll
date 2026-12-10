# AGENTS.md — PraisonAI Slot Poll (`mod_praisonslotpoll`)

## Overview
- **Frankenstyle Component:** `mod_praisonslotpoll` (type: `mod`, name: `praisonslotpoll`)
- **GitHub Repo:** `{{GITHUB_REPO}}` (branch: `{{BRANCH}}`)
- **Moodle Support:** `{{SUPPORTED_RANGE}}` (`$plugin->requires = {{REQUIRES}}`)
- **Protected XMLDB Tables:** `{{PROTECTED_TABLES}}`

## Version Single Source of Truth
Keep all three aligned before creating annotated tag `vX.Y.Z`:
1. `version.php` `$plugin->version` (strictly increasing `YYYYMMDDXX`)
2. `version.php` `$plugin->release` (`X.Y.Z`)
3. `CHANGES.md` matching `## vX.Y.Z` (or `## X.Y.Z`) section

## Moodle Quality & Security Rules
- Every non-entry PHP file must begin with `defined('MOODLE_INTERNAL') || die();`
- Never include closing `?>` PHP tags in pure PHP files
- Follow strict Frankenstyle naming (`mod_praisonslotpoll`), `<= 20`-char `mod_*` cap, and `<= 28`-char XMLDB table names
- Always use `require_login()`, `require_capability()`, `require_sesskey()`, `required_param()`/`optional_param()`, and Moodle's `$DB` DML API (never raw SQL string interpolation)
- Maintain GDPR Privacy API (`classes/privacy/provider.php`), Backup/Restore 2 (`backup/moodle2/`), and XMLDB (`db/install.xml` + `db/upgrade.php` savepoints)
- Support both Moodle 4.5 LTS (flat webroot) and Moodle 5.1–5.3+ (`/public/` webroot)
- Never mutate `version.php` inside CI workflows

## Local Audit & Release Commands
From the `moodle-plugins` control-plane root:
```bash
python3 scripts/audit.py --plugin mod_praisonslotpoll --moodle-cs --phpcompat
./scripts/package-dry-run.sh mod_praisonslotpoll
```
From this plugin directory:
```bash
./release.sh --dry-run
./release.sh
```
Pushing annotated tag `vX.Y.Z` triggers GitHub Actions `release.yml` to verify version parity, build a clean `git archive` ZIP (`praisonslotpoll-vX.Y.Z.zip`), publish the GitHub Release, and optionally publish to the Moodle Plugins Directory when `MOODLE_MARKETPLACE_TOKEN` is configured.
