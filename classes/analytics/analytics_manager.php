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
 * Cross-domain analytics aggregation for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\analytics;

use local_educheckout_core\attendance\attendance_manager;
use local_educheckout_core\fee\charge_manager;
use local_educheckout_core\timetabling\schedule_manager;

/**
 * Reads the platform's existing tables to derive outcome metrics.
 *
 * This is a read-only reporting layer over data the other subsystems already
 * own (attendance, fees, certificates, the enrolment envelope) — it adds no
 * storage of its own. The dashboard renders what these methods return; keeping
 * the queries here makes each one unit-testable. Gated by the analytics
 * kill-switch.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class analytics_manager {
    /**
     * Whether the analytics subsystem is enabled.
     *
     * @return bool True when analytics is enabled.
     */
    public static function is_enabled(): bool {
        return (string) get_config('local_educheckout_core', 'analytics_enabled') === '1';
    }

    /**
     * Platform-wide attendance breakdown across every recorded mark.
     *
     * The rate counts present and late as physically attended, over the marks
     * actually recorded, and is null when nothing has been marked yet.
     *
     * @return \stdClass Counts per status plus marked total and rate.
     */
    public static function attendance_breakdown(): \stdClass {
        global $DB;

        $counts = [
            attendance_manager::STATUS_PRESENT => 0,
            attendance_manager::STATUS_ABSENT  => 0,
            attendance_manager::STATUS_LATE    => 0,
            attendance_manager::STATUS_EXCUSED => 0,
        ];
        $sql = "SELECT status, COUNT(*) AS tally
                  FROM {" . attendance_manager::TABLE . "}
              GROUP BY status";
        foreach ($DB->get_records_sql($sql) as $row) {
            if (array_key_exists($row->status, $counts)) {
                $counts[$row->status] = (int) $row->tally;
            }
        }

        $marked = array_sum($counts);
        $attended = $counts[attendance_manager::STATUS_PRESENT] + $counts[attendance_manager::STATUS_LATE];

        return (object) [
            'present' => $counts[attendance_manager::STATUS_PRESENT],
            'absent'  => $counts[attendance_manager::STATUS_ABSENT],
            'late'    => $counts[attendance_manager::STATUS_LATE],
            'excused' => $counts[attendance_manager::STATUS_EXCUSED],
            'marked'  => $marked,
            'rate'    => $marked > 0 ? (int) round(($attended / $marked) * 100) : null,
        ];
    }

    /**
     * Platform-wide fee arrears: how many learners owe, and how much in total.
     *
     * The outstanding amount of a charge is its amount less any payments
     * allocated to it, floored at zero — matching charge_manager. Summed in one
     * grouped query rather than per learner.
     *
     * @return \stdClass The learner count and total outstanding balance.
     */
    public static function arrears(): \stdClass {
        global $DB;

        $sql = "SELECT c.id, c.userid, c.amount, COALESCE(SUM(al.amount), 0) AS allocated
                  FROM {" . charge_manager::TABLE . "} c
             LEFT JOIN {local_educheckout_core_allocations} al ON al.chargeid = c.id
                 WHERE c.status = :outstanding
              GROUP BY c.id, c.userid, c.amount";

        $total = 0.0;
        $learners = [];
        foreach ($DB->get_records_sql($sql, ['outstanding' => charge_manager::STATUS_OUTSTANDING]) as $row) {
            $outstanding = max(0.0, (float) $row->amount - (float) $row->allocated);
            if ($outstanding > 0) {
                $total += $outstanding;
                $learners[(int) $row->userid] = true;
            }
        }

        return (object) [
            'learners'    => count($learners),
            'outstanding' => round($total, 2),
        ];
    }

    /**
     * The number of certificates issued across the platform.
     *
     * A rough completion signal: a certificate is issued on course completion.
     *
     * @return int The certificate count.
     */
    public static function certificates_issued(): int {
        global $DB;

        return $DB->count_records('local_educheckout_core_certificates');
    }

    /**
     * The number of active enrolments in the enrolment envelope.
     *
     * @return int The active-enrolment count.
     */
    public static function active_enrolments(): int {
        global $DB;

        return $DB->count_records('local_educheckout_core_enrolments', ['status' => 0]);
    }

    /**
     * Bundles the headline metrics into a single overview object.
     *
     * @return \stdClass The attendance, arrears, certificate, and enrolment metrics.
     */
    public static function overview(): \stdClass {
        return (object) [
            'attendance'   => self::attendance_breakdown(),
            'arrears'      => self::arrears(),
            'certificates' => self::certificates_issued(),
            'enrolments'   => self::active_enrolments(),
        ];
    }

    /**
     * Monthly attendance rate over the last N calendar months.
     *
     * A session's month is taken from its start, and the rate for a month is
     * present-plus-late over the marks recorded for that month's sessions, or
     * null when a month has no marks. Keyed 'YYYY-MM', oldest first.
     *
     * @param  int   $months How many months back to include (including this one).
     * @return array         Rate (int) or null per month, keyed 'YYYY-MM'.
     */
    public static function attendance_trend(int $months = 6): array {
        global $DB;

        $tz = \core_date::get_server_timezone_object();
        $buckets = self::month_buckets($months, $tz);
        $attended = array_fill_keys(array_keys($buckets), 0);
        $marked = array_fill_keys(array_keys($buckets), 0);
        $cutoff = (int) reset($buckets)['start'];

        $sql = "SELECT a.id, a.status, s.starttime
                  FROM {" . attendance_manager::TABLE . "} a
                  JOIN {" . schedule_manager::TABLE . "} s ON s.id = a.sessionid
                 WHERE s.starttime >= :cutoff";
        foreach ($DB->get_records_sql($sql, ['cutoff' => $cutoff]) as $row) {
            $key = self::month_key((int) $row->starttime, $tz);
            if (!array_key_exists($key, $marked)) {
                continue;
            }
            $marked[$key]++;
            if (
                $row->status === attendance_manager::STATUS_PRESENT
                || $row->status === attendance_manager::STATUS_LATE
            ) {
                $attended[$key]++;
            }
        }

        $trend = [];
        foreach ($buckets as $key => $unused) {
            $trend[$key] = $marked[$key] > 0
                ? (int) round(($attended[$key] / $marked[$key]) * 100)
                : null;
        }

        return $trend;
    }

    /**
     * Certificates issued per calendar month over the last N months.
     *
     * Keyed 'YYYY-MM', oldest first; a month with no issuance reads 0.
     *
     * @param  int   $months How many months back to include (including this one).
     * @return array         Issued count per month, keyed 'YYYY-MM'.
     */
    public static function certificates_trend(int $months = 6): array {
        global $DB;

        $tz = \core_date::get_server_timezone_object();
        $buckets = self::month_buckets($months, $tz);
        $trend = array_fill_keys(array_keys($buckets), 0);
        $cutoff = (int) reset($buckets)['start'];

        $certificates = $DB->get_records_select(
            'local_educheckout_core_certificates',
            'timecreated >= :cutoff',
            ['cutoff' => $cutoff],
            '',
            'id, timecreated'
        );
        foreach ($certificates as $certificate) {
            $key = self::month_key((int) $certificate->timecreated, $tz);
            if (array_key_exists($key, $trend)) {
                $trend[$key]++;
            }
        }

        return $trend;
    }

    /**
     * Builds the last N calendar-month buckets in the given timezone.
     *
     * Uses calendar arithmetic — never a fixed-seconds jump — so a month
     * boundary is correct across DST changes (CLAUDE.md §5.6).
     *
     * @param  int           $months How many months, including the current one.
     * @param  \DateTimeZone $tz     The timezone the months are measured in.
     * @return array                 Each 'YYYY-MM' => ['start' => ts, 'end' => ts].
     */
    private static function month_buckets(int $months, \DateTimeZone $tz): array {
        $firstofmonth = (new \DateTimeImmutable('now', $tz))
            ->modify('first day of this month')
            ->setTime(0, 0, 0);

        $buckets = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $start = $firstofmonth->modify("-{$i} month");
            $end = $start->modify('+1 month');
            $buckets[$start->format('Y-m')] = [
                'start' => $start->getTimestamp(),
                'end'   => $end->getTimestamp(),
            ];
        }

        return $buckets;
    }

    /**
     * Returns the 'YYYY-MM' month key a timestamp falls in, in the timezone.
     *
     * @param  int           $timestamp The unix time to bucket.
     * @param  \DateTimeZone $tz        The timezone the month is measured in.
     * @return string                   The 'YYYY-MM' key.
     */
    private static function month_key(int $timestamp, \DateTimeZone $tz): string {
        return (new \DateTimeImmutable('@' . $timestamp))
            ->setTimezone($tz)
            ->format('Y-m');
    }
}
