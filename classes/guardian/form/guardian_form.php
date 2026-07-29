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
 * Form for linking a guardian to a learner.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\guardian\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Guardian-link form: pick a guardian, a learner, and the relationship.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class guardian_form extends \moodleform {
    /**
     * Defines the form elements.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $component = 'local_educheckoutsms_core';

        // Standard Moodle AJAX user pickers, showing the chosen user's name when
        // the form is redisplayed after a validation error.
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

        $mform->addElement('autocomplete', 'guardianid', get_string('guardian_guardian', $component), [], $useroptions);
        $mform->addRule('guardianid', null, 'required', null, 'client');

        $mform->addElement('autocomplete', 'learnerid', get_string('guardian_learner', $component), [], $useroptions);
        $mform->addRule('learnerid', null, 'required', null, 'client');

        $mform->addElement('select', 'relationship', get_string('guardian_relationship', $component), [
            ''         => get_string('guardian_relationship_unspecified', $component),
            'parent'   => get_string('guardian_relationship_parent', $component),
            'guardian' => get_string('guardian_relationship_guardian', $component),
            'carer'    => get_string('guardian_relationship_carer', $component),
            'other'    => get_string('guardian_relationship_other', $component),
        ]);
        $mform->setType('relationship', PARAM_ALPHA);

        $this->add_action_buttons(true, get_string('guardian_link', $component));
    }

    /**
     * Blocks linking a user to themselves.
     *
     * @param  array $data  Submitted values.
     * @param  array $files Submitted files.
     * @return array        Field-keyed error messages.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (!empty($data['guardianid']) && (int) $data['guardianid'] === (int) $data['learnerid']) {
            $errors['learnerid'] = get_string('guardian_self_invalid', 'local_educheckoutsms_core');
        }

        return $errors;
    }
}
