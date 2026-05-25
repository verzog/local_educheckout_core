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

// ---------------------------------------------------------------------------
// EduCheckout Platform — admin navigation registration.
//
// This file owns the top-level admin category 'educheckout_core', labelled
// "EduCheckout Platform". All pathway plugins register their own
// sub-categories under this parent using:
//
//   $ADMIN->add('educheckout_core', new admin_category('educheckout_vet', ...));
//
// All admin pages use the $ADMIN->add() pattern exclusively —
// no custom navigation code.
// ---------------------------------------------------------------------------

if ($hassiteconfig) {

    // -----------------------------------------------------------------------
    // Top-level category: "EduCheckout Platform"
    // Appears in Site Administration alongside standard Moodle categories.
    // -----------------------------------------------------------------------
    $ADMIN->add(
        'root',
        new admin_category(
            'educheckout_core',
            new lang_string('admincat_educheckout_core', 'local_educheckout_core')
        )
    );

    // -----------------------------------------------------------------------
    // General settings page
    // -----------------------------------------------------------------------
    $settings_general = new admin_settingpage(
        'local_educheckout_core_general',
        new lang_string('settings_general', 'local_educheckout_core'),
        'local/educheckout_core:managesettings'
    );

    $settings_general->add(
        new admin_setting_configtext(
            'local_educheckout_core/platform_name',
            new lang_string('setting_platform_name', 'local_educheckout_core'),
            new lang_string('setting_platform_name_desc', 'local_educheckout_core'),
            'EduCheckout Platform',
            PARAM_TEXT
        )
    );

    $settings_general->add(
        new admin_setting_configtext(
            'local_educheckout_core/timezone',
            new lang_string('setting_timezone', 'local_educheckout_core'),
            new lang_string('setting_timezone_desc', 'local_educheckout_core'),
            'Australia/Sydney',
            PARAM_TEXT
        )
    );

    $ADMIN->add('educheckout_core', $settings_general);

    // -----------------------------------------------------------------------
    // Payment settings page
    // -----------------------------------------------------------------------
    $settings_payment = new admin_settingpage(
        'local_educheckout_core_payment',
        new lang_string('settings_payment', 'local_educheckout_core'),
        'local/educheckout_core:managepayments'
    );

    $settings_payment->add(
        new admin_setting_configtext(
            'local_educheckout_core/stripe_key',
            new lang_string('setting_stripe_key', 'local_educheckout_core'),
            new lang_string('setting_stripe_key_desc', 'local_educheckout_core'),
            '',
            PARAM_TEXT
        )
    );

    // Note: stripe_secret uses configpasswordunmask so the value is
    // stored encrypted in mdl_config and masked in the UI by default.
    $settings_payment->add(
        new admin_setting_configpasswordunmask(
            'local_educheckout_core/stripe_secret',
            new lang_string('setting_stripe_secret', 'local_educheckout_core'),
            new lang_string('setting_stripe_secret_desc', 'local_educheckout_core'),
            ''
        )
    );

    $settings_payment->add(
        new admin_setting_configtext(
            'local_educheckout_core/gst_rate',
            new lang_string('setting_gst_rate', 'local_educheckout_core'),
            new lang_string('setting_gst_rate_desc', 'local_educheckout_core'),
            '10',
            PARAM_INT
        )
    );

    $settings_payment->add(
        new admin_setting_configtext(
            'local_educheckout_core/currency',
            new lang_string('setting_currency', 'local_educheckout_core'),
            new lang_string('setting_currency_desc', 'local_educheckout_core'),
            'AUD',
            PARAM_ALPHA
        )
    );

    $ADMIN->add('educheckout_core', $settings_payment);

    // -----------------------------------------------------------------------
    // Certificate settings page (stub — populated when certificate
    // engine classes are built)
    // -----------------------------------------------------------------------
    $settings_certificates = new admin_settingpage(
        'local_educheckout_core_certificates',
        new lang_string('settings_certificates', 'local_educheckout_core'),
        'local/educheckout_core:managecertificates'
    );

    $ADMIN->add('educheckout_core', $settings_certificates);

    // -----------------------------------------------------------------------
    // Communication settings page (stub — populated when email/SMS
    // framework classes are built)
    // -----------------------------------------------------------------------
    $settings_communication = new admin_settingpage(
        'local_educheckout_core_communication',
        new lang_string('settings_communication', 'local_educheckout_core'),
        'local/educheckout_core:managesettings'
    );

    $ADMIN->add('educheckout_core', $settings_communication);

    // Prevent Moodle from auto-generating a default settings page —
    // we have registered our own pages above.
    $settings = null;
}
