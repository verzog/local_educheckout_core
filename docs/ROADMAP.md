# EducheckoutSMS Platform — Core plugin roadmap

Internal planning notes for `local_educheckoutsms_core`. This is a living document,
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
- **Data** — `local_educheckoutsms_core_{users,enrolments,certificates,payments}` tables
  (`db/install.xml`) and a Privacy API provider covering all four.
- **CI** — PHP 8.2/8.3/8.4 × pgsql/mariadb/mysqli × Moodle 5.0/5.1/5.2 (24 legs),
  PHPUnit + coverage, Behat, concurrency, and per-leg database containers.

The items below are the next substantial build-outs. They are listed roughly in
dependency order, but most can proceed independently.

## 1. Dashboard

A `block_educheckoutsms_dashboard` (separate plugin) that surfaces platform state to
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
  `local_educheckoutsms_core_certificates` table; `local_educheckoutsms_core_verify_certificate()`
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

The four pathway plugins — `local_educheckoutsms_{vet,he,membership,shortcourses}` —
each shipping a `pathway_provider extends \local_educheckoutsms_core\base_provider`.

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
  the `local_educheckoutsms_core_payments` table; `error_stripe_*` / `error_payment_*`
  lang strings.
- **Notes:** AUD with 2-decimal precision and GST per CLAUDE.md §3; never log secret
  values.

## 7. Certificate template builder

Let admins author certificate layouts through the UI instead of the layout being
fixed in `builtin_engine::build_html()`. Decisions taken: templates are scoped
**per pathway with a site-wide default**, support **embedded images** (logos /
backgrounds) from the first version, and are edited with the **Moodle WYSIWYG
editor**.

- **Anchors:** the already-nullable `templateid` column on
  `local_educheckoutsms_core_certificates` (stamped at issue time for provenance);
  the unused `certificate_template` setting (retired in favour of a real
  selector); `builtin_engine` (becomes both the token renderer and the fallback);
  the `local/educheckoutsms_core:managecertificates` capability (gates the CRUD UI).
- **Data model:** `local_educheckoutsms_core_certtemplates` (name, nullable
  `pathway`, `isdefault`, `enabled` per-template kill-switch, `bodyhtml`, `css`,
  a `type` discriminator defaulting to `certificate` so the transcript below can
  share the table, plus the usual time/usermodified columns). A `template` file
  area holds embedded images.
- **Resolution precedence** (`template_manager::resolve($pathway, $type)`):
  enabled pathway-specific template → enabled site default → the hard-coded
  fallback layout. The fallback is what keeps a template-free install
  byte-for-byte unchanged.
- **Rendering:** `s()`-escaped token substitution (`{{holdername}}`,
  `{{coursename}}`, `{{dateissued}}`, `{{expirydate}}`, `{{code}}`) — the token
  *values* carry user/course data so they are escaped exactly as the current
  `build_html()` does. TCPDF cannot fetch pluginfile URLs, so embedded images are
  resolved from their `stored_file` to `data:` URIs before `writeHTML()` — no
  network, CI-safe. Issued PDFs are stored files and never re-rendered, so editing
  a template never alters an already-issued certificate.
- **Phasing:** PR 1 — store + engine + image resolution + fallback + `templateid`
  stamping (no UI, so observably a no-op on a template-free install). PR 2 — admin
  CRUD with the WYSIWYG editor + file picker, per-pathway/default selection,
  retire the old text setting, Behat. PR 3 — live PDF preview + token reference.
- **Note:** templates are admin-authored site configuration, not learner personal
  data; `usermodified` records the authoring admin only, so the table is out of
  scope for the learner-facing Privacy API provider.

## 8. Academic transcript

A generic (not per-pathway) transcript PDF that aggregates a learner's issued
certificates / completed courses into one document. Reuses the certificate
plumbing wholesale: the same `builtin_engine` (TCPDF HTML → PDF), the same
system-context file storage, and the same code-based verification pattern.

- **Anchors:** the `type` discriminator on `local_educheckoutsms_core_certtemplates`
  (a `transcript` template, generic across pathways); `builtin_engine::render()`
  (already takes arbitrary HTML render data); the certificate verify/download
  boundary in `lib.php` as the template to copy.
- **To build:** an aggregator that gathers a learner's certificate rows (course
  name, date issued, code, expiry) into a repeating section, a transcript token
  set with a rows/loop construct (the one genuinely new rendering primitive over
  the single-value certificate tokens), and a transcript generator + download
  route mirroring the certificate one. Generic layout — no per-pathway branding.
