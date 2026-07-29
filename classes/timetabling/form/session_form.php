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
 * Add / edit form for a scheduled session.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\timetabling\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use local_educheckoutsms_core\timetabling\resource_manager;
use local_educheckoutsms_core\timetabling\schedule_manager;

/**
 * Captures a session's resource, course, title, and time window.
 *
 * Validation rejects a window that does not end after it starts and one that
 * double-books the chosen resource, so the friendly error appears inline; the
 * schedule manager still re-checks under a lock as the authoritative guard.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class session_form extends \moodleform {
    /**
     * Defines the session form fields.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $component = 'local_educheckoutsms_core';

        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);

        // Only bookable resources can host a session.
        $resources = [];
        foreach (resource_manager::get_all(true) as $resource) {
            $resources[$resource->id] = format_string($resource->name);
        }
        // When editing a session whose resource has since been retired, keep the
        // current resource selectable so a title/notes change does not silently
        // move the booking onto a different resource.
        $current = (int) ($this->_customdata['currentresourceid'] ?? 0);
        if ($current > 0 && !isset($resources[$current])) {
            $retired = resource_manager::get($current);
            if ($retired) {
                $resources[$current] = get_string(
                    'session_resource_retired',
                    $component,
                    format_string($retired->name)
                );
            }
        }
        $mform->addElement('select', 'resourceid', get_string('session_resource', $component), $resources);
        $mform->addRule('resourceid', null, 'required', null, 'client');

        $mform->addElement('text', 'title', get_string('session_title', $component), ['size' => 50]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');

        $types = [];
        foreach (schedule_manager::types() as $type) {
            $types[$type] = get_string('session_type_' . $type, $component);
        }
        $mform->addElement('select', 'sessiontype', get_string('session_type', $component), $types);
        $mform->setDefault('sessiontype', schedule_manager::TYPE_CLASS);

        $mform->addElement(
            'course',
            'courseid',
            get_string('session_course', $component),
            ['multiple' => false, 'includefrontpage' => false]
        );
        $mform->addHelpButton('courseid', 'session_course', $component);

        $mform->addElement('date_time_selector', 'starttime', get_string('session_start', $component));
        $mform->addElement('date_time_selector', 'endtime', get_string('session_end', $component));

        $mform->addElement('textarea', 'notes', get_string('session_notes', $component), ['rows' => 3, 'cols' => 50]);
        $mform->setType('notes', PARAM_TEXT);

        $this->add_action_buttons();
    }

    /**
     * Rejects an empty window and a booking that clashes with the resource.
     *
     * @param  array $data  Submitted values.
     * @param  array $files Submitted files.
     * @return array        Validation errors keyed by field name.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        $start = (int) ($data['starttime'] ?? 0);
        $end = (int) ($data['endtime'] ?? 0);
        if ($end <= $start) {
            $errors['endtime'] = get_string('session_time_invalid', 'local_educheckoutsms_core');
            return $errors;
        }

        $resourceid = (int) ($data['resourceid'] ?? 0);
        $excludeid = (int) ($data['id'] ?? 0);
        if ($resourceid > 0 && schedule_manager::has_conflict($resourceid, $start, $end, $excludeid)) {
            $errors['starttime'] = get_string('session_conflict', 'local_educheckoutsms_core');
        }

        return $errors;
    }
}
