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
 * Scheduled outcome-analytics digest for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\analytics;

use local_educheckoutsms_core\messenger;

/**
 * Composes and sends the periodic outcome-analytics digest to administrators.
 *
 * Driven by the send_analytics_digest scheduled task. The digest is a plain-text
 * snapshot of the same headline metrics the dashboard shows — attendance rate,
 * fee arrears, certificates issued, active enrolments — with a deep-link across
 * to the full dashboard. It stores nothing of its own and reports only
 * aggregates (no learner-level personal data), so it adds no privacy surface.
 *
 * Gated by the analytics kill-switch, a dedicated digest opt-in (off by
 * default, so enabling analytics never silently starts emailing), and — inside
 * the messenger — the communication kill-switch.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class digest {
    /**
     * Whether the analytics digest should run.
     *
     * Requires analytics to be enabled and the dedicated digest opt-in to be on.
     * The messenger's own communication kill-switch is enforced per send.
     *
     * @return bool True when the digest is enabled.
     */
    public static function is_enabled(): bool {
        return analytics_manager::is_enabled()
            && (string) get_config('local_educheckoutsms_core', 'analytics_digest_enabled') === '1';
    }

    /**
     * Sends the outcome-analytics digest to every administrator.
     *
     * A no-op returning zero when analytics or the digest opt-in is off. Returns
     * the number of administrators the digest reached, so a run can be traced.
     *
     * @return int The number of administrators notified.
     */
    public static function run(): int {
        if (!self::is_enabled()) {
            return 0;
        }

        $subject = get_string('analytics_digest_subject', 'local_educheckoutsms_core');

        return messenger::notify_admins('analytics_digest', $subject, self::body());
    }

    /**
     * Builds the plain-text digest body from the current headline metrics.
     *
     * Kept public and free of side effects so the composed snapshot is directly
     * unit-testable without sending anything. The "as at" date is rendered via
     * userdate() so it honours the reader's locale (CLAUDE.md §3), and the
     * attendance rate reads as a percentage or a "no marks yet" note rather than
     * a bare dash so the text stands alone in an email.
     *
     * @return string The digest body, plain text.
     */
    public static function body(): string {
        global $SITE;

        $overview = analytics_manager::overview();
        $rate = $overview->attendance->rate === null
            ? get_string('analytics_digest_rate_none', 'local_educheckoutsms_core')
            : $overview->attendance->rate . '%';

        return get_string('analytics_digest_body', 'local_educheckoutsms_core', (object) [
            'site'            => format_string($SITE->fullname),
            'date'            => userdate(time(), get_string('strftimedaydate', 'langconfig')),
            'attendancerate'  => $rate,
            'arrearslearners' => $overview->arrears->learners,
            'arrearsamount'   => format_float($overview->arrears->outstanding, 2),
            'certificates'    => $overview->certificates,
            'enrolments'      => $overview->enrolments,
            'url'             => (new \moodle_url('/local/educheckoutsms_core/analytics.php'))->out(false),
        ]);
    }
}
