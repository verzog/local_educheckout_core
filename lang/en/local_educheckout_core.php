<?php
// This file is part of EduCheckout Platform — https://educheckout.com
//
// EduCheckout Platform is proprietary software. Unauthorised copying,
// modification, distribution, or use of this software, via any medium,
// is strictly prohibited unless explicitly authorised in writing by
// Vernon Spain.
//
// @package    local_educheckout_core
// @copyright  2025 Vernon Spain (https://educheckout.com)
// @author     Vernon Spain <hello@educheckout.com>
// @license    Proprietary — see LICENSE.txt in the plugin root for full terms

defined('MOODLE_INTERNAL') || die();

// -----------------------------------------------------------------------
// Plugin identity
// -----------------------------------------------------------------------
$string['pluginname'] = 'EduCheckout Platform';

// -----------------------------------------------------------------------
// Admin navigation
// -----------------------------------------------------------------------
$string['admincat_educheckout_core']        = 'EduCheckout Platform';
$string['settings_general']                 = 'General settings';
$string['settings_payment']                 = 'Payment settings';
$string['settings_certificates']            = 'Certificate settings';
$string['settings_communication']           = 'Communication settings';

// -----------------------------------------------------------------------
// General settings
// -----------------------------------------------------------------------
$string['setting_platform_name']            = 'Platform display name';
$string['setting_platform_name_desc']       = 'The name shown to learners throughout the platform.';
$string['setting_timezone']                 = 'Default timezone';
$string['setting_timezone_desc']            = 'Default timezone for date display. Recommended: Australia/Sydney.';

// -----------------------------------------------------------------------
// Payment settings
// -----------------------------------------------------------------------
$string['setting_stripe_key']               = 'Stripe publishable key';
$string['setting_stripe_key_desc']          = 'Your Stripe Connect publishable key (starts with pk_).';
$string['setting_stripe_secret']            = 'Stripe secret key';
$string['setting_stripe_secret_desc']       = 'Your Stripe Connect secret key. Stored encrypted.';
$string['setting_gst_rate']                 = 'GST rate (%)';
$string['setting_gst_rate_desc']            = 'Australian GST rate applied to all transactions. Default: 10.';
$string['setting_currency']                 = 'Currency';
$string['setting_currency_desc']            = 'Currency for all transactions. Default: AUD.';

// -----------------------------------------------------------------------
// Enrolment framework
// -----------------------------------------------------------------------
$string['enrolment_framework']              = 'Enrolment framework';
$string['enrolment_count']                  = 'Active enrolments';
$string['enrolment_tier']                   = 'Current tier';
$string['enrolment_tier_community']         = 'Community (0–100)';
$string['enrolment_tier_starter']           = 'Starter (101–500)';
$string['enrolment_tier_professional']      = 'Professional (501–2,500)';
$string['enrolment_tier_enterprise']        = 'Enterprise (2,500+)';
$string['enrolment_grace_period']           = 'Grace period active';
$string['enrolment_grace_period_desc']      = 'A 30-day grace period applies when tier limits are exceeded. Reporting is never hard-blocked.';

// -----------------------------------------------------------------------
// Pathway registry
// -----------------------------------------------------------------------
$string['pathway_registry']                 = 'Pathway registry';
$string['pathway_vet']                      = 'VET pathway';
$string['pathway_he']                       = 'Higher Education pathway';
$string['pathway_membership']               = 'Membership pathway';
$string['pathway_shortcourses']             = 'Short Courses pathway';
$string['pathway_not_installed']            = 'This pathway is not installed.';
$string['pathway_not_licensed']             = 'This pathway is not licensed for your site.';

// -----------------------------------------------------------------------
// Certificate engine
// -----------------------------------------------------------------------
$string['certificate_engine']               = 'Certificate engine';
$string['certificate_template']             = 'Certificate template';
$string['certificate_template_desc']        = 'Select the default certificate template for this site.';
$string['certificate_issued']               = 'Certificate issued';
$string['certificate_download']             = 'Download certificate';
$string['certificate_verify']               = 'Verify certificate';

// -----------------------------------------------------------------------
// Communication framework
// -----------------------------------------------------------------------
$string['communication_framework']          = 'Communication framework';
$string['email_template']                   = 'Email template';
$string['sms_hook']                         = 'SMS hook';

