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
 * Add / edit form for a bookable timetabling resource.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\timetabling\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use local_educheckoutsms_core\timetabling\resource_manager;

/**
 * Captures a resource's kind, name, capacity, and location.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class resource_form extends \moodleform {
    /**
     * Defines the resource form fields.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $component = 'local_educheckoutsms_core';

        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);

        $types = [];
        foreach (resource_manager::types() as $type) {
            $types[$type] = get_string('resource_type_' . $type, $component);
        }
        $mform->addElement('select', 'type', get_string('resource_type', $component), $types);
        $mform->setDefault('type', resource_manager::TYPE_ROOM);

        $mform->addElement('text', 'name', get_string('resource_name', $component), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        // Raw-trimmed so a blank stays distinct from 0 and is stored as null.
        $mform->addElement('text', 'capacity', get_string('resource_capacity', $component), ['size' => 6]);
        $mform->setType('capacity', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('capacity', 'resource_capacity', $component);

        $mform->addElement('text', 'location', get_string('resource_location', $component), ['size' => 50]);
        $mform->setType('location', PARAM_TEXT);

        $mform->addElement(
            'advcheckbox',
            'active',
            get_string('resource_active', $component),
            get_string('resource_active_label', $component)
        );
        $mform->setDefault('active', 1);

        $this->add_action_buttons();
    }

    /**
     * Validates that capacity, when given, is a non-negative whole number.
     *
     * @param  array $data  Submitted values.
     * @param  array $files Submitted files.
     * @return array        Validation errors keyed by field name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        $capacity = trim((string) ($data['capacity'] ?? ''));
        if ($capacity !== '' && (!ctype_digit($capacity))) {
            $errors['capacity'] = get_string('resource_capacity_invalid', 'local_educheckoutsms_core');
        }

        return $errors;
    }
}
