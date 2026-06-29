<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/admin/setup.php
 * \ingroup kreatax
 * \brief   KreaTax setup page.
 */

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) $res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'] . '/main.inc.php';
if (!$res && file_exists('../../main.inc.php')) $res = @include '../../main.inc.php';
if (!$res && file_exists('../../../main.inc.php')) $res = @include '../../../main.inc.php';
if (!$res) die('Include of main fails');

require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.formaccounting.class.php';
require_once DOL_DOCUMENT_ROOT . '/custom/kreatax/lib/kreatax.lib.php';
dol_include_once('/kreatax/class/kreataxrule.class.php');

$langs->loadLangs(array('admin', 'kreatax@kreatax'));

if (!$user->admin && !$user->hasRight('kreatax', 'setup', 'admin')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$token = GETPOST('token', 'alpha');
$form = new Form($db);
$formaccounting = new FormAccounting($db);

$constantSections = array(
	'KreaTaxSetupSectionInvoiceAutomation' => array(
		'KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE' => 'yesno',
		'KREATAX_AUTO_INSERT_RECALCULATE_ON_VALIDATE' => 'yesno',
		'KREATAX_BLOCK_VALIDATION_IF_REVIEW' => 'yesno',
		'KREATAX_DEFAULT_EMPTY_INVOICE_STATUS' => 'select',
		'KREATAX_ALLOW_MANUAL_AMOUNT_OVERRIDE' => 'yesno',
	),
	'KreaTaxSetupSectionProfilesRules' => array(
		'KREATAX_SIMPLE_SUPPLIER_RATE_MODE' => 'yesno',
		'KREATAX_SIMPLE_APPLY_SERVICES_ONLY' => 'yesno',
		'KREATAX_REQUIRE_SUPPLIER_PROFILE' => 'yesno',
		'KREATAX_REQUIRE_PRODUCT_PROFILE' => 'yesno',
		'KREATAX_PRODUCT_PROFILE_MISSING_BEHAVIOR' => 'select',
		'KREATAX_DEFAULT_BASE_PERCENT' => 'string',
		'KREATAX_DEFAULT_RULE_IRS' => 'select',
		'KREATAX_DEFAULT_RULE_IRC' => 'select',
		'KREATAX_APPLY_BELOW_THRESHOLD_DISPENSE' => 'yesno',
		'KREATAX_BELOW_DISPENSE_THRESHOLD' => 'amount',
	),
	'KreaTaxSetupSectionSupplierSettlementAccounting' => array(
		'KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT' => 'yesno',
		'KREATAX_AUTO_CREATE_ACCOUNTING_ON_PAYMENT' => 'yesno',
		'KREATAX_AUTO_CLOSE_NET_SETTLED_SUPPLIER_INVOICE' => 'yesno',
		'KREATAX_ALLOW_NET_SETTLEMENT_WITHOUT_ACCOUNTING' => 'yesno',
		'KREATAX_ACCOUNT_IRS_SUPPLIER' => 'account',
		'KREATAX_ACCOUNT_IRC_SUPPLIER' => 'account',
		'KREATAX_JOURNAL_CODE' => 'journal',
	),
);

$constants = array();
foreach ($constantSections as $sectionConstants) {
	$constants += $sectionConstants;
}

$yesNoDefaults = array(
	'KREATAX_SIMPLE_SUPPLIER_RATE_MODE' => 0,
	'KREATAX_SIMPLE_APPLY_SERVICES_ONLY' => 1,
	'KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE' => 1,
	'KREATAX_AUTO_INSERT_RECALCULATE_ON_VALIDATE' => 1,
	'KREATAX_REQUIRE_SUPPLIER_PROFILE' => 1,
	'KREATAX_REQUIRE_PRODUCT_PROFILE' => 1,
	'KREATAX_BLOCK_VALIDATION_IF_REVIEW' => 1,
	'KREATAX_APPLY_BELOW_THRESHOLD_DISPENSE' => 1,
	'KREATAX_ALLOW_MANUAL_AMOUNT_OVERRIDE' => 1,
	'KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT' => 1,
	'KREATAX_AUTO_CREATE_ACCOUNTING_ON_PAYMENT' => 0,
	'KREATAX_AUTO_CLOSE_NET_SETTLED_SUPPLIER_INVOICE' => 1,
	'KREATAX_ALLOW_NET_SETTLEMENT_WITHOUT_ACCOUNTING' => 0,
);

$stringDefaults = array(
	'KREATAX_PRODUCT_PROFILE_MISSING_BEHAVIOR' => 'EXCLUDE',
	'KREATAX_DEFAULT_EMPTY_INVOICE_STATUS' => 'PENDING_LINES',
	'KREATAX_DEFAULT_BASE_PERCENT' => '100',
	'KREATAX_DEFAULT_RULE_IRS' => 'IRS_23_ART151_PROFESSIONAL',
	'KREATAX_DEFAULT_RULE_IRC' => 'IRC_25_ART94_GENERIC',
	'KREATAX_BELOW_DISPENSE_THRESHOLD' => '25.00',
	'KREATAX_RETENTION_PAYMENT_MODE_CODE' => 'KREATAX_RETENTION',
);

$setupDefaults = array();

$selectOptions = array(
	'KREATAX_DEFAULT_EMPTY_INVOICE_STATUS' => array(
		'PENDING_LINES' => $langs->trans('KreaTaxStatusPendingLines'),
		'NO_ELIGIBLE_LINES' => $langs->trans('KreaTaxStatusNoEligibleLines'),
		'MISSING_RULE' => $langs->trans('KreaTaxStatusMissingRule'),
	),
	'KREATAX_PRODUCT_PROFILE_MISSING_BEHAVIOR' => array(
		'EXCLUDE' => $langs->trans('KreaTaxMissingBehaviorExclude'),
		'USE_SUPPLIER_DEFAULT' => $langs->trans('KreaTaxMissingBehaviorUseSupplierDefault'),
		'REQUIRE_MANUAL_REVIEW' => $langs->trans('KreaTaxMissingBehaviorRequireManualReview'),
	),
);

/**
 * Return active KreaTax rule options for the current entity.
 *
 * @param DoliDB    $db       Database handler
 * @param Translate $langs    Language handler
 * @param string    $taxType  IRS or IRC
 * @return array<string,string>
 */
function kreataxSetupRuleOptions($db, $langs, $taxType)
{
	$options = array();
	$rule = new KreaTaxRule($db);
	foreach ($rule->fetchAll() as $candidate) {
		if (!empty($candidate->active) && $candidate->tax_type === $taxType) {
			$options[(string) $candidate->code] = $candidate->displayLabel($langs);
		}
	}
	return $options;
}

/**
 * Return an active accounting account number from the current entity/chart.
 *
 * @param DoliDB $db              Database handler
 * @param array  $accountNumbers  Preferred account numbers ordered by priority
 * @return string
 */
function kreataxSetupResolveAccountingAccount($db, array $accountNumbers)
{
	global $conf;

	if (empty($accountNumbers) || getDolGlobalInt('CHARTOFACCOUNTS') <= 0) {
		return '';
	}

	$quotedAccounts = array();
	foreach ($accountNumbers as $accountNumber) {
		$quotedAccounts[] = "'" . $db->escape($accountNumber) . "'";
	}

	$sql = "SELECT aa.account_number";
	$sql .= " FROM " . MAIN_DB_PREFIX . "accounting_account as aa";
	$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "accounting_system as asy ON aa.fk_pcg_version = asy.pcg_version";
	$sql .= " WHERE asy.rowid = " . ((int) getDolGlobalInt('CHARTOFACCOUNTS'));
	$sql .= " AND aa.entity = " . ((int) $conf->entity);
	$sql .= " AND aa.active = 1";
	$sql .= " AND aa.account_number IN (" . implode(',', $quotedAccounts) . ")";

	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__METHOD__ . ' failed to resolve setup account default: ' . $db->lasterror(), LOG_WARNING);
		return '';
	}

	$availableAccounts = array();
	while ($obj = $db->fetch_object($resql)) {
		$availableAccounts[(string) $obj->account_number] = (string) $obj->account_number;
	}
	$db->free($resql);

	foreach ($accountNumbers as $accountNumber) {
		if (isset($availableAccounts[$accountNumber])) {
			return $accountNumber;
		}
	}

	return '';
}

