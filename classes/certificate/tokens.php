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
 * Placeholder tokens for admin-authored certificate templates.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Substitutes {{token}} placeholders in a template body with issue-time values.
 *
 * The template body is admin-authored and therefore trusted HTML, but the token
 * values carry user and course data captured at issue time, so every value is
 * escaped before substitution — exactly as the built-in fallback layout does.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class tokens {
    /**
     * Returns the token names a certificate template may use.
     *
     * @return string[] The supported token names, without braces.
     */
    public static function available(): array {
        return ['holdername', 'coursename', 'dateissued', 'expirydate', 'code'];
    }

    /**
     * Replaces every supported {{token}} in the body with its escaped value.
     *
     * Substitution is a single pass over the original template: each placeholder
     * is replaced from the token map, and an unknown placeholder is dropped. A
     * value that itself contains token-shaped text (a holder or course name like
     * "{{code}}") is therefore inert — it is inserted verbatim and never
     * re-scanned, so the captured snapshot always renders exactly as stored.
     *
     * @param  string    $html The template body HTML.
     * @param  \stdClass $data The render data (see engine::render()).
     * @return string          The body with tokens substituted.
     */
    public static function substitute(string $html, \stdClass $data): string {
        $values = self::values($data);

        return preg_replace_callback(
            '/\{\{\s*([a-z0-9_]+)\s*\}\}/i',
            static function (array $matches) use ($values): string {
                // A recognised token yields its escaped value; anything else is
                // dropped rather than left as a literal {{marker}}.
                return $values[strtolower($matches[1])] ?? '';
            },
            $html
        );
    }

    /**
     * Maps each supported token to its escaped value for the given render data.
     *
     * @param  \stdClass $data The render data (see engine::render()).
     * @return string[]        Token name => escaped replacement value.
     */
    private static function values(\stdClass $data): array {
        $dateformat = get_string('strftimedaydate', 'langconfig');

        $expiry = '';
        if (!empty($data->timeexpiry)) {
            $expiry = s(userdate($data->timeexpiry, $dateformat));
        }

        return [
            'holdername' => s($data->holdername ?? ''),
            'coursename' => s($data->coursename ?? ''),
            'dateissued' => s(userdate($data->timecreated ?? time(), $dateformat)),
            'expirydate' => $expiry,
            'code'       => s($data->code ?? ''),
        ];
    }
}
