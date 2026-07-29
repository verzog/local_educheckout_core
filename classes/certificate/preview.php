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
 * Sample-data preview rendering for certificate templates.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Renders a certificate template with placeholder data for a preview.
 *
 * Uses the built-in engine on the same path a real certificate takes, so what
 * an administrator previews is exactly how an issued certificate will look —
 * tokens substituted and embedded images inlined — without issuing a record.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class preview {
    /**
     * Builds placeholder render data for a template preview.
     *
     * @param  \stdClass $template The template to preview.
     * @return \stdClass            Render data with sample values.
     */
    public static function sample_data(\stdClass $template): \stdClass {
        return (object) [
            'holdername'  => get_string('preview_sample_holder', 'local_educheckoutsms_core'),
            'coursename'  => get_string('preview_sample_course', 'local_educheckoutsms_core'),
            'code'        => 'PREVIEW-0000-0000-0000',
            'timecreated' => time(),
            'timeexpiry'  => null,
            'template'    => $template,
        ];
    }

    /**
     * Renders a preview PDF for a template.
     *
     * @param  \stdClass $template The template to preview.
     * @return string              The preview PDF as a binary string.
     */
    public static function render(\stdClass $template): string {
        return (new builtin_engine())->render(self::sample_data($template));
    }
}
