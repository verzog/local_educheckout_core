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
 * English language strings for the EduCheckout Platform core plugin.
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */

$string['admincat_educheckout_core'] = 'EduCheckout Platform';
$string['certificate_awarded_to'] = 'This certifies that';
$string['certificate_code_label'] = 'Verification code:';
$string['certificate_date_issued'] = 'Issued on';
$string['certificate_download'] = 'Download certificate';
$string['certificate_engine'] = 'Certificate engine';
$string['certificate_engine_builtin'] = 'Built-in renderer';
$string['certificate_engine_desc'] = 'Choose how certificates are generated. The built-in renderer produces PDFs on this site; the external service delegates rendering to a configured provider.';
$string['certificate_engine_external'] = 'External service';
$string['certificate_expires'] = 'Valid until';
$string['certificate_for_course'] = 'for completing';
$string['certificate_issued'] = 'Certificate issued';
$string['certificate_template'] = 'Certificate template';
$string['certificate_template_desc'] = 'Select the default certificate template for this site.';
$string['certificate_template_moved'] = 'Certificate layouts are now managed on the <a href="{$a}">Certificate templates</a> page. Mark a template there as the site-wide default.';
$string['certificate_title'] = 'Certificate of Completion';
$string['certificate_verify'] = 'Verify certificate';
$string['charge_action_cancel'] = 'Cancel';
$string['charge_action_markpaid'] = 'Record payment';
$string['charge_action_waive'] = 'Waive';
$string['charge_amount'] = 'Amount';
$string['charge_amount_invalid'] = 'Enter an amount greater than zero.';
$string['charge_assess'] = 'Assess charge';
$string['charge_assessed'] = 'Charge assessed.';
$string['charge_cancelled'] = 'Charge cancelled.';
$string['charge_col_actions'] = 'Actions';
$string['charge_col_amount'] = 'Amount';
$string['charge_col_description'] = 'Description';
$string['charge_col_duedate'] = 'Due';
$string['charge_col_outstanding'] = 'Outstanding';
$string['charge_col_status'] = 'Status';
$string['charge_col_user'] = 'Student';
$string['charge_description'] = 'Description';
$string['charge_duedate'] = 'Due date';
$string['charge_marked_paid'] = 'Payment recorded and the charge marked paid.';
$string['charge_status_cancelled'] = 'Cancelled';
$string['charge_status_outstanding'] = 'Outstanding';
$string['charge_status_paid'] = 'Paid';
$string['charge_status_waived'] = 'Waived';
$string['charge_user'] = 'Student';
$string['charge_waived'] = 'Charge waived.';
$string['communication_framework'] = 'Communication framework';
$string['dashboard_breakdown_heading'] = 'Active enrolments by pathway';
$string['dashboard_heading'] = 'EduCheckout Platform dashboard';
$string['dashboard_intro'] = 'A summary of platform enrolment activity and the current billing tier. Figures are refreshed nightly by the enrolment-count task.';
$string['dashboard_last_count'] = 'Last counted';
$string['dashboard_licensed_tier'] = 'Licensed tier';
$string['dashboard_nav'] = 'Dashboard';
$string['dashboard_never'] = 'Never';
$string['dashboard_never_run'] = 'The nightly enrolment count has not run yet, so these figures are defaults. They will populate after the next scheduled run.';
$string['dashboard_no_breakdown'] = 'No pathway enrolment data is available yet.';
$string['dashboard_status_grace'] = 'Over the licensed tier — {$a} day(s) of grace remaining.';
$string['dashboard_status_grace_expired'] = 'Over the licensed tier — grace period expired (billing notice only).';
$string['dashboard_status_ok'] = 'Within the licensed tier.';
$string['educheckout_core:managecertificates'] = 'Manage certificate templates';
$string['educheckout_core:managefees'] = 'Manage fees and student accounts';
$string['educheckout_core:managelicensing'] = 'Manage licensing and billing tier';
$string['educheckout_core:managepathways'] = 'Manage pathway registrations';
$string['educheckout_core:managepayments'] = 'Manage payment settings and transactions';
$string['educheckout_core:managesettings'] = 'Manage EduCheckout Platform settings';
$string['educheckout_core:viewdashboard'] = 'View EduCheckout Platform dashboard';
$string['educheckout_core:viewreports'] = 'View EduCheckout Platform reports';
$string['email_certificate_body'] = 'Hello {$a->holder},

Your certificate is attached to this email as a PDF, so its layout is preserved exactly.

You can verify it at any time here:
{$a->verifyurl}

