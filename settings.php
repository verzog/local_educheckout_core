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
 * Admin settings pages and navigation for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

defined('MOODLE_INTERNAL') || die();

// EducheckoutSMS Platform — admin navigation registration.
//
// This file owns the top-level admin category 'educheckoutsms_core', labelled
// "EducheckoutSMS Platform". All pathway plugins register their own
// sub-categories under this parent using:
//
// $ADMIN->add('educheckoutsms_core', new admin_category('educheckoutsms_vet', ...));
//
// All admin pages use the $ADMIN->add() pattern exclusively —
// no custom navigation code.

// The category and external pages are registered OUTSIDE the $hassiteconfig
// guard: each page carries its own capability, so a delegated role holding
// (for example) viewreports must reach the payments report without
// moodle/site:config. Only the settings pages stay behind the guard.

// Top-level category: "EducheckoutSMS Platform"
// Appears in Site Administration alongside standard Moodle categories.
$ADMIN->add(
    'root',
    new admin_category(
        'educheckoutsms_core',
        new lang_string('admincat_educheckoutsms_core', 'local_educheckoutsms_core')
    )
);

// Sub-categories that group the platform's pages by domain, so the menu stays
// navigable. Each holds its operational pages (added below) and its settings
// pages (added inside the $hassiteconfig block further down). Dashboard and the
// pathway registry stay at the top level as the landing/overview pages. Empty
// categories (e.g. for a user without the relevant capabilities) are hidden by
// Moodle automatically.
$ADMIN->add('educheckoutsms_core', new admin_category(
    'educheckoutsms_finance',
    new lang_string('admincat_finance', 'local_educheckoutsms_core')
));
$ADMIN->add('educheckoutsms_core', new admin_category(
    'educheckoutsms_people',
    new lang_string('admincat_people', 'local_educheckoutsms_core')
));
$ADMIN->add('educheckoutsms_core', new admin_category(
    'educheckoutsms_scheduling',
    new lang_string('admincat_scheduling', 'local_educheckoutsms_core')
));
$ADMIN->add('educheckoutsms_core', new admin_category(
    'educheckoutsms_welfare',
    new lang_string('admincat_welfare', 'local_educheckoutsms_core')
));
$ADMIN->add('educheckoutsms_core', new admin_category(
    'educheckoutsms_certificates',
    new lang_string('admincat_certificates', 'local_educheckoutsms_core')
));
$ADMIN->add('educheckoutsms_core', new admin_category(
    'educheckoutsms_analytics',
    new lang_string('admincat_analytics', 'local_educheckoutsms_core')
));
$ADMIN->add('educheckoutsms_core', new admin_category(
    'educheckoutsms_platform',
    new lang_string('admincat_platform', 'local_educheckoutsms_core')
));