/**
 * Return the preferred active miscellaneous accounting journal code for withholding settlement.
 *
 * @param DoliDB $db Database handler
 * @return string
 */
function kreataxSetupResolveAccountingJournal($db)
{
	global $conf;

	$sql = "SELECT code";
	$sql .= " FROM " . MAIN_DB_PREFIX . "accounting_journal";
	$sql .= " WHERE entity = " . ((int) $conf->entity);
	$sql .= " AND active = 1";
	$sql .= " AND nature = 1";
	$sql .= " ORDER BY CASE WHEN code = 'OD' THEN 0 ELSE 1 END, code";
	$sql .= " LIMIT 1";

	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__METHOD__ . ' failed to resolve setup journal default: ' . $db->lasterror(), LOG_WARNING);
		return '';
	}

	$obj = $db->fetch_object($resql);
	$journalCode = $obj ? (string) $obj->code : '';
	$db->free($resql);

	return $journalCode;
}

/**
 * Validate that an account number exists in the current entity/chart.
 *
 * @param DoliDB $db             Database handler
 * @param string $accountNumber  Account number
 * @return bool
 */
function kreataxSetupAccountingAccountExists($db, $accountNumber)
{
	return $accountNumber !== '' && kreataxSetupResolveAccountingAccount($db, array($accountNumber)) === $accountNumber;
}

