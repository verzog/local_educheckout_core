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
 * Certificate verification lookup for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\certificate;

/**
 * Resolves a verification code to the displayable details of a valid certificate.
 *
 * Kept separate from the public verify.php page so the lookup-and-enrich logic
 * can be unit tested directly. Returns null for any code that does not map to a
 * current (existing, unexpired) certificate.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class verifier {
    /**
     * Returns the display details for a valid certificate code, or null.
     *
     * @param  string $code The verification code to check.
     * @return \stdClass|null Display details (holder name, course, dates), or
     *                        null if the code is unknown, empty, or expired.
     */
    public static function describe(string $code): ?\stdClass {
        global $DB;

        $code = trim($code);
        if ($code === '') {
            return null;
        }

        $record = $DB->get_record(
            'local_educheckout_core_certificates',
            ['code' => $code],
            '*',
            IGNORE_MISSING
        );
        if (!$record) {
            return null;
        }

        // A certificate with an expiry in the past is no longer valid. This
        // mirrors the rule in local_educheckout_core_verify_certificate().
        if (!empty($record->timeexpiry) && $record->timeexpiry < time()) {
            return null;
        }

        $user = \core_user::get_user($record->userid);

        $coursename = '';
        if (!empty($record->courseid)) {
            $course = $DB->get_record('course', ['id' => $record->courseid], 'id, fullname', IGNORE_MISSING);
            if ($course) {
                $coursename = format_string(
                    $course->fullname,
                    true,
                    ['context' => \context_course::instance($record->courseid)]
                );
            }
        }

        return (object) [
            'id'          => (int) $record->id,
            'code'        => $record->code,
            'userid'      => (int) $record->userid,
            'holdername'  => $user ? fullname($user) : '',
            'coursename'  => $coursename,
            'timecreated' => (int) $record->timecreated,
            'timeexpiry'  => $record->timeexpiry !== null ? (int) $record->timeexpiry : null,
        ];
    }
}
