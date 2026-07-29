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
 * Licensed-tier selection form for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\form;

use local_educheckoutsms_core\base_provider;

/**
 * Sets the site's licensed billing tier.
 *
 * The moodleform gives the tier change CSRF protection and keeps the licensing
 * page thin over licence_manager. The current tier is passed in as customdata
 * so it can be pre-selected. The page loads formslib before instantiating this
 * class, so no require is needed here (and none is possible — $CFG is out of
 * scope during autoload).
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class licence_tier_form extends \moodleform {
    /**
     * Defines the tier select and submit button.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $options = [];
        foreach (base_provider::get_tiers() as $tier) {
            $options[$tier] = base_provider::get_tier_label($tier);
        }

        $mform->addElement(
            'select',
            'tier',
            get_string('licence_tier_label', 'local_educheckoutsms_core'),
            $options
        );
        $mform->setType('tier', PARAM_ALPHA);
        $mform->addHelpButton('tier', 'licence_tier_label', 'local_educheckoutsms_core');

        if (!empty($this->_customdata['currenttier'])) {
            $mform->setDefault('tier', $this->_customdata['currenttier']);
        }

        $this->add_action_buttons(false, get_string('licence_set_tier', 'local_educheckoutsms_core'));
    }
}
