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
 * Payment-driven pathway licence purchases for the EducheckoutSMS Platform.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

namespace local_educheckoutsms_core\payment;

use local_educheckoutsms_core\licence_manager;
use local_educheckoutsms_core\pathway_registry;

/**
 * Turns a settled Stripe payment into a term pathway licence.
 *
 * This is the buy side of licensing. A purchase charges a price the
 * administrator created in the Stripe dashboard (configured per pathway as
 * licence_price_{name}); the ledger records a matching amount so the existing
 * settlement webhook verifies it unchanged. On settlement the session is
 * fulfilled here: the pathway is granted a term licence through
 * licence_manager (the single writer of licence config), so a verified Stripe
 * webhook and a manual admin grant reach the same place.
 *
 * The subsystem reuses the reviewed one-off checkout plumbing wholesale — the
 * only new trust surface is reading the price back before recording, and
 * granting a licence keyed to the paying ledger row so redelivery is a no-op.
 *
 * @package    local_educheckoutsms_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class purchase {
    /** Config key prefix holding the Stripe price id for each pathway. */
    const CONFIG_PRICE_PREFIX = 'licence_price_';

    /** Config key holding the licence term length in months. */
    const CONFIG_TERM_MONTHS = 'licence_term_months';

    /** Term length used when the setting has never been saved. */
    const DEFAULT_TERM_MONTHS = 12;

    /** Session metadata key marking a checkout as a licence purchase. */
    const META_KEY = 'purchase';

    /** Session metadata value marking a checkout as a licence purchase. */
    const META_VALUE = 'licence';

    /** Session metadata key carrying the term (months) quoted at checkout. */
    const META_TERM = 'purchase_term';

    /** Session metadata key carrying the expiry being renewed, captured at checkout. */
    const META_RENEW_FROM = 'renew_from';

    /**
     * Returns the Stripe price id configured for a pathway, or ''.
     *
     * @param  string $pathway The pathway machine name.
     * @return string          The configured price id, trimmed, or ''.
     */
    public static function price_id(string $pathway): string {
        $priceid = get_config('local_educheckoutsms_core', self::CONFIG_PRICE_PREFIX . $pathway);

        return is_string($priceid) ? trim($priceid) : '';
    }

    /**
     * Returns the configured licence term in months, defaulting sensibly.
     *
     * @return int The term length in months (at least 1).
     */
    public static function term_months(): int {
        $months = (int) get_config('local_educheckoutsms_core', self::CONFIG_TERM_MONTHS);

        return $months > 0 ? $months : self::DEFAULT_TERM_MONTHS;
    }

    /**
     * Whether a pathway can be bought right now.
     *
     * True only when payments are enabled, the pathway is known, a price is
     * configured for it, and the gateway is ready — so the buy control is only
     * offered when a click would actually reach Stripe.
     *
     * @param  string       $pathway The pathway machine name.
     * @param  gateway|null $gateway Gateway override for tests; defaults to Stripe.
     * @return bool                  True when the pathway is purchasable.
     */
    public static function is_purchasable(string $pathway, ?gateway $gateway = null): bool {
        if (!manager::is_enabled() || !pathway_registry::is_known($pathway)) {
            return false;
        }
        if (self::price_id($pathway) === '') {
            return false;
        }

        $gateway = $gateway ?? new stripe_gateway();

        return $gateway->is_configured();
    }

    /**
     * Whether a pathway's live term licence may be renewed early right now.
     *
     * True only when the pathway is purchasable and holds an active term licence
     * (not perpetual, not lapsed) whose expiry is inside the renewal window. This
     * is what the licensing page uses to decide whether to offer a Renew button,
     * and it mirrors the guard start() enforces.
     *
     * @param  string       $pathway The pathway machine name.
     * @param  gateway|null $gateway Gateway override for tests; defaults to Stripe.
     * @return bool                  True when an early renewal is allowed.
     */
    public static function is_renewable(string $pathway, ?gateway $gateway = null): bool {
        return self::is_purchasable($pathway, $gateway)
            && licence_manager::is_pathway_licensed($pathway)
            && self::within_renewal_window(licence_manager::get_pathway_expiry($pathway));
    }

    /**
     * Whether an expiry timestamp falls inside the early-renewal window.
     *
     * @param  int $expiry The licence expiry timestamp.
     * @return bool         True if it is in the future and within the window.
     */
    private static function within_renewal_window(int $expiry): bool {
        return $expiry > time() && $expiry <= time() + (licence_manager::expiry_warn_days() * DAYSECS);
    }

    /**
     * Starts a checkout to buy a term licence for a pathway.
     *
     * The configured Stripe price is read back so the ledger records the same
     * amount the customer will be charged; recording any other amount would
     * make the settlement webhook reject the session. On gateway failure the
     * just-recorded payment is marked failed before the exception propagates.
     *
     * @param  string          $pathway    The pathway machine name to license.
     * @param  int             $userid     The paying Moodle user.
     * @param  gateway|null    $gateway    Gateway override for tests; defaults to Stripe.
     * @param  \moodle_url|null $successurl Success landing override; defaults to payment_return.php.
     * @param  \moodle_url|null $cancelurl  Cancel landing override; defaults to payment_return.php.
     * @return \moodle_url                  The hosted checkout URL to redirect to.
     * @throws \moodle_exception            If payments are off, the pathway is not purchasable, or Stripe fails.
     */
    public static function start(
        string $pathway,
        int $userid,
        ?gateway $gateway = null,
        ?\moodle_url $successurl = null,
        ?\moodle_url $cancelurl = null
    ): \moodle_url {
        if (!manager::is_enabled()) {
            throw new \moodle_exception('error_payments_disabled', 'local_educheckoutsms_core');
        }

        if (!pathway_registry::is_known($pathway)) {
            throw new \moodle_exception('error_pathway_not_found', 'local_educheckoutsms_core');
        }

        $priceid = self::price_id($pathway);
        if ($priceid === '') {
            throw new \moodle_exception('error_licence_not_purchasable', 'local_educheckoutsms_core');
        }

        // Refuse a redundant purchase for a pathway that is already actively
        // licensed, EXCEPT an early renewal of a term licence that is within its
        // renewal window (see is_renewable). A perpetual manual grant, or a term
        // with plenty of time left, is still rejected so a stale form, a direct
        // POST, or a second admin cannot double-charge or overwrite a live
        // licence; a lapsed term is not "active" and buys a fresh term.
        $currentexpiry = licence_manager::get_pathway_expiry($pathway);
        $active = licence_manager::is_pathway_licensed($pathway) && ($currentexpiry === 0 || $currentexpiry > time());
        if ($active && !self::within_renewal_window($currentexpiry)) {
            throw new \moodle_exception('error_licence_already_active', 'local_educheckoutsms_core');
        }

        $gateway = $gateway ?? new stripe_gateway();
        if (!$gateway->is_configured()) {
            throw new \moodle_exception('error_stripe_not_configured', 'local_educheckoutsms_core');
        }

        $successurl = $successurl ?? new \moodle_url(
            '/local/educheckoutsms_core/payment_return.php',
            ['status' => 'success']
        );
        $cancelurl = $cancelurl ?? new \moodle_url(
            '/local/educheckoutsms_core/payment_return.php',
            ['status' => 'cancelled']
        );

        // Capture the term once, here at checkout time, and carry it in the
        // session metadata so fulfilment honours the term the buyer was shown
        // even if the setting is changed while the payment is pending. Capture
        // the expiry being renewed too (0 unless this is a live-term renewal),
        // so a delayed settlement extends from it even if the term has since
        // lapsed or been swept away by the time the webhook arrives.
        $termmonths = self::term_months();
        $renewfrom = $currentexpiry > time() ? $currentexpiry : 0;
        $descdata = (object) [
            'pathway' => self::pathway_label($pathway),
            'months'  => $termmonths,
        ];
        $description = get_string('licence_purchase_desc', 'local_educheckoutsms_core', $descdata);

        // In-flight lock: refuse a second licence checkout for this pathway while
        // one is still awaiting settlement, so a double-click, back-submit, or a
        // second admin cannot open two charges before the first webhook lands. A
        // named per-pathway lock makes the otherwise non-atomic pending-row check
        // and the record() below one critical section, so two concurrent
        // submissions cannot both pass the check before either inserts its row;
        // failing to acquire it means another checkout for this pathway is live.
        $lockfactory = \core\lock\lock_config::get_lock_factory('local_educheckoutsms_core');
        $lock = $lockfactory->get_lock('licence_purchase_' . $pathway, 10);
        if (!$lock) {
            throw new \moodle_exception('error_licence_purchase_in_flight', 'local_educheckoutsms_core');
        }

        try {
            if (manager::has_recent_pending(manager::PURPOSE_LICENCE, $pathway)) {
                throw new \moodle_exception('error_licence_purchase_in_flight', 'local_educheckoutsms_core');
            }

            $price = $gateway->retrieve_price($priceid);
            if (strtoupper((string) $price->currency) !== manager::get_currency()) {
                throw new \moodle_exception(
                    'error_price_currency_mismatch',
                    'local_educheckoutsms_core',
                    '',
                    manager::get_currency()
                );
            }

            $amount = round((float) $price->amount, 2);
            if ($amount <= 0) {
                throw new \invalid_parameter_exception('Configured licence price must be greater than zero.');
            }

            // Tag the ledger row with the pathway so the settled session carries
            // it back in metadata; the purchase marker distinguishes it from a
            // routine pathway payment (a learner buying a course) that must not
            // grant a licence, and lets the in-flight lock see licence checkouts.
            $payment = manager::record(
                $userid,
                $amount,
                $pathway,
                null,
                manager::STATUS_PENDING,
                manager::PURPOSE_LICENCE
            );
        } finally {
            $lock->release();
        }

        try {
            $session = $gateway->create_checkout_session(
                $payment,
                $description,
                $successurl,
                $cancelurl,
                [
                    self::META_KEY        => self::META_VALUE,
                    self::META_TERM       => (string) $termmonths,
                    self::META_RENEW_FROM => (string) $renewfrom,
                ],
                $priceid
            );
        } catch (\Throwable $e) {
            manager::mark_failed($payment->id);
            throw $e;
        }

        return new \moodle_url($session->url);
    }

    /**
     * Grants the term licence a settled licence-purchase session paid for.
     *
     * Called from the webhook handler only after the ledger row has settled, so
     * a licence is never granted for money that did not move. It is deliberately
     * total — any bad or unexpected data is logged and swallowed rather than
     * thrown, because throwing would make Stripe redeliver a settlement that has
     * already been recorded. Idempotent: a redelivery whose token already
     * matches this payment grants nothing new.
     *
     * @param  object $session The verified Stripe checkout session object.
     * @return void
     */
    public static function fulfil_from_session(object $session): void {
        $metadata = $session->metadata ?? null;
        $purchase = is_object($metadata) ? (string) ($metadata->purchase ?? '') : '';
        if ($purchase !== self::META_VALUE) {
            // A routine payment, not a licence purchase — nothing to fulfil.
            return;
        }

        $pathway = is_object($metadata) ? (string) ($metadata->pathway ?? '') : '';
        $reference = (string) ($session->client_reference_id ?? '');
        if ($pathway === '' || $reference === '' || !ctype_digit($reference) || !pathway_registry::is_known($pathway)) {
            debugging(
                'local_educheckoutsms_core: licence purchase settled without a resolvable pathway or payment',
                DEBUG_DEVELOPER
            );
            return;
        }

        // Self-verify against the ledger rather than trusting the event alone:
        // grant only if the referenced row exists, is settled, and is the same
        // pathway the checkout recorded. The sole production caller has already
        // verified the money, but this keeps the grant safe if another caller
        // is ever added.
        $payment = manager::get((int) $reference);
        if (!$payment || $payment->status !== manager::STATUS_PAID || (string) $payment->pathway !== $pathway) {
            debugging(
                'local_educheckoutsms_core: licence purchase settlement did not match a paid ledger row',
                DEBUG_DEVELOPER
            );
            return;
        }

        try {
            // Key the token to the paying ledger row so a redelivered settlement
            // webhook grants nothing new and cannot extend the term twice.
            $token = 'purchase-' . $reference;
            if (licence_manager::get_pathway_token($pathway) === $token) {
                return;
            }

            // Honour the term quoted to the buyer at checkout (carried in the
            // session metadata), falling back to the current setting only if an
            // older session did not record one.
            $term = is_object($metadata) ? (int) ($metadata->purchase_term ?? 0) : 0;
            if ($term <= 0) {
                $term = self::term_months();
            }

            // An early renewal extends from the expiry it was bought against,
            // captured at checkout, so no paid time is lost even when a delayed
            // (async) settlement arrives after the old term lapsed or the nightly
            // sweep cleared it. A fresh purchase carries no captured base and
            // extends from the current expiry, or from now if there is none. The
            // token check above short-circuits a redelivery of this same payment,
            // so a given payment extends the term at most once.
            $renewfrom = is_object($metadata) ? (int) ($metadata->renew_from ?? 0) : 0;
            $base = $renewfrom > 0 ? $renewfrom : max(time(), licence_manager::get_pathway_expiry($pathway));

            $expires = strtotime('+' . $term . ' months', $base);
            // An extreme settlement delay could leave even the extended expiry in
            // the past; never grant an already-lapsed licence — take a full term
            // from now instead.
            if ($expires === false || $expires <= time()) {
                $expires = strtotime('+' . $term . ' months');
            }

            licence_manager::license_pathway($pathway, $token, $expires !== false ? (int) $expires : 0);
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: licence fulfilment failed: ' . get_class($e),
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Revokes the pathway licence a refunded purchase had granted.
     *
     * Called when a payment is refunded. It revokes only when the pathway's
     * current token is exactly the one this payment granted ('purchase-<id>'),
     * so a refund cannot pull a licence a different payment or a manual grant
     * now owns, and a routine (non-licence) refund is a no-op. Like fulfilment
     * it never throws, so it cannot turn a recorded refund into a Stripe retry.
     *
     * @param  \stdClass $payment The refunded ledger payment record.
     * @return void
     */
    public static function revoke_from_payment(\stdClass $payment): void {
        $pathway = (string) ($payment->pathway ?? '');
        if ($pathway === '' || !pathway_registry::is_known($pathway)) {
            return;
        }

        try {
            if (licence_manager::get_pathway_token($pathway) === 'purchase-' . $payment->id) {
                licence_manager::revoke_pathway($pathway);
            }
        } catch (\Throwable $e) {
            debugging(
                'local_educheckoutsms_core: licence refund revocation failed: ' . get_class($e),
                DEBUG_DEVELOPER
            );
        }
    }

    /**
     * Returns a human-readable label for a pathway.
     *
     * Prefers the localised pathway_{name} string, dropping back to the machine
     * name only when it is missing, matching the registry's own fallback.
     *
     * @param  string $pathway The pathway machine name.
     * @return string          A display label.
     */
    private static function pathway_label(string $pathway): string {
        $key = 'pathway_' . $pathway;

        if (get_string_manager()->string_exists($key, 'local_educheckoutsms_core')) {
            return get_string($key, 'local_educheckoutsms_core');
        }

        return $pathway;
    }
}
