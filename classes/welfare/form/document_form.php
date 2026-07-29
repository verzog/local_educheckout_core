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
 * Form for uploading a learner's inbound document.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\welfare\form;

use local_educheckoutsms_core\welfare\document_manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Document upload form: pick a learner, categorise, and attach one file.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class document_form extends \moodleform {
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

        // Document category: an empty first option keeps it optional.
        $typeoptions = ['' => get_string('document_type_unspecified', $component)];
        foreach (document_manager::DOCTYPES as $type) {
            $typeoptions[$type] = get_string('document_type_' . $type, $component);
        }
        $mform->addElement('select', 'doctype', get_string('document_type', $component), $typeoptions);
        $mform->setType('doctype', PARAM_ALPHA);

        $mform->addElement('text', 'description', get_string('document_description', $component), ['size' => 50]);
        $mform->setType('description', PARAM_TEXT);

        $mform->addElement(
            'filemanager',
            'documentfile',
            get_string('document_file', $component),
            null,
            document_manager::filemanager_options()
        );
        $mform->addRule('documentfile', get_string('required'), 'required', null, 'client');

        $this->add_action_buttons(true, get_string('document_upload', $component));
    }
}
