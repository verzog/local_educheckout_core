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
 * Form a learner uses to apply to enrol in a course.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\admission\form;

use local_educheckoutsms_core\admission\application_manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Apply form: pick a course and add a supporting statement.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class apply_form extends \moodleform {
    /**
     * Defines the form elements.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $component = 'local_educheckoutsms_core';

        // Course to apply to: the standard course picker, but never the front
        // page and not limited to courses the learner is already enrolled in —
        // the point of applying is to reach a course they are not yet in.
        $mform->addElement(
            'course',
            'courseid',
            get_string('application_course', $component),
            ['multiple' => false, 'includefrontpage' => false, 'limittoenrolled' => false]
        );
        $mform->addRule('courseid', null, 'required', null, 'client');
        $mform->addHelpButton('courseid', 'application_course', $component);

        $mform->addElement(
            'textarea',
            'message',
            get_string('application_message', $component),
            ['rows' => 6, 'cols' => 60]
        );
        $mform->setType('message', PARAM_TEXT);
        $mform->addHelpButton('message', 'application_message', $component);

        // Optional supporting documents (transcripts, ID, references). The same
        // options govern the file area in the pluginfile callback and Privacy API.
        $mform->addElement(
            'filemanager',
            'documents',
            get_string('application_documents', $component),
            null,
            application_manager::filemanager_options()
        );
        $mform->addHelpButton('documents', 'application_documents', $component);

        $this->add_action_buttons(true, get_string('application_submit', $component));
    }

    /**
     * Blocks a second live application for the same course by the same learner.
     *
     * @param  array $data  Submitted values.
     * @param  array $files Submitted files.
     * @return array        Field-keyed error messages.
     */
    public function validation($data, $files) {
        global $USER;

        $errors = parent::validation($data, $files);

        $courseid = (int) ($data['courseid'] ?? 0);
        if (
            $courseid > 0
            && application_manager::has_active_application((int) $USER->id, $courseid)
        ) {
            $errors['courseid'] = get_string('application_duplicate', 'local_educheckoutsms_core');
        }

        return $errors;
    }
}
