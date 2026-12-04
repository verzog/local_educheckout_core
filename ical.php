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
 * Serves the logged-in user's timetable as an iCalendar (.ics) download.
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
require_once($CFG->libdir . '/filelib.php');

use local_educheckoutsms_core\timetabling\schedule_manager;
use local_educheckoutsms_core\timetabling\ical;

require_login();

// A shared guest session has no personal timetable to export.
if (isguestuser()) {
    throw new \moodle_exception('noguest');
}

// With timetabling disabled there is nothing to export.
if (!schedule_manager::is_enabled()) {
    throw new \moodle_exception('timetabling_disabled', 'local_educheckoutsms_core');
}

// The user's full timetable, so the feed carries past and future sessions.
$sessions = schedule_manager::get_for_user((int) $USER->id);
$content = ical::generate($sessions);

send_file($content, 'timetable.ics', 0, 0, true, true, 'text/calendar; charset=utf-8');