/**
 * Validate that a miscellaneous accounting journal code exists in the current entity.
 *
 * @param DoliDB $db           Database handler
 * @param string $journalCode  Journal code
 * @return bool
 */
function kreataxSetupAccountingJournalExists($db, $journalCode)
{
	global $conf;

	if ($journalCode === '') {
		return false;
	}

	$sql = "SELECT rowid";
	$sql .= " FROM " . MAIN_DB_PREFIX . "accounting_journal";
	$sql .= " WHERE entity = " . ((int) $conf->entity);
	$sql .= " AND active = 1";
	$sql .= " AND nature = 1";
	$sql .= " AND code = '" . $db->escape($journalCode) . "'";

	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__METHOD__ . ' failed to validate setup journal: ' . $db->lasterror(), LOG_WARNING);
		return false;
	}

	$exists = (bool) $db->num_rows($resql);
	$db->free($resql);

	return $exists;
}

/**
 * Return configured setup value, falling back to setup-only defaults when unset.
 *
 * @param string $name Setup constant name
 * @return string
 */
function kreataxSetupGetStringValue($name)
{
	global $setupDefaults;

	$value = getDolGlobalString($name);
	if ($value === '' && array_key_exists($name, $setupDefaults)) {
		return $setupDefaults[$name];
	}

	return $value;
}

$setupDefaults['KREATAX_ACCOUNT_IRS_SUPPLIER'] = kreataxSetupResolveAccountingAccount($db, array('2422', '242')) ?: '2422';
$setupDefaults['KREATAX_ACCOUNT_IRC_SUPPLIER'] = kreataxSetupResolveAccountingAccount($db, array('2429', '242')) ?: '2429';
$setupDefaults['KREATAX_JOURNAL_CODE'] = kreataxSetupResolveAccountingJournal($db) ?: 'OD';

$selectOptions['KREATAX_DEFAULT_RULE_IRS'] = kreataxSetupRuleOptions($db, $langs, 'IRS');
$selectOptions['KREATAX_DEFAULT_RULE_IRC'] = kreataxSetupRuleOptions($db, $langs, 'IRC');
foreach (array('KREATAX_DEFAULT_RULE_IRS', 'KREATAX_DEFAULT_RULE_IRC') as $name) {
	$currentValue = kreataxSetupGetStringValue($name);
	if ($currentValue === '' && array_key_exists($name, $stringDefaults)) {
		$currentValue = $stringDefaults[$name];
	}
	if ($currentValue !== '' && !array_key_exists($currentValue, $selectOptions[$name])) {
		$selectOptions[$name][$currentValue] = $langs->trans('KreaTaxConfiguredValueNotInActiveList', $currentValue);
	}
}