// Dashboard — read-only summary landing page for the platform.
$ADMIN->add(
    'educheckoutsms_core',
    new admin_externalpage(
        'local_educheckoutsms_core_dashboard',
        new lang_string('dashboard_nav', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/dashboard.php'),
        'local/educheckoutsms_core:viewdashboard'
    )
);

// Pathway registry — read-only status page for every known pathway.
$ADMIN->add(
    'educheckoutsms_core',
    new admin_externalpage(
        'local_educheckoutsms_core_registry',
        new lang_string('pathway_registry', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/index.php'),
        'local/educheckoutsms_core:managepathways'
    )
);

// Payments report — recent ledger payments, with a refund action for
// holders of the managepayments capability.
$ADMIN->add(
    'educheckoutsms_finance',
    new admin_externalpage(
        'local_educheckoutsms_core_payments_report',
        new lang_string('payments_report', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/payments_report.php'),
        'local/educheckoutsms_core:viewreports'
    )
);

// Invoices report — recent tax invoices, with download and (for managepayments
// holders) a manual email-to-buyer action.
$ADMIN->add(
    'educheckoutsms_finance',
    new admin_externalpage(
        'local_educheckoutsms_core_invoices_report',
        new lang_string('invoices_report', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/invoices_report.php'),
        'local/educheckoutsms_core:viewreports'
    )
);

// Student accounts — fee charges (dues), balances, and payment allocations.
$ADMIN->add(
    'educheckoutsms_finance',
    new admin_externalpage(
        'local_educheckoutsms_core_fees_accounts',
        new lang_string('fees_accounts', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/fees_accounts.php'),
        'local/educheckoutsms_core:managefees'
    )
);

// Fee structures — rules that assess charges (manually or on enrolment).
$ADMIN->add(
    'educheckoutsms_finance',
    new admin_externalpage(
        'local_educheckoutsms_core_feestructures',
        new lang_string('feestructures', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/fee_structures.php'),
        'local/educheckoutsms_core:managefees'
    )
);

// Adjustment rules — discounts, scholarships, and fines.
$ADMIN->add(
    'educheckoutsms_finance',
    new admin_externalpage(
        'local_educheckoutsms_core_adjustrules',
        new lang_string('adjustment_rules', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/adjustment_rules.php'),
        'local/educheckoutsms_core:managefees'
    )
);

// Admissions review — the application queue and per-application decisions.
$ADMIN->add(
    'educheckoutsms_people',
    new admin_externalpage(
        'local_educheckoutsms_core_admissions_review',
        new lang_string('admissions_review', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/admissions.php'),
        'local/educheckoutsms_core:manageadmissions'
    )
);

// Guardians — link guardian users to the learners they may follow.
$ADMIN->add(
    'educheckoutsms_people',
    new admin_externalpage(
        'local_educheckoutsms_core_guardians',
        new lang_string('guardians', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/guardians.php'),
        'local/educheckoutsms_core:manageguardians'
    )
);

// Timetabling resources — the rooms, equipment, and faculty a schedule books.
$ADMIN->add(
    'educheckoutsms_scheduling',
    new admin_externalpage(
        'local_educheckoutsms_core_resources',
        new lang_string('resources', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/resources.php'),
        'local/educheckoutsms_core:managetimetabling'
    )
);

// Schedule — sessions booked against resources, conflict-free.
$ADMIN->add(
    'educheckoutsms_scheduling',
    new admin_externalpage(
        'local_educheckoutsms_core_schedule',
        new lang_string('schedule', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/schedule.php'),
        'local/educheckoutsms_core:managetimetabling'
    )
);

// Clash report — learners double-booked across overlapping sessions.
$ADMIN->add(
    'educheckoutsms_scheduling',
    new admin_externalpage(
        'local_educheckoutsms_core_clashes',
        new lang_string('clashes', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/clashes.php'),
        'local/educheckoutsms_core:managetimetabling'
    )
);

// Attendance — mark a session's enrolled learners present/absent/late/excused.
$ADMIN->add(
    'educheckoutsms_scheduling',
    new admin_externalpage(
        'local_educheckoutsms_core_attendance',
        new lang_string('attendance_mark', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/attendance.php'),
        'local/educheckoutsms_core:manageattendance'
    )
);

// Attendance report — per-learner attendance summary for a course.
$ADMIN->add(
    'educheckoutsms_scheduling',
    new admin_externalpage(
        'local_educheckoutsms_core_attendance_report',
        new lang_string('attendance_report', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/attendance_report.php'),
        'local/educheckoutsms_core:manageattendance'
    )
);

// Welfare profiles — a learner's emergency contacts and medical/dietary needs.
$ADMIN->add(
    'educheckoutsms_welfare',
    new admin_externalpage(
        'local_educheckoutsms_core_welfare',
        new lang_string('welfare_manage', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/welfare.php'),
        'local/educheckoutsms_core:managewelfare'
    )
);

// Document vault — a learner's inbound documents (IDs, prior transcripts).
$ADMIN->add(
    'educheckoutsms_welfare',
    new admin_externalpage(
        'local_educheckoutsms_core_documents',
        new lang_string('document_vault', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/documents.php'),
        'local/educheckoutsms_core:managewelfare'
    )
);

// Outcome analytics — cross-domain dashboard of attendance, fees, completion.
$ADMIN->add(
    'educheckoutsms_analytics',
    new admin_externalpage(
        'local_educheckoutsms_core_analytics',
        new lang_string('analytics_dashboard', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/analytics.php'),
        'local/educheckoutsms_core:viewreports'
    )
);

// Licensing — set the billing tier and activate pathways.
$ADMIN->add(
    'educheckoutsms_finance',
    new admin_externalpage(
        'local_educheckoutsms_core_licensing',
        new lang_string('licence_nav', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/licensing.php'),
        'local/educheckoutsms_core:managelicensing'
    )
);

// Certificate templates — author the certificate layouts (list/add/edit/delete).
$ADMIN->add(
    'educheckoutsms_certificates',
    new admin_externalpage(
        'local_educheckoutsms_core_templates',
        new lang_string('managetemplates', 'local_educheckoutsms_core'),
        new moodle_url('/local/educheckoutsms_core/templates.php'),
        'local/educheckoutsms_core:managecertificates'
    )
);

if ($hassiteconfig) {
    // General settings page.
    $settingsgeneral = new admin_settingpage(
        'local_educheckoutsms_core_general',
        new lang_string('settings_general', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:managesettings'
    );

    $settingsgeneral->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/platform_name',
            new lang_string('setting_platform_name', 'local_educheckoutsms_core'),
            new lang_string('setting_platform_name_desc', 'local_educheckoutsms_core'),
            'EducheckoutSMS Platform',
            PARAM_TEXT
        )
    );

    $settingsgeneral->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/timezone',
            new lang_string('setting_timezone', 'local_educheckoutsms_core'),
            new lang_string('setting_timezone_desc', 'local_educheckoutsms_core'),
            'Australia/Sydney',
            PARAM_TEXT
        )
    );

    // Kill-switch for the nightly enrolment-count task (CLAUDE.md §8).
    // Ticked by default; unticking halts the count and its overage notices.
    $settingsgeneral->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/enable_enrolment_count',
            new lang_string('setting_enable_enrolment_count', 'local_educheckoutsms_core'),
            new lang_string('setting_enable_enrolment_count_desc', 'local_educheckoutsms_core'),
            1
        )
    );

    $ADMIN->add('educheckoutsms_platform', $settingsgeneral);

    // Payment settings page.
    $settingspayment = new admin_settingpage(
        'local_educheckoutsms_core_payment',
        new lang_string('settings_payment', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:managepayments'
    );

    // Master kill-switch for payments (CLAUDE.md §8). Off by default so no
    // charge can start until keys are configured and payments deliberately
    // enabled; the checkout flow refuses to run while this is unticked.
    $settingspayment->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/payments_enabled',
            new lang_string('setting_payments_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_payments_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    $settingspayment->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/stripe_key',
            new lang_string('setting_stripe_key', 'local_educheckoutsms_core'),
            new lang_string('setting_stripe_key_desc', 'local_educheckoutsms_core'),
            '',
            PARAM_TEXT
        )
    );

    // Note: stripe_secret uses configpasswordunmask so the value is
    // stored encrypted in mdl_config and masked in the UI by default.
    $settingspayment->add(
        new admin_setting_configpasswordunmask(
            'local_educheckoutsms_core/stripe_secret',
            new lang_string('setting_stripe_secret', 'local_educheckoutsms_core'),
            new lang_string('setting_stripe_secret_desc', 'local_educheckoutsms_core'),
            ''
        )
    );

    // The webhook signing secret (whsec_...) authenticates Stripe's event
    // deliveries to webhook.php; without it no webhook is accepted.
    $settingspayment->add(
        new admin_setting_configpasswordunmask(
            'local_educheckoutsms_core/stripe_webhook_secret',
            new lang_string('setting_stripe_webhook_secret', 'local_educheckoutsms_core'),
            new lang_string('setting_stripe_webhook_secret_desc', 'local_educheckoutsms_core'),
            ''
        )
    );

    // Surface whether live or test keys are configured, so nobody discovers
    // the difference by charging a real card. Only the key prefix is read;
    // the secret value itself is never rendered. Anything that is not a known
    // test prefix is treated as live — a restricted live key (rk_live_) can
    // create real charges, so the label must fail toward the warning.
    $stripesecret = get_config('local_educheckoutsms_core', 'stripe_secret');
    if (!empty($stripesecret)) {
        $isteststripekey = (strpos($stripesecret, 'sk_test_') === 0)
            || (strpos($stripesecret, 'rk_test_') === 0);
        $stripemode = $isteststripekey
            ? new lang_string('stripe_mode_test', 'local_educheckoutsms_core')
            : new lang_string('stripe_mode_live', 'local_educheckoutsms_core');
        $settingspayment->add(
            new admin_setting_description(
                'local_educheckoutsms_core/stripe_mode_notice',
                new lang_string('stripe_mode', 'local_educheckoutsms_core'),
                $stripemode
            )
        );
    }

    $settingspayment->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/gst_rate',
            new lang_string('setting_gst_rate', 'local_educheckoutsms_core'),
            new lang_string('setting_gst_rate_desc', 'local_educheckoutsms_core'),
            '10',
            PARAM_INT
        )
    );

    $settingspayment->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/currency',
            new lang_string('setting_currency', 'local_educheckoutsms_core'),
            new lang_string('setting_currency_desc', 'local_educheckoutsms_core'),
            'AUD',
            PARAM_ALPHA
        )
    );

    $ADMIN->add('educheckoutsms_finance', $settingspayment);

    // Invoicing settings page — the tax-invoice kill-switch, the business
    // identity printed on invoices, and the invoice-number prefix. Held behind
    // managepayments, matching the payments report and refund action.
    $settingsinvoicing = new admin_settingpage(
        'local_educheckoutsms_core_invoicing',
        new lang_string('settings_invoicing', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:managepayments'
    );

    // Kill-switch for tax-invoice generation (CLAUDE.md §8). Off by default so
    // no invoice is issued until the business identity below is filled in and
    // invoicing is deliberately enabled; both the on-settlement and the manual
    // generate paths refuse to run while this is unticked.
    $settingsinvoicing->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/invoicing_enabled',
            new lang_string('setting_invoicing_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_invoicing_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // Alphanumeric prefix for invoice numbers, e.g. INV in INV-2026-000042.
    // Restricted by regex to 1-16 letters/digits: keeps the number filename-safe
    // and short enough that the formatted value always fits the 64-char column.
    $settingsinvoicing->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/invoice_number_prefix',
            new lang_string('setting_invoice_number_prefix', 'local_educheckoutsms_core'),
            new lang_string('setting_invoice_number_prefix_desc', 'local_educheckoutsms_core'),
            'INV',
            '/^[a-zA-Z0-9]{1,16}$/'
        )
    );

    $settingsinvoicing->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/invoice_business_name',
            new lang_string('setting_invoice_business_name', 'local_educheckoutsms_core'),
            new lang_string('setting_invoice_business_name_desc', 'local_educheckoutsms_core'),
            '',
            PARAM_TEXT
        )
    );

    // The seller ABN printed on the tax invoice. Free text so a formatted ABN
    // (with spaces) is preserved exactly as entered.
    $settingsinvoicing->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/invoice_business_abn',
            new lang_string('setting_invoice_business_abn', 'local_educheckoutsms_core'),
            new lang_string('setting_invoice_business_abn_desc', 'local_educheckoutsms_core'),
            '',
            PARAM_TEXT
        )
    );

    $settingsinvoicing->add(
        new admin_setting_configtextarea(
            'local_educheckoutsms_core/invoice_business_address',
            new lang_string('setting_invoice_business_address', 'local_educheckoutsms_core'),
            new lang_string('setting_invoice_business_address_desc', 'local_educheckoutsms_core'),
            '',
            PARAM_TEXT
        )
    );

    // Opt-in: email a generated invoice to the buyer as a PDF attachment. Off by
    // default and also subject to the email kill-switch on the Communication page.
    $settingsinvoicing->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/email_invoice_on_issue',
            new lang_string('setting_email_invoice_on_issue', 'local_educheckoutsms_core'),
            new lang_string('setting_email_invoice_on_issue_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    $ADMIN->add('educheckoutsms_finance', $settingsinvoicing);

    // Fees settings page — the master switch for the receivables subsystem. Held
    // behind managefees, matching the student-accounts page.
    $settingsfees = new admin_settingpage(
        'local_educheckoutsms_core_fees',
        new lang_string('settings_fees', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:managefees'
    );

    // Kill-switch for fees (CLAUDE.md §8). Off by default: with it unticked no
    // charge is auto-assessed and the fee checkout refuses to run. Manual
    // administration of existing charges stays available either way.
    $settingsfees->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/fees_enabled',
            new lang_string('setting_fees_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_fees_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    $ADMIN->add('educheckoutsms_finance', $settingsfees);

    // Admissions settings page — the master switch for the applications
    // subsystem. Held behind manageadmissions, matching the review pages.
    $settingsadmissions = new admin_settingpage(
        'local_educheckoutsms_core_admissions',
        new lang_string('settings_admissions', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:manageadmissions'
    );

    // Kill-switch for admissions (CLAUDE.md §8). Off by default: with it
    // unticked the apply page refuses to lodge an application. Existing
    // applications stay visible and manageable either way.
    $settingsadmissions->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/admissions_enabled',
            new lang_string('setting_admissions_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_admissions_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // Notify an applicant when a reviewer changes their application status. On
    // by default; the communication kill-switch and each user's own message
    // preferences still apply.
    $settingsadmissions->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/admissions_notify_applicant',
            new lang_string('setting_admissions_notify_applicant', 'local_educheckoutsms_core'),
            new lang_string('setting_admissions_notify_applicant_desc', 'local_educheckoutsms_core'),
            1
        )
    );

    // Opt-in: enrol an applicant into the course when their application is
    // accepted. Off by default so acceptance stays a review decision until a
    // site deliberately turns automatic enrolment on. Uses manual enrolment.
    $settingsadmissions->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/admissions_enrol_on_accept',
            new lang_string('setting_admissions_enrol_on_accept', 'local_educheckoutsms_core'),
            new lang_string('setting_admissions_enrol_on_accept_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    $ADMIN->add('educheckoutsms_people', $settingsadmissions);

    // Guardians settings page — the master switch for the guardian portal. Held
    // behind manageguardians, matching the guardian-links page.
    $settingsguardians = new admin_settingpage(
        'local_educheckoutsms_core_guardians_settings',
        new lang_string('settings_guardians', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:manageguardians'
    );

    // Kill-switch for the guardian portal (CLAUDE.md §8). Off by default: with
    // it unticked the guardian-facing portal is unavailable, though an admin can
    // still manage the guardian↔learner links either way.
    $settingsguardians->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/guardians_enabled',
            new lang_string('setting_guardians_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_guardians_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // Guardian alerts (CLAUDE.md §8 kill-switch). Off by default: with it on, a
    // linked learner's guardians are emailed when that learner's course
    // application status changes. Requires the guardian portal and messaging.
    $settingsguardians->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/guardian_alerts_enabled',
            new lang_string('setting_guardian_alerts_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_guardian_alerts_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // A separate opt-in for guardian fee-arrears alerts (CLAUDE.md §8), kept
    // distinct from the application-status switch above so enabling course
    // messages never silently starts sending financial notices. Off by default:
    // when on, a linked learner's guardians are emailed once per overdue charge.
    $settingsguardians->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/guardian_arrears_enabled',
            new lang_string('setting_guardian_arrears_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_guardian_arrears_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // Require the learner's consent before a new guardian link is active. Off
    // by default and forward-only: existing links stay active, and only links
    // created while this is on start pending until the learner approves them.
    $settingsguardians->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/guardian_consent_required',
            new lang_string('setting_guardian_consent_required', 'local_educheckoutsms_core'),
            new lang_string('setting_guardian_consent_required_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    $ADMIN->add('educheckoutsms_people', $settingsguardians);

    // Timetabling settings page — the master switch for the scheduling surface.
    // Held behind managetimetabling, matching the resources page.
    $settingstimetabling = new admin_settingpage(
        'local_educheckoutsms_core_timetabling_settings',
        new lang_string('settings_timetabling', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:managetimetabling'
    );

    // Kill-switch for timetabling (CLAUDE.md §8). Off by default: with it
    // unticked the scheduling pages are unavailable.
    $settingstimetabling->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/timetabling_enabled',
            new lang_string('setting_timetabling_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_timetabling_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    $ADMIN->add('educheckoutsms_scheduling', $settingstimetabling);

    // Attendance settings page — the master switch for session attendance.
    // Held behind manageattendance, matching the marking pages.
    $settingsattendance = new admin_settingpage(
        'local_educheckoutsms_core_attendance_settings',
        new lang_string('settings_attendance', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:manageattendance'
    );

    // Kill-switch for attendance (CLAUDE.md §8). Off by default: with it
    // unticked the attendance-marking and register pages are unavailable.
    $settingsattendance->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/attendance_enabled',
            new lang_string('setting_attendance_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_attendance_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // Absence-alert opt-in (CLAUDE.md §8). Separate from the attendance switch
    // and the guardian-arrears switch, so enabling one notice never silently
    // opts a site into another. Also needs the guardian portal enabled.
    $settingsattendance->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/attendance_alerts_enabled',
            new lang_string('setting_attendance_alerts_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_attendance_alerts_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    $ADMIN->add('educheckoutsms_scheduling', $settingsattendance);

    // Welfare settings page — the master switch for welfare profiles. Held
    // behind managewelfare, matching the welfare page.
    $settingswelfare = new admin_settingpage(
        'local_educheckoutsms_core_welfare_settings',
        new lang_string('settings_welfare', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:managewelfare'
    );

    // Kill-switch for welfare profiles (CLAUDE.md §8). Off by default: with it
    // unticked the welfare pages are unavailable. This is sensitive health data,
    // so a site opts in deliberately.
    $settingswelfare->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/welfare_enabled',
            new lang_string('setting_welfare_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_welfare_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // Separate kill-switch for the document vault (CLAUDE.md §8), kept distinct
    // from the welfare-profile switch so enabling one surface never silently
    // opens the other. Off by default: with it unticked no inbound document can
    // be uploaded or downloaded.
    $settingswelfare->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/document_vault_enabled',
            new lang_string('setting_document_vault_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_document_vault_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // Learner self-service opt-in (CLAUDE.md §8), cross-cutting both welfare
    // profiles and the document vault. Off by default so enabling either admin
    // surface never silently lets learners edit their own records. Each learner
    // page also needs its own subsystem switch on.
    $settingswelfare->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/welfare_selfservice_enabled',
            new lang_string('setting_welfare_selfservice_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_welfare_selfservice_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // Document-retention kill-switch (CLAUDE.md §8). Off by default: with it
    // unticked the nightly sweep never deletes a document. When on, documents
    // older than the retention period below are purged. Runs independently of
    // the vault UI switch so old documents are still cleared for compliance.
    $settingswelfare->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/document_retention_enabled',
            new lang_string('setting_document_retention_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_document_retention_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // How many whole months a vault document is kept before the retention sweep
    // deletes it. Default 60 (five years); a site sets this to match its records
    // policy. Zero disables purging even when the switch above is on.
    $settingswelfare->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/document_retention_months',
            new lang_string('setting_document_retention_months', 'local_educheckoutsms_core'),
            new lang_string('setting_document_retention_months_desc', 'local_educheckoutsms_core'),
            '60',
            PARAM_INT
        )
    );

    $ADMIN->add('educheckoutsms_welfare', $settingswelfare);

    // Analytics settings page — the master switch for the outcome dashboard.
    $settingsanalytics = new admin_settingpage(
        'local_educheckoutsms_core_analytics_settings',
        new lang_string('settings_analytics', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:managesettings'
    );

    // Kill-switch for analytics (CLAUDE.md §8). Off by default: with it unticked
    // the outcome analytics surface is unavailable.
    $settingsanalytics->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/analytics_enabled',
            new lang_string('setting_analytics_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_analytics_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // Opt-in for the weekly outcome-analytics digest email to administrators.
    // Off by default and separate from the analytics kill-switch, so enabling
    // the dashboard never silently starts sending scheduled email. Also subject
    // to the communication kill-switch on the Communication settings page.
    $settingsanalytics->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/analytics_digest_enabled',
            new lang_string('setting_analytics_digest_enabled', 'local_educheckoutsms_core'),
            new lang_string('setting_analytics_digest_enabled_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    $ADMIN->add('educheckoutsms_analytics', $settingsanalytics);

    // Licensing settings page — term length, the expiry kill-switch, and the
    // Stripe price id for each purchasable pathway. Pricing lives in the Stripe
    // dashboard; only the price id is referenced here, so this plugin never owns
    // an amount. Held behind managelicensing, matching the licensing page.
    $settingslicensing = new admin_settingpage(
        'local_educheckoutsms_core_licensing_settings',
        new lang_string('settings_licensing', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:managelicensing'
    );

    // Term a purchased pathway licence lasts before the nightly expiry sweep
    // revokes it. Whole months, applied from the moment the purchase settles.
    $settingslicensing->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/licence_term_months',
            new lang_string('setting_licence_term_months', 'local_educheckoutsms_core'),
            new lang_string('setting_licence_term_months_desc', 'local_educheckoutsms_core'),
            '12',
            PARAM_INT
        )
    );

    // How many days before a term licence lapses to warn administrators, so a
    // renewal can happen before service is interrupted.
    $settingslicensing->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/licence_expiry_warn_days',
            new lang_string('setting_licence_expiry_warn_days', 'local_educheckoutsms_core'),
            new lang_string('setting_licence_expiry_warn_days_desc', 'local_educheckoutsms_core'),
            '14',
            PARAM_INT
        )
    );

    // Kill-switch for the expiry sweep (CLAUDE.md §8). Ticked by default;
    // unticking pauses automatic revocation of lapsed term licences.
    $settingslicensing->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/enable_licence_expiry',
            new lang_string('setting_enable_licence_expiry', 'local_educheckoutsms_core'),
            new lang_string('setting_enable_licence_expiry_desc', 'local_educheckoutsms_core'),
            1
        )
    );

    // One Stripe price id per known pathway. A pathway with a price set here
    // becomes buyable on the licensing page; left blank, it stays manual-only.
    foreach (array_keys(\local_educheckoutsms_core\pathway_registry::get_all_known_pathways()) as $pathwayname) {
        $pathwaylabelkey = 'pathway_' . $pathwayname;
        $pathwaylabel = get_string_manager()->string_exists($pathwaylabelkey, 'local_educheckoutsms_core')
            ? get_string($pathwaylabelkey, 'local_educheckoutsms_core')
            : $pathwayname;

        $settingslicensing->add(
            new admin_setting_configtext(
                'local_educheckoutsms_core/licence_price_' . $pathwayname,
                new lang_string('setting_licence_price', 'local_educheckoutsms_core', $pathwaylabel),
                new lang_string('setting_licence_price_desc', 'local_educheckoutsms_core', $pathwaylabel),
                '',
                PARAM_TEXT
            )
        );
    }

    $ADMIN->add('educheckoutsms_finance', $settingslicensing);

    // Certificate settings page.
    $settingscertificates = new admin_settingpage(
        'local_educheckoutsms_core_certificates',
        new lang_string('settings_certificates', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:managecertificates'
    );

    // Which renderer produces certificates. Read by the certificate engine
    // once it is built; stored here so the choice persists until then.
    $settingscertificates->add(
        new admin_setting_configselect(
            'local_educheckoutsms_core/certificate_engine',
            new lang_string('certificate_engine', 'local_educheckoutsms_core'),
            new lang_string('certificate_engine_desc', 'local_educheckoutsms_core'),
            'builtin',
            [
                'builtin'  => new lang_string('certificate_engine_builtin', 'local_educheckoutsms_core'),
                'external' => new lang_string('certificate_engine_external', 'local_educheckoutsms_core'),
            ]
        )
    );

    // The default certificate layout is now chosen on the Certificate templates
    // page — mark a template there as the site default — so the old free-text
    // setting is retired in favour of a link across to it.
    $settingscertificates->add(
        new admin_setting_description(
            'local_educheckoutsms_core/certificate_template_notice',
            new lang_string('certificate_template', 'local_educheckoutsms_core'),
            new lang_string(
                'certificate_template_moved',
                'local_educheckoutsms_core',
                (new moodle_url('/local/educheckoutsms_core/templates.php'))->out()
            )
        )
    );

    // Opt-in: issue a certificate automatically when a learner completes a
    // course. Off by default; the course_completed observer reads this.
    $settingscertificates->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/autoissue_certificates',
            new lang_string('setting_autoissue_certificates', 'local_educheckoutsms_core'),
            new lang_string('setting_autoissue_certificates_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    // Opt-in: email a newly issued certificate to the recipient as a PDF
    // attachment. Off by default and also subject to the email kill-switch on
    // the Communication settings page.
    $settingscertificates->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/email_certificate_on_issue',
            new lang_string('setting_email_certificate_on_issue', 'local_educheckoutsms_core'),
            new lang_string('setting_email_certificate_on_issue_desc', 'local_educheckoutsms_core'),
            0
        )
    );

    $ADMIN->add('educheckoutsms_certificates', $settingscertificates);

    // Communication settings page.
    $settingscommunication = new admin_settingpage(
        'local_educheckoutsms_core_communication',
        new lang_string('settings_communication', 'local_educheckoutsms_core'),
        'local/educheckoutsms_core:managesettings'
    );

    // Master toggle for outbound platform email. The email framework reads
    // this before sending; off here means no platform email is dispatched.
    $settingscommunication->add(
        new admin_setting_configcheckbox(
            'local_educheckoutsms_core/email_enabled',
            new lang_string('email_enabled', 'local_educheckoutsms_core'),
            new lang_string('email_enabled_desc', 'local_educheckoutsms_core'),
            1
        )
    );

    $settingscommunication->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/email_fromname',
            new lang_string('email_fromname', 'local_educheckoutsms_core'),
            new lang_string('email_fromname_desc', 'local_educheckoutsms_core'),
            '',
            PARAM_TEXT
        )
    );

    // Optional outbound SMS webhook. Left blank, no SMS is attempted.
    $settingscommunication->add(
        new admin_setting_configtext(
            'local_educheckoutsms_core/sms_webhook',
            new lang_string('sms_hook', 'local_educheckoutsms_core'),
            new lang_string('sms_hook_desc', 'local_educheckoutsms_core'),
            '',
            PARAM_URL
        )
    );

    $ADMIN->add('educheckoutsms_platform', $settingscommunication);
}

// Prevent Moodle from auto-generating a default settings page —
// we have registered our own pages above.
$settings = null;