Regards,
{$a->site}';
$string['email_certificate_button'] = 'Email to recipient';
$string['email_certificate_failed'] = 'The certificate could not be emailed. Check that platform email is enabled and the recipient has an email address.';
$string['email_certificate_sent'] = 'The certificate has been emailed to {$a}.';
$string['email_certificate_subject'] = 'Your certificate from {$a}';
$string['email_enabled'] = 'Enable email notifications';
$string['email_enabled_desc'] = 'When ticked, the platform sends transactional and notification emails such as certificate-issued and payment receipts. Untick to suppress all platform email.';
$string['email_fromname'] = 'Email sender name';
$string['email_fromname_desc'] = 'The display name shown as the sender on platform emails. Leave blank to use the site default.';
$string['email_invoice_body'] = 'Hello {$a->buyer},

Your tax invoice {$a->number} is attached to this email as a PDF.

Regards,
{$a->site}';
$string['email_invoice_button'] = 'Email invoice';
$string['email_invoice_failed'] = 'The invoice could not be emailed. Check that platform email is enabled and the buyer has an email address.';
$string['email_invoice_sent'] = 'The invoice has been emailed to {$a}.';
$string['email_invoice_subject'] = 'Your tax invoice from {$a}';
$string['email_template'] = 'Email template';
$string['enrolment_count'] = 'Active enrolments';
$string['enrolment_framework'] = 'Enrolment framework';
$string['enrolment_grace_period'] = 'Grace period active';
$string['enrolment_grace_period_desc'] = 'A 30-day grace period applies when tier limits are exceeded. Reporting is never hard-blocked.';
$string['enrolment_tier'] = 'Current tier';
$string['enrolment_tier_community'] = 'Community (0–100)';
$string['enrolment_tier_enterprise'] = 'Enterprise (2,500+)';
$string['enrolment_tier_professional'] = 'Professional (501–2,500)';
$string['enrolment_tier_starter'] = 'Starter (101–500)';
$string['error_certificate_expired'] = 'This certificate has expired and is no longer valid.';
$string['error_certificate_failed'] = 'Certificate generation failed. Please contact your administrator.';
$string['error_certificate_invalid'] = 'This certificate code is not valid.';
$string['error_enrolment_sync_failed'] = 'Enrolment record could not be synchronised. Please contact your administrator.';
$string['error_licence_already_active'] = 'This pathway is already licensed. Revoke the current licence before buying a new term.';
$string['error_licence_not_purchasable'] = 'This pathway cannot be purchased. Configure a Stripe price for it in the licensing settings first.';
$string['error_licence_purchase_in_flight'] = 'A purchase for this pathway is already in progress. Please wait for it to complete before starting another.';
$string['error_pathway_not_found'] = 'The requested pathway could not be found.';
$string['error_payment_failed'] = 'Payment could not be processed. Please try again or contact support.';
$string['error_payments_disabled'] = 'Payments are currently disabled on this platform.';
$string['error_price_currency_mismatch'] = 'The configured Stripe price is in a different currency to this site. Set a price in {$a} or change the site currency to match.';
$string['error_price_unavailable'] = 'The configured Stripe price could not be retrieved. Check the price ID and your Stripe keys.';
$string['error_refund_failed'] = 'The refund request could not be sent. Please try again or check the Stripe dashboard.';
$string['error_refund_not_allowed'] = 'This payment cannot be refunded.';
$string['error_stripe_not_configured'] = 'Stripe Connect is not configured. Please contact your administrator.';
$string['fees_accounts'] = 'Student accounts';
$string['fees_accounts_intro'] = 'Fee charges owed by students, with each charge\'s outstanding amount. Assess a new charge, or record an offline payment, waive, or cancel an outstanding one.';
$string['fees_accounts_none'] = 'No charges have been assessed yet.';
$string['fees_accounts_recent_note'] = 'Showing the 100 most recent charges.';
$string['feestructure_add'] = 'Add fee structure';
$string['feestructure_amount'] = 'Amount';
$string['feestructure_amount_invalid'] = 'Enter an amount greater than zero.';
$string['feestructure_applyon'] = 'Assess';
$string['feestructure_applyon_enrolment'] = 'On enrolment';
$string['feestructure_applyon_help'] = 'When the charge is assessed. "On enrolment" creates a charge automatically each time a student enrols into a matching course or pathway. "Manually" keeps this as a saved template only.';
$string['feestructure_applyon_manual'] = 'Manually';
$string['feestructure_col_actions'] = 'Actions';
$string['feestructure_col_amount'] = 'Amount';
$string['feestructure_col_applyon'] = 'Assess';
$string['feestructure_col_course'] = 'Course';
$string['feestructure_col_enabled'] = 'Enabled';
$string['feestructure_col_name'] = 'Name';
$string['feestructure_col_pathway'] = 'Pathway';
$string['feestructure_course'] = 'Course';
$string['feestructure_course_any'] = 'Any course';
$string['feestructure_course_help'] = 'Limit this structure to a single course. Leave it empty to apply to any course.';
$string['feestructure_delete_confirm'] = 'Delete the fee structure "{$a}"? Charges it has already assessed are not affected.';
$string['feestructure_deleted'] = 'Fee structure deleted.';
$string['feestructure_description'] = 'Description';
$string['feestructure_duedays'] = 'Due in (days)';
$string['feestructure_duedays_help'] = 'How many days after a charge is assessed it becomes due. Enter 0 to make it due immediately, or leave empty for no due date.';
$string['feestructure_duedays_invalid'] = 'Enter a whole number of days (0 or more), or leave this empty for no due date.';
$string['feestructure_edit'] = 'Edit fee structure';
$string['feestructure_enabled'] = 'Enabled';
$string['feestructure_enabled_label'] = 'Apply this fee structure';
$string['feestructure_name'] = 'Name';
$string['feestructure_pathway'] = 'Pathway';
$string['feestructure_pathway_any'] = 'Any pathway';
$string['feestructure_saved'] = 'Fee structure saved.';
$string['feestructures'] = 'Fee structures';
$string['feestructures_intro'] = 'Fee structures assess charges automatically. An "on enrolment" structure creates a charge when a student enrols into a matching course or pathway; a "manual" structure is a saved template. Fees must be enabled for on-enrolment assessment to run.';
$string['feestructures_none'] = 'No fee structures have been created yet.';
$string['invoice_amounts_note'] = 'All amounts are shown in {$a}.';
$string['invoice_billto'] = 'Bill to';
$string['invoice_col_buyer'] = 'Buyer';
$string['invoice_col_description'] = 'Description';
$string['invoice_col_gst'] = 'GST';
$string['invoice_col_net'] = 'Amount (ex GST)';
$string['invoice_col_number'] = 'Invoice number';
$string['invoice_col_total'] = 'Total';
$string['invoice_download'] = 'Download invoice';
$string['invoice_footer_note'] = 'This document is a tax invoice.';
$string['invoice_generate'] = 'Generate invoice';
$string['invoice_generate_failed'] = 'The invoice could not be generated. Check that the business name and ABN are set on the Invoicing settings page.';
$string['invoice_generated'] = 'Invoice generated.';
$string['invoice_line_course'] = 'Course enrolment';
$string['invoice_line_default'] = 'EduCheckout Platform charge';
$string['invoice_line_licence'] = 'Pathway licence';
$string['invoice_meta_date'] = 'Date:';
$string['invoice_meta_number'] = 'Invoice number:';
$string['invoice_seller_abn'] = 'ABN:';
$string['invoice_title'] = 'Tax Invoice';
$string['invoices_report'] = 'Invoices report';
$string['invoices_report_none'] = 'No invoices have been generated yet.';
$string['invoices_report_recent_note'] = 'Showing the 100 most recent invoices.';
$string['licence_button_buy'] = 'Buy licence';
$string['licence_button_grant'] = 'Grant licence';
$string['licence_button_renew'] = 'Renew licence';
$string['licence_button_revoke'] = 'Revoke licence';
$string['licence_col_action'] = 'Action';
$string['licence_col_installed'] = 'Installed';
$string['licence_col_licensed'] = 'Licensed';
$string['licence_col_pathway'] = 'Pathway';
$string['licence_expires_never'] = 'Perpetual';
$string['licence_expires_on'] = 'Expires {$a}';
$string['licence_heading'] = 'Licensing';
$string['licence_nav'] = 'Licensing';
$string['licence_pathway_granted'] = 'The {$a} pathway is now licensed.';
$string['licence_pathway_heading'] = 'Pathway licences';
$string['licence_pathway_intro'] = 'A pathway becomes active once it is both installed and licensed. Grant a licence to activate an installed pathway, or pre-license one before it is installed.';
$string['licence_pathway_revoked'] = 'The licence for the {$a} pathway has been revoked.';
$string['licence_purchase_desc'] = '{$a->pathway} licence — {$a->months} month term';
$string['licence_revoke_confirm'] = 'Revoke the licence for the {$a} pathway? It will be deactivated and its enrolments will stop counting towards your tier.';
$string['licence_set_tier'] = 'Set tier';
$string['licence_tier_heading'] = 'Billing tier';
$string['licence_tier_intro'] = 'This site is licensed for the {$a} tier. The nightly count compares active enrolments against this tier and starts a 30-day grace period if it is exceeded — reporting is never blocked.';
$string['licence_tier_label'] = 'Licensed tier';
$string['licence_tier_label_help'] = 'The billing tier this site has paid for. Raising the tier immediately clears any active grace period. Reporting continues regardless of tier.';
$string['licence_tier_updated'] = 'The licensed tier has been updated.';
$string['managetemplates'] = 'Certificate templates';
$string['messageprovider:licence_expiry'] = 'EduCheckout Platform licence expiry warnings';
$string['messageprovider:tier_overage'] = 'EduCheckout Platform tier overage alerts';
$string['myinvoices_heading'] = 'My invoices';
$string['myinvoices_intro'] = 'Your tax invoices for payments made on this platform. Each is available as a PDF.';
$string['myinvoices_none'] = 'You have no invoices yet.';
$string['notification_licence_expiry_body'] = 'The licence for the {$a->pathway} pathway expires on {$a->date} ({$a->days} day(s) away).

