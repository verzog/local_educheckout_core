# CLAUDE.md — Moodle Plugin Development

Guidance for Claude when developing Moodle plugins for Australian deployments. These rules are drawn from real mistakes and CI failures — treat them as a pre-flight checklist, not background reading. Rules are grouped by concern: project baselines, CI, coding standards, locale, security, API gotchas, forms/JS, assets, bulk actions, structure, then local dev → deploy → review workflow.

**Requirements:** PHP 8.2+, Moodle 5.1–5.3, plugin with `version.php` and `$plugin->component`. CI via GitHub Actions only.

**Project baseline:** this codebase targets Moodle 5.1 to 5.3 LTS. Moodle 5.1 supports PHP 8.2, so the PHP floor is 8.2. No Moodle 4.x or PHP 8.1 compatibility is built, tested, or supported. (Note: this supersedes any older generic instruction that mentions PHP 8.1 / Moodle 4.5 — the higher floor wins.)

**Licensing baseline:** plugins here are **proprietary** and **all rights reserved** by Vernon Spain (EducheckoutSMS Platform). They are **not** released under the GPL and are **not** for publication to the Moodle Plugins directory (which requires GPLv3+). This is appropriate only for in-house / non-distributed use; redistributing a Moodle plugin under a non-GPL licence is legally contested because plugins are widely treated as derivative works of Moodle's GPL code. See §3.1 for the CI consequence and §10 for the exact header.

---

## 1. CI — GitHub Actions Setup

GitHub Actions (GHA) is the only supported CI provider. No Travis CI references.

### Configuration
- **Workflow file:** `.github/workflows/moodle-ci.yml` calls the shared workflow in `verzog/moodle-ci-workflows` (`@v1`). Change the matrix or checks there, not here.
- **AU timezone:** Add `TZ: Australia/Sydney` to the workflow `env` section so date/time tests respect AEST/AWST offsets.
- **Matrix:** The shared workflow's default: Moodle 5.1–5.3 LTS on PHP 8.2–8.4 (no PHP 8.2 on 5.2+), PostgreSQL and MariaDB, plus Moodle `main` allowed to fail. MOODLE_500_STABLE is below the 5.1 baseline. If a branch (e.g. 5.2) is deliberately excluded, leave a one-line comment in the workflow saying why so it isn't "fixed" back in later.

### CI Commands

| Command | Purpose | AU / Project Compliance Note |
|---|---|---|
| `phplint` | PHP syntax errors | PHP 8.2+ compatibility |
| `codechecker` | Moodle Coding Standards | 4-space indent; new line before `{` on classes/fns. **Exclude `moodle.Files.BoilerplateComment` — proprietary header (§3.1)** |
| `phpdoc` | PHPDoc checker | Requires `@package`, `@copyright`, `@license` (proprietary values — §10). **No PHPStan-style generic types (§3.5)** |
| `validate` | Plugin structure | Checks `version.php` and Frankenstyle component name |
| `savepoints` | Upgrade step validation | `db/upgrade.php` version increments |
| `mustache` | Mustache template lint | No hardcoded text; use `{{#str}}` tags |
| `grunt` | Compile/lint JS & CSS | SCSS lint; AMD modules in `amd/src/` |
| `phpunit` | Back-end unit tests | Extends `advanced_testcase`; `$this->resetAfterTest()` |
| `behat` | Acceptance tests | Use DD/MM/YYYY in all scenarios |

### CI Failure Diagnosis
If every matrix job fails identically within a few seconds (before the install step), suspect infrastructure — not code. Check for a retired runner image, an org Actions policy, or a GitHub billing/spending limit. Diagnose before pushing workflow edits; a blind runner-image bump wastes a cycle.

### Optimisation
- Remove unused steps (e.g. skip Mobile App testing for desktop-only plugins).
- Use Behat tags (`--tags="@local_myplugin"`) to focus tests during development.
- Use `--auto-rerun 3` in Behat to handle flaky test failures.

