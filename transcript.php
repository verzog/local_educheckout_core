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
 * Streams a learner's academic transcript as a PDF.
 *
 * A learner may download their own transcript; a certificate manager may
 * download any learner's. It is regenerated on request from the certificate
 * log, so it always reflects the current record.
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

use local_educheckoutsms_core\certificate\transcript;

// The send_file() helper lives in filelib.php, which the bare config.php
// bootstrap does not load, so require it before streaming the generated PDF.
require_once($CFG->libdir . '/filelib.php');

require_login();

$context = context_system::instance();
$userid  = optional_param('userid', $USER->id, PARAM_INT);
if ($userid <= 0) {
    $userid = (int) $USER->id;
}

// A learner may fetch their own transcript; anyone else's requires the manage
// capability.
if ($userid !== (int) $USER->id) {
    require_capability('local/educheckoutsms_core:managecertificates', $context);
}

$user = \core_user::get_user($userid);
if (!$user || !empty($user->deleted)) {
    redirect(new moodle_url('/'));
}

$pdf = transcript::render_for_user($userid);

// Stream inline as a PDF from the rendered string; no file is stored.
send_file($pdf, 'transcript.pdf', 0, 0, true, false, 'application/pdf');
