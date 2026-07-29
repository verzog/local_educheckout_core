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
 * Register form for marking a session's attendance.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\attendance\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use local_educheckoutsms_core\attendance\attendance_manager;

/**
 * One row per learner: a status select and an optional remark.
 *
 * The learner roster and any existing marks are passed as customdata so the
 * form only ever offers the session's real learners — a submitted status for a
 * user not on the roster is ignored by the page, which iterates its own list.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class attendance_form extends \moodleform {
    /**
     * Defines a status select and remarks field for each learner.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $component = 'local_educheckoutsms_core';

        $mform->addElement('hidden', 'sessionid', 0);
        $mform->setType('sessionid', PARAM_INT);

        $learners = $this->_customdata['learners'] ?? [];
        $marks = $this->_customdata['marks'] ?? [];

        $statusoptions = [];
        foreach (attendance_manager::statuses() as $status) {
            $statusoptions[$status] = get_string('attendance_status_' . $status, $component);
        }

        foreach ($learners as $userid => $user) {
            $row = [
                $mform->createElement('static', "name_{$userid}", '', s(fullname($user))),
                $mform->createElement('select', "status_{$userid}", '', $statusoptions),
                $mform->createElement('text', "remarks_{$userid}", '', [
                    'size'        => 25,
                    'placeholder' => get_string('attendance_remarks', $component),
                ]),
            ];
            // The name is carried by the s()-escaped static element above, so
            // the group label is left empty to avoid ambiguous label escaping.
            $mform->addGroup($row, "learner_{$userid}", '', ' ', false);

            $mark = $marks[$userid] ?? null;
            $mform->setDefault(
                "status_{$userid}",
                $mark ? $mark->status : attendance_manager::STATUS_PRESENT
            );
            $mform->setType("remarks_{$userid}", PARAM_TEXT);
            if ($mark && $mark->remarks !== null) {
                $mform->setDefault("remarks_{$userid}", $mark->remarks);
            }
        }

        $this->add_action_buttons();
    }
}
