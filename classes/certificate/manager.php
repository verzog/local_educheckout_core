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
 * Certificate issuance and storage for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\certificate;

/**
 * Issues certificates and serves their stored documents.
 *
 * issue() writes a row to local_educheckoutsms_core_certificates, renders the
 * document with the configured engine, and stores it immutably in a file area
 * keyed by the certificate id — so the issued artefact never changes even if
 * the holder's name or the template is edited later. get_file() retrieves it.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class manager {
    /** File area the rendered certificate PDFs are stored in. */
    const FILEAREA = 'certificate';

    /**
     * Issues a certificate to a user, rendering and storing the document.
     *
     * @param  int         $userid     The Moodle user the certificate is for.
     * @param  int|null    $courseid   The related course, or null for none.
     * @param  string|null $pathway    The issuing pathway machine name, if any.
     * @param  int|null    $timeexpiry Expiry timestamp, or null for no expiry.
     * @return \stdClass                The created certificate record (with id and code).
     */
    public static function issue(
        int $userid,
        ?int $courseid = null,
        ?string $pathway = null,
        ?int $timeexpiry = null
    ): \stdClass {
        global $DB;

        // Capture the holder and course names now so the issued record carries
        // an immutable snapshot. Later renames of the user or course must not
        // change what the verifier reports against the document already issued.
        [$holdername, $coursename] = self::resolve_snapshot($userid, $courseid);

        // Resolve the layout now and record which template produced the document,
        // so the certificate carries its provenance even if the template is later
        // edited or deleted. A null means the engine used its fallback layout —
        // including when a resolved template has no body to render, so the stored
        // templateid never claims a template the fallback actually produced.
        $template = template_manager::resolve($pathway, template_manager::TYPE_CERTIFICATE);
        if (!template_manager::is_renderable($template)) {
            $template = null;
        }

        $record = (object) [
            'userid'      => $userid,
            'courseid'    => $courseid,
            'pathway'     => $pathway,
            'templateid'  => $template ? (int) $template->id : null,
            'code'        => \core\uuid::generate(),
            'holdername'  => $holdername,
            'coursename'  => $coursename,
            'timecreated' => time(),
            'timeexpiry'  => $timeexpiry,
        ];

        // Insert, render, and store as one unit. If rendering or file storage
        // throws, the row is rolled back so verify_certificate() never reports a
        // certificate as valid when its issued document is missing.
        $transaction = $DB->start_delegated_transaction();
        try {
            $record->id = $DB->insert_record('local_educheckoutsms_core_certificates', $record);
            $content = self::get_engine()->render(self::build_render_data($record, $template));
            self::store_file($record, $content);
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        $transaction->allow_commit();

        // Optionally email the freshly issued certificate to the recipient as a
        // PDF attachment. Gated by its own opt-in toggle and, inside the
        // messenger, the email kill-switch. A mail failure must never break
        // issuance, so it is swallowed here after the document is safely stored.
        if (get_config('local_educheckoutsms_core', 'email_certificate_on_issue') === '1') {
            try {
                \local_educheckoutsms_core\messenger::email_certificate($record->id);
            } catch (\Throwable $e) {
                debugging('Certificate email on issue failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }

        return $record;
    }

    /**
     * Returns a user's issued certificates, newest first.
     *
     * @param  int   $userid The recipient user id.
     * @return array         Certificate records keyed by id.
     */
    public static function get_for_user(int $userid): array {
        global $DB;

        // The id tiebreak keeps "newest first" deterministic when two
        // certificates share a timecreated second.
        return $DB->get_records(
            'local_educheckoutsms_core_certificates',
            ['userid' => $userid],
            'timecreated DESC, id DESC'
        );
    }

    /**
     * Returns the stored PDF for a certificate, or null if none exists.
     *
     * @param  int                $certid The certificate record id.
     * @return \stored_file|null           The stored file, or null.
     */
    public static function get_file(int $certid): ?\stored_file {
        global $DB;

        $record = $DB->get_record(
            'local_educheckoutsms_core_certificates',
            ['id' => $certid],
            '*',
            IGNORE_MISSING
        );
        if (!$record) {
            return null;
        }

        $file = get_file_storage()->get_file(
            \context_system::instance()->id,
            'local_educheckoutsms_core',
            self::FILEAREA,
            $certid,
            '/',
            self::filename($record->code)
        );

        return $file ?: null;
    }

    /**
     * Returns the configured rendering engine.
     *
     * Falls back to the built-in engine until an external engine is built, so
     * selecting "external" never leaves issuance without a renderer.
     *
     * @return engine The rendering engine to use.
     */
    private static function get_engine(): engine {
        // Only the built-in engine exists today; external is a future provider.
        return new builtin_engine();
    }

    /**
     * Gathers the data the engine renders from the record's issue-time snapshot.
     *
     * @param  \stdClass      $record   The certificate record (with snapshot fields).
     * @param  \stdClass|null $template The resolved layout template, or null for fallback.
     * @return \stdClass                 The render data object.
     */
    private static function build_render_data(\stdClass $record, ?\stdClass $template = null): \stdClass {
        return (object) [
            'holdername'  => $record->holdername,
            'coursename'  => $record->coursename,
            'code'        => $record->code,
            'timecreated' => $record->timecreated,
            'timeexpiry'  => $record->timeexpiry,
            'template'    => $template,
        ];
    }

    /**
     * Resolves the holder and course names as they stand at issue time.
     *
     * The returned values are stored on the certificate record so both the
     * rendered document and the public verifier report the same, frozen detail.
     *
     * @param  int      $userid   The Moodle user the certificate is for.
     * @param  int|null $courseid The related course id, or null for none.
     * @return string[]            A [holdername, coursename] pair; coursename is
     *                             an empty string when there is no course.
     */
    private static function resolve_snapshot(int $userid, ?int $courseid): array {
        global $DB;

        $user = \core_user::get_user($userid);
        $holdername = $user ? fullname($user) : '';

        $coursename = '';
        if (!empty($courseid)) {
            $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname', IGNORE_MISSING);
            if ($course) {
                $coursename = format_string(
                    $course->fullname,
                    true,
                    ['context' => \context_course::instance($courseid)]
                );
            }
        }

        return [$holdername, $coursename];
    }

    /**
     * Stores the rendered document in the certificate file area.
     *
     * @param  \stdClass $record  The certificate record.
     * @param  string    $content The rendered document bytes.
     * @return void
     */
    private static function store_file(\stdClass $record, string $content): void {
        $filerecord = [
            'contextid' => \context_system::instance()->id,
            'component' => 'local_educheckoutsms_core',
            'filearea'  => self::FILEAREA,
            'itemid'    => $record->id,
            'filepath'  => '/',
            'filename'  => self::filename($record->code),
        ];

        get_file_storage()->create_file_from_string($filerecord, $content);
    }

    /**
     * Returns the stored filename for a certificate code.
     *
     * @param  string $code The verification code.
     * @return string        The PDF filename.
     */
    private static function filename(string $code): string {
        return 'certificate-' . $code . '.pdf';
    }
}
