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
 * Tax-invoice PDF renderer for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\invoice;

use local_educheckoutsms_core\certificate\builtin_engine;

/**
 * Renders a tax invoice to PDF from a stored invoice record.
 *
 * The layout is composed as a small HTML fragment (so every label is a
 * translatable language string) and written to a portrait A4 page via the
 * shared TCPDF helper. Every value it prints comes from the invoice's own
 * immutable snapshot, so a rendered invoice never changes with later settings
 * or profile edits. No network access or external service is involved.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class engine {
    /**
     * Renders an invoice record to PDF bytes.
     *
     * @param  \stdClass $invoice The invoice record (with snapshot fields).
     * @return string             The PDF document as a binary string.
     */
    public static function render(\stdClass $invoice): string {
        // A portrait page with auto page-break, so a long address or line list flows.
        return builtin_engine::html_to_pdf(self::build_html($invoice), 'P', true);
    }

    /**
     * Builds the tax-invoice body as a translatable HTML fragment.
     *
     * @param  \stdClass $invoice The invoice record (with snapshot fields).
     * @return string             HTML suitable for TCPDF writeHTML().
     */
    public static function build_html(\stdClass $invoice): string {
        $component = 'local_educheckoutsms_core';

        $lines = [];
        $lines[] = \html_writer::tag(
            'h1',
            get_string('invoice_title', $component),
            ['style' => 'text-align:right; margin:0;']
        );
        $lines[] = self::seller_block($invoice);
        $lines[] = self::meta_block($invoice);
        $lines[] = self::buyer_block($invoice);
        $lines[] = self::items_table($invoice);
        $lines[] = \html_writer::tag(
            'p',
            get_string('invoice_amounts_note', $component, s((string) $invoice->currency)),
            ['style' => 'font-size:9pt;']
        );
        $lines[] = \html_writer::tag(
            'p',
            get_string('invoice_footer_note', $component),
            ['style' => 'font-size:8pt; color:#555555;']
        );

        return implode("\n", $lines);
    }

    /**
     * Renders the seller (business) identity block.
     *
     * @param  \stdClass $invoice The invoice record.
     * @return string             The seller block HTML.
     */
    private static function seller_block(\stdClass $invoice): string {
        $component = 'local_educheckoutsms_core';

        $parts = [];
        $name = trim((string) ($invoice->sellername ?? ''));
        if ($name !== '') {
            $parts[] = \html_writer::tag('strong', s($name));
        }

        $abn = trim((string) ($invoice->sellerabn ?? ''));
        if ($abn !== '') {
            $parts[] = get_string('invoice_seller_abn', $component) . ' ' . s($abn);
        }

        $address = trim((string) ($invoice->selleraddress ?? ''));
        if ($address !== '') {
            $parts[] = nl2br(s($address));
        }

        if (!$parts) {
            return '';
        }

        return \html_writer::tag(
            'p',
            implode('<br />', $parts),
            ['style' => 'margin:0 0 12px 0;']
        );
    }

    /**
     * Renders the invoice metadata block (number and date).
     *
     * @param  \stdClass $invoice The invoice record.
     * @return string             The metadata block HTML.
     */
    private static function meta_block(\stdClass $invoice): string {
        $component = 'local_educheckoutsms_core';

        $dateissued = userdate(
            (int) $invoice->timecreated,
            get_string('strftimedaydate', 'langconfig')
        );

        $rows = [];
        $rows[] = get_string('invoice_meta_number', $component) . ' ' . s((string) $invoice->invoicenumber);
        $rows[] = get_string('invoice_meta_date', $component) . ' ' . s($dateissued);

        return \html_writer::tag(
            'p',
            implode('<br />', $rows),
            ['style' => 'margin:0 0 12px 0;']
        );
    }

    /**
     * Renders the bill-to (buyer) block.
     *
     * @param  \stdClass $invoice The invoice record.
     * @return string             The buyer block HTML.
     */
    private static function buyer_block(\stdClass $invoice): string {
        $component = 'local_educheckoutsms_core';

        $parts = [];
        $parts[] = \html_writer::tag('strong', get_string('invoice_billto', $component));

        $buyername = trim((string) ($invoice->buyername ?? ''));
        if ($buyername !== '') {
            $parts[] = s($buyername);
        }

        $buyeremail = trim((string) ($invoice->buyeremail ?? ''));
        if ($buyeremail !== '') {
            $parts[] = s($buyeremail);
        }

        return \html_writer::tag(
            'p',
            implode('<br />', $parts),
            ['style' => 'margin:0 0 12px 0;']
        );
    }

    /**
     * Renders the line-item and totals table.
     *
     * Amounts are GST-inclusive: the gross total is the invoice amount, gst is
     * the tax within it, and the net is the difference — the same convention the
     * payment ledger records.
     *
     * @param  \stdClass $invoice The invoice record.
     * @return string             The table HTML.
     */
    private static function items_table(\stdClass $invoice): string {
        $component = 'local_educheckoutsms_core';

        $gross = round((float) $invoice->amount, 2);
        $gst = round((float) $invoice->gst, 2);
        $net = round($gross - $gst, 2);

        $description = trim((string) ($invoice->description ?? ''));
        if ($description === '') {
            $description = get_string('invoice_line_default', $component);
        }

        $header = self::row(
            [
                get_string('invoice_col_description', $component),
                get_string('invoice_col_net', $component),
                get_string('invoice_col_gst', $component),
                get_string('invoice_col_total', $component),
            ],
            'th',
            'background-color:#f0f0f0;'
        );

        $item = self::row(
            [
                s($description),
                format_float($net, 2),
                format_float($gst, 2),
                format_float($gross, 2),
            ]
        );

        $total = self::row(
            [
                \html_writer::tag('strong', get_string('invoice_col_total', $component)),
                '',
                '',
                \html_writer::tag('strong', format_float($gross, 2)),
            ]
        );

        return \html_writer::tag(
            'table',
            $header . $item . $total,
            [
                'border'      => '1',
                'cellpadding' => '6',
                'style'       => 'width:100%; border-collapse:collapse;',
            ]
        );
    }

    /**
     * Builds a table row from pre-escaped cell values.
     *
     * Callers pass values already escaped or known-safe (translated labels or
     * formatted numbers); this only wraps them in cells, so it must never be
     * given raw user input.
     *
     * @param  string[] $cells    The cell contents (already escaped/safe).
     * @param  string   $celltag  The cell tag, 'td' or 'th'.
     * @param  string   $rowstyle Inline style for the row, if any.
     * @return string              The row HTML.
     */
    private static function row(array $cells, string $celltag = 'td', string $rowstyle = ''): string {
        // The first column is left-aligned text; the money columns are right-aligned.
        $html = '';
        foreach ($cells as $index => $value) {
            $align = $index === 0 ? 'left' : 'right';
            $html .= \html_writer::tag($celltag, $value, ['style' => 'text-align:' . $align . ';']);
        }

        $attributes = $rowstyle !== '' ? ['style' => $rowstyle] : [];

        return \html_writer::tag('tr', $html, $attributes);
    }
}