---

## 2. Coding Standards — phpcs / phpdoc Nits

`phpcs` runs as `moodle-plugin-ci phpcs --max-warnings 0` — **warnings fail the build.** These six checks caused repeat CI failures; they are the most common reason for an otherwise-correct PR going red.

### 2.1 Proprietary Header Trips the Boilerplate Sniff
The `moodle.Files.BoilerplateComment` sniff expects the GPL boilerplate beginning `// This file is part of Moodle - https://moodle.org/`. With the proprietary header (§10) it raises **`Moodle boilerplate not found at first line`** — an *auto-fixable* error, so `phpcbf` will try to **re-insert the GPL text** on a blind auto-fix and fail the build.

Suppress the sniff deliberately. Preferred: exclude it project-wide in a `.phpcs.xml` ruleset committed to the repo:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<ruleset name="ProjectRuleset">
    <rule ref="moodle">
        <!-- Proprietary, in-house plugin: not GPL, so the Moodle GPL
             boilerplate sniff does not apply. See CLAUDE.md §2.1 / §10. -->
        <exclude name="moodle.Files.BoilerplateComment"/>
    </rule>
</ruleset>
```

For a single-file override, place `// phpcs:disable moodle.Files.BoilerplateComment` immediately after the `<?php` tag. Confirm `codechecker` is green *after* adding the exclusion, and confirm `phpcbf` has not silently rewritten the header back to GPL before committing.

### 2.2 Inline Comments: Capital Letter, Full Stop
The `moodle.Commenting.InlineComment` sniff requires every `//` inline comment to **start with a capital letter and end with a full stop.** This recurred repeatedly because comments often begin with a lowercase code identifier — a function name, a flag, a path fragment. Reword so the first word is capitalised:

```php
// WRONG — flagged: starts lowercase, describes the symbol
// mb_stripos is Unicode-aware so accented needles match.

// RIGHT — reworded to lead with a capitalised word
// Unicode-aware substring search; mb_stripos matches accented needles.
```

The same applies to `/u`, `sql_like_escape`, etc. — lead with a normal capitalised word, then mention the symbol.

### 2.3 Multi-line Function Calls: One Argument Per Line
Moodle phpcs rejects a wrapped call that leaves two arguments on the continuation line. Either keep the whole call on one line, or put **one argument per line with the closing `)` on its own line:**

```php
// WRONG — flagged: args bunched on the wrapped line
$mform->addElement('text', 'emailpattern', get_string('emailpattern', 'tool_automate'),
    ['size' => 40, 'placeholder' => '@example.com']);

// RIGHT — one arg per line, closing paren alone
$mform->addElement(
    'text',
    'emailpattern',
    get_string('emailpattern', 'tool_automate'),
    ['size' => 40, 'placeholder' => '@example.com']
);
```

### 2.4 Language Files: Strict Ordering, No Section Comments
The `moodle.Files.LangFilesOrdering` sniff requires:

- Every `$string['key']` in ascending byte order (`strcmp` / `LC_ALL=C` sort — case-sensitive; `:` < `A` < `_` < `a`).
- No comments between strings. The `// Navigation.`-style dividers are flagged as `UnexpectedComment`. Only the licence header comment is allowed.

Add strings anywhere, then re-sort the whole file. Verify with:

```bash
grep -oP "^\$string\['\K[^']+" lang/en/local_myplugin.php > /tmp/k
LC_ALL=C sort /tmp/k | diff - /tmp/k && echo "ORDER OK"
```

Lang files do **not** get a `defined('MOODLE_INTERNAL') || die();` guard — `phpcs` flags it as unnecessary there (see §5 for the full guard exception list).

### 2.5 phpdoc: No PHPStan-style Generic Types
Moodle's `phpdoc` checker rejects PHPStan/Psalm generic syntax in `@param` / `@return`. Use plain Moodle-style types:

