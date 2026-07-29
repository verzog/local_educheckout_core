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
 * Form for assessing a fee charge against a student.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Assess-charge form: pick a student, an amount, a description, and a due date.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class charge_form extends \moodleform {
    /**
     * Defines the form elements.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $component = 'local_educheckoutsms_core';

        // Standard Moodle AJAX user picker; the callback renders the chosen
        // user's name when the form is redisplayed after a validation error.
        $useroptions = [
            'ajax'              => 'core_user/form_user_selector',
            'multiple'          => false,
            'valuehtmlcallback' => function ($userid) {
                if (empty($userid)) {
                    return false;
                }
                $user = \core_user::get_user($userid);
                return $user ? fullname($user) : false;
            },
        ];
        $mform->addElement('autocomplete', 'userid', get_string('charge_user', $component), [], $useroptions);
        $mform->addRule('userid', null, 'required', null, 'client');

        $mform->addElement('text', 'amount', get_string('charge_amount', $component), ['size' => 10]);
        $mform->setType('amount', PARAM_FLOAT);
        $mform->addRule('amount', null, 'required', null, 'client');

        $mform->addElement('text', 'description', get_string('charge_description', $component), ['size' => 60]);
        $mform->setType('description', PARAM_TEXT);

        $mform->addElement(
            'date_selector',
            'duedate',
            get_string('charge_duedate', $component),
            ['optional' => true]
        );

        $this->add_action_buttons(true, get_string('charge_assess', $component));
    }

    /**
     * Validates the submitted amount is a positive number.
     *
     * @param  array $data  Submitted values.
     * @param  array $files Submitted files.
     * @return array        Field-keyed error messages.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (!isset($data['amount']) || (float) $data['amount'] <= 0) {
            $errors['amount'] = get_string('charge_amount_invalid', 'local_educheckoutsms_core');
        }

        return $errors;
    }
}
