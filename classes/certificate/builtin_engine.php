<?php
// Copyright (c) 2025 Vernon Spain. All rights reserved.
//
// This file is part of the EduCheckout Platform, proprietary software
// developed by Vernon Spain (https://educheckout.com). It is not free
// software and is not released under the GNU General Public License.
//
// Unauthorised copying, distribution, modification, or use of this file,
// in whole or in part, via any medium, is strictly prohibited without the
// prior written permission of Vernon Spain. The software is provided "as
// is", without warranty of any kind, express or implied.

/**
 * Built-in (on-site) PDF certificate engine for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\certificate;

/**
 * Renders certificates to PDF on this site using Moodle's bundled TCPDF.
 *
 * The layout is composed as a small HTML fragment (so the text is all
 * translatable language strings) and written to a landscape A4 page. No
 * network access or external service is involved.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class builtin_engine implements engine {
    /**
     * Renders the certificate to PDF bytes.
     *
     * @param  \stdClass $data Render data (see engine::render()).
     * @return string          The PDF document as a binary string.
     */
    public function render(\stdClass $data): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');

        $pdf = new \pdf('L', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(20, 20, 20);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        $pdf->writeHTML($this->build_html($data), true, false, true, false, '');

        // Output mode 'S' returns the document as a string rather than streaming it.
        return $pdf->Output('', 'S');
    }

    /**
     * Builds the certificate body as a translatable HTML fragment.
     *
     * @param  \stdClass $data Render data (see engine::render()).
     * @return string          HTML suitable for TCPDF writeHTML().
     */
    private function build_html(\stdClass $data): string {
        $component = 'local_educheckout_core';

        $dateissued = userdate($data->timecreated, get_string('strftimedaydate', 'langconfig'));

        $lines = [];
        $lines[] = \html_writer::tag(
            'h1',
            get_string('certificate_title', $component),
            ['style' => 'text-align:center;']
        );
        $lines[] = \html_writer::tag(
            'p',
            get_string('certificate_awarded_to', $component),
            ['style' => 'text-align:center;']
        );
        $lines[] = \html_writer::tag(
            'h2',
            s($data->holdername),
            ['style' => 'text-align:center;']
        );

        if ($data->coursename !== '') {
            $lines[] = \html_writer::tag(
                'p',
                get_string('certificate_for_course', $component) . ' ' . s($data->coursename),
                ['style' => 'text-align:center;']
            );
        }

        $lines[] = \html_writer::tag(
            'p',
            get_string('certificate_date_issued', $component) . ' ' . s($dateissued),
            ['style' => 'text-align:center;']
        );

        // Show the expiry whenever the certificate is time-limited, so the
        // document never looks permanently valid once verify_certificate()
        // would reject it.
        if (!empty($data->timeexpiry)) {
            $expires = userdate($data->timeexpiry, get_string('strftimedaydate', 'langconfig'));
            $lines[] = \html_writer::tag(
                'p',
                get_string('certificate_expires', $component) . ' ' . s($expires),
                ['style' => 'text-align:center;']
            );
        }

        $lines[] = \html_writer::tag(
            'p',
            get_string('certificate_code_label', $component) . ' ' . s($data->code),
            ['style' => 'text-align:center; font-size:8pt;']
        );

        return implode("\n", $lines);
    }
}
