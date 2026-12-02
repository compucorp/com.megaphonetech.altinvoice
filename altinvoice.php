<?php

require_once 'altinvoice.civix.php';
use CRM_Altinvoice_ExtensionUtil as E;


function altinvoice_civicrm_alterMailParams(&$params, $context) {
  $workflow = $params['workflow'] ?? $params['valueName'] ?? NULL;
  $isInvoice = $workflow == 'contribution_invoice_receipt';
  $isCreditNote = !empty($params['tokenContext']['creditNoteId']);
  // Some senders leave contactId empty but set tokenContext.contactId
  // (e.g. Invoice Helper on the 4.2 line).
  $contactId = $params['contactId'] ?? $params['tokenContext']['contactId'] ?? NULL;

  if ($context != 'singleEmail' || !($isInvoice || $isCreditNote) || empty($contactId)) {
    return;
  }

  $altEmails = _altinvoice_get_cc_emails((int) $contactId);
  if ($altEmails) {
    $params['cc'] = _altinvoice_merge_cc($params['cc'] ?? NULL, $altEmails);
  }

  // Hack in a link to the invoice ID, if the altinvoice_include_link_to_pay setting is on.
  if ($isInvoice && Civi::settings()->get('altinvoice_include_link_to_pay')) {
    $checksum = CRM_Contact_BAO_Contact_Utils::generateChecksum($contactId);
    $urlParams = [
      'reset' => 1,
      'id' => $contactId,
      'cs' => $checksum,
    ];
    $payUrl = CRM_Utils_System::url('civicrm/user', $urlParams, TRUE);
    // Only extend parts that exist, so an HTML-only email does not gain a
    // plain-text part holding just the link (and vice versa).
    if (!empty($params['text'])) {
      $params['text'] .= "\nClick here to pay this invoice: $payUrl";
    }
    if (!empty($params['html'])) {
      $params['html'] .= "<p>Click here to <a href='$payUrl'>pay this invoice</a>.</p>";
    }
  }
}

/**
 * Appends $emails to an existing Cc header value, skipping any already in it.
 *
 * The existing value is kept as is: entries such as "Smith, John" <j@x.org>
 * contain commas, so splitting on ',' would corrupt the header.
 *
 * @param string|null $cc
 * @param string[] $emails
 *
 * @return string
 */
function _altinvoice_merge_cc(?string $cc, array $emails): string {
  $cc = trim($cc ?? '');
  preg_match_all('/[^\s<>",]+@[^\s<>",]+/', $cc, $matches);
  $new = array_udiff($emails, $matches[0], 'strcasecmp');
  return implode(', ', array_filter([$cc, implode(', ', $new)]));
}

/**
 * Primary emails of contacts related to $contactId through an active
 * relationship whose type has "CC invoice emails to this relationship" = Yes.
 *
 * @param int $contactId
 *
 * @return string[]
 */
function _altinvoice_get_cc_emails(int $contactId): array {
  $relTypes = \Civi\Api4\RelationshipType::get(FALSE)
    ->addSelect('id')
    ->addWhere('is_active', '=', TRUE)
    ->addWhere('altinvoice.invoice_relationship', '=', TRUE)
    ->execute()
    ->column('id');
  if (!$relTypes) {
    return [];
  }

  $today = CRM_Utils_Time::date('Y-m-d');
  $relatedContacts = \Civi\Api4\RelationshipCache::get(FALSE)
    ->addSelect('far_contact_id')
    ->addWhere('near_contact_id', '=', $contactId)
    ->addWhere('relationship_type_id', 'IN', $relTypes)
    ->addWhere('is_active', '=', TRUE)
    ->addClause('OR', ['start_date', 'IS NULL'], ['start_date', '<=', $today])
    ->addClause('OR', ['end_date', 'IS NULL'], ['end_date', '>=', $today])
    ->execute()
    ->column('far_contact_id');
  $relatedContacts = array_diff(array_unique($relatedContacts), [$contactId]);
  if (!$relatedContacts) {
    return [];
  }

  // NOTE: This gets primary, not billing emails - but so does core.  See CRM-17784.
  $emails = \Civi\Api4\Email::get(FALSE)
    ->addSelect('email')
    ->addWhere('contact_id', 'IN', $relatedContacts)
    ->addWhere('is_primary', '=', TRUE)
    ->addWhere('contact_id.is_deleted', '=', FALSE)
    ->addWhere('contact_id.is_deceased', '=', FALSE)
    ->addWhere('contact_id.do_not_email', '=', FALSE)
    ->addWhere('on_hold', '=', 0)
    ->execute()
    ->column('email');

  return array_values(array_unique(array_filter($emails)));
}

/**
 * Implements hook_civicrm_config().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_config
 */
function altinvoice_civicrm_config(&$config) {
  _altinvoice_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_install
 */
function altinvoice_civicrm_install() {
  _altinvoice_civix_civicrm_install();
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_enable
 */
function altinvoice_civicrm_enable() {
  _altinvoice_civix_civicrm_enable();
}

/**
 * Implements hook_civicrm_buildForm()
 */
function altinvoice_civicrm_buildForm($formName, &$form) {
  if ($formName === 'CRM_Admin_Form_Preferences_Contribute') {
    $formBuilder = new CRM_Altinvoice_Hook_BuildForm_PreferencesContribute($form);
    $formBuilder->buildForm();
  }
}

/**
 * Implements hook_civicrm_postProcess()
 */
function altinvoice_civicrm_postProcess($formName, &$form) {
  if ($formName === 'CRM_Admin_Form_Preferences_Contribute') {
    $formPostProcessor = new CRM_Altinvoice_Hook_PostProcess_PreferencesContribute($form);
    $formPostProcessor->postProcess();
  }
}

// --- Functions below this ship commented out. Uncomment as required. ---

/**
 * Implements hook_civicrm_preProcess().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_preProcess
 *

 // */

/**
 * Implements hook_civicrm_navigationMenu().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_navigationMenu
 *
function altinvoice_civicrm_navigationMenu(&$menu) {
  _altinvoice_civix_insert_navigation_menu($menu, 'Mailings', array(
    'label' => E::ts('New subliminal message'),
    'name' => 'mailing_subliminal_message',
    'url' => 'civicrm/mailing/subliminal',
    'permission' => 'access CiviMail',
    'operator' => 'OR',
    'separator' => 0,
  ));
  _altinvoice_civix_navigationMenu($menu);
} // */
