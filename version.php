<?php
// Copyright (c) 2025 Vernon Spain. All rights reserved.
//
// This file is part of the EduCheckout Platform, proprietary software
// developed by Vernon Spain (https://educheckout.com). It is not free
// software and is not released under the GNU General Public License.
//
// Unauthorised copying, distribution, modification, or use of this file,
// in whole or in part, via any medium, is strictly prohibited without the
// prior written permission of Vernon Spain. The software is provided "as
// is", without warranty of any kind, express or implied.

/**
 * Version metadata for the EduCheckout Platform core plugin.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component    = 'local_educheckout_core';
$plugin->version      = 2026062800;   // YYYYMMDDNN — increment NN for same-day releases.
$plugin->requires     = 2025041400;   // Moodle 5.0 minimum (released 14 April 2025).
$plugin->maturity     = MATURITY_ALPHA;
$plugin->release      = '1.0.0';
$plugin->dependencies = [];
