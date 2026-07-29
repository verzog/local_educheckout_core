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
 * Capability definitions for the EducheckoutSMS Platform core plugin.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

defined('MOODLE_INTERNAL') || die();

// Capability definitions for local_educheckoutsms_core.
//
// Namespace:  local/educheckoutsms_core:<capability>
// Context:    CONTEXT_SYSTEM for all platform-level capabilities.
//
// Archetype defaults follow the principle of least privilege:
// - manager       gets everything except destructive ops by default.
// - editingteacher / teacher get view-only where appropriate.
// - student / guest get nothing by default (explicit grant required).

$capabilities = [

    // Dashboard.
    'local/educheckoutsms_core:viewdashboard' => [
        'captype'       => 'read',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager'        => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'teacher'        => CAP_ALLOW,
        ],
    ],

    // Platform settings.
    'local/educheckoutsms_core:managesettings' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Payment administration.
    'local/educheckoutsms_core:managepayments' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Certificate templates.
    'local/educheckoutsms_core:managecertificates' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Reports.
    'local/educheckoutsms_core:viewreports' => [
        'captype'       => 'read',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Pathway registry.
    'local/educheckoutsms_core:managepathways' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Licence and tier management.
    'local/educheckoutsms_core:managelicensing' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Fees and student-account (charges) administration.
    'local/educheckoutsms_core:managefees' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    'local/educheckoutsms_core:manageadmissions' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Guardian-to-learner relationship management.
    'local/educheckoutsms_core:manageguardians' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Timetabling: bookable resources and the schedule.
    'local/educheckoutsms_core:managetimetabling' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Attendance: mark and review per-session attendance. This is a
    // system-level admin surface (Site administration → EducheckoutSMS), listing
    // sessions across every course, so it is manager-only — matching the
    // timetabling admin pages. A per-course, teacher-facing marking surface
    // would need a course-context capability and is a separate future build.
    'local/educheckoutsms_core:manageattendance' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

    // Welfare profiles: view and edit a learner's emergency contacts and
    // medical/dietary needs. This is sensitive (special-category) health data
    // held at system level, so it is manager-only by default — no
    // editingteacher/teacher archetype — and any wider access must be an
    // explicit, deliberate grant.
    'local/educheckoutsms_core:managewelfare' => [
        'captype'       => 'write',
        'contextlevel'  => CONTEXT_SYSTEM,
        'archetypes'    => [
            'manager' => CAP_ALLOW,
        ],
    ],

];
