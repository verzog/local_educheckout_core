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
// Capability definitions for local_educheckout_core.
//
// Namespace:  local/educheckout_core:<capability>
// Context:    CONTEXT_SYSTEM for all platform-level capabilities.
//
// Archetype defaults follow the principle of least privilege:
//   - manager       gets everything except destructive ops by default.
//   - editingteacher / teacher get view-only where appropriate.
//   - student / guest get nothing by default (explicit grant required).
// ---------------------------------------------------------------------------

$capabilities = [

    // -----------------------------------------------------------------------
    // Dashboard
    // -----------------------------------------------------------------------
    'local/educheckout_core:viewdashboard' => [
        'captype'       => 'read',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager'        => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'teacher'        => CAP_ALLOW,
        ],
    ],

    // -----------------------------------------------------------------------
    // Platform settings
    // -----------------------------------------------------------------------
    'local/educheckout_core:managesettings' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // -----------------------------------------------------------------------
    // Payment administration
    // -----------------------------------------------------------------------
    'local/educheckout_core:managepayments' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // -----------------------------------------------------------------------
    // Certificate templates
    // -----------------------------------------------------------------------
    'local/educheckout_core:managecertificates' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // -----------------------------------------------------------------------
    // Reports
    // -----------------------------------------------------------------------
    'local/educheckout_core:viewreports' => [
        'captype'       => 'read',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // -----------------------------------------------------------------------
    // Pathway registry
    // -----------------------------------------------------------------------
    'local/educheckout_core:managepathways' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

];
