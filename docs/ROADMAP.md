# EduCheckout Platform — Core plugin roadmap

Internal planning notes for `local_educheckout_core`. This is a living document,
not a commitment; it captures the larger pieces that are scaffolded but not yet
built, so the next contributor has a map. Each item lists the anchors already in
the codebase that it should build on.

## Status

In place today:

- **Core domain** — `base_provider` (tier thresholds + helpers), `pathway_registry`,
  the enrolment event `observer`, `user_manager`, and the nightly
  `count_enrolments` scheduled task (with a kill-switch).
- **Admin** — General / Payment / Certificate / Communication settings pages and a
  read-only **Pathway registry** page.
- **Data** — `local_educheckout_core_{users,enrolments,certificates,payments}` tables
  (`db/install.xml`) and a Privacy API provider covering all four.
- **CI** — PHP 8.2/8.3/8.4 × pgsql/mariadb/mysqli × Moodle 5.0/5.1/5.2 (24 legs),
  PHPUnit + coverage, Behat, concurrency, and per-leg database containers.

The items below are the next substantial build-outs. They are listed roughly in
dependency order, but most can proceed independently.

## 1. Dashboard

A `block_educheckout_dashboard` (separate plugin) that surfaces platform state to
admins: active enrolment count, current vs licensed tier, grace-period status, and
per-pathway breakdown.

- **Anchors:** `base_provider::get_dashboard_summary()` (the per-pathway contract),
  and the `config_plugins` keys the nightly task writes
  (`active_enrolment_count`, `current_tier`, `tier_overage`, `grace_period_*`,
  `last_count_by_pathway`).
- **Notes:** read-only consumer of existing state — no new persistence. Mirror the
  registry page's table/`s()` escaping approach.

## 2. Certificate engine

Implement the renderer behind the existing `certificate_engine` setting
(`builtin` / `external`) and wire certificate issuance + verification.

- **Anchors:** `certificate_engine` / `certificate_template` settings;
  `local_educheckout_core_certificates` table; `local_educheckout_core_verify_certificate()`
  in `lib.php`; the `certificate_*` and `error_certificate_*` lang strings.
- **To build:** a generator that writes a certificate record with a unique `code`,
  a `pluginfile` callback to serve generated PDFs (rewrite `@@PLUGINFILE@@` per
  CLAUDE.md §5.3 and whitelist the file area), and a public verification page that
  calls `verify_certificate()`.

## 3. Communication framework

Email and SMS senders behind the existing communication settings.

- **Anchors:** `email_enabled`, `email_fromname`, `sms_webhook` settings;
  `messageprovider:tier_overage`; the existing `message_send()` usage in the
  nightly task as the email pattern to generalise.
- **Notes:** honour `email_enabled` as the outbound master switch; post to
  `sms_webhook` only when set. Templates should be lang strings, not hardcoded.

## 4. Pathway plugins

The four pathway plugins — `local_educheckout_{vet,he,membership,shortcourses}` —
each shipping a `pathway_provider extends \local_educheckout_core\base_provider`.

- **Anchors:** `pathway_registry::$knownpathways` (the canonical list) and the
  abstract contract in `base_provider` (`count_active_enrolments`, `owns_enrolment`,
  `register_admin_pages`, `get_dashboard_summary`, identity methods).
- **Notes:** each must count only its own enrolments to avoid double-counting in the
  nightly tally. Discovery is by class autoload, so no core change is needed to add one.

## 5. Licensing & tier purchase flow

The path that sets `licensed_tier` and the per-pathway `licence_{name}` tokens the
registry and tier logic already read.

- **Anchors:** `base_provider::is_licensed()` (reads `licence_{pathway}`);
  `licensed_tier` config consumed by the nightly task; the registry page's
  "Installed — not licenced" state.

## 6. Payments (Stripe Connect)

- **Anchors:** the `stripe_key` / `stripe_secret` / `gst_rate` / `currency` settings;
  the `local_educheckout_core_payments` table; `error_stripe_*` / `error_payment_*`
  lang strings.
- **Notes:** AUD with 2-decimal precision and GST per CLAUDE.md §3; never log secret
  values.

## Cross-cutting reminders

- **Bulk/destructive actions** (e.g. bulk enrol or certificate re-issue) must follow
  CLAUDE.md §8: queue adhoc tasks, throttle per cron tick, confirm before running,
  and ship a kill-switch (the nightly task's switch is the reference pattern).
- **Every cached-asset change** (templates, AMD, lang, DB, capabilities) needs a
  `version.php` bump (CLAUDE.md §7).
- **AU/UK English** throughout `lang/en/`, and dates via `userdate()` (CLAUDE.md §3).