```php
// WRONG — flagged by phpdoc
 * @return array<int, string>

// RIGHT
 * @return string[]
```

### 2.6 `@SuppressWarnings` Is Rejected — Use `unset()`
PHPMD's `@SuppressWarnings(...)` annotation is rejected by Moodle phpcs. To silence an "unused parameter" cleanly, `unset()` the variable instead of annotating it:

```php
public function handle($event, $unusedoptions) {
    unset($unusedoptions); // Required by the interface, not used here.
    // ...
}
```

---

## 3. Australian Locale & Coding Style

### Language & Spelling
Use AU/UK English exclusively in `lang/en/` files.

| Forbidden | Required |
|---|---|
| Customize | Customise |
| Organize | Organise |
| Color | Colour |
| Behavior | Behaviour |
| Enrollment | Enrolment |

### Dates & Currency
- Render all user-facing dates via `userdate()` — defaults to DD/MM/YYYY.
- Currency defaults to AUD with 2-decimal precision.
- For date *arithmetic*, see §6.5 — never add `DAYSECS` to cross a day boundary under `Australia/Sydney`.

### Style
- 4-space indentation; new line before `{` on classes and functions.

---

## 4. Security & Privacy

### MOODLE_INTERNAL Guard
Add `defined('MOODLE_INTERNAL') || die();` to every PHP file **except**:
- Language files (`lang/**`) — flagged as unnecessary.
- `lib.php` files that contain only function declarations.
- `db/upgrade.php` — the guard is flagged as unnecessary here too; the upgrade runner already bootstraps Moodle.

### SQL
- Always use Moodle's query placeholders (`?` or named params) — never interpolate user input into SQL strings.
- **Unique param names for repeatable conditions.** If a condition type can appear more than once in a single rule and its WHERE fragments get concatenated, give each instance a unique suffix or the named placeholders collide:

```php
// WRONG — two startdate conditions on one rule both define :csdb_from
$clauses[] = 'c.startdate >= :csdb_from';
$params['csdb_from'] = $from;

// RIGHT — per-instance suffix keeps the params distinct after concatenation
$clauses[] = 'c.startdate >= :csdb_from' . $suffix;
$params['csdb_from' . $suffix] = $from;
```

### JavaScript & Output
- Set user/content text with `textContent` / `document.createTextNode`, never `innerHTML`.
- Inline style/script from settings: strip the closing tag (`str_ireplace('</style', ...)`) to prevent breakout.
- Scope admin custom CSS/JS to the plugin's own pages unless the user explicitly requests site-wide — a bad rule shouldn't break all of Moodle.

### Boundaries & Secrets
- Validate at boundaries with the correct `PARAM_*` type; trust internal code.
- Privacy API: implement `classes/privacy/provider.php` for Australian Privacy Principles (APP) compliance.
- Never commit secrets. If a user pastes a stack trace or dump containing live cookies, tokens, or credentials, flag it and recommend rotation — do not echo decoded values back.

---

## 5. Moodle API & Path Gotchas

### 5.1 fullname() Needs the Full Name Field Set
Never hand-pick `u.firstname`, `u.lastname` for a record passed to `fullname()` — it raises an `E_USER_NOTICE` about missing phonetic/alternate fields. Use:

```php
$namefields = \core_user\fields::for_name()->get_sql('u', true)->selects;
$sql = "SELECT DISTINCT u.id{$namefields} FROM {user} u ...";
```

With `SELECT DISTINCT`, every `ORDER BY` column must appear in the select list — PostgreSQL enforces this and CI will catch it.

### 5.2 role_get_names() — Pick the Right Return Shape
The function returns two different shapes; choosing wrong leads to a flip-flop of "fix object deref" / "fix string deref":
- `role_get_names($context)` returns **objects** (`->localname`, `->shortname`).
- `role_get_names($context, null, true)` (the `$returnmenu = true` form) returns an **id → string** map suitable for a select menu.