- **Sequencing:** after the certificate template builder lands, so it can reuse
  the token engine and `type`-aware `template_manager::resolve()`.

## 9. Beyond commerce — SIS-adjacent gaps (scope decision, not backlog)

`local_educheckoutsms_core` is deliberately a **commerce + licensing + credentialing
+ enrolment-envelope** layer on top of Moodle — **not** a Student Information
System. A full-SIS feature list (student profiles, admissions, attendance,
gradebook, timetabling, fees, portals, analytics) splits three ways, and this
distinction should gate any expansion:

- **Moodle core already provides it — do NOT rebuild:** the gradebook and GPA
  reporting, base student demographics (user profiles + custom fields), role-based
  student/teacher/admin dashboards, core messaging + mobile push, the calendar,
  and base enrolment methods/limits. Duplicating these in a local plugin is an
  anti-pattern.
- **We already own it (shipped or queued):** certificate issuance/verification and
  the template builder (shipped); transcript generation (§8, queued); the Stripe
  payment gateway, ledger, refunds and webhooks (shipped); licensing/tiers
  (shipped); the enrolment-envelope table + nightly count (shipped); the
  email/SMS-hook communication framework (shipped); the enrolment/billing
  dashboard (shipped).
- **Genuine gaps nobody covers** — candidates only if the product ambition widens
  past commerce. Each is a real subsystem, not a top-up:
  - **Fees & invoicing:** tuition fee structures, per-student dues/arrears ledger,
    invoices/statements, and fine/scholarship/discount automation. *Closest to
    what we already do* (payments) — the most natural next expansion.
  - **Compliance / statutory reporting:** notably **AVETMISS** for the AU `vet`
    pathway; also accreditation/board returns. High-value given the AU focus.
    **Assigned to the `local_educheckoutsms_vet` pathway plugin, not core.**
    AVETMISS is VET-specific statutory reporting (NAT files, AVETMISS enrolment
    fields, validation/export), so it belongs with the `vet` pathway rather than
    in this pathway-agnostic core layer — core stays free of any single
    pathway's reporting obligations.
  - **Admissions & enrolment ops:** an application portal (apply/upload/track
    status) and waitlists — an admissions/CRM surface the storefront does not
    cover.
  - **Attendance:** daily/class tracking (manual/RFID/biometric) and absence
    alerts. Note `mod_attendance` is a separate community plugin; RFID/biometric
    and guardian alerts are unowned.
  - **Timetabling & resource allocation:** conflict-free class/exam scheduling and
    room/faculty/equipment booking. Moodle has a calendar, not a scheduler.
  - **Parent/guardian portal:** Moodle has no native parent role; a portal + the
    absence/results alerts above would need one.
  - **Welfare data & document vault:** emergency contacts, medical records, and
    storage for inbound student IDs / prior transcripts (distinct from the
    certificates/transcripts we *generate*).
  - **Performance & attendance analytics:** the current dashboard is
    billing/enrolment-focused; student-outcome and attendance analytics are absent.

**Status:** every genuine gap above has since been built into core as its own
lane — fees & invoicing (§10), admissions (§11), guardian portal (§12),
timetabling (§13), attendance (§14), analytics (§15), and welfare & documents
(§16). The one exception is **compliance / AVETMISS**, which is **out of scope
for core** and assigned to the `local_educheckoutsms_vet` pathway plugin (it is
VET-specific and belongs with the `vet` pathway). No SIS gap remains open in
core.

## 10. Fees & invoicing

The first genuine-gap lane from §9 to open. It splits into two halves —
**invoicing** (turn a settled payment into a document) and **fees** (model what a
learner *owes*, independent of payment). Decisions taken: build **invoicing
first**; the document is a compliant **Australian tax invoice** (seller ABN +
business name/address, GST-inclusive breakdown, buyer details, number and date);
invoices are **numbered sequentially** with a configurable prefix.

- **Anchors:** the `local_educheckoutsms_core_payments` ledger and
  `payment\manager::calculate_gst()` (GST-inclusive extraction — reused, not
  reinvented); `certificate\builtin_engine::html_to_pdf()` (the shared TCPDF
  helper); the certificate manager's insert→render→store-as-`stored_file`
  pattern and the `local_educheckoutsms_core_pluginfile()` serving boundary; the
  `messenger::email_certificate()` temp-file recipe (for PR 2 emailing).
