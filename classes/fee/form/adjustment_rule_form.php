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
 * Form for creating and editing an account-adjustment rule.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee\form;

use local_educheckoutsms_core\fee\adjustment_rule_manager;
use local_educheckoutsms_core\pathway_registry;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Adjustment rule form: type, amount, and what it applies to.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class adjustment_rule_form extends \moodleform {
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

        $mform->addElement('text', 'name', get_string('adjustment_name', $component), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        $mform->addElement('select', 'type', get_string('adjustment_type', $component), [
            adjustment_rule_manager::TYPE_DISCOUNT    => get_string('adjustment_type_discount', $component),
            adjustment_rule_manager::TYPE_SCHOLARSHIP => get_string('adjustment_type_scholarship', $component),
            adjustment_rule_manager::TYPE_FINE        => get_string('adjustment_type_fine', $component),
        ]);
        $mform->addHelpButton('type', 'adjustment_type', $component);

        $mform->addElement('select', 'method', get_string('adjustment_method', $component), [
            adjustment_rule_manager::METHOD_PERCENT => get_string('adjustment_method_percent', $component),
            adjustment_rule_manager::METHOD_FIXED   => get_string('adjustment_method_fixed', $component),
        ]);
        $mform->addHelpButton('method', 'adjustment_method', $component);

        $mform->addElement('text', 'value', get_string('adjustment_value', $component), ['size' => 10]);
        $mform->setType('value', PARAM_FLOAT);
        $mform->addRule('value', null, 'required', null, 'client');
        $mform->addHelpButton('value', 'adjustment_value', $component);

        // Pathway scope: any, or one of the known pathways.
        $pathwayoptions = ['' => get_string('adjustment_pathway_any', $component)];
        foreach (array_keys(pathway_registry::get_all_known_pathways()) as $name) {
            $key = 'pathway_' . $name;
            $pathwayoptions[$name] = get_string_manager()->string_exists($key, $component)
                ? get_string($key, $component)
                : $name;
        }
        $mform->addElement('select', 'pathway', get_string('adjustment_pathway', $component), $pathwayoptions);
        $mform->setType('pathway', PARAM_ALPHANUMEXT);

        // Course scope: a single course, or none for any course.
        $mform->addElement(
            'course',
            'courseid',
            get_string('adjustment_course', $component),
            ['multiple' => false, 'includefrontpage' => false]
        );
        $mform->addHelpButton('courseid', 'adjustment_course', $component);

        $mform->addElement(
            'advcheckbox',
            'enabled',
            get_string('adjustment_enabled', $component),
            get_string('adjustment_enabled_label', $component)
        );
        $mform->setDefault('enabled', 1);

        $this->add_action_buttons();
    }

    /**
     * Validates the submitted value: positive, and a sane percentage.
     *
     * @param  array $data  Submitted values.
     * @param  array $files Submitted files.
     * @return array        Field-keyed error messages.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        $value = isset($data['value']) ? (float) $data['value'] : 0.0;
        if ($value <= 0) {
            $errors['value'] = get_string('adjustment_value_invalid', 'local_educheckoutsms_core');
        } else if (
            ($data['method'] ?? '') === adjustment_rule_manager::METHOD_PERCENT
            && $value > 100
        ) {
            // A percentage over 100 would try to reduce more than the charge.
            $errors['value'] = get_string('adjustment_value_percent_invalid', 'local_educheckoutsms_core');
        }

        return $errors;
    }
}
