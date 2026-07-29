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
 * Form for setting a course's admissions capacity.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\admission\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Capacity form: pick a course and set its number of admissions places.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class capacity_form extends \moodleform {
    /**
     * Defines the form elements.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $component = 'local_educheckoutsms_core';

        $mform->addElement(
            'course',
            'courseid',
            get_string('admissions_col_course', $component),
            ['multiple' => false, 'includefrontpage' => false]
        );
        $mform->addRule('courseid', null, 'required', null, 'client');

        $mform->addElement('text', 'capacity', get_string('admissions_capacity', $component), ['size' => 6]);
        $mform->setType('capacity', PARAM_INT);
        $mform->addHelpButton('capacity', 'admissions_capacity', $component);

        $this->add_action_buttons(false, get_string('admissions_capacity_save', $component));
    }

    /**
     * Validates the capacity is not negative.
     *
     * @param  array $data  Submitted values.
     * @param  array $files Submitted files.
     * @return array        Field-keyed error messages.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (isset($data['capacity']) && (int) $data['capacity'] < 0) {
            $errors['capacity'] = get_string('admissions_capacity_invalid', 'local_educheckoutsms_core');
        }

        return $errors;
    }
}
