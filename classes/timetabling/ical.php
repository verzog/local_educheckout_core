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
 * Renders scheduled sessions as an iCalendar (RFC 5545) document.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\timetabling;

/**
 * Builds an iCalendar feed from session records.
 *
 * Each session becomes a VEVENT with its window in UTC, the resource as the
 * location, and any notes as the description. Text is escaped and long lines
 * folded per RFC 5545 so the output imports cleanly into calendar clients.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class ical {
    /**
     * Renders the given sessions as an iCalendar document.
     *
     * @param  array  $sessions Session records (as stored).
     * @return string           The iCalendar text (CRLF line endings).
     */
    public static function generate(array $sessions): string {
        global $CFG, $DB;

        $host = parse_url($CFG->wwwroot, PHP_URL_HOST) ?: 'localhost';

        // Resolve every referenced resource name in one query, not per session.
        $resourceids = array_unique(array_map(static fn($s) => (int) $s->resourceid, $sessions));
        $resources = $resourceids
            ? $DB->get_records_list(resource_manager::TABLE, 'id', $resourceids, '', 'id, name')
            : [];

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//EducheckoutSMS Platform//Timetable//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
        ];

        $stamp = gmdate('Ymd\THis\Z');
        foreach ($sessions as $session) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:ecsession-' . (int) $session->id . '@' . $host;
            $lines[] = 'DTSTAMP:' . $stamp;
            $lines[] = 'DTSTART:' . gmdate('Ymd\THis\Z', (int) $session->starttime);
            $lines[] = 'DTEND:' . gmdate('Ymd\THis\Z', (int) $session->endtime);
            $lines[] = 'SUMMARY:' . self::escape((string) $session->title);

            $resourcename = isset($resources[$session->resourceid])
                ? (string) $resources[$session->resourceid]->name
                : '';
            if ($resourcename !== '') {
                $lines[] = 'LOCATION:' . self::escape($resourcename);
            }
            if (!empty($session->notes)) {
                $lines[] = 'DESCRIPTION:' . self::escape((string) $session->notes);
            }

            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        $out = '';
        foreach ($lines as $line) {
            $out .= self::fold($line) . "\r\n";
        }

        return $out;
    }

    /**
     * Escapes a text value for an iCalendar property (RFC 5545 §3.3.11).
     *
     * @param  string $text The raw value.
     * @return string        The escaped value.
     */
    private static function escape(string $text): string {
        $text = str_replace('\\', '\\\\', $text);
        $text = str_replace(["\r\n", "\r", "\n"], '\\n', $text);
        $text = str_replace(';', '\\;', $text);
        $text = str_replace(',', '\\,', $text);

        return $text;
    }

    /**
     * Folds a content line longer than 75 octets (RFC 5545 §3.1).
     *
     * Folding is by octet; a multibyte character split across a fold is
     * reassembled by the client when the CRLF and leading space are removed.
     *
     * @param  string $line The unfolded line.
     * @return string        The folded line.
     */
    private static function fold(string $line): string {
        if (strlen($line) <= 75) {
            return $line;
        }

        $folded = '';
        while (strlen($line) > 75) {
            $folded .= substr($line, 0, 75) . "\r\n ";
            $line = substr($line, 75);
        }

        return $folded . $line;
    }
}