- **Data model:** `local_educheckoutsms_core_invoices` — one row per settled
  payment (unique `paymentid`), a monotonic `sequence` behind the formatted
  `invoicenumber`, and immutable snapshots of buyer identity, seller identity,
  amounts, and the line description, so an issued invoice is a fixed legal
  record. The rendered PDF lives in the `invoice` file area keyed by id.
- **Numbering:** allocated under a named lock (`lock_config`), `MAX(sequence)+1`,
  formatted `{prefix}-{year}-{6-digit}` — globally sequential (the year is the
  issue-date tag, numbering does not reset). Unique indexes on `sequence`,
  `invoicenumber`, and `paymentid` back it up.
- **Phasing:** **PR 1 (shipped)** — store + engine + lock-serialised numbering +
  the `invoicing_enabled` kill-switch and business-identity settings + invoice
  generation wired into the settlement webhook (idempotent, never throws) + the
  `invoice` file area served to the buyer or a payment manager + download and
  manual-generate controls on the payments report + full Privacy API coverage
  (the invoice table and its PDFs). **PR 2 (shipped)** — `messenger::email_invoice()`
  reuses the certificate email recipe to send the PDF to the buyer; auto-send on
  generation behind the `email_invoice_on_issue` toggle (emailing happens after
  the numbering lock is released, so a slow send never serialises generation); a
  dedicated admin invoices report with download + manual email-to-buyer; and a
  learner-facing "my invoices" page linked from the payment-return page.
  The **fees / receivables** half then follows, delivered as its own multi-PR
  build (decisions taken: an **allocation ledger** for the accounts-receivable
  model, and a first build that includes **fee structures**):
  - **PR 3 (shipped)** — the AR ledger foundation: a `charges` table (what a
    student owes; status outstanding/paid/waived/cancelled) and an `allocations`
    junction (how a settled payment is applied across charges, supporting
    partial and one-payment-many-charges). `charge_manager` reports per-student
    balances; `allocator` applies a settled fee payment FIFO by due date (locked,
    idempotent) and is wired into the settlement webhook via the new payment
    `fee` purpose. Admin **Student accounts** page assesses charges and, per
    outstanding charge, records an offline payment / waives / cancels; a
    `managefees` capability and a `fees_enabled` kill-switch gate it. Charges and
    allocations are learner personal data in the Privacy provider.
  - **PR 4 (shipped)** — **fee structures**: configurable rules (an amount, an
    optional course and pathway scope, and when they apply) stored in a
    `feestructures` table with `fee_structure_manager`. An `enrolment` structure
    auto-assesses a charge the moment a matching student enrols — wired through
    the existing enrolment observer, behind the `fees_enabled` kill-switch and
    idempotent per structure (a `charges.feestructureid` link plus a
    `structure_charge_exists` guard stop a re-enrolment double-charging). Admin
    **Fee structures** CRUD (list / add / edit / delete) sits under `managefees`;
    deleting a rule never touches the charges it already raised. The structure
    table is shared configuration in the Privacy provider (author anonymised, not
    deleted), and `charges.feestructureid` joins the charges metadata.
  - **PR 5 (shipped)** — the learner-facing **"pay my fees" checkout**. A
    `fee_checkout` initiator records a `fee`-purpose ledger row for the student's
    live outstanding balance and hands back a hosted Stripe checkout URL; the
    existing settlement webhook + allocator then apply it across the charges in
    due order, so no new settlement path was needed. A `myfees.php` learner page
    lists the student's outstanding charges and balance and offers the Pay button
    only when a click would reach the gateway (`fee_checkout::is_available`).
    Double-paying is guarded by taking the allocator's per-student lock and
    refusing a new checkout while any fee payment is in flight — a pending
    session still payable within the 24-hour Stripe lifetime, or a settled
    payment not yet allocated to the charges. Cross-linked with `myinvoices.php`.
  - **PR 6 (shipped)** — **account statements** (PDF). A `fee\statement` class
    aggregates a student's charges — each with what has been paid against it and
    what remains — plus the account totals (charged, paid, written off, balance),
    and renders them to PDF through `builtin_engine`, exactly like the transcript.
    It is a live, on-demand render streamed by `fee_statement.php` (nothing
    stored, so no file area or Privacy-file work): a student may download their
    own, a `managefees` user any student's (the accounts page links each student
    name to their statement; `myfees.php` links the learner to theirs). The header
    reuses the invoicing business identity.
  - **PR 7 (shipped)** — **discount / scholarship / fine automation**: rule-based
    account adjustments mirroring fee structures. An `adjustrules` table +
    `adjustment_rule_manager` (admin CRUD under `managefees`) defines rules typed
    discount / scholarship / fine, each a percentage or fixed amount scoped by
    course / pathway. `adjustment_manager` applies them: discounts and
    scholarships reduce a charge when it is assessed (hooked into the fee-structure
    enrolment assessment; a full reduction waives the charge), and fines raise a
    late-fee charge against overdue charges via the daily `apply_late_fees`
    scheduled task. Every applied adjustment is logged in an `adjustments` table,
    which both audits the account and makes fine application idempotent (a charge
    is fined at most once per rule). Gated by the fees kill-switch; the log is
    learner data in the Privacy provider (deleted with the charge) and the rules
    are shared config (author anonymised).
  - **PR 8 (shipped)** — a learner **profile-navigation entry** surfacing the
    myfees / statement / myinvoices pages. A `myprofile_navigation` callback in
    `lib.php` adds a "Fees and invoices" category to a student's *own* profile
    (only when `$iscurrentuser`); the fee and statement nodes appear only while
    fees are enabled, the invoices node always. This reverses the earlier
    admin-only-navigation deferral for learner self-service surfaces only —
    admin pages still register via `$ADMIN->add()` in settings.php.
