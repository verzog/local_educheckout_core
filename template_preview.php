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
 * Streams a sample-data preview of a certificate template as a PDF.
 *
 * Renders the stored template with placeholder values through the same engine a
 * real certificate uses, so an administrator sees the exact result before
 * issuing anything. No certificate record is created.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

// Resolve config.php from either the traditional layout (config beside the
// docroot) or the Moodle 5.1+ public/ layout (config kept at the project root,
// one level above public/). Trying the nearer path first keeps both working.
// The conditional include is not recognised by moodle.Files.MoodleInternal,
// which only accepts an unconditional config.php require as the first statement;
// it is suppressed around the block below since config.php is in fact included
// before any other change in global state.
// phpcs:disable moodle.Files.MoodleInternal
if (file_exists(__DIR__ . '/../../config.php')) {
    require(__DIR__ . '/../../config.php');
} else {
    require(__DIR__ . '/../../../config.php');
}
// phpcs:enable moodle.Files.MoodleInternal

use local_educheckoutsms_core\certificate\template_manager;
use local_educheckoutsms_core\certificate\preview;

// The send_file() helper lives in filelib.php, which the bare config.php
// bootstrap does not load, so require it before streaming the generated PDF.
require_once($CFG->libdir . '/filelib.php');

$id = required_param('id', PARAM_INT);

require_login();
$context = context_system::instance();
require_capability('local/educheckoutsms_core:managecertificates', $context);

$template = template_manager::get($id);
if (!$template || $template->type !== template_manager::TYPE_CERTIFICATE) {
    redirect(new moodle_url('/local/educheckoutsms_core/templates.php'));
}

$pdf = preview::render($template);

// Stream inline as a PDF from the rendered string; no file is stored.
send_file($pdf, 'certificate-preview.pdf', 0, 0, true, false, 'application/pdf');
