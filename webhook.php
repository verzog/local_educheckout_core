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
 * Stripe webhook endpoint for the EducheckoutSMS Platform.
 *
 * Stripe posts payment events here server-to-server, so there is no login and
 * no session. Authentication is the webhook signature: every request is
 * verified against the signing secret before anything is believed, and the
 * handler additionally checks amounts against the ledger before settling.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

// phpcs:disable moodle.Files.MoodleInternal
// Config.php is included below before any other change in global state. The
// NO_MOODLE_COOKIES define and the dual-location bootstrap (CLAUDE.md 5.7)
// are not shapes the MoodleInternal sniff recognises, hence the disable above.

// Server-to-server endpoint: no user session is wanted or used.
// Security-lint: ignore S1 (server-to-server Stripe webhook; authenticated by signature, not a login).
define('NO_MOODLE_COOKIES', true);

// Resolve config.php from either the traditional layout (config beside the
// docroot) or the Moodle 5.1+ public/ layout (config kept at the project root,
// one level above public/). Trying the nearer path first keeps both working.
if (file_exists(__DIR__ . '/../../config.php')) {
    require(__DIR__ . '/../../config.php'); // phpcs:ignore moodle.Files.RequireLogin.Missing
} else {
    require(__DIR__ . '/../../../config.php'); // phpcs:ignore moodle.Files.RequireLogin.Missing
}

// The raw body is required: signature verification hashes the exact bytes
// Stripe sent, so the payload must not pass through any parameter cleaning.
$payload   = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

$outcome = \local_educheckoutsms_core\payment\webhook_handler::process($payload, $signature);

http_response_code($outcome->status);
header('Content-Type: text/plain; charset=utf-8');
echo s($outcome->reason);