Use the menu form when feeding a `select` element (no `->localname` deref); use the object form when you need role metadata.

### 5.3 Rewrite @@PLUGINFILE@@ Before Formatting
Editor content saved via `file_postupdate_standard_editor()` stores embedded images as `@@PLUGINFILE@@` placeholders. They 404 unless rewritten before `format_text()`:

```php
format_text(
    file_rewrite_pluginfile_urls(
        $html, 'pluginfile.php',
        $context->id, 'local_myplugin', MY_FILEAREA, $record->id
    ),
    $format, ['context' => $context]
);
```

Every file area you serve must also be whitelisted in the plugin's `local_myplugin_pluginfile()` callback, or it 404s even after rewriting.

### 5.4 Include adminlib for Admin Tool Pages
`admin_externalpage_setup()` and friends are undefined unless adminlib is loaded explicitly. Admin tool entry pages need:

```php
require_once($CFG->libdir . '/adminlib.php');
```

### 5.5 Library Paths: Not Everything Is Under libdir
`$CFG->libdir` points at `lib/`. Grade query helpers live under `grade/`, off `dirroot`:

```php
// WRONG — querylib.php is not under lib/
require_once($CFG->libdir . '/grade/querylib.php');

// RIGHT — it lives at <dirroot>/grade/querylib.php
require_once($CFG->dirroot . '/grade/querylib.php');
```

When a `require_once` mysteriously yields a blank page, check the base (`libdir` vs `dirroot`) before anything else.

### 5.6 Date Arithmetic: Calendar Maths, Not + DAYSECS
To compute "next local midnight" (or any day-boundary), use calendar arithmetic — do **not** add `DAYSECS` (86400). Under `Australia/Sydney` (which observes DST) a fixed 86400-second jump lands an hour off on the two changeover days. Derive the next midnight from the calendar fields for the local timezone instead.

### 5.7 Moodle 5.1+ public/ Directory Layout
On Moodle 5.1+ the docroot is `<moodleroot>/public/`; plugins live at `public/local/...`, `$CFG->dirroot` points at the `public/` dir, and `config.php` may sit in `public/` (back-compat) or the project root. Account for both layouts when reasoning about paths or bootstrap (`require '../../config.php'`). Note: moodle-plugin-ci does not exercise the `public/` split — passing CI says nothing about path resolution on 5.1+.

A dual-location bootstrap (`if (file_exists('../../config.php')) require(...); else require('../../../config.php');`) trips `moodle.Files.MoodleInternal`, which only accepts an **unconditional** `config.php` require as the first statement. Suppress it with a `// phpcs:disable moodle.Files.MoodleInternal` / `// phpcs:enable moodle.Files.MoodleInternal` pair **around the whole `if/else` block**, plus a comment noting config.php is still included before any global-state change. Do **not** put the suppression as a trailing comment on the `if (...) {` line: `moodle-cs` ≥ v3.9.x rejects that with `moodle.ControlStructures.ControlSignature` (it requires the `{` to be followed immediately by a newline), which failed every entry point's Code Checker across the matrix.

### 5.8 XMLDB: No Empty-String DEFAULT on CHAR NOT NULL
A `<FIELD TYPE="char" NOTNULL="true" DEFAULT="">` (empty-string default) makes XMLDB emit a `debugging()` message — *"XMLDB has detected one CHAR NOT NULL column (x) with '' (empty string) as DEFAULT value... must have one meaningful DEFAULT declared or none (NULL)"* — while it auto-corrects the default to NULL. The install still succeeds, but **moodle-plugin-ci fails the build on any debug message during "Initialize test suite"**, so every matrix leg goes red even though nothing is functionally broken. For optional text columns (names, snapshots) use `NOTNULL="false"` with no default; reserve `NOTNULL="true"` for columns with a genuinely meaningful non-empty default. The same rule applies to `add_field()` in `db/upgrade.php` — pass `null` for both the notnull and default params.

---

