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
 * Certificate rendering engine contract for the EduCheckout Platform.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckout_core\certificate;

/**
 * Contract every certificate rendering engine must implement.
 *
 * Implementations turn a small data object (holder name, course, code, dates)
 * into the bytes of a finished certificate document. The selected engine is
 * chosen from the 'certificate_engine' admin setting:
 *   - builtin_engine renders a PDF on this site.
 *   - an external engine (future) will delegate to a configured provider.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
interface engine {
    /**
     * Renders a certificate to the bytes of a finished document.
     *
     * @param  \stdClass $data Render data: holdername, coursename, code,
     *                         timecreated, and timeexpiry (nullable).
     * @return string          The finished document as a binary string (a PDF).
     */
    public function render(\stdClass $data): string;
}
