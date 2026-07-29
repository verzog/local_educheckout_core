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
 * Student fee account statement for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\fee;

use local_educheckoutsms_core\certificate\builtin_engine;

/**
 * Builds a statement of a student's fee account.
 *
 * A statement is a live aggregation, not a stored artefact: it is rendered on
 * demand from the charges ledger each time it is requested, so it always
 * reflects the current account. Every charge is listed with what has been paid
 * against it and what remains, followed by the account totals. The layout
 * reuses the built-in engine's TCPDF plumbing, exactly like the transcript.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class statement {
    /**
     * Gathers a student's charge rows for the statement, oldest first.
     *
     * @param  int         $userid The student the statement is for.
     * @return \stdClass[]          Row objects: date, description, amount, paid, outstanding, status.
     */
    public static function rows_for_user(int $userid): array {
        $component  = 'local_educheckoutsms_core';
        $dateformat = get_string('strftimedate', 'langconfig');

        // Read oldest first by id (creation order). get_for_user orders by
        // timecreated alone, which is not a stable tiebreak when several charges
        // are assessed in the same second, so sort on the id key instead.
        $charges = charge_manager::get_for_user($userid);
        ksort($charges, SORT_NUMERIC);

        $rows = [];
        foreach ($charges as $charge) {
            $statuskey = 'charge_status_' . $charge->status;
            $rows[] = (object) [
                'date'        => userdate($charge->timecreated, $dateformat),
                'description' => (string) ($charge->description ?? ''),
                'amount'      => (float) $charge->amount,
                'paid'        => charge_manager::allocated((int) $charge->id),
                'outstanding' => charge_manager::outstanding_amount($charge),
                'status'      => get_string_manager()->string_exists($statuskey, $component)
                    ? get_string($statuskey, $component)
                    : (string) $charge->status,
            ];
        }

        return $rows;
    }

    /**
     * Summarises a student's account into the statement totals.
     *
     * A cancelled charge (assessed in error) is excluded from the amount
     * charged; a waived charge is counted as charged and then reported as
     * written off. Balance is the live outstanding total.
     *
     * @param  int       $userid The student the statement is for.
     * @return \stdClass          Totals: charged, paid, waived, balance.
     */
    public static function summary_for_user(int $userid): \stdClass {
        $charged = 0.0;
        $paid    = 0.0;
        $waived  = 0.0;

        foreach (charge_manager::get_for_user($userid) as $charge) {
            $paid += charge_manager::allocated((int) $charge->id);

            if ($charge->status === charge_manager::STATUS_CANCELLED) {
                continue;
            }
            $charged += (float) $charge->amount;
            if ($charge->status === charge_manager::STATUS_WAIVED) {
                $waived += (float) $charge->amount;
            }
        }

        return (object) [
            'charged' => round($charged, 2),
            'paid'    => round($paid, 2),
            'waived'  => round($waived, 2),
            'balance' => charge_manager::balance($userid),
        ];
    }

    /**
     * Renders a student's account statement to PDF bytes.
     *
     * @param  int    $userid The student the statement is for.
     * @return string          The statement PDF as a binary string.
     */
    public static function render_for_user(int $userid): string {
        $user = \core_user::get_user($userid);
        $studentname = $user ? fullname($user) : '';

        // Portrait with automatic page breaks so a long account flows on.
        return builtin_engine::html_to_pdf(
            self::build_html($studentname, self::rows_for_user($userid), self::summary_for_user($userid)),
            'P',
            true
        );
    }

    /**
     * Composes the statement body as a translatable HTML fragment.
     *
     * @param  string      $studentname The student's full name.
     * @param  \stdClass[] $rows        The charge rows (see rows_for_user()).
     * @param  \stdClass   $summary     The account totals (see summary_for_user()).
     * @return string                    HTML suitable for TCPDF writeHTML().
     */
    private static function build_html(string $studentname, array $rows, \stdClass $summary): string {
        $component = 'local_educheckoutsms_core';
        $dategenerated = userdate(time(), get_string('strftimedate', 'langconfig'));

        $lines = [];
        $lines[] = self::business_header();

        $lines[] = \html_writer::tag(
            'h1',
            get_string('statement_title', $component),
            ['style' => 'text-align:center;']
        );
        $lines[] = \html_writer::tag(
            'p',
            get_string('statement_student', $component) . ' ' . s($studentname),
            ['style' => 'text-align:center;']
        );
        $lines[] = \html_writer::tag(
            'p',
            get_string('statement_generated', $component) . ' ' . s($dategenerated),
            ['style' => 'text-align:center; font-size:9pt;']
        );

        if (empty($rows)) {
            $lines[] = \html_writer::tag(
                'p',
                get_string('statement_none', $component),
                ['style' => 'text-align:center;']
            );

            return implode("\n", $lines);
        }

        $header = \html_writer::tag(
            'tr',
            \html_writer::tag('th', get_string('statement_col_date', $component))
            . \html_writer::tag('th', get_string('statement_col_description', $component))
            . \html_writer::tag('th', get_string('statement_col_amount', $component))
            . \html_writer::tag('th', get_string('statement_col_paid', $component))
            . \html_writer::tag('th', get_string('statement_col_outstanding', $component))
            . \html_writer::tag('th', get_string('statement_col_status', $component))
        );

        $bodyrows = '';
        foreach ($rows as $row) {
            $bodyrows .= \html_writer::tag(
                'tr',
                \html_writer::tag('td', s($row->date))
                . \html_writer::tag('td', s($row->description))
                . \html_writer::tag('td', format_float($row->amount, 2), ['style' => 'text-align:right;'])
                . \html_writer::tag('td', format_float($row->paid, 2), ['style' => 'text-align:right;'])
                . \html_writer::tag('td', format_float($row->outstanding, 2), ['style' => 'text-align:right;'])
                . \html_writer::tag('td', s($row->status))
            );
        }

        $lines[] = \html_writer::tag(
            'table',
            $header . $bodyrows,
            ['border' => '1', 'cellpadding' => '6', 'style' => 'width:100%; border-collapse:collapse;']
        );

        $lines[] = self::summary_block($summary);

        return implode("\n", $lines);
    }

    /**
     * Builds the business-identity header from the invoicing settings.
     *
     * Reuses the invoice business name, ABN, and address so a statement carries
     * the same identity as the tax invoices. Any unset field is simply omitted.
     *
     * @return string HTML for the header, or '' when no identity is configured.
     */
    private static function business_header(): string {
        $component = 'local_educheckoutsms_core';
        $name    = trim((string) get_config($component, 'invoice_business_name'));
        $abn     = trim((string) get_config($component, 'invoice_business_abn'));
        $address = trim((string) get_config($component, 'invoice_business_address'));

        $parts = [];
        if ($name !== '') {
            $parts[] = \html_writer::tag('strong', s($name));
        }
        if ($abn !== '') {
            $parts[] = get_string('statement_abn', $component) . ' ' . s($abn);
        }
        if ($address !== '') {
            $parts[] = nl2br(s($address));
        }
        if (empty($parts)) {
            return '';
        }

        return \html_writer::tag(
            'p',
            implode('<br />', $parts),
            ['style' => 'text-align:center; font-size:9pt;']
        );
    }

    /**
     * Builds the totals block shown beneath the charge table.
     *
     * @param  \stdClass $summary The account totals (see summary_for_user()).
     * @return string             HTML for the summary block.
     */
    private static function summary_block(\stdClass $summary): string {
        $component = 'local_educheckoutsms_core';

        $line = function (string $key, float $value, bool $strong = false): string {
            $label = get_string($key, 'local_educheckoutsms_core') . ' ' . format_float($value, 2);

            return \html_writer::tag('p', $strong ? \html_writer::tag('strong', $label) : $label, [
                'style' => 'text-align:right; margin:2px 0;',
            ]);
        };

        $block  = $line('statement_total_charged', $summary->charged);
        $block .= $line('statement_total_paid', $summary->paid);
        if ($summary->waived > 0) {
            $block .= $line('statement_total_waived', $summary->waived);
        }
        $block .= $line('statement_balance', $summary->balance, true);

        return \html_writer::div($block, '', ['style' => 'margin-top:12px;']);
    }
}