$retentionEnabled = !getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) && getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0);

if ($action === 'enable_retention' || $action === 'disable_retention') {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}
	$value = ($action === 'enable_retention') ? 1 : 0;
	$resultEnabled = dolibarr_set_const($db, 'KREATAX_RETENTION_ENABLED', $value, 'chaine', 0, '', $conf->entity);
	$resultDisabled = dolibarr_set_const($db, 'KREATAX_RETENTION_DISABLED', $value ? 0 : 1, 'chaine', 0, '', $conf->entity);
	$result = ($resultEnabled > 0 && $resultDisabled > 0) ? 1 : -1;
	if ($result <= 0) {
		setEventMessages($db->lasterror(), null, 'errors');
	} else {
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
	$retentionEnabled = (bool) $value;
}

if ($action === 'update') {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}
	if (!$retentionEnabled) {
		accessforbidden($langs->trans('KreaTaxRetentionDisabled'));
	}

	$error = 0;
	$requiresAccountingConfig = $retentionEnabled && (GETPOSTINT('KREATAX_AUTO_CREATE_ACCOUNTING_ON_PAYMENT')
		|| (GETPOSTINT('KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT') && !GETPOSTINT('KREATAX_ALLOW_NET_SETTLEMENT_WITHOUT_ACCOUNTING')));
	$requiresAccountingConfig = (bool) $requiresAccountingConfig;
	if (
		$requiresAccountingConfig
		&& (GETPOST('KREATAX_ACCOUNT_IRS_SUPPLIER', 'alphanohtml') === ''
			|| GETPOST('KREATAX_ACCOUNT_IRC_SUPPLIER', 'alphanohtml') === ''
			|| GETPOST('KREATAX_JOURNAL_CODE', 'alphanohtml') === '')
	) {
		setEventMessages($langs->trans('KreaTaxAccountingConfigRequired'), null, 'errors');
		$error++;
	}
	foreach ($constants as $name => $type) {
		if ($type === 'select' && !empty($selectOptions[$name])) {
			$value = GETPOST($name, 'alphanohtml');
			if (!array_key_exists($value, $selectOptions[$name])) {
				setEventMessages($langs->trans('KreaTaxInvalidSetupValue', $langs->trans($name)), null, 'errors');
				$error++;
			}
		} elseif ($type === 'account') {
			$value = GETPOST($name, 'alphanohtml');
			if ($value !== '' && !kreataxSetupAccountingAccountExists($db, $value)) {
				setEventMessages($langs->trans('KreaTaxInvalidSetupValue', $langs->trans($name)), null, 'errors');
				$error++;
			}
		} elseif ($type === 'journal') {
			$value = GETPOST($name, 'alphanohtml');
			if ($value !== '' && !kreataxSetupAccountingJournalExists($db, $value)) {
				setEventMessages($langs->trans('KreaTaxInvalidSetupValue', $langs->trans($name)), null, 'errors');
				$error++;
			}
		} elseif ($type === 'amount') {
			$value = price2num(GETPOST($name, 'alphanohtml'), 'MT');
			if ((float) $value <= 0) {
				setEventMessages($langs->trans('KreaTaxInvalidSetupValue', $langs->trans($name)), null, 'errors');
				$error++;
			}
		}
	}
	if (!$error) {
		foreach ($constants as $name => $type) {
			if (!$retentionEnabled) {
				continue;
			}
			$value = ($type === 'yesno') ? GETPOSTINT($name) : GETPOST($name, 'alphanohtml');
			if ($type === 'amount') {
				$value = price2num($value, 'MT');
			}
			if ($type !== 'yesno' && $value === '') {
				$result = dolibarr_del_const($db, $name, $conf->entity);
			} else {
				$result = dolibarr_set_const($db, $name, $value, 'chaine', 0, '', $conf->entity);
			}
			if ($result <= 0) {
				setEventMessages($db->lasterror(), null, 'errors');
				$error++;
			}
		}
		if (!$error) {
			setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
		}
	}
}