// -----------------------------------------------------------------------
// Capabilities (used in access.php — keep in sync)
// -----------------------------------------------------------------------
$string['educheckout_core:viewdashboard']   = 'View EduCheckout Platform dashboard';
$string['educheckout_core:managesettings']  = 'Manage EduCheckout Platform settings';
$string['educheckout_core:managepayments']  = 'Manage payment settings and transactions';
$string['educheckout_core:managecertificates'] = 'Manage certificate templates';
$string['educheckout_core:viewreports']     = 'View EduCheckout Platform reports';
$string['educheckout_core:managepathways']  = 'Manage pathway registrations';

// -----------------------------------------------------------------------
// Privacy API
// -----------------------------------------------------------------------
$string['privacy:metadata:educheckout_core_users']              = 'EduCheckout Platform stores extended identity fields for each user.';
$string['privacy:metadata:educheckout_core_users:userid']       = 'The Moodle user ID this record belongs to.';
$string['privacy:metadata:educheckout_core_users:created']      = 'The date this record was created.';
$string['privacy:metadata:educheckout_core_users:modified']     = 'The date this record was last modified.';
$string['privacy:metadata:educheckout_core_payments']           = 'EduCheckout Platform stores payment transaction records.';
$string['privacy:metadata:educheckout_core_payments:userid']    = 'The Moodle user ID associated with this payment.';
$string['privacy:metadata:educheckout_core_payments:amount']    = 'The amount charged in AUD.';
$string['privacy:metadata:educheckout_core_payments:timecreated'] = 'The date and time this payment was recorded.';

// -----------------------------------------------------------------------
// Message providers
// Shown on each admin's notification preferences page under their profile.
// Key format: messageprovider:{provider_name}
// -----------------------------------------------------------------------
$string['messageprovider:tier_overage'] = 'EduCheckout Platform tier overage alerts';

// -----------------------------------------------------------------------
// Scheduled task
// -----------------------------------------------------------------------
$string['task_count_enrolments'] = 'EduCheckout Platform: count active enrolments';

// -----------------------------------------------------------------------
// Tier overage notifications (sent to admins by the nightly task)
// -----------------------------------------------------------------------
$string['notification_overage_subject']
    = 'EduCheckout Platform — tier upgrade required';
$string['notification_overage_body']
    = 'Your site currently has {$a->count} active enrolments, placing it in the
{$a->currenttier} tier. Your current licence covers the {$a->licensedtier} tier.

A 30-day grace period is now active. Reporting and all platform features
continue to work normally during this period.

Please upgrade your licence at {$a->upgradeurl} to avoid further notices.';

$string['notification_overage_expired_subject']
    = 'EduCheckout Platform — grace period expired, upgrade required';
$string['notification_overage_expired_body']
    = 'Your EduCheckout Platform grace period has expired.

Your site has {$a->count} active enrolments ({$a->currenttier} tier) but is
licenced for the {$a->licensedtier} tier. All features and reporting continue
to work — this is a billing notice only.

Please upgrade your licence at {$a->upgradeurl}.';

// -----------------------------------------------------------------------
// Pathway registry (admin page)
// -----------------------------------------------------------------------
$string['registry_heading']           = 'Pathway registry';
$string['registry_intro']             = 'The following pathways are available for EduCheckout Platform. Each pathway must be installed and licenced before it can be used.';
$string['registry_col_pathway']       = 'Pathway';
$string['registry_col_component']     = 'Component';
$string['registry_col_installed']     = 'Installed';
$string['registry_col_licensed']      = 'Licenced';
$string['registry_col_status']        = 'Status';
$string['registry_status_active']     = 'Active';
$string['registry_status_unlicensed'] = 'Installed — not licenced';
$string['registry_status_missing']    = 'Not installed';
$string['registry_upgrade_link']      = 'Upgrade licence';

// -----------------------------------------------------------------------
// Errors
// -----------------------------------------------------------------------
$string['error_pathway_not_found']          = 'The requested pathway could not be found.';
$string['error_payment_failed']             = 'Payment could not be processed. Please try again or contact support.';
$string['error_certificate_failed']         = 'Certificate generation failed. Please contact your administrator.';
$string['error_stripe_not_configured']      = 'Stripe Connect is not configured. Please contact your administrator.';
$string['error_enrolment_sync_failed']      = 'Enrolment record could not be synchronised. Please contact your administrator.';
$string['error_certificate_expired']        = 'This certificate has expired and is no longer valid.';
$string['error_certificate_invalid']        = 'This certificate code is not valid.';
