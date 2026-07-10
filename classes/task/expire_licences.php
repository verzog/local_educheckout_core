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
 * Expiry sweep for purchased term pathway licences.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\task;

use local_educheckout_core\licence_manager;
use local_educheckout_core\pathway_registry;

/**
 * Revokes pathway licences whose purchased term has lapsed.
 *
 * A term licence stores the Unix time it expires (see licence_manager); this
 * network-free nightly sweep revokes any pathway whose expiry has passed, so a
 * lapsed term stops activating the pathway. Perpetual licences (expiry 0, the
 * manual-grant path) are left untouched. Because enforcement is a revoke rather
 * than a read-path check, the licensed state stays consistent for every reader
 * until the sweep runs; a lapsed licence keeps working for at most a day.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class expire_licences extends \core\task\scheduled_task {
    /**
     * Returns the task name shown in the admin task list.
     *
     * @return string The localised task name.
     */
    public function get_name(): string {
        return get_string('task_expire_licences', 'local_educheckout_core');
    }

    /**
     * Revokes every pathway whose term licence has expired.
     *
     * @return void
     */
    public function execute(): void {
        // Kill-switch (CLAUDE.md §8): unticking pauses expiry, for example
        // during a billing dispute, without a code change.
        if ((string) get_config('local_educheckout_core', 'enable_licence_expiry') === '0') {
            mtrace('local_educheckout_core: licence expiry sweep is disabled; skipping.');
            return;
        }

        $now = time();
        $expired = 0;

        foreach (array_keys(pathway_registry::get_all_known_pathways()) as $pathway) {
            if (!licence_manager::is_pathway_licensed($pathway)) {
                continue;
            }

            $expiry = licence_manager::get_pathway_expiry($pathway);
            if ($expiry > 0 && $expiry <= $now) {
                licence_manager::revoke_pathway($pathway);
                $expired++;
                mtrace('local_educheckout_core: revoked expired licence for pathway "' . $pathway . '".');
            }
        }

        mtrace('local_educheckout_core: expired ' . $expired . ' term licence(s).');
    }
}