- **Note:** invoices carry buyer name and email, so unlike the template table
  they *are* learner personal data — registered in the Privacy provider
  (metadata, discovery, export-with-files, and erasure that removes the PDFs
  before the rows, ordered ahead of the payment rows they reference).

## 11. Admissions & enrolment ops

The second genuine-gap lane from §9 to open: an **application portal** — a
learner applies to enrol in a course, tracks the status, and (later) uploads
supporting documents; a reviewer works the queue; and, past a threshold, a
**waitlist** holds applicants for a place. This is an admissions/CRM surface the
GPL storefront (which sells a seat outright) does not cover. It is deliberately
*separate from* payment: an application is a request for a place, not a purchase.

- **Anchors:** the `pathway_registry` (an application can name a pathway); the
  enrolment observer and `local_educheckoutsms_core_enrolments` envelope (PR 3 will
  turn an accepted application into an enrolment); the `managefees`/kill-switch
  and admin-page conventions from the fees lane; the `messenger` framework (PR 3
  status notifications); the myprofile-navigation self-service pattern from §10
  PR 8.
- **Data model:** `local_educheckoutsms_core_applications` — one row per learner
  application: the applicant (`userid`), the `courseid` applied to and detected
  `pathway`, a supporting `message`, a workflow `status`, and the submission
  timestamp. A composite `(userid, status)` index backs both the applicant's own
  list and the duplicate-application guard; a `status` index backs the reviewer
  queue. It is the applicant's personal data (by `userid`), with the reviewing
  actor carried on `usermodified`.
- **Workflow:** `submitted → review → offered → accepted` (or `rejected`), with
  `waitlisted` a holding state and `withdrawn` the applicant's own exit. Only one
  *live* application per learner and course is allowed, so a double submission
  cannot open two. The whole subsystem is gated by an `admissions_enabled`
  kill-switch (off by default).
