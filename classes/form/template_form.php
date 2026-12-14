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
 * Certificate template authoring form for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\form;

use local_educheckoutsms_core\certificate\tokens;
use local_educheckoutsms_core\pathway_registry;

/**
 * Creates and edits certificate layout templates.
 *
 * The body is a WYSIWYG editor element so managers can lay out the certificate
 * and insert images; the editor's file area holds those images. The pathway
 * select scopes the template, and the token reference lists the placeholders
 * substituted at issue time. The editor options are passed in as customdata so
 * the page owns the file-area context.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class template_form extends \moodleform {
    /**
     * Defines the template fields.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;
        $component = 'local_educheckoutsms_core';
        $editoroptions = $this->_customdata['editoroptions'];

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'name', get_string('template_name', $component), ['size' => 48]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('required'), 'required', null, 'client');

        // Pathway scope: an empty value means the template is site-wide.
        $options = ['' => get_string('template_pathway_any', $component)];
        foreach (array_keys(pathway_registry::get_all_known_pathways()) as $name) {
            $labelkey = 'pathway_' . $name;
            $options[$name] = get_string_manager()->string_exists($labelkey, $component)
                ? get_string($labelkey, $component)
                : $name;
        }
        $mform->addElement('select', 'pathway', get_string('template_pathway', $component), $options);
        $mform->setType('pathway', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('pathway', 'template_pathway', $component);

        $mform->addElement(
            'advcheckbox',
            'isdefault',
            get_string('template_isdefault', $component),
            get_string('template_isdefault_label', $component)
        );
        $mform->setType('isdefault', PARAM_INT);
        $mform->addHelpButton('isdefault', 'template_isdefault', $component);

        $mform->addElement(
            'advcheckbox',
            'enabled',
            get_string('template_enabled', $component),
            get_string('template_enabled_label', $component)
        );
        $mform->setType('enabled', PARAM_INT);
        $mform->setDefault('enabled', 1);

        $mform->addElement(
            'editor',
            'bodyhtml_editor',
            get_string('template_body', $component),
            null,
            $editoroptions
        );
        // PARAM_RAW is required here: this is an editor element whose value is
        // the certificate's HTML body, authored by a trusted managecertificates
        // holder. It is only ever rendered to a PDF via TCPDF writeHTML() (never
        // echoed into a Moodle page), so it is not a stored-XSS surface, and a
        // stricter PARAM_* would corrupt the markup.
        // Security-lint: ignore S3 (editor HTML body; managecertificates-authored, rendered only to a TCPDF PDF).
        $mform->setType('bodyhtml_editor', PARAM_RAW);
        $mform->addHelpButton('bodyhtml_editor', 'template_body', $component);

        $mform->addElement(
            'textarea',
            'css',
            get_string('template_css', $component),
            'rows="6" cols="60"'
        );
        // PARAM_RAW is required here: this field holds the template's raw CSS,
        // authored by a trusted managecertificates holder. A stricter PARAM_*
        // would corrupt it (braces, quotes), and it is only ever emitted inside
        // a <style> block in a TCPDF PDF, with any </style> stripped first
        // (builtin_engine::render_template) so it cannot break out.
        // Security-lint: ignore S3 (raw template CSS; managecertificates-authored, </style> stripped, PDF-only output).
        $mform->setType('css', PARAM_RAW);
        $mform->addHelpButton('css', 'template_css', $component);

        $mform->addElement(
            'static',
            'tokenhelp',
            get_string('template_tokens', $component),
            $this->token_reference()
        );

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Builds a human-readable list of the tokens a template may use.
     *
     * @return string The token reference HTML.
     */
    private function token_reference(): string {
        $items = [];
        foreach (tokens::available() as $token) {
            $items[] = \html_writer::tag('code', '{{' . $token . '}}')
                . ' — ' . get_string('template_token_' . $token, 'local_educheckoutsms_core');
        }

        return get_string('template_tokens_intro', 'local_educheckoutsms_core')
            . \html_writer::alist($items);
    }

    /**
     * Validates that a site default is not also scoped to a single pathway.
     *
     * @param  array $data  The submitted values.
     * @param  array $files The submitted files.
     * @return array         Field name => error message.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        if (!empty($data['isdefault']) && !empty($data['pathway'])) {
            $errors['isdefault'] = get_string(
                'template_default_needs_no_pathway',
                'local_educheckoutsms_core'
            );
        }

        return $errors;
    }
}