## 6. Forms, JavaScript & AJAX UI

Most of these stem from one root cause: **JS bindings and form metadata break when fragments are swapped into the DOM via AJAX.**

### 6.1 Form Actions: Explicit index.php, Not the Directory
A `moodleform` action of `new moodle_url('/local/myplugin/')` (bare directory) forces the web server to resolve the directory index on submit — a different, stricter-permission path than the page load. If the plugin directory isn't traversable by the web server user, the page loads fine but Submit returns a bare 403. Always target the explicit endpoint:

```php
$mform = new myplugin_form(new moodle_url('/local/myplugin/index.php'));
```

For AJAX-driven multi-step forms, also keep `addcondition` / `editaction` style POSTs anchored to the form's **discriminated** POST URL (the one carrying the step/rule id), so a submit lands back on the same handler.

### 6.2 Target Form Rows by fitem id, Not closest('.fitem')
To hide/show a field row, target its specific `fitem` id. `closest('.fitem')` grabs whatever ancestor happens to match after an AJAX swap and hides the wrong row:

```javascript
// WRONG — fragile after fragment swaps
el.closest('.fitem').classList.add('d-none');

// RIGHT — target the row by its known fitem id
document.getElementById('fitem_id_triggerdate').classList.add('d-none');
```

### 6.3 Use Event Delegation for Inline Pickers
Bind handlers on a stable parent and delegate, rather than binding directly to elements that get replaced by AJAX. Directly-bound listeners are lost the moment the fragment is re-rendered:

```javascript
// Delegate from a container that survives the swap.
container.addEventListener('click', (e) => {
    const link = e.target.closest('[data-inline-edit]');
    if (link) { /* ... */ }
});
```

### 6.4 Re-wire hideIf After AJAX Swaps
`$mform->hideIf(...)` only wires up on initial render. After you swap in a fragment (e.g. a Match picker), the hideIf relationship is gone — re-apply the show/hide logic when the fragment loads, or the dependent field reappears.

### 6.5 Optional File Areas Need an Explicit Clear-on-Disable
`file_prepare_draft_area()` always populates the draft, so a hidden filemanager still round-trips its existing files. Delete the area on save when a toggle is off:

```php
if (!empty($data->haspanorama)) {
    file_save_draft_area_files(...);
} else {
    get_file_storage()->delete_area_files(
        $context->id, 'local_myplugin', FILEAREA_PANORAMA, $record->id
    );
}
```

Use `advcheckbox` + `$mform->hideIf('panorama_image', 'haspanorama', 'notchecked')` for the reveal.

---

## 7. AMD, Assets & Versioning

### 7.1 Edit src, Rebuild build, Bump Version
`amd/src/*.js` is not what runs — Moodle loads `amd/build/*.min.js`. After editing source, regenerate the minified bundle with `grunt`. If `grunt` is unavailable, produce an equivalent hand-minified build matching the existing wrapper style. Then bump `version.php` and purge all caches.

### 7.2 Bump version.php for Any Cached Asset Change
Templates, AMD, lang strings, DB schema, and capabilities all require a higher `$plugin->version` to take effect on an existing install. When parallel PRs are in flight, give each a distinct version number to avoid merge collisions.

---

## 8. Bulk & Destructive Actions

Any action that touches many records (bulk delete, bulk copy, bulk enrol) must be safe under cron and reversible-by-confirmation:

- **Queue, don't loop inline.** Enqueue work as **adhoc tasks** rather than deleting/copying in the request. Long inline loops time out and leave half-finished state.
- **Throttle** so the queued tasks don't starve cron — cap how many run per cron tick.
- **Confirmation guard** on the UI before a destructive run (e.g. a "Yes, delete N matched courses" step).
- **Kill-switch** — a config flag that disables the action entirely without a code change, for when a rule misfires in production.
- Hide the action's controls while its tasks are queued so it can't be double-fired.