Renew it from Site administration → EduCheckout Platform → Licensing to extend the term before it lapses. When the term lapses the pathway is deactivated and its enrolments stop counting towards your tier.';
$string['notification_licence_expiry_subject'] = 'EduCheckout Platform — {$a->pathway} licence expires {$a->date}';
$string['notification_overage_body'] = 'Your site currently has {$a->count} active enrolments, placing it in the
{$a->currenttier} tier. Your current licence covers the {$a->licensedtier} tier.

A 30-day grace period is now active. Reporting and all platform features
continue to work normally during this period.

Please upgrade your licence at {$a->upgradeurl} to avoid further notices.';
$string['notification_overage_expired_body'] = 'Your EduCheckout Platform grace period has expired.

Your site has {$a->count} active enrolments ({$a->currenttier} tier) but is
licenced for the {$a->licensedtier} tier. All features and reporting continue
to work — this is a billing notice only.

Please upgrade your licence at {$a->upgradeurl}.';
$string['notification_overage_expired_subject'] = 'EduCheckout Platform — grace period expired, upgrade required';
$string['notification_overage_subject'] = 'EduCheckout Platform — tier upgrade required';
$string['pathway_he'] = 'Higher Education pathway';
$string['pathway_membership'] = 'Membership pathway';
$string['pathway_not_installed'] = 'This pathway is not installed.';
$string['pathway_not_licensed'] = 'This pathway is not licensed for your site.';
$string['pathway_registry'] = 'Pathway registry';
$string['pathway_shortcourses'] = 'Short Courses pathway';
$string['pathway_vet'] = 'VET pathway';
$string['payment_return_cancelled'] = 'Your payment was cancelled. No charge has been made.';
$string['payment_return_heading'] = 'Payment status';
$string['payment_return_invoices_link'] = 'View your invoices';
$string['payment_return_success'] = 'Thank you — your payment is being processed. You will receive confirmation once it settles.';
$string['payment_status_failed'] = 'Failed';
$string['payment_status_paid'] = 'Paid';
$string['payment_status_pending'] = 'Pending';
$string['payment_status_refunded'] = 'Refunded';
$string['payments_report'] = 'Payments report';
$string['pluginname'] = 'EduCheckout Platform';
$string['preview_sample_course'] = 'Sample Course of Study';
$string['preview_sample_holder'] = 'Sample Student';
$string['privacy:metadata:educheckout_core_allocations'] = 'EduCheckout Platform records how a settled payment is applied to a student\'s charges.';
$string['privacy:metadata:educheckout_core_allocations:amount'] = 'The amount of the payment applied to the charge.';
$string['privacy:metadata:educheckout_core_allocations:chargeid'] = 'The charge the payment was applied to.';
$string['privacy:metadata:educheckout_core_allocations:paymentid'] = 'The payment that was applied.';
$string['privacy:metadata:educheckout_core_allocations:timecreated'] = 'The date and time the allocation was recorded.';
$string['privacy:metadata:educheckout_core_certificates'] = 'EduCheckout Platform stores a record of each certificate issued to a user.';
$string['privacy:metadata:educheckout_core_certificates:code'] = 'The unique verification code printed on the certificate.';
$string['privacy:metadata:educheckout_core_certificates:courseid'] = 'The Moodle course ID the certificate relates to, if any.';
$string['privacy:metadata:educheckout_core_certificates:pathway'] = 'The pathway that issued the certificate, if any.';
$string['privacy:metadata:educheckout_core_certificates:templateid'] = 'The certificate template used, if any.';
$string['privacy:metadata:educheckout_core_certificates:timecreated'] = 'The date the certificate was issued.';
$string['privacy:metadata:educheckout_core_certificates:timeexpiry'] = 'The date the certificate expires, if any.';
$string['privacy:metadata:educheckout_core_certificates:userid'] = 'The Moodle user ID the certificate was issued to.';
$string['privacy:metadata:educheckout_core_certtemplates'] = 'EduCheckout Platform stores certificate layout templates authored by administrators.';
$string['privacy:metadata:educheckout_core_certtemplates:timemodified'] = 'The date the template was last edited.';
$string['privacy:metadata:educheckout_core_certtemplates:usermodified'] = 'The Moodle user ID of the administrator who last edited the template.';
$string['privacy:metadata:educheckout_core_charges'] = 'EduCheckout Platform stores the fee charges (dues) owed by a student.';
$string['privacy:metadata:educheckout_core_charges:amount'] = 'The amount owed for the charge.';
$string['privacy:metadata:educheckout_core_charges:courseid'] = 'The Moodle course ID the charge relates to, if any.';
$string['privacy:metadata:educheckout_core_charges:description'] = 'What the charge is for.';
$string['privacy:metadata:educheckout_core_charges:duedate'] = 'The date the charge is due, if any.';
$string['privacy:metadata:educheckout_core_charges:feestructureid'] = 'The fee structure that assessed the charge, if any.';
$string['privacy:metadata:educheckout_core_charges:pathway'] = 'The pathway the charge relates to, if any.';
$string['privacy:metadata:educheckout_core_charges:status'] = 'The charge status (outstanding, paid, waived, or cancelled).';
$string['privacy:metadata:educheckout_core_charges:timecreated'] = 'The date the charge was assessed.';
$string['privacy:metadata:educheckout_core_charges:timemodified'] = 'The date the charge was last updated.';
$string['privacy:metadata:educheckout_core_charges:userid'] = 'The Moodle user ID of the student who owes the charge.';
$string['privacy:metadata:educheckout_core_charges:usermodified'] = 'The Moodle user ID of the administrator who assessed or last changed the charge.';
$string['privacy:metadata:educheckout_core_enrolments'] = 'EduCheckout Platform stores a record of each course enrolment.';
$string['privacy:metadata:educheckout_core_enrolments:courseid'] = 'The Moodle course ID the user is enrolled in.';
$string['privacy:metadata:educheckout_core_enrolments:pathway'] = 'The pathway that owns the enrolment, if any.';
$string['privacy:metadata:educheckout_core_enrolments:status'] = 'The enrolment status (active, suspended, or withdrawn).';
$string['privacy:metadata:educheckout_core_enrolments:timecreated'] = 'The date the enrolment record was created.';
$string['privacy:metadata:educheckout_core_enrolments:timeend'] = 'The date the enrolment ends or expires.';
$string['privacy:metadata:educheckout_core_enrolments:timemodified'] = 'The date the enrolment record was last updated.';
$string['privacy:metadata:educheckout_core_enrolments:timestart'] = 'The date the enrolment commenced.';
$string['privacy:metadata:educheckout_core_enrolments:userid'] = 'The Moodle user ID the enrolment belongs to.';
$string['privacy:metadata:educheckout_core_feestructures'] = 'EduCheckout Platform stores fee structures (charge assessment rules) authored by administrators.';
$string['privacy:metadata:educheckout_core_feestructures:timemodified'] = 'The date the fee structure was last edited.';
$string['privacy:metadata:educheckout_core_feestructures:usermodified'] = 'The Moodle user ID of the administrator who last edited the fee structure.';
$string['privacy:metadata:educheckout_core_invoices'] = 'EduCheckout Platform stores a tax invoice for each settled payment.';
$string['privacy:metadata:educheckout_core_invoices:amount'] = 'The gross amount of the invoice, in the invoice currency.';
$string['privacy:metadata:educheckout_core_invoices:buyeremail'] = 'The buyer email address recorded on the invoice.';
$string['privacy:metadata:educheckout_core_invoices:buyername'] = 'The buyer name recorded on the invoice.';
$string['privacy:metadata:educheckout_core_invoices:currency'] = 'The currency of the invoice (for example AUD).';
$string['privacy:metadata:educheckout_core_invoices:gst'] = 'The GST component of the invoice amount.';
$string['privacy:metadata:educheckout_core_invoices:invoicenumber'] = 'The unique invoice number.';
$string['privacy:metadata:educheckout_core_invoices:pathway'] = 'The pathway this invoice relates to, if any.';
$string['privacy:metadata:educheckout_core_invoices:paymentid'] = 'The payment this invoice was generated from.';
$string['privacy:metadata:educheckout_core_invoices:timecreated'] = 'The date and time the invoice was generated.';
$string['privacy:metadata:educheckout_core_invoices:userid'] = 'The Moodle user ID the invoice was issued to.';
$string['privacy:metadata:educheckout_core_payments'] = 'EduCheckout Platform stores payment transaction records.';
$string['privacy:metadata:educheckout_core_payments:amount'] = 'The amount charged in AUD.';
$string['privacy:metadata:educheckout_core_payments:currency'] = 'The currency of the transaction (for example AUD).';
$string['privacy:metadata:educheckout_core_payments:gst'] = 'The GST component of the amount, in AUD.';
$string['privacy:metadata:educheckout_core_payments:pathway'] = 'The pathway this payment relates to, if any.';
$string['privacy:metadata:educheckout_core_payments:purpose'] = 'Whether the payment is for a course or a pathway licence.';
$string['privacy:metadata:educheckout_core_payments:status'] = 'The payment status (pending, paid, refunded, or failed).';
$string['privacy:metadata:educheckout_core_payments:stripe_payment_id'] = 'The Stripe payment identifier for this transaction.';
$string['privacy:metadata:educheckout_core_payments:timecreated'] = 'The date and time this payment was recorded.';
$string['privacy:metadata:educheckout_core_payments:timemodified'] = 'The date and time this payment was last updated.';
$string['privacy:metadata:educheckout_core_payments:userid'] = 'The Moodle user ID associated with this payment.';
$string['privacy:metadata:educheckout_core_stripe_events'] = 'EduCheckout Platform records each Stripe webhook event that changed a payment, for deduplication and audit.';
$string['privacy:metadata:educheckout_core_stripe_events:eventid'] = 'The Stripe event identifier.';
$string['privacy:metadata:educheckout_core_stripe_events:eventtype'] = 'The type of Stripe event, such as a completed checkout or a refund.';
$string['privacy:metadata:educheckout_core_stripe_events:paymentid'] = 'The payment record this event acted on.';
$string['privacy:metadata:educheckout_core_stripe_events:timecreated'] = 'The date and time this event was processed.';
$string['privacy:metadata:educheckout_core_users'] = 'EduCheckout Platform stores extended identity fields for each user.';
$string['privacy:metadata:educheckout_core_users:created'] = 'The date this record was created.';
$string['privacy:metadata:educheckout_core_users:modified'] = 'The date this record was last modified.';
$string['privacy:metadata:educheckout_core_users:pathway'] = 'The originating pathway recorded for this user.';
$string['privacy:metadata:educheckout_core_users:userid'] = 'The Moodle user ID this record belongs to.';
$string['refund_button'] = 'Refund';
$string['refund_confirm'] = 'Refund payment {$a->id} of {$a->amount} {$a->currency} to {$a->user}? The refund is sent to Stripe now; the ledger updates when Stripe confirms it by webhook.';
$string['refund_requested'] = 'Refund requested. The payment status will update once Stripe confirms the refund.';
$string['registry_col_component'] = 'Component';
$string['registry_col_installed'] = 'Installed';
$string['registry_col_licensed'] = 'Licenced';
$string['registry_col_pathway'] = 'Pathway';
$string['registry_col_status'] = 'Status';
$string['registry_heading'] = 'Pathway registry';
$string['registry_intro'] = 'The following pathways are available for EduCheckout Platform. Each pathway must be installed and licenced before it can be used.';
$string['registry_status_active'] = 'Active';
$string['registry_status_missing'] = 'Not installed';
$string['registry_status_unlicensed'] = 'Installed — not licenced';
$string['registry_upgrade_link'] = 'Upgrade licence';
$string['report_col_actions'] = 'Actions';
$string['report_col_amount'] = 'Amount';
$string['report_col_currency'] = 'Currency';
$string['report_col_date'] = 'Date';
$string['report_col_gst'] = 'GST';
$string['report_col_id'] = 'ID';
$string['report_col_pathway'] = 'Pathway';
$string['report_col_status'] = 'Status';
$string['report_col_user'] = 'User';
$string['report_no_payments'] = 'No payments have been recorded yet.';
$string['report_recent_note'] = 'Showing the 100 most recent payments.';
$string['setting_autoissue_certificates'] = 'Auto-issue certificates on completion';
$string['setting_autoissue_certificates_desc'] = 'When ticked, a certificate is issued automatically each time a learner completes a course. A learner who already holds a current certificate for the course is not issued a duplicate. Off by default.';
$string['setting_currency'] = 'Currency';
$string['setting_currency_desc'] = 'Currency for all transactions. Default: AUD.';
$string['setting_email_certificate_on_issue'] = 'Email certificate on issue';
$string['setting_email_certificate_on_issue_desc'] = 'When ticked, a newly issued certificate is emailed to the recipient as a PDF attachment. Requires platform email to be enabled on the Communication settings page. Off by default.';
$string['setting_email_invoice_on_issue'] = 'Email invoice on generation';
$string['setting_email_invoice_on_issue_desc'] = 'When ticked, a generated tax invoice is emailed to the buyer as a PDF attachment. Requires platform email to be enabled on the Communication settings page. Off by default.';
$string['setting_enable_enrolment_count'] = 'Enable nightly enrolment count';
$string['setting_enable_enrolment_count_desc'] = 'When ticked, the nightly task counts active enrolments, updates the billing tier, and emails tier-overage notices to administrators. Untick it to halt the count and its notifications immediately — a safety switch for when counts misfire in production. Reporting is never hard-blocked either way.';
$string['setting_enable_licence_expiry'] = 'Enable licence expiry';
$string['setting_enable_licence_expiry_desc'] = 'When ticked, the nightly sweep revokes purchased pathway licences once their term has lapsed. Untick it to pause automatic expiry — for example during a billing dispute — without a code change. Manual grants (which never expire) are unaffected either way.';
$string['setting_fees_enabled'] = 'Enable fees';
$string['setting_fees_enabled_desc'] = 'Master switch for the fees subsystem. When ticked, charges may be auto-assessed and a fee checkout can run. Untick to halt automatic fee assessment immediately without a code change; administrators can still manage existing charges either way. Off by default.';
$string['setting_gst_rate'] = 'GST rate (%)';
$string['setting_gst_rate_desc'] = 'Australian GST rate applied to all transactions. Default: 10.';
$string['setting_invoice_business_abn'] = 'Business ABN';
$string['setting_invoice_business_abn_desc'] = 'Your Australian Business Number, printed on every tax invoice. Leave blank to omit it.';
$string['setting_invoice_business_address'] = 'Business address';
$string['setting_invoice_business_address_desc'] = 'The business address printed on the tax invoice. Enter it over multiple lines as it should appear.';
$string['setting_invoice_business_name'] = 'Business name';
$string['setting_invoice_business_name_desc'] = 'The trading name printed as the seller on every tax invoice.';
$string['setting_invoice_number_prefix'] = 'Invoice number prefix';
$string['setting_invoice_number_prefix_desc'] = 'The letters and digits that begin each invoice number, for example INV in INV-2026-000042. Letters and digits only, up to 16 characters. Default: INV.';
$string['setting_invoicing_enabled'] = 'Enable invoicing';
$string['setting_invoicing_enabled_desc'] = 'Master switch for tax-invoice generation. When ticked, a tax invoice is generated for each payment as it settles, and managers can generate one manually from the payments report. Invoices are only generated once the business name and ABN below are set, so a blank seller identity is never frozen into a document. Untick to halt all invoice generation immediately without a code change. Off by default.';
$string['setting_licence_expiry_warn_days'] = 'Licence expiry warning (days)';
$string['setting_licence_expiry_warn_days_desc'] = 'How many days before a purchased term licence lapses to email administrators a renewal reminder. The warning is sent once per term. Default: 14.';
$string['setting_licence_price'] = '{$a} Stripe price ID';
$string['setting_licence_price_desc'] = 'The Stripe price ID (starts with price_) charged when an administrator buys the {$a} licence. The amount and currency live in your Stripe dashboard; leave blank to keep this pathway manual-grant only.';
$string['setting_licence_term_months'] = 'Licence term (months)';
$string['setting_licence_term_months_desc'] = 'How many months a purchased pathway licence lasts before the nightly sweep revokes it. Applied from the moment the purchase settles. Default: 12.';
$string['setting_payments_enabled'] = 'Enable payments';
$string['setting_payments_enabled_desc'] = 'Master switch for the payment subsystem. When unticked, no checkout can start and no charge is attempted — a safety switch to halt payments immediately without a code change. Off by default until your Stripe keys are configured and payments are deliberately enabled.';
$string['setting_platform_name'] = 'Platform display name';
$string['setting_platform_name_desc'] = 'The name shown to learners throughout the platform.';
$string['setting_stripe_key'] = 'Stripe publishable key';
$string['setting_stripe_key_desc'] = 'Your Stripe Connect publishable key (starts with pk_).';
$string['setting_stripe_secret'] = 'Stripe secret key';
$string['setting_stripe_secret_desc'] = 'Your Stripe Connect secret key. Stored encrypted.';
$string['setting_stripe_webhook_secret'] = 'Stripe webhook signing secret';
$string['setting_stripe_webhook_secret_desc'] = 'The signing secret (starts with whsec_) for the webhook endpoint, from your Stripe dashboard. Every webhook delivery is verified against it; no events are accepted while it is blank. Stored encrypted.';
$string['setting_timezone'] = 'Default timezone';
$string['setting_timezone_desc'] = 'Default timezone for date display. Recommended: Australia/Sydney.';
$string['settings_certificates'] = 'Certificate settings';
$string['settings_communication'] = 'Communication settings';
$string['settings_fees'] = 'Fees settings';
$string['settings_general'] = 'General settings';
$string['settings_invoicing'] = 'Invoicing settings';
$string['settings_licensing'] = 'Licensing settings';
$string['settings_payment'] = 'Payment settings';
$string['sms_hook'] = 'SMS hook';
$string['sms_hook_desc'] = 'Optional webhook URL the platform posts outbound SMS messages to. Leave blank to disable SMS entirely.';
$string['stripe_mode'] = 'Stripe mode';
$string['stripe_mode_live'] = 'LIVE keys are configured — real cards will be charged.';
$string['stripe_mode_test'] = 'Test keys are configured — no real charges are possible.';
$string['task_allocate_fee_payments'] = 'EduCheckout Platform: reconcile unallocated fee payments';
$string['task_count_enrolments'] = 'EduCheckout Platform: count active enrolments';
$string['task_expire_licences'] = 'EduCheckout Platform: expire term pathway licences';
$string['task_expire_stale_payments'] = 'EduCheckout Platform: expire stale pending payments';
$string['template_add'] = 'Add template';
$string['template_body'] = 'Certificate body';
$string['template_body_help'] = 'The certificate layout, edited with the visual editor. Insert images such as logos or a background directly — they are embedded in the generated PDF. Use the tokens listed below for issue-time values, and put finer styling in the Additional CSS field.';
$string['template_col_actions'] = 'Actions';
$string['template_col_default'] = 'Default';
$string['template_col_enabled'] = 'Enabled';
$string['template_col_name'] = 'Name';
$string['template_col_pathway'] = 'Pathway';
$string['template_css'] = 'Additional CSS';
$string['template_css_help'] = 'Optional CSS rules for the certificate body. Added as a style block before the body when the certificate is rendered.';
$string['template_default_needs_no_pathway'] = 'A site default applies to every pathway. Clear the pathway selection to use this template as the default.';
$string['template_delete_confirm'] = 'Delete the certificate template "{$a}"? Certificates already issued keep their existing document; only future certificates are affected.';
$string['template_deleted'] = 'Certificate template deleted.';
$string['template_edit'] = 'Edit certificate template';
$string['template_enabled'] = 'Enabled';
$string['template_enabled_label'] = 'Available for issuing certificates';
$string['template_intro'] = 'Certificate templates control how issued certificates look. A pathway-specific template is used for that pathway; otherwise the site default applies. With no template, the built-in layout is used.';
$string['template_isdefault'] = 'Site default';
$string['template_isdefault_help'] = 'When ticked, this template is the site-wide default, used for any pathway that has no template of its own. Only one template can be the default; setting a new one clears the previous default.';
$string['template_isdefault_label'] = 'Use as the site-wide default certificate';
$string['template_name'] = 'Template name';
$string['template_none'] = 'No certificate templates have been created yet. The built-in layout is used until you add one.';
$string['template_pathway'] = 'Pathway';
$string['template_pathway_any'] = 'Site-wide (all pathways)';
$string['template_pathway_help'] = 'Limit this template to certificates issued for a single pathway. Leave as site-wide to use it for any pathway that has no template of its own.';
$string['template_preview'] = 'Preview certificate';
$string['template_preview_note'] = 'Opens the last saved version in a new tab.';
$string['template_saved'] = 'Certificate template saved.';
$string['template_token_code'] = 'the unique verification code';
$string['template_token_coursename'] = 'the course name (omitted when the certificate has no course)';
$string['template_token_dateissued'] = 'the date the certificate was issued';
$string['template_token_expirydate'] = 'the expiry date (empty when the certificate does not expire)';
$string['template_token_holdername'] = 'the recipient\'s full name';
$string['template_tokens'] = 'Available tokens';
$string['template_tokens_intro'] = 'These placeholders are replaced with the certificate details when it is issued:';
$string['transcript_col_code'] = 'Verification code';
$string['transcript_col_course'] = 'Course';
$string['transcript_col_issued'] = 'Date issued';
$string['transcript_col_status'] = 'Status';
$string['transcript_generated'] = 'Generated on';
$string['transcript_holder'] = 'Student:';
$string['transcript_none'] = 'No certificates have been issued to this student yet.';
$string['transcript_status_expired'] = 'Expired';
$string['transcript_status_valid'] = 'Valid';
$string['transcript_title'] = 'Academic Transcript';
$string['verify_code_label'] = 'Verification code';
$string['verify_course'] = 'Course';
$string['verify_heading'] = 'Verify a certificate';
$string['verify_holder'] = 'Issued to';
$string['verify_intro'] = 'Enter a certificate verification code to check whether it is genuine and current.';
$string['verify_invalid'] = 'No valid certificate matches that code.';
$string['verify_issued'] = 'Issued on';
$string['verify_submit'] = 'Verify';
$string['verify_valid'] = 'This certificate is valid.';
