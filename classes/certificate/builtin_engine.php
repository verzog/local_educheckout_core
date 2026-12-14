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
 * Built-in (on-site) PDF certificate engine for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Renders certificates to PDF on this site using Moodle's bundled TCPDF.
 *
 * The layout is composed as a small HTML fragment (so the text is all
 * translatable language strings) and written to a landscape A4 page. No
 * network access or external service is involved.
 *
 * @package    local_educheckoutsms_core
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
        // Certificates are a single landscape page with no automatic page break.
        return self::html_to_pdf($this->build_document_html($data));
    }

    /**
     * Renders an HTML fragment to a PDF document via Moodle's bundled TCPDF.
     *
     * Shared by the certificate renderer and the transcript so both produce PDFs
     * the same way. No network access or external service is involved.
     *
     * @param  string $html          The HTML body to render.
     * @param  string $orientation   TCPDF page orientation: 'L' or 'P'.
     * @param  bool   $autopagebreak Whether content may flow onto further pages.
     * @return string                 The PDF document as a binary string.
     */
    public static function html_to_pdf(string $html, string $orientation = 'L', bool $autopagebreak = false): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');

        $pdf = new \pdf($orientation, 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(20, 20, 20);
        $pdf->SetAutoPageBreak($autopagebreak, $autopagebreak ? 20 : 0);
        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');

        // Output mode 'S' returns the document as a string rather than streaming it.
        return $pdf->Output('', 'S');
    }

    /**
     * Builds the final certificate HTML from a template, or the fallback layout.
     *
     * An admin-authored template with a non-empty body is rendered with its
     * tokens substituted and images embedded. When no template applies, the
     * hard-coded layout is used so a template-free install is unchanged.
     *
     * @param  \stdClass $data Render data (see engine::render()).
     * @return string          HTML suitable for TCPDF writeHTML().
     */
    public function build_document_html(\stdClass $data): string {
        $template = $data->template ?? null;

        if (template_manager::is_renderable($template)) {
            return $this->render_template($template, $data);
        }

        return $this->build_html($data);
    }

    /**
     * Renders an admin-authored template body to certificate HTML.
     *
     * @param  \stdClass $template The resolved template record.
     * @param  \stdClass $data     Render data (see engine::render()).
     * @return string              The rendered body HTML.
     */
    private function render_template(\stdClass $template, \stdClass $data): string {
        $html = tokens::substitute((string) $template->bodyhtml, $data);

        $css = trim((string) ($template->css ?? ''));
        if ($css !== '') {
            // Escape every '<' as the CSS hex escape \3c so admin CSS cannot
            // break out of the <style> block into arbitrary markup. Escaping
            // all '<' is bypass-proof, unlike a single-pass strip of the
            // literal "</style" (a crafted "</sty</style>le" would re-form it).
            // A '<' is almost never valid in CSS outside a string, where \3c
            // decodes back to '<', so legitimate CSS is unaffected.
            $css = str_replace('<', '\\3c ', $css);
            $html = \html_writer::tag('style', $css) . "\n" . $html;
        }

        // Embed images last, over the combined style block and body, so a
        // @@PLUGINFILE@@ reference in the CSS (e.g. a background-image url) is
        // inlined too — TCPDF cannot fetch pluginfile URLs.
        return self::embed_images($html, (int) $template->id);
    }

    /**
     * Inlines a template's embedded images as data URIs.
     *
     * TCPDF cannot fetch pluginfile URLs, so each @@PLUGINFILE@@ reference is
     * replaced with a base64 data URI of the stored image. Any placeholder left
     * unresolved is stripped so no broken reference survives into the document.
     *
     * @param  string $html       The body HTML with @@PLUGINFILE@@ references.
     * @param  int    $templateid The template id whose file area holds the images.
     * @return string             The body with images inlined.
     */
    public static function embed_images(string $html, int $templateid): string {
        if (strpos($html, '@@PLUGINFILE@@') === false) {
            return $html;
        }

        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            template_manager::FILEAREA,
            $templateid,
            'filepath, filename',
            false
        );

        foreach ($files as $file) {
            $path = $file->get_filepath() . $file->get_filename();
            $datauri = 'data:' . $file->get_mimetype() . ';base64,' . base64_encode($file->get_content());

            $html = str_replace('@@PLUGINFILE@@' . $path, $datauri, $html);
            // The editor may percent-encode the filename in the src attribute.
            $encoded = $file->get_filepath() . rawurlencode($file->get_filename());
            $html = str_replace('@@PLUGINFILE@@' . $encoded, $datauri, $html);
        }

        // Remove any reference that matched no stored file.
        return preg_replace('#@@PLUGINFILE@@[^\s"\'<>]*#', '', $html);
    }

    /**
     * Builds the certificate body as a translatable HTML fragment.
     *
     * @param  \stdClass $data Render data (see engine::render()).
     * @return string          HTML suitable for TCPDF writeHTML().
     */
    private function build_html(\stdClass $data): string {
        $component = 'local_educheckoutsms_core';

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