### 8.1 Capped Candidate Queries Must Filter Eligibility *Before* the Cap
A cron batch that selects the first N rows and then skips the ineligible ones **in PHP** stalls: if the earliest N rows are all ineligible, every run re-selects that same prefix, does nothing, and never advances to eligible work beyond the cap. Push the eligibility filter into the SQL, *before* `LIMIT`, so the capped window only ever holds actionable rows. This bit the guardian arrears notifier **twice** — once for already-alerted / guardian-less charges (Codex *"Filter the arrears batch before applying the cap"*), then again for consent-**pending** guardians (*"Filter arrears candidates by granted consent"*).

The second recurrence has a general cause worth guarding against: **a candidate query's eligibility filter must stay in lock-step with the filter the send/act path applies.** `arrears_notifier::get_alertable_charges()` decides a charge is alertable, but `get_guardian_users()` decides who actually receives it — when the latter gained a `consentstatus = 'granted'` filter, the former had to gain the identical filter or the window stalled on pending-only learners. When you tighten *who* an action targets, re-check every capped candidate query that feeds it and apply the same predicate.

---

## 9. Plugin Structure & Boilerplate

**Standard PHP header on every file** — a **proprietary copyright notice** (NOT the Moodle GPL boilerplate), with no blank line after the `<?php` open tag, immediately followed by a `@package`, `@copyright`, `@license` docblock. Use this exact header block:

```php
<?php
// Copyright (c) 2025 Vernon Spain. All rights reserved.
//
// This file is part of the EducheckoutSMS Platform, proprietary software
// developed by Vernon Spain (https://educheckout.com). It is not free
// software and is not released under the GNU General Public License.
//
// Unauthorised copying, distribution, modification, or use of this file,
// in whole or in part, via any medium, is strictly prohibited without the
// prior written permission of Vernon Spain. The software is provided "as
// is", without warranty of any kind, express or implied.

/**
 * Short description of the file.
 *
 * @package    local_myplugin
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
```

- The `@copyright` and `@license` **tags must still be present** in the docblock — `phpdoc` requires all three (`@package`, `@copyright`, `@license`). Only their *values* change; keep them identical across every file for consistency.
- This header replaces the GPL boilerplate, which makes `moodle.Files.BoilerplateComment` fail — see §2.1 for the required `phpcs` exclusion.
- `README.md` follows the moodle-tool_pluginskel template: short description, "Installing via uploaded ZIP file", "Installing manually", Requirements, License (a proprietary "all rights reserved" notice matching the file headers — **not** a GPLv3 block).
- Third-party libraries: declare in `thirdpartylibs.xml`, keep the upstream LICENSE in-tree, and attribute in README (name, version, license, copyright holder, upstream URL, "unmodified"). Bundling GPL-licensed third-party code can constrain how the overall plugin may be licensed — check each dependency's terms before bundling.
- Privacy API: implement `classes/privacy/provider.php` for APP compliance.

---

## 10. Local Development

Install the CI toolchain:

```bash
php composer.phar create-project moodlehq/moodle-plugin-ci ../moodle-plugin-ci ^4
```

Run CodeSniffer locally:

```bash
# Check violations
../moodle-plugin-ci/vendor/bin/phpcs ./index.php

# Auto-fix formatting (tabs -> spaces, etc.)
# WARNING: phpcbf will try to re-insert the GPL boilerplate (§2.1).
# Run with the moodle.Files.BoilerplateComment exclusion in place.
../moodle-plugin-ci/vendor/bin/phpcbf ./index.php
```

---

## 11. Deployment & Live-Site Diagnosis

CI green and PR merged does not mean the change is live. Most "still broken after the fix" reports are deployment issues, not code.

### Merge != Deploy
`main` on GitHub never touches a running site. After merging: redeploy the files, then run the Moodle upgrade (Site admin → Notifications or `php admin/cli/upgrade.php`). `version.php` must be bumped (§7.2) or no upgrade/cache-purge fires.