llxHeader('', $langs->trans('KreaTaxRetentionSetup'));

$linkback = '<a href="' . DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1">' . $langs->trans('BackToModuleList') . '</a>';
print load_fiche_titre($langs->trans('KreaTaxRetentionSetup'), $linkback, 'title_setup');

$head = kreataxAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans('ModuleKreaTaxName'), -1, '');

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>' . $langs->trans('Parameter') . '</td><td>' . $langs->trans('Value') . '</td></tr>';
print '<tr class="oddeven" id="kreatax_retention_toggle_row"><td>' . kreataxAdminHelpLabel($form, $langs, 'KREATAX_RETENTION_ENABLED') . '</td><td>';
if ($retentionEnabled) {
	print '<a class="reposition" href="' . $_SERVER['PHP_SELF'] . '?action=disable_retention&token=' . newToken() . '">' . img_picto($langs->trans('Enabled'), 'switch_on') . '</a>';
} else {
	print '<a class="reposition" href="' . $_SERVER['PHP_SELF'] . '?action=enable_retention&token=' . newToken() . '">' . img_picto($langs->trans('Disabled'), 'switch_off') . '</a>';
}
print '</td></tr>';
print '</table>';

if ($retentionEnabled) {
	print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="update">';
	foreach ($constantSections as $sectionKey => $sectionConstants) {
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><td colspan="2">' . kreataxAdminHelpLabel($form, $langs, $sectionKey) . '</td></tr>';
		print '<tr class="liste_titre"><td>' . $langs->trans('Parameter') . '</td><td>' . $langs->trans('Value') . '</td></tr>';
		foreach ($sectionConstants as $name => $type) {
			print '<tr class="oddeven"><td>' . kreataxAdminHelpLabel($form, $langs, $name) . '</td><td>';
			if ($type === 'yesno') {
				$default = array_key_exists($name, $yesNoDefaults) ? $yesNoDefaults[$name] : 0;
				print $form->selectyesno($name, getDolGlobalInt($name, $default), 1);
			} else {
				$default = array_key_exists($name, $stringDefaults) ? $stringDefaults[$name] : '';
				$value = kreataxSetupGetStringValue($name);
				if ($value === '') {
					$value = $default;
				}
				if ($type === 'select' && !empty($selectOptions[$name])) {
					print Form::selectarray($name, $selectOptions[$name], $value, 0, 0, 0, '', 0, 0, 0, '', 'minwidth300', 1);
				} elseif ($type === 'select') {
					print '<span class="opacitymedium">' . $langs->trans('KreaTaxNoSelectableOptions') . '</span>';
				} elseif ($type === 'account') {
					print $formaccounting->select_account($value, $name, 1, array(), 1, 1, 'minwidth300', 'kreatax_setup_accounts');
				} elseif ($type === 'journal') {
					print $formaccounting->select_journal($value, $name, 1, 1, 1, 1, 'minwidth300', 'kreatax_setup_misc_journals');
				} elseif ($type === 'amount') {
					print '<input class="flat width75 right" type="text" name="' . $name . '" value="' . dol_escape_htmltag(price2num($value, 'MT')) . '">';
				} else {
					print '<input class="flat minwidth300" type="text" name="' . $name . '" value="' . dol_escape_htmltag($value) . '">';
				}
			}
			print '</td></tr>';
		}
		print '</table>';
		print '<br>';
	}
	print '<div class="center"><input type="submit" class="button button-save" value="' . $langs->trans('Save') . '"></div>';
	print '</form>';
} else {
	print info_admin($langs->trans('KreaTaxRetentionDisabled'));
}

print dol_get_fiche_end();
llxFooter();
$db->close();
