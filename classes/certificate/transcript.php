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
 * Academic transcript generation for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Builds a learner's academic transcript from their issued certificates.
 *
 * A transcript is a live aggregation, not an immutable artefact: it is rendered
 * on demand from the certificate log each time it is requested, so it always
 * reflects the learner's current record. The layout is generic across pathways
 * and reuses the built-in engine's TCPDF plumbing.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class transcript {
    /**
     * Gathers a learner's certificate rows for the transcript, oldest first.
     *
     * Every issued certificate is listed, expired ones flagged, using the
     * snapshot course name captured on each certificate at issue time.
     *
     * @param  int         $userid The Moodle user the transcript is for.
     * @return \stdClass[]          Row objects: coursename, dateissued, code, expired.
     */
    public static function rows_for_user(int $userid): array {
        global $DB;

        $records = $DB->get_records(
            'local_educheckoutsms_core_certificates',
            ['userid' => $userid],
            'timecreated ASC'
        );

        $dateformat = get_string('strftimedaydate', 'langconfig');
        $now = time();

        $rows = [];
        foreach ($records as $record) {
            $rows[] = (object) [
                'coursename' => (string) ($record->coursename ?? ''),
                'dateissued' => userdate($record->timecreated, $dateformat),
                'code'       => $record->code,
                'expired'    => !empty($record->timeexpiry) && $record->timeexpiry < $now,
            ];
        }

        return $rows;
    }

    /**
     * Renders a learner's transcript to PDF bytes.
     *
     * @param  int    $userid The Moodle user the transcript is for.
     * @return string          The transcript PDF as a binary string.
     */
    public static function render_for_user(int $userid): string {
        $user = \core_user::get_user($userid);
        $holdername = $user ? fullname($user) : '';

        // Portrait with automatic page breaks so a long record flows onto
        // further pages, unlike the single-page certificate.
        return builtin_engine::html_to_pdf(
            self::build_html($holdername, self::rows_for_user($userid)),
            'P',
            true
        );
    }

    /**
     * Composes the transcript body as a translatable HTML fragment.
     *
     * @param  string      $holdername The learner's full name.
     * @param  \stdClass[] $rows       The certificate rows (see rows_for_user()).
     * @return string                   HTML suitable for TCPDF writeHTML().
     */
    private static function build_html(string $holdername, array $rows): string {
        $component = 'local_educheckoutsms_core';
        $dategenerated = userdate(time(), get_string('strftimedaydate', 'langconfig'));

        $lines = [];
        $lines[] = \html_writer::tag(
            'h1',
            get_string('transcript_title', $component),
            ['style' => 'text-align:center;']
        );
        $lines[] = \html_writer::tag(
            'p',
            get_string('transcript_holder', $component) . ' ' . s($holdername),
            ['style' => 'text-align:center;']
        );
        $lines[] = \html_writer::tag(
            'p',
            get_string('transcript_generated', $component) . ' ' . s($dategenerated),
            ['style' => 'text-align:center; font-size:9pt;']
        );

        if (empty($rows)) {
            $lines[] = \html_writer::tag(
                'p',
                get_string('transcript_none', $component),
                ['style' => 'text-align:center;']
            );

            return implode("\n", $lines);
        }

        $header = \html_writer::tag(
            'tr',
            \html_writer::tag('th', get_string('transcript_col_course', $component))
            . \html_writer::tag('th', get_string('transcript_col_issued', $component))
            . \html_writer::tag('th', get_string('transcript_col_code', $component))
            . \html_writer::tag('th', get_string('transcript_col_status', $component))
        );

        $bodyrows = '';
        foreach ($rows as $row) {
            $status = $row->expired
                ? get_string('transcript_status_expired', $component)
                : get_string('transcript_status_valid', $component);
            $bodyrows .= \html_writer::tag(
                'tr',
                \html_writer::tag('td', s($row->coursename))
                . \html_writer::tag('td', s($row->dateissued))
                . \html_writer::tag('td', s($row->code))
                . \html_writer::tag('td', $status)
            );
        }

        $lines[] = \html_writer::tag(
            'table',
            $header . $bodyrows,
            ['border' => '1', 'cellpadding' => '6', 'style' => 'width:100%; border-collapse:collapse;']
        );

        return implode("\n", $lines);
    }
}
