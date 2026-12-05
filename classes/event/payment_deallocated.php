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
 * Event: A payment's fee allocations were reversed.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\event;

/**
 * A payment's fee allocations were reversed.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class payment_deallocated extends \core\event\base {
    /**
     * Initialises the event metadata.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'local_educheckoutsms_core_payments';
    }

    /**
     * Returns the localised event name.
     *
     * @return string The event name.
     */
    public static function get_name() {
        return get_string('eventpaymentdeallocated', 'local_educheckoutsms_core');
    }

    /**
     * Returns a human-readable description of the event.
     *
     * @return string The description.
     */
    public function get_description() {
        return "The user with id '{$this->userid}' reversed the fee allocations of the payment with id '{$this->objectid}'.";
    }
}
