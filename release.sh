#!/usr/bin/env bash
# Hardened unified Moodle plugin release script.
# Validates version.php, CHANGES.md, noreply git email, clean working tree,
# PHP syntax lint, and clean `git archive` packaging, then creates annotated
# tag vX.Y.Z and pushes branch + tag so GitHub Actions release.yml builds and
# publishes the clean ZIP to GitHub Releases (and optionally Moodle Plugins Directory).

set -euo pipefail

DRY_RUN=false
if [[ "${1:-}" == "--dry-run" ]]; then
  DRY_RUN=true
fi

PHP_BIN="${PHP_BIN:-/opt/homebrew/opt/php@8.3/bin/php}"
if [[ ! -x "$PHP_BIN" ]]; then
  PHP_BIN="$(command -v php)"
fi

if [[ ! -f "version.php" ]]; then
  echo "ERROR: version.php not found in $(pwd)" >&2
  exit 1
fi

if [[ ! -f ".gitattributes" ]]; then
  echo "ERROR: .gitattributes missing — refusing to release without export-ignore packaging rules." >&2
  exit 1
fi

if [[ ! -f "CHANGES.md" ]]; then
  echo "ERROR: CHANGES.md missing — document release changes before tagging." >&2
  exit 1
fi

# 1. Privacy email guard
GIT_EMAIL="$(git config user.email || true)"
if [[ "$GIT_EMAIL" != *"@users.noreply.github.com" ]]; then
  echo "ERROR: git user.email is '$GIT_EMAIL'. Set repo-local noreply email first:" >&2
  echo "  git config --local user.email 'mervinpraison@users.noreply.github.com'" >&2
  exit 1
fi

# 2. Extract and validate version.php metadata
META_JSON="$("$PHP_BIN" -r '
define("MOODLE_INTERNAL", true);
define("MATURITY_ALPHA", 50);
define("MATURITY_BETA", 100);
define("MATURITY_RC", 150);
define("MATURITY_STABLE", 200);
$plugin = new stdClass();
require "version.php";
echo json_encode([
    "component" => $plugin->component ?? "",
    "version"   => (string)($plugin->version ?? ""),
    "requires"  => (string)($plugin->requires ?? ""),
    "release"   => (string)($plugin->release ?? ""),
]);
')"

COMPONENT="$(python3 -c 'import json,sys; print(json.loads(sys.argv[1])["component"])' "$META_JSON")"
PLUGIN_VERSION="$(python3 -c 'import json,sys; print(json.loads(sys.argv[1])["version"])' "$META_JSON")"
RELEASE="$(python3 -c 'import json,sys; print(json.loads(sys.argv[1])["release"])' "$META_JSON")"

if [[ ! "$COMPONENT" =~ ^([a-z][a-z0-9]*)_([a-z][a-z0-9]*)$ ]]; then
  echo "ERROR: Invalid Frankenstyle component '$COMPONENT' in version.php." >&2
  exit 1
fi
PLUGIN_TYPE="${BASH_REMATCH[1]}"
PLUGIN_NAME="${BASH_REMATCH[2]}"

if [[ "$PLUGIN_TYPE" == "mod" && "${#PLUGIN_NAME}" -gt 20 ]]; then
  echo "ERROR: mod_* plugin name '$PLUGIN_NAME' exceeds 20-character cap (${#PLUGIN_NAME} chars)." >&2
  exit 1
fi

if [[ ! "$PLUGIN_VERSION" =~ ^[0-9]{10}(\.[0-9]+)?$ ]]; then
  echo "ERROR: \$plugin->version '$PLUGIN_VERSION' must follow YYYYMMDDXX format." >&2
  exit 1
fi

# Normalize release (strip optional leading v)
SEMVER="${RELEASE#v}"
if [[ ! "$SEMVER" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  echo "ERROR: \$plugin->release '$RELEASE' must be strict 3-segment semver (X.Y.Z or vX.Y.Z)." >&2
  exit 1
fi

if ! grep -qE "^##[[:space:]]+\[?v?${SEMVER}\]?([^0-9]|$)" CHANGES.md; then
  echo "ERROR: Missing '## [${SEMVER}]' (or '## v${SEMVER}') entry in CHANGES.md." >&2
  exit 1
fi

# 3. Clean working tree & branch check
BRANCH="$(git rev-parse --abbrev-ref HEAD)"
if [[ "$BRANCH" != "main" && "$BRANCH" != "master" ]]; then
  echo "ERROR: Must release from main/master (currently on '$BRANCH')." >&2
  exit 1
fi

if [[ -n "$(git status --porcelain)" ]]; then
  echo "ERROR: Working tree is dirty. Commit or stash all changes before running release.sh." >&2
  git status --short >&2
  exit 1
fi

TAG="v${SEMVER}"
if git rev-parse "$TAG" >/dev/null 2>&1; then
  echo "ERROR: Tag '$TAG' already exists locally. Never re-tag a published version; bump to a new patch version." >&2
  exit 1
fi

# 4. PHP syntax lint
echo "Running PHP syntax lint ($PHP_BIN)..."
while IFS= read -r -d '' phpfile; do
  "$PHP_BIN" -l "$phpfile" >/dev/null
done < <(find . -name '*.php' -not -path './.git/*' -not -path './vendor/*' -not -path './node_modules/*' -print0)

# 5. Clean git archive packaging & leak check
TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT
ARCHIVE="${TMP_DIR}/${PLUGIN_NAME}-${TAG}.zip"
git archive --format=zip --prefix="${PLUGIN_NAME}/" HEAD -o "$ARCHIVE"

python3 - "$ARCHIVE" "$PLUGIN_NAME" <<'PY'
import sys, zipfile
archive, name = sys.argv[1], sys.argv[2]
forbidden_top = {
    ".git", ".github", ".gitattributes", ".gitignore", ".gitmodules",
    ".editorconfig", ".vscode", ".idea", "AGENTS.md", "release.sh",
    "phpunit.xml", "phpunit.xml.dist", "phpcs.xml", "phpcs.xml.dist",
    "phpstan.neon", "phpstan.neon.dist", "composer.lock", "node_modules",
    "docs", "coverage",
}
with zipfile.ZipFile(archive) as zf:
    names = [n for n in zf.namelist() if not n.endswith("/")]
    expected_ver = f"{name}/version.php"
    if expected_ver not in names:
        sys.exit(f"ERROR: Expected '{expected_ver}' at archive root.")
    leaks = []
    for entry in names:
        if not entry.startswith(f"{name}/"):
            leaks.append(entry)
            continue
        rel = entry[len(name) + 1:]
        top = rel.split("/", 1)[0]
        if top in forbidden_top or rel.endswith((".DS_Store", "Thumbs.db", ".zip")):
            leaks.append(rel)
    if leaks:
        sys.exit(f"ERROR: Forbidden dev files leaked into archive: {leaks[:10]}")
    print(f"Archive check PASSED: {len(names)} files under {name}/")
PY

echo "Pre-flight PASSED: ${COMPONENT} release ${TAG} (version ${PLUGIN_VERSION}) on branch '${BRANCH}'."
if [[ "$DRY_RUN" == true ]]; then
  echo "[DRY RUN] No git tags created and nothing pushed."
  exit 0
fi

git tag -a "$TAG" -m "Release ${COMPONENT} ${TAG} (${PLUGIN_VERSION})"
git push origin "$BRANCH"
git push origin "$TAG"

echo "Pushed ${BRANCH} and tag ${TAG}. GitHub Actions release.yml now handles clean ZIP packaging and release."
if command -v gh >/dev/null 2>&1; then
  echo "Monitor workflow with: gh run watch"
fi
