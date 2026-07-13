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
 * Finds learners double-booked across overlapping sessions.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\timetabling;

/**
 * Reports clashes the booking system cannot prevent.
 *
 * A resource is never double-booked (the schedule manager guarantees that), but
 * a learner enrolled in two courses can still have two sessions — on different
 * resources — that overlap in time. This report finds those learner clashes:
 * each pair of overlapping sessions for different courses whose enrolments share
 * at least one learner. Useful most of all for exam timetabling.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class clash_report {
    /** Maximum sessions to consider per run, so the pairwise scan stays bounded. */
    const BATCH = 500;

    /**
     * Finds learner clashes among course sessions.
     *
     * @param  int         $from Only consider sessions ending at or after this
     *                           time (0 for all). Defaults to all.
     * @param  string|null $type Restrict to one session type (e.g. exam), or
     *                           null for every type.
     * @return array             Clash objects, each with ->sessiona, ->sessionb,
     *                           and ->learners (the count of clashing learners).
     */
    public static function find(int $from = 0, ?string $type = null): array {
        global $DB;

        // Only sessions tied to a course can clash a learner; order by start so
        // the pairwise scan can stop early once windows no longer overlap.
        $select = 'courseid IS NOT NULL';
        $params = [];
        if ($from > 0) {
            $select .= ' AND endtime >= :from';
            $params['from'] = $from;
        }
        if ($type !== null) {
            $select .= ' AND sessiontype = :type';
            $params['type'] = $type;
        }
        $sessions = array_values(
            $DB->get_records_select(
                schedule_manager::TABLE,
                $select,
                $params,
                'starttime ASC, id ASC',
                '*',
                0,
                self::BATCH
            )
        );

        // Active-enrolled learner ids per course, resolved once and reused.
        $enrolcache = [];
        $enrolled = function (int $courseid) use (&$enrolcache): array {
            if (!array_key_exists($courseid, $enrolcache)) {
                $users = get_enrolled_users(
                    \context_course::instance($courseid),
                    '',
                    0,
                    'u.id',
                    null,
                    0,
                    0,
                    true
                );
                $enrolcache[$courseid] = array_keys($users);
            }
            return $enrolcache[$courseid];
        };

        $clashes = [];
        $count = count($sessions);
        for ($i = 0; $i < $count; $i++) {
            $a = $sessions[$i];
            for ($j = $i + 1; $j < $count; $j++) {
                $b = $sessions[$j];

                // Sorted by start: once b starts at or after a ends, no later
                // session can overlap a either.
                if ($b->starttime >= $a->endtime) {
                    break;
                }
                // A learner cannot clash with themselves in one course.
                if ((int) $a->courseid === (int) $b->courseid) {
                    continue;
                }

                $shared = array_intersect($enrolled((int) $a->courseid), $enrolled((int) $b->courseid));
                if ($shared) {
                    $clashes[] = (object) [
                        'sessiona' => $a,
                        'sessionb' => $b,
                        'learners' => count($shared),
                    ];
                }
            }
        }

        return $clashes;
    }
}
