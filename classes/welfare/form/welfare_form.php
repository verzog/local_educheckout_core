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
 * Form for editing a learner's welfare profile.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\welfare\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Welfare-profile form: pick a learner, then record emergency contacts and
 * medical, allergy, and dietary needs.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class welfare_form extends \moodleform {
    /**
     * Defines the form elements.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $component = 'local_educheckoutsms_core';

        // The learner picker is shown on the admin page but hidden on the
        // learner's own self-service page, where the subject is always the
        // current user. Default (no custom data) shows it, matching admin use.
        $showlearner = !isset($this->_customdata['showlearner']) || $this->_customdata['showlearner'];
        if ($showlearner) {
            // Standard Moodle AJAX user picker, showing the chosen learner's name
            // when the form is redisplayed after a validation error.
            $mform->addElement('autocomplete', 'userid', get_string('welfare_learner', $component), [], [
                'ajax'              => 'core_user/form_user_selector',
                'multiple'          => false,
                'valuehtmlcallback' => function ($userid) {
                    if (empty($userid)) {
                        return false;
                    }
                    $user = \core_user::get_user($userid);
                    return $user ? fullname($user) : false;
                },
            ]);
            $mform->addRule('userid', null, 'required', null, 'client');
        }

        // Emergency contacts.
        $mform->addElement('header', 'emergencyheader', get_string('welfare_emergency', $component));
        $mform->setExpanded('emergencyheader');

        $mform->addElement('text', 'emergencyname', get_string('welfare_contact_name', $component), ['size' => 40]);
        $mform->setType('emergencyname', PARAM_TEXT);

        $mform->addElement('text', 'emergencyphone', get_string('welfare_contact_phone', $component), ['size' => 24]);
        $mform->setType('emergencyphone', PARAM_TEXT);

        $mform->addElement('text', 'emergencyrelation', get_string('welfare_contact_relation', $component), ['size' => 24]);
        $mform->setType('emergencyrelation', PARAM_TEXT);

        $mform->addElement('text', 'altname', get_string('welfare_alt_name', $component), ['size' => 40]);
        $mform->setType('altname', PARAM_TEXT);

        $mform->addElement('text', 'altphone', get_string('welfare_alt_phone', $component), ['size' => 24]);
        $mform->setType('altphone', PARAM_TEXT);

        $mform->addElement('text', 'altrelation', get_string('welfare_alt_relation', $component), ['size' => 24]);
        $mform->setType('altrelation', PARAM_TEXT);

        // Medical and dietary needs.
        $mform->addElement('header', 'medicalheader', get_string('welfare_medical', $component));
        $mform->setExpanded('medicalheader');

        $mform->addElement('textarea', 'medical', get_string('welfare_conditions', $component), ['rows' => 3, 'cols' => 50]);
        $mform->setType('medical', PARAM_TEXT);

        $mform->addElement('textarea', 'allergies', get_string('welfare_allergies', $component), ['rows' => 3, 'cols' => 50]);
        $mform->setType('allergies', PARAM_TEXT);

        $mform->addElement('textarea', 'dietary', get_string('welfare_dietary', $component), ['rows' => 3, 'cols' => 50]);
        $mform->setType('dietary', PARAM_TEXT);

        $mform->addElement('text', 'doctorname', get_string('welfare_doctor_name', $component), ['size' => 40]);
        $mform->setType('doctorname', PARAM_TEXT);

        $mform->addElement('text', 'doctorphone', get_string('welfare_doctor_phone', $component), ['size' => 24]);
        $mform->setType('doctorphone', PARAM_TEXT);

        // Other notes.
        $mform->addElement('header', 'notesheader', get_string('welfare_other', $component));

        $mform->addElement('textarea', 'notes', get_string('welfare_notes', $component), ['rows' => 3, 'cols' => 50]);
        $mform->setType('notes', PARAM_TEXT);

        $this->add_action_buttons(true, get_string('welfare_save', $component));
    }
}