### Verify the Bytes on Disk
Grep a known marker from the new code in the deployed file before trusting it:

```bash
grep -n "MARKER_FROM_THE_FIX" /path/to/moodle/local/myplugin/index.php
```

### Deploy Ownership
Deploying as a non-web user (rsync/git pull as a deploy account) sets the wrong group, so the web server can't traverse the plugin directory → 403 on directory-resolved requests. Match `owner:group` to the rest of the Moodle tree:

```bash
rsync -a --chown=appuser:www-data ...
```

### Get Server Evidence Before Theorising
For "works in CI / fails on server", read the per-vhost nginx logs — not the global ones:

```bash
sudo tail -n 50 /var/log/nginx/<vhost>-error.log
sudo grep ' 403 ' /var/log/nginx/<vhost>-access.log | tail
```

`(13: Permission denied)` means filesystem permissions; a WAF or nginx deny logs differently. Get this first — hours were lost theorising before the log named the actual cause.

---

## 12. Pre-PR Checklist

**Coding standards (§2):**
- [ ] `php -l` clean on every changed `.php` file.
- [ ] Inline comments start with a capital and end with a full stop.
- [ ] Wrapped function calls are one-arg-per-line with the closing paren alone.
- [ ] Lang file re-sorted (`LC_ALL=C`); no interspersed comments.
- [ ] No PHPStan-style generics in phpdoc; no `@SuppressWarnings` (use `unset()`).
- [ ] `moodle.Files.BoilerplateComment` excluded in `.phpcs.xml`; `phpcbf` has not rewritten the header back to GPL.

**Locale (§3):**
- [ ] AU/UK English throughout `lang/en/` (check `-ise`, `-our`, Enrolment).
- [ ] Dates via `userdate()`; currency AUD; no `+ DAYSECS` day-boundary maths.

**Security (§4):**
- [ ] `MOODLE_INTERNAL` guard present (except lang, function-only `lib.php`, `db/upgrade.php`).
- [ ] SQL uses placeholders; repeatable conditions use unique param suffixes.
- [ ] No `innerHTML` with untrusted/user data.
- [ ] Privacy API implemented (`classes/privacy/provider.php`).

**API & forms (§5–6):**
- [ ] `@@PLUGINFILE@@` rewritten anywhere editor content is rendered; file areas whitelisted in `*_pluginfile()`.
- [ ] `role_get_names()` return shape matches the call site.
- [ ] adminlib required where `admin_externalpage_setup()` is used; library paths use the correct base (`dirroot` vs `libdir`).
- [ ] Form actions point to explicit `index.php`, not a bare directory URL.
- [ ] JS uses event delegation; `hideIf` re-wired after AJAX swaps; rows targeted by `fitem` id.

**Assets & structure (§7, §9):**
- [ ] AMD `build/` regenerated if `src/` changed; `version.php` bumped (distinct number if parallel PRs).
- [ ] All user-facing strings in `lang/en/` — no hardcoded text.
- [ ] Proprietary header present (§9); `@copyright` / `@license` tags present.

**Bulk actions (§8):**
- [ ] Destructive/bulk actions queue adhoc tasks, throttle, confirm, and have a kill-switch.

**CI & diff:**
- [ ] Workflow file is GitHub Actions only — no Travis CI references; `TZ: Australia/Sydney` present.
- [ ] PR diff confirmed to contain the intended change before merging.

---

## 13. Workflow
- One concern per PR; branch off the latest `main`.
- If a branch falls behind merged work, rebase onto `origin/main` and force-with-lease.
- Open PRs ready for review (not draft); keep PR bodies to a summary + test plan.
- CI runs: `phplint`, `phpcs --max-warnings 0`, `phpdoc`, `validate`, `savepoints`, `phpunit --fail-on-warning`, `behat` across a PHP × Moodle-branch matrix. Warnings are failures.
- Don't merge until the fix commits are on the branch. Commits pushed after a merge are stranded with no open PR.
