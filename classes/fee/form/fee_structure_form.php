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
 * Form for creating and editing a fee structure.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee\form;

use local_educheckoutsms_core\fee\fee_structure_manager;
use local_educheckoutsms_core\pathway_registry;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Fee structure form: amount, what it applies to, and when it is assessed.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class fee_structure_form extends \moodleform {
    /**
     * Defines the form elements.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $component = 'local_educheckoutsms_core';

        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'name', get_string('feestructure_name', $component), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        $mform->addElement('text', 'amount', get_string('feestructure_amount', $component), ['size' => 10]);
        $mform->setType('amount', PARAM_FLOAT);
        $mform->addRule('amount', null, 'required', null, 'client');

        $mform->addElement('text', 'description', get_string('feestructure_description', $component), ['size' => 60]);
        $mform->setType('description', PARAM_TEXT);

        $mform->addElement('select', 'applyon', get_string('feestructure_applyon', $component), [
            fee_structure_manager::APPLYON_MANUAL    => get_string('feestructure_applyon_manual', $component),
            fee_structure_manager::APPLYON_ENROLMENT => get_string('feestructure_applyon_enrolment', $component),
        ]);
        $mform->addHelpButton('applyon', 'feestructure_applyon', $component);

        // Pathway scope: any, or one of the known pathways.
        $pathwayoptions = ['' => get_string('feestructure_pathway_any', $component)];
        foreach (array_keys(pathway_registry::get_all_known_pathways()) as $name) {
            $key = 'pathway_' . $name;
            $pathwayoptions[$name] = get_string_manager()->string_exists($key, $component)
                ? get_string($key, $component)
                : $name;
        }
        $mform->addElement('select', 'pathway', get_string('feestructure_pathway', $component), $pathwayoptions);
        $mform->setType('pathway', PARAM_ALPHANUMEXT);

        // Course scope: a single course, or none for any course.
        $mform->addElement(
            'course',
            'courseid',
            get_string('feestructure_course', $component),
            ['multiple' => false, 'includefrontpage' => false]
        );
        $mform->addHelpButton('courseid', 'feestructure_course', $component);

        // Raw (not PARAM_INT) so a blank field stays distinct from a 0: blank
        // means no due date, 0 means due immediately. Validated below.
        $mform->addElement('text', 'duedays', get_string('feestructure_duedays', $component), ['size' => 6]);
        $mform->setType('duedays', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('duedays', 'feestructure_duedays', $component);

        $mform->addElement(
            'advcheckbox',
            'enabled',
            get_string('feestructure_enabled', $component),
            get_string('feestructure_enabled_label', $component)
        );
        $mform->setDefault('enabled', 1);

        $this->add_action_buttons();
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
            $errors['amount'] = get_string('feestructure_amount_invalid', 'local_educheckoutsms_core');
        }

        // Due-days may be blank (no due date) or a non-negative whole number of
        // days; ctype_digit accepts 0 and rejects negatives and non-numerics.
        $duedays = isset($data['duedays']) ? trim((string) $data['duedays']) : '';
        if ($duedays !== '' && !ctype_digit($duedays)) {
            $errors['duedays'] = get_string('feestructure_duedays_invalid', 'local_educheckoutsms_core');
        }

        return $errors;
    }
}