- **Phasing:**
  - **PR 1 (shipped)** — foundation + learner apply/track. The `applications`
    table + `application_manager` (create / list / has-active-guard / withdraw /
    status model), a learner **Apply** page (`apply.php` + `apply_form`, gated by
    the kill-switch, refusing a duplicate live application) and a **My
    applications** page (`myapplications.php`, list + status + confirm-guarded
    self-withdraw, owner-only), a `manageadmissions` capability and the
    `admissions_enabled` kill-switch + settings page, a profile-nav "My
    applications" node (shown while admissions are enabled), and full Privacy API
    coverage (the applicant's rows deleted on erasure; a reviewer's authorship of
    another learner's application anonymised, mirroring the charges actor).
  - **PR 2 (shipped)** — **document uploads** + the admin **review UI**. The
    apply form gained a supporting-documents filemanager (shared
    `application_manager::filemanager_options()`), saved to an `application`
    file area keyed by the new application id and served through
    `local_educheckoutsms_core_pluginfile()` to the applicant or a
    `manageadmissions` reviewer (with Privacy export-with-files and
    erasure-removes-files coverage). The admin **Admissions review** page
    (`admissions.php`, under `manageadmissions`) lists applications, filters by
    workflow status, shows each applicant's statement and document links, and
    moves a live application through the workflow with a per-row status select —
    routed through `set_status()`, so the state-machine guards (unknown-status
    and terminal-regression) apply.
  - **PR 3 (shipped)** — **status-change notifications** + **enrolment on
    acceptance**. `application_manager::review_transition()` is now the single
    entry point the review UI uses: it sets the status (via the guarded
    `set_status()`), notifies the applicant through the `messenger` framework
    (new `application_status` message provider, behind the communication
    kill-switch and each user's own preferences, and the
    `admissions_notify_applicant` toggle), and — when `admissions_enrol_on_accept`
    is enabled — enrols an accepted applicant into the course via core manual
    enrolment (guarded on the plugin/instance being enabled, honouring the
    instance's default role and enrolment period, idempotent on an already-active
    enrolment). Reversing an acceptance — a reviewer moving the application off
    accepted, or the applicant withdrawing — **suspends** that enrolment again
    (reversible: grades and records survive, re-accepting reactivates), so course
    access follows the admissions decision. Both side effects are best-effort: a
    notification or enrolment failure is logged, never thrown, so a reviewer's
    decision always stands. `set_status()` stays a pure setter, so an applicant's
    self-withdrawal raises no notification (the enrolment suspension is driven by
    `withdraw()` and `review_transition()`, not the setter).
  - **PR 4 (shipped)** — **waitlists**. A per-course admissions capacity lives in
    `local_educheckoutsms_core_admissioncaps` (one row per course, 0 = no cap), set
    by a reviewer through a capacity form + usage summary on the review page. A
    place is held by an accepted application *or* an outstanding offer
    (`places_taken`), so acceptances can't over-allocate. When a course is full,
    a place-consuming decision (accept or offer) is **auto-waitlisted** instead;
    when a place frees up — a reversal, a withdrawal, or a capacity increase —
    `review_transition()`/`withdraw()`/`set_capacity()` **auto-offer** the freed
    place to the oldest waitlisted applicant (status → offered + notify), for a
    reviewer (or, later, the applicant) to confirm. The capacity table is shared
    configuration in the Privacy provider (author anonymised, not deleted).

## 12. Parent/guardian portal

The third genuine-gap lane from §9. Moodle has **no native parent role**, so a
guardian is an ordinary user linked to the learners they may follow. The portal
gives a guardian a read-only view of their learners' fees, applications, and
results, plus guardian-targeted alerts — reusing the fees, admissions,
certificate, and `messenger` subsystems already built.

- **Anchors:** the fees/charges + invoices tables (a guardian's fee view), the
  applications table (their admissions view), certificates (results), the
  `messenger` framework (alerts), and the admin-page + kill-switch + privacy
  conventions from every prior lane.
- **Data model:** `local_educheckoutsms_core_guardians` — one row links a guardian
  user to a learner user, with an optional relationship label. A unique
  `(guardianid, learnerid)` index enforces one link per pair. Both users are
  personal data; the row is deleted when *either* party is erased, and the admin
  who created it is carried on `usermodified`.
- **Phasing:**
  - **PR 1 (shipped)** — foundation. The `guardians` table + `guardian_manager`
    (link / unlink / get-wards / get-guardians / is-guardian-of, self-link
    refused, one row per pair), a `manageguardians` capability, an admin
    **Guardians** page (`guardians.php`) to link a guardian to a learner and
    remove links (confirmation-guarded), the `guardians_enabled` kill-switch +
    settings page, and full Privacy API coverage (both parties + the admin
    actor; the link deleted when either party is erased).
  - **PR 2 (shipped)** — the read-only **guardian dashboard** (`guardian.php`):
    a guardian picks one of their linked learners and sees that learner's fee
    balance/charges, invoices, course applications, and certificates (with
    public verify links). A `get_ward_users()` helper and a profile-navigation
    **Guardian portal** node (shown only to linked guardians while the portal is
    enabled) reach it. Everything is read-only, gated by the kill-switch, and
    every learner id is re-checked against the link table before it is shown.
  - **PR 3 (shipped)** — **guardian alerts: application status.** When a
    learner's course application changes status, their linked guardians are
    messaged (learner name, course, new status, portal link) via a new
    `guardian_alert` message provider. Event-driven off the existing review
    notification, so no schema or cron. Gated by the guardian portal switch, a
    new `guardian_alerts_enabled` switch (off by default), and the messenger
    communication kill-switch; independent of the applicant-notify toggle.
  - **PR 4 (shipped)** — **guardian alerts: arrears.** The
    `notify_guardian_arrears` scheduled task (04:05 daily) alerts guardians when
    a linked learner has overdue fees, reusing the `guardian_alert` provider.
    `charge_manager::get_overdue()` finds outstanding past-due charges;
    `arrears_notifier` sends each guardian one digest per learner (outstanding
    balance + portal deep-link) and logs it in the new
    `guardianalerts` table so a charge alerts a guardian at most once, not every
    tick. Gated by the fees, guardian-portal, guardian-alerts, and messenger
    switches; full Privacy API coverage for the log table (both parties).
    Absences follow once attendance exists.
  - **PR 5 (shipped)** — **learner control: view and revoke.** A learner-facing
    **My guardians** page (`myguardians.php`) lists who may follow them and lets
    them revoke any guardian behind a confirmation step;
    `guardian_manager::revoke_for_learner()` scopes the removal to the learner's
    own links. A profile-navigation node surfaces it to any followed learner
    while the portal is enabled. Read/revoke only — no schema change.
  - **PR 6 (shipped)** — **consent-required links.** A `guardian_consent_required`
    option (off by default) makes a new link start **pending** until the learner
    approves it; the guardian's access — portal, alerts, `is_guardian_of` — is
    withheld until then. A `consentstatus` column on the links table (default
    `granted`, so existing links are grandfathered active) carries the state; the
    guardian-side lookups filter to granted, while the learner's **My guardians**
    page shows pending requests with **Approve**/**Decline** and the admin list
    shows each link's status. Full Privacy coverage for the new field.

## 13. Timetabling & resource allocation

Moodle has a calendar, not a scheduler: no conflict-free class/exam scheduling
and no room/faculty/equipment booking. This lane adds a scheduling surface on
top of the enrolment envelope — bookable resources, sessions placed against them
without double-booking, and timetable views/exports.

- **Data model:** `local_educheckoutsms_core_resources` — the bookable things
  (rooms, equipment, faculty, other), with a capacity and location. A later
  `sessions` table places scheduled events against a resource + time window, and
  a schedule manager enforces conflict-free booking (no resource double-booked in
  overlapping time). Resources are shared configuration; only the authoring
  reference is per-user.
- **Phasing:**
  - **PR 1 (shipped)** — foundation. The `resources` table + `resource_manager`
    (CRUD, type coercion, kill-switch), a `managetimetabling` capability, an
    admin **Resources** page (`resources.php` + `resource_edit.php`) to add,
    edit, and delete resources, the `timetabling_enabled` kill-switch + settings
    page, and Privacy coverage (author reference anonymised, resource is config).
  - **PR 2 (shipped)** — **sessions + conflict-free booking.** The `sessions`
    table places an event against a resource + `[start, end)` window;
    `schedule_manager::book()`/`update()` take a per-resource lock, re-check for
    an overlap under it, and only then write — so no resource is ever
    double-booked, even under concurrency (abutting sessions are allowed). An
    admin **Schedule** page (`schedule.php` + `session_edit.php`) lists and books
    sessions, with the clash surfaced inline by form validation. Privacy: a
    session is timetable config, so only the author reference is per-user.
  - **PR 3 (shipped)** — **personal timetable + iCal export.** A
    `schedule_manager::get_for_user()` returns the sessions for the courses a
    user is actively enrolled in; the **My timetable** page (`mytimetable.php`)
    lists their upcoming sessions with a profile-navigation node, and `ical.php`
    serves the same as a downloadable RFC 5545 `.ics` (escaped, folded, UTC) via
    a small `ical` renderer. Read-only, kill-switch–gated, guest-blocked.
  - **PR 4 (shipped)** — **exam scheduling + clash report.** A `sessiontype`
    (class / exam / other) distinguishes exams on a session; `clash_report`
    surfaces the clashes conflict-free booking cannot prevent — a learner
    enrolled in two courses whose sessions overlap on different resources. The
    admin **Clash report** page (`clashes.php`) lists them, filterable to exams.
    The pairwise scan is bounded (sorted-by-start early break, capped batch,
    per-course enrolment cache). This completes the timetabling lane.

## 14. Attendance & absence alerts

Moodle's `mod_attendance` is a separate community plugin; RFID/biometric capture
and guardian absence alerts are unowned (see §9). This lane marks attendance
against the timetabling sessions from §13 and routes absence alerts through the
parent/guardian portal from §12 — maximum reuse of what those lanes already
built.

- **Data model:** `local_educheckoutsms_core_attendance` — one mark per learner per
  session (`sessionid` + `userid`, unique), a `status` (present / absent / late /
  excused), and an optional `remarks`. A mark is that learner's personal data;
  the `usermodified` records who took it.
- **Phasing:**
  - **PR 1 (shipped)** — foundation. The `attendance` table + `attendance_manager`
    (`mark()` upserts one mark per learner per session, `get_for_session()` keyed
    by learner, `get_mark()`/`get()`/`delete()`, `statuses()`), a
    `manageattendance` capability (manager-only; the marking surface is a
    site-admin page, so a per-course teacher-facing surface is a later build),
    the `attendance_enabled`
    kill-switch + settings page, and Privacy coverage (a mark is the learner's
    data — exported and erased by userid; the marker's authorship is anonymised).
  - **PR 2 (shipped)** — admin **mark-attendance** UI (`attendance.php`). With no
    session it lists the schedule to pick from; with one it shows a register of
    the session's enrolled learners — `attendance_manager::get_course_learners()`
    rosters the active gradebook-role students (avoiding the regrade-prone
    `get_gradable_users()`) — and saves each present/absent/late/excused choice
    through the manager. The save loop iterates the server-side roster, so a
    tampered status for a non-roster user is ignored. Kill-switch–gated.
  - **PR 3 (shipped)** — **absence alerts + attendance view.** A daily
    `notify_attendance_absences` task runs `absence_notifier`, which alerts a
    learner's consent-granted guardians (via the guardian messenger) once per
    absence mark — idempotent through an `absencealerts` dedup table, filtered
    in SQL before the cap (§8.1), and re-checking each mark is still an absence
    before sending. Only genuine absences alert (excused/late do not). A shared
    `myattendance.php` view shows a learner their own record, or a
    consent-granted guardian a ward's (linked from the alert e-mail, the guardian
    portal, and a profile node). Gated by attendance, the guardian portal, and a
    dedicated absence-alert opt-in, plus the communication kill-switch per send.
  - **PR 4 (shipped)** — **register / summary report.** The admin
    **Attendance report** page (`attendance_report.php`) picks a course and
    shows `attendance_manager::course_summary()` — one row per roster learner
    with present/absent/late/excused tallies and an attendance rate (present and
    late over recorded marks), downloadable as CSV via `\core\dataformat`.
    Kill-switch–gated, manager-only. This completes the attendance lane.

## 15. Performance & attendance analytics

The dashboard (§1) is billing/enrolment-focused; student-outcome and attendance
analytics are the §9 gap this lane closes. It reads the data the earlier lanes
already produce — attendance marks, fee charges, certificates, the enrolment
envelope — and surfaces it as cross-domain metrics. Read-only; no storage of its
own.

- **Phasing:**
  - **PR 1 (shipped)** — aggregation foundation. `analytics_manager` derives the
    headline metrics from existing tables: `attendance_breakdown()` (counts per
    status + an overall attendance rate), `arrears()` (learners owing + total
    outstanding, in one grouped query), `certificates_issued()` (a completion
    signal), `active_enrolments()`, and an `overview()` bundling them. Gated by
    the `analytics_enabled` kill-switch + settings page. Reuses the `viewreports`
    capability; no new schema or personal data.
  - **PR 2 (shipped)** — the **analytics dashboard** (`analytics.php`,
    `viewreports`): headline figures (attendance rate, arrears, certificates,
    active enrolments) plus Moodle charts — an attendance-breakdown pie and
    monthly trend charts for attendance rate (`attendance_trend()`) and
    certificate issuance (`certificates_trend()`). Month buckets use calendar
    arithmetic in the server timezone (never `DAYSECS`, §5.6). Kill-switch–gated.
  - **PR 3 (shipped)** — a scheduled **digest** and exportable reports. A
    `digest` class composes a plain-text snapshot of the headline metrics
    (attendance rate, arrears, certificates, active enrolments) with a deep-link
    to the dashboard, sent to administrators by the `send_analytics_digest`
    scheduled task (weekly, Mondays 06:30). Gated by the analytics kill-switch
    plus a dedicated `analytics_digest_enabled` opt-in (off by default) and the
    communication kill-switch inside the messenger; reports aggregates only, so
    no learner-level personal data leaves the site. The dashboard (`analytics.php`)
    also gains a **CSV export** of the headline figures via `\core\dataformat`,
    itself kill-switch–gated so a disabled dashboard exposes nothing.
  - **PR 4 (shipped)** — lane close-out. Records the subsystem's privacy stance
    in `classes/privacy/provider.php`: the analytics dashboard, digest, and CSV
    export store nothing of their own and transmit only site-wide aggregates, so
    the provider adds no metadata item and there is nothing to export or delete
    for a user (the underlying marks, charges, and enrolments are already
    covered by the existing tables). A regression test asserts the digest body
    names no individual learner, guarding the aggregates-only guarantee. No new
    schema, capabilities, or lang strings, so no `version.php` bump. **This
    completes the §15 lane.**

## 16. Welfare data & document vault

The last genuine §9 gap: a place for a learner's welfare information and their
*inbound* documents (IDs, prior transcripts) — distinct from the
certificates/transcripts the platform *generates*. This is the platform's most
sensitive-data subsystem (health information is special-category under the
Australian Privacy Principles and GDPR), so every surface is capability-gated,
kill-switched off by default, and fully covered by the Privacy API.

- **Phasing:**
  - **PR 1 (shipped)** — welfare profile. A `local_educheckoutsms_core_welfare`
    table (one row per learner) holds emergency contacts and medical, allergy,
    and dietary needs; `welfare_manager` upserts it (nulling emptied fields).
    A manager-only `managewelfare` capability, an admin `welfare.php` edit page
    (pick a learner, edit, re-edit from a list), a `welfare_enabled` kill-switch
    settings page, and full Privacy API coverage — the table is declared as
    sensitive, exported and deleted by `userid`, with the editor's authorship of
    another learner's profile anonymised (not deleted). No file handling yet.
  - **PR 2 (shipped)** — the **document vault**: a
    `local_educheckoutsms_core_documents` metadata table plus a system-context
    `welfaredocument` file area (one file per row, itemid = document id) for a
    learner's inbound documents (IDs, prior transcripts) — distinct from the
    certificates/transcripts the platform generates. `document_manager` stores
    (upload → save file → record its name, rolling back an empty upload), lists,
    serves, and deletes; an admin `documents.php` uploads, lists, and deletes;
    `lib.php` serves the area behind a strict `managewelfare` capability check.
    A separate `document_vault_enabled` kill-switch (off by default), and full
    Privacy API coverage of the table **and** its stored files (export area
    files; delete files before rows; anonymise the uploader on another learner's
    document).
  - **PR 3 (shipped)** — learner self-service. `mywelfare.php` lets a learner
    maintain their own welfare profile and `mydocuments.php` lets them upload,
    download, and delete their own vault documents, both reached from
    profile-nav nodes. The admin `welfare_form`/`document_form` are reused with a
    `showlearner` flag that hides the learner picker on the self-service pages.
    The `welfaredocument` pluginfile callback now also serves a document to its
    owning learner (not only welfare managers). Gated by a new
    `welfare_selfservice_enabled` opt-in (off by default, `welfare_manager::
    self_service_enabled()`) combined with each surface's own kill-switch, so
    self-service never opens implicitly. A learner can only ever see or delete
    their own records (every path is scoped to the current user).
  - **PR 4 (shipped)** — lane close-out: document retention. A
    `purge_expired_documents` scheduled task (nightly, 04:35) deletes vault
    documents older than the configured period via
    `document_manager::purge_expired()`, which filters by age in SQL before the
    per-run cap (§8.1) and steps back whole months with calendar arithmetic,
    never a `DAYSECS` jump (§5.6). Gated by a `document_retention_enabled`
    kill-switch (off by default) plus a `document_retention_months` period
    (default 60), and it runs independently of the vault UI switch so old
    documents are still cleared for compliance. **Privacy note:** the whole §16
    subsystem — welfare profiles and the document vault — is sensitive
    (special-category) personal data, declared in full in the Privacy API
    (metadata, export, and erasure of both rows and stored files), held at
    system context, off by default, and now bounded in time by retention.
    **This completes the §16 lane.**

## Cross-cutting reminders

- **Bulk/destructive actions** (e.g. bulk enrol or certificate re-issue) must follow
  CLAUDE.md §8: queue adhoc tasks, throttle per cron tick, confirm before running,
  and ship a kill-switch (the nightly task's switch is the reference pattern).
- **Every cached-asset change** (templates, AMD, lang, DB, capabilities) needs a
  `version.php` bump (CLAUDE.md §7).
- **AU/UK English** throughout `lang/en/`, and dates via `userdate()` (CLAUDE.md §3).
