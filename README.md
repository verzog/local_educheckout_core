# EducheckoutSMS Platform — Core (`local_educheckoutsms_core`)

> **Proprietary software.** Copyright © 2025 Vernon Spain.  
> See [LICENSE.txt](LICENSE.txt) for full licence terms.  
> Unauthorised copying, modification, or distribution is strictly prohibited.

---

## Overview

`local_educheckoutsms_core` is the foundation plugin for the EducheckoutSMS Platform suite. It must be installed before any pathway plugin can be used.

It provides:

- **User identity layer** — extends Moodle users with EducheckoutSMS fields
- **Generic enrolment framework** — tracks enrolments across all pathways
- **Payment integration** — Stripe Connect, AUD, GST, invoicing, refunds
- **Certificate engine** — template-driven, shared by all pathways
- **Communication framework** — email templates, SMS hooks
- **Pathway registry** — discovers and manages installed pathway plugins
- **Enrolment tier system** — nightly count with 30-day soft grace period
- **GPL storefront integration** — event-based, no GPL code referenced

**Requires:** Moodle 5.1–5.3 · PHP 8.2+  
**Maturity:** Alpha (updated each release)  
**Licence:** Proprietary — [educheckout.com](https://educheckout.com)

---

## Plugin suite

EducheckoutSMS Platform is modular. The core plugin is required; pathways are purchased independently.

| Plugin | Type | Purpose |
|---|---|---|
| `local_educheckoutsms_core` | Core | This plugin — required by all pathways |
| `local_educheckoutsms_vet` | Pathway | Australian RTO compliance (USI, AVETMISS, VDS) |
| `local_educheckoutsms_he` | Pathway | Higher education (TCSI, HESA, TEQSA) |
| `local_educheckoutsms_membership` | Pathway | Association management (iMIS alternative) |
| `local_educheckoutsms_shortcourses` | Pathway | CPD, corporate L&D, micro-credentials |
| `block_educheckoutsms_dashboard` | Dashboard | Compliance and operational status block |

### Free GPL storefront (separate product line)

The following plugins are separate GPL3 products published on the Moodle plugins directory. They act as the free lead-generation tier and integrate natively with the paid platform via Moodle's standard enrolment events.

- `local_educheckout` — storefront (catalogue, cart, checkout, orders)
- `enrol_educheckout` — enrols learners on purchase
- `block_educheckout` — sidebar cart block
- `theme_educheckout` — optional branded storefront theme

These GPL plugins are **not part of this repository** and must not be modified or absorbed into the paid platform.

---

## Requirements

| Requirement | Minimum version |
|---|---|
| Moodle | 5.1 (`2025100600`); tested up to 5.3 LTS |
| PHP | 8.2 |
| Database | MySQL 8.4 / MariaDB 10.11.0 / PostgreSQL 14 |

---

## Installation

### ⚠️ Critical packaging rule — read before every upload

Moodle derives the plugin's disk location from the **top-level folder name inside the zip**. For a `local_` plugin the folder must be named **without** the `local_` prefix.

| What Moodle expects | What will break |
|---|---|
| `educheckoutsms_core/` | `local_educheckoutsms_core/` |

**Before zipping, always rename the folder:**

```bash
# Correct
mv local_educheckoutsms_core educheckoutsms_core
zip -r educheckoutsms_core.zip educheckoutsms_core/

# Then upload educheckoutsms_core.zip via Site Admin → Plugins → Install plugins
```

Do **not** rename any files inside the folder — only the outer folder name changes. Lang strings, PHP namespaces, and `$plugin->component` all remain `local_educheckoutsms_core`.

This rule applies to **every plugin in the suite**:

| Component | Zip folder name |
|---|---|
| `local_educheckoutsms_core` | `educheckoutsms_core` |
| `local_educheckoutsms_vet` | `educheckoutsms_vet` |
| `local_educheckoutsms_he` | `educheckoutsms_he` |
| `local_educheckoutsms_membership` | `educheckoutsms_membership` |
| `local_educheckoutsms_shortcourses` | `educheckoutsms_shortcourses` |
| `block_educheckoutsms_dashboard` | `educheckoutsms_dashboard` |

### Installation steps

1. Rename the folder as described above and zip it.
2. In Moodle: **Site Administration → Plugins → Install plugins**
3. Upload the zip and follow the on-screen prompts.
4. Complete the database upgrade step when prompted.
5. Navigate to **Site Administration → EducheckoutSMS Platform → General settings** and enter your licence key.
6. Install pathway plugins in any order — each will register itself automatically.

### Maturity warning

During installation Moodle will display:

> `[Warning] Declared maturity level [MATURITY_ALPHA]`

This is expected and does not block installation. The maturity level will be updated to `MATURITY_BETA` and then `MATURITY_STABLE` as development progresses.

---

## Configuration

After installation, configure the platform under **Site Administration → EducheckoutSMS Platform**:

| Settings page | Key settings |
|---|---|
| General settings | Platform display name, default timezone |
| Payment settings | Stripe Connect keys, GST rate, currency |
| Certificate settings | Default certificate template |
| Communication settings | Email templates, SMS hooks |

**Default timezone** should be set to `Australia/Sydney` for Australian sites. All date display uses `userdate()` and respects each user's Moodle timezone preference.

---

## Enrolment tiers and grace period

The nightly scheduled task (runs at 02:00 AEST) counts active enrolments across all installed pathways and determines the current billing tier:

| Tier | Active enrolments |
|---|---|
| Community | 0–100 |
| Starter | 101–500 |
| Professional | 501–2,500 |
| Enterprise | 2,500+ |

If active enrolments exceed the purchased tier:

- A **30-day grace period** begins automatically
- Site administrators receive a notification via their configured Moodle notification channel
- **All features and reporting continue to work normally throughout the grace period**
- The platform will never hard-block or disable functionality mid-audit or mid-reporting cycle
- After 30 days, an escalated notification is sent — features still continue to work

To upgrade your tier, visit [educheckout.com/upgrade](https://educheckout.com/upgrade).

---

## Architecture notes

### Pathway ownership

Each pathway implements `owns_enrolment(int $userid, int $courseid): bool` to claim enrolments as they are created. The core observer calls this on each active pathway — first claim wins. Unclaimed enrolments are recorded with `pathway = null` and still count toward the tier total.

### GPL storefront integration

Integration with the free GPL storefront plugins is event-based:

- The observer listens to `\core\event\user_enrolment_created`, `user_enrolment_updated`, and `user_enrolment_deleted`
- No code in this plugin references GPL plugin classes, functions, or database tables directly
- The optional `local_educheckoutsms_core_sync_enrolment()` function in `lib.php` accepts primitive values from any caller — GPL types are never referenced

### Adding a new pathway

1. Add the pathway's provider class to `$known_pathways` in `classes/pathway_registry.php`
2. The pathway plugin must provide `local/educheckoutsms_{name}/classes/pathway_provider.php` extending `\local_educheckoutsms_core\base_provider`
3. All abstract methods in `base_provider` must be implemented — PHP will enforce this at load time

### Licence renewal

Pathway licences may be purchased for a fixed term (`licence_term_months`, default 12). The nightly `expire_licences` task emails administrators a warning before a term lapses (`licence_expiry_warn_days`, default 14) and revokes the licence once it does.

A term licence can be **renewed early** during that same warning window. `purchase::is_renewable()` is true once a live (non-perpetual, non-lapsed) term is within `licence_expiry_warn_days` of expiry, and the Licensing page then shows a *Renew* button beside *Revoke*. Renewal reuses the normal purchase flow; on settlement `fulfil_from_session()` **extends the new term from the current expiry** (not from now), so no paid time is lost.

Outside that window an active-licence purchase is still rejected (`error_licence_already_active`) — the double-charge / overwrite guard from PR #30 — so a perpetual grant, or a term with plenty of time left, cannot be bought again. A **lapsed** term is not "active", so a fresh purchase is accepted for it; on the Licensing page a lapsed term is cleared by the nightly sweep (or a manual *Revoke*), after which *Buy* reappears. Perpetual manual grants never expire and are never renewed.

**Refunds and renewals.** A term is a single stored expiry per pathway, not a stack, so a **refund revokes the whole pathway licence** (`purchase::revoke_from_payment()`). If a renewal is refunded, any remaining time from the term it extended is pulled with it — bounded by the renewal window, since a renewal can only have been bought within `licence_expiry_warn_days` of the previous expiry. Refund the payment that matches the outcome you intend.

**Concurrent purchases.** Licence checkouts hold an **in-flight lock**: `purchase::start()` refuses a second licence checkout for a pathway while one is still pending, so a double-click, browser back-submit, or a second admin cannot open two charges before the first webhook settles. The pending-row check (`manager::has_recent_pending()`) and the `record()` that claims the pathway run inside a Moodle named per-pathway lock (`\core\lock`), so the check-and-record is atomic — two truly-concurrent submissions cannot both pass the check before either inserts its row. The check is keyed on the ledger's `purpose` column (`licence` vs the default `course`), so a learner's pending course payment for the same pathway does not block it, and it only counts pending rows newer than `manager::INFLIGHT_SECONDS` (30 minutes), so an abandoned checkout stops blocking after that window rather than until the stale-payment sweep runs. Course payments (`checkout::start`) are not locked — a course/product identity would be needed to scope them, which the ledger does not yet record.

---

## Development

### Local setup

```bash
# Clone into your Moodle local/ directory
cd /path/to/moodle/local
git clone https://github.com/verzog/educheckout-core educheckoutsms_core

# Run Moodle upgrade to install tables
php admin/cli/upgrade.php
```

### Running CI checks locally

```bash
# Install moodle-plugin-ci
composer create-project -n --no-dev --prefer-dist moodlehq/moodle-plugin-ci ../moodle-plugin-ci ^4

# Code standards
../moodle-plugin-ci/vendor/bin/phpcs ./
../moodle-plugin-ci/vendor/bin/phpcbf ./   # auto-fix

# PHPUnit
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite local_educheckoutsms_core_testsuite

# Behat
php admin/tool/behat/cli/init.php
vendor/bin/behat --config /path/to/moodledata/behat/behat.yml \
  --tags @local_educheckoutsms_core
```

### Coding standards

- 4-space indentation — no tabs
- Moodle brace style: opening brace on its own line for classes, same line for functions/methods
- `defined('MOODLE_INTERNAL') || die();` in every file with side effects (not in lang files, the function-only `lib.php`, or namespaced class files, where the Moodle code checker flags it as unnecessary)
- AU/UK English in all lang strings: Enrolment, Organise, Colour, Behaviour, Licence
- Dates via `userdate()` — DD/MM/YYYY display format
- Currency: AUD, 2 decimal places
- All DB queries use Moodle's `$DB` API with named parameters — no raw SQL interpolation

### CI pipeline

GitHub Actions runs on pull requests and pushes to `main`. See [`.github/workflows/moodle-ci.yml`](.github/workflows/moodle-ci.yml), which calls the shared
workflow in [verzog/moodle-ci-workflows](https://github.com/verzog/moodle-ci-workflows).

Matrix: Moodle 5.1 (PHP 8.2 and 8.4), 5.2 (PHP 8.3) and 5.3 LTS (PHP 8.3 and 8.4) on PostgreSQL 17 and MariaDB 11, plus
Moodle `main` (allowed to fail).

All checks must pass before merging:
`phplint` · `phpcs` · `phpdoc` · `validate` · `savepoints` · `mustache` · `grunt` · `phpunit` · `behat`

---

## File structure

```
educheckoutsms_core/                          ← folder name for Moodle install (no "local_" prefix)
├── .github/
│   └── workflows/
│       └── moodle-ci.yml                  CI pipeline (GitHub Actions)
├── classes/
│   ├── base_provider.php                  Abstract contract for pathway plugins
│   ├── observer.php                       Enrolment event observer
│   ├── pathway_registry.php               Discovers and manages pathway plugins
│   ├── privacy/
│   │   └── provider.php                   Privacy API (Australian Privacy Principles)
│   └── task/
│       └── count_enrolments.php           Nightly enrolment count + tier enforcement
├── db/
│   ├── access.php                         Capability definitions
│   ├── events.php                         Event observer registration
│   ├── install.xml                        Database schema (XMLDB)
│   ├── messages.php                       Message provider registration
│   └── tasks.php                          Scheduled task registration
├── lang/
│   └── en/
│       └── local_educheckoutsms_core.php     English language strings (AU/UK English)
├── LICENSE.txt                            Proprietary licence — full terms
├── README.md                              This file
├── lib.php                                Moodle plugin callbacks
├── settings.php                           Admin category and settings pages
└── version.php                            Plugin version and requirements
```

---

## Third-party libraries

| Library | Version | Licence | Copyright | Source | Modified? |
|---|---|---|---|---|---|
| Stripe PHP SDK (`thirdparty/stripe-php/`) | 20.3.0 | MIT | 2010–2019 Stripe, Inc. ([stripe.com](https://stripe.com)) | [stripe/stripe-php](https://github.com/stripe/stripe-php) | No — unmodified |

The vendored subset is `init.php`, `lib/`, `data/`, and the upstream `LICENSE`
only. Provenance (release commit and content checksum) is recorded in
[thirdpartylibs.xml](thirdpartylibs.xml); upgrades are made as dedicated PRs
that re-verify both against upstream. The MIT licence permits inclusion in this
proprietary plugin; the upstream licence text is preserved in-tree as required.

---

## Licence

EducheckoutSMS Platform is proprietary software. See [LICENSE.txt](LICENSE.txt) for full terms.

Copyright © 2025 Vernon Spain — [educheckout.com](https://educheckout.com)
