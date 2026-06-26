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
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) $res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
if (!$res && file_exists('../../main.inc.php')) $res = @include '../../main.inc.php';
if (!$res && file_exists('../../../main.inc.php')) $res = @include '../../../main.inc.php';
if (!$res) die('Include of main fails');

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/lib/kreatax.lib.php';

$langs->loadLangs(array('admin', 'kreatax@kreatax'));

if (!$user->admin && !$user->hasRight('kreatax', 'setup', 'admin')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$token = GETPOST('token', 'alpha');
$form = new Form($db);

$constants = array(
	'KREATAX_SIMPLE_SUPPLIER_RATE_MODE' => 'yesno',
	'KREATAX_SIMPLE_APPLY_SERVICES_ONLY' => 'yesno',
	'KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE' => 'yesno',
	'KREATAX_AUTO_INSERT_RECALCULATE_ON_VALIDATE' => 'yesno',
	'KREATAX_REQUIRE_SUPPLIER_PROFILE' => 'yesno',
	'KREATAX_REQUIRE_PRODUCT_PROFILE' => 'yesno',
	'KREATAX_PRODUCT_PROFILE_MISSING_BEHAVIOR' => 'string',
	'KREATAX_BLOCK_VALIDATION_IF_REVIEW' => 'yesno',
	'KREATAX_DEFAULT_EMPTY_INVOICE_STATUS' => 'string',
	'KREATAX_DEFAULT_BASE_PERCENT' => 'string',
	'KREATAX_DEFAULT_RULE_IRS' => 'string',
	'KREATAX_DEFAULT_RULE_IRC' => 'string',
	'KREATAX_APPLY_BELOW_25_DISPENSE' => 'yesno',
	'KREATAX_ALLOW_MANUAL_AMOUNT_OVERRIDE' => 'yesno',
	'KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT' => 'yesno',
	'KREATAX_RETENTION_PAYMENT_MODE_CODE' => 'string',
	'KREATAX_AUTO_CREATE_ACCOUNTING_ON_PAYMENT' => 'yesno',
	'KREATAX_AUTO_CLOSE_NET_SETTLED_SUPPLIER_INVOICE' => 'yesno',
	'KREATAX_ALLOW_NET_SETTLEMENT_WITHOUT_ACCOUNTING' => 'yesno',
	'KREATAX_DEBUG_PAYMENT_REWRITE' => 'yesno',
	'KREATAX_DEBUG_RETENTION_SETTLEMENT' => 'yesno',
	'KREATAX_ACCOUNT_IRS_SUPPLIER' => 'string',
	'KREATAX_ACCOUNT_IRC_SUPPLIER' => 'string',
	'KREATAX_JOURNAL_CODE' => 'string',
);

$yesNoDefaults = array(
	'KREATAX_SIMPLE_SUPPLIER_RATE_MODE' => 0,
	'KREATAX_SIMPLE_APPLY_SERVICES_ONLY' => 1,
	'KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE' => 1,
	'KREATAX_AUTO_INSERT_RECALCULATE_ON_VALIDATE' => 1,
	'KREATAX_REQUIRE_SUPPLIER_PROFILE' => 1,
	'KREATAX_REQUIRE_PRODUCT_PROFILE' => 1,
	'KREATAX_BLOCK_VALIDATION_IF_REVIEW' => 1,
	'KREATAX_APPLY_BELOW_25_DISPENSE' => 1,
	'KREATAX_ALLOW_MANUAL_AMOUNT_OVERRIDE' => 1,
	'KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT' => 1,
	'KREATAX_AUTO_CREATE_ACCOUNTING_ON_PAYMENT' => 0,
	'KREATAX_AUTO_CLOSE_NET_SETTLED_SUPPLIER_INVOICE' => 1,
	'KREATAX_ALLOW_NET_SETTLEMENT_WITHOUT_ACCOUNTING' => 0,
	'KREATAX_DEBUG_PAYMENT_REWRITE' => 0,
	'KREATAX_DEBUG_RETENTION_SETTLEMENT' => 0,
);

$stringDefaults = array(
	'KREATAX_PRODUCT_PROFILE_MISSING_BEHAVIOR' => 'EXCLUDE',
	'KREATAX_DEFAULT_EMPTY_INVOICE_STATUS' => 'PENDING_LINES',
	'KREATAX_DEFAULT_BASE_PERCENT' => '100',
	'KREATAX_DEFAULT_RULE_IRS' => 'IRS_23_ART151_PROFESSIONAL',
	'KREATAX_DEFAULT_RULE_IRC' => 'IRC_25_ART94_GENERIC',
	'KREATAX_RETENTION_PAYMENT_MODE_CODE' => 'KREATAX_RETENTION',
);

$retentionEnabled = !getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) && getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0);

if ($action === 'enable_retention' || $action === 'disable_retention') {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden('Bad token');
	}
	$value = ($action === 'enable_retention') ? 1 : 0;
	$resultEnabled = dolibarr_set_const($db, 'KREATAX_RETENTION_ENABLED', $value, 'chaine', 0, '', $conf->entity);
	$resultDisabled = dolibarr_set_const($db, 'KREATAX_RETENTION_DISABLED', $value ? 0 : 1, 'chaine', 0, '', $conf->entity);
	if ($resultEnabled <= 0 || $resultDisabled <= 0) {
		setEventMessages($db->lasterror(), null, 'errors');
	} else {
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
	$retentionEnabled = (bool) $value;
}

if ($action === 'update') {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden('Bad token');
	}

	$error = 0;
	$requiresAccountingConfig = $retentionEnabled && (GETPOSTINT('KREATAX_AUTO_CREATE_ACCOUNTING_ON_PAYMENT')
		|| (GETPOSTINT('KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT') && !GETPOSTINT('KREATAX_ALLOW_NET_SETTLEMENT_WITHOUT_ACCOUNTING')));
	$requiresAccountingConfig = (bool) $requiresAccountingConfig;
	if ($requiresAccountingConfig
		&& (GETPOST('KREATAX_ACCOUNT_IRS_SUPPLIER', 'alphanohtml') === ''
			|| GETPOST('KREATAX_ACCOUNT_IRC_SUPPLIER', 'alphanohtml') === ''
			|| GETPOST('KREATAX_JOURNAL_CODE', 'alphanohtml') === '')) {
		setEventMessages($langs->trans('KreaTaxAccountingConfigRequired'), null, 'errors');
		$error++;
	}
	if (!$error) {
		foreach ($constants as $name => $type) {
			if (!$retentionEnabled) {
				continue;
			}
			$value = ($type === 'yesno') ? GETPOSTINT($name) : GETPOST($name, 'alphanohtml');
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

llxHeader('', $langs->trans('KreaTaxSetup'));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('KreaTaxSetup'), $linkback, 'title_setup');

$head = kreataxAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans('ModuleKreaTaxName'), -1, 'fa-percent');

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="update">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
print '<tr class="oddeven" id="kreatax_retention_toggle_row"><td>'.$langs->trans('KREATAX_RETENTION_ENABLED').'</td><td>';
if ($retentionEnabled) {
	print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=disable_retention&token='.newToken().'">'.img_picto($langs->trans('Enabled'), 'switch_on').'</a>';
} else {
	print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=enable_retention&token='.newToken().'">'.img_picto($langs->trans('Disabled'), 'switch_off').'</a>';
}
print '</td></tr>';

foreach ($constants as $name => $type) {
	$isRetentionSettingDisabled = !$retentionEnabled;
	print '<tr class="oddeven kreatax-retention-setting'.($isRetentionSettingDisabled ? ' opacitymedium' : '').'"'.($isRetentionSettingDisabled ? ' style="display: none;"' : '').'><td>'.$langs->trans($name).'</td><td>';
	if ($type === 'yesno') {
		$default = array_key_exists($name, $yesNoDefaults) ? $yesNoDefaults[$name] : 0;
		print $form->selectyesno($name, getDolGlobalInt($name, $default), 1, $isRetentionSettingDisabled);
	} else {
		$default = array_key_exists($name, $stringDefaults) ? $stringDefaults[$name] : '';
		print '<input class="flat minwidth300" type="text" name="'.$name.'" value="'.dol_escape_htmltag(getDolGlobalString($name, $default)).'"'.($isRetentionSettingDisabled ? ' disabled="disabled"' : '').'>';
	}
	print '</td></tr>';
}

print '</table>';
print '<div id="kreatax_retention_save_block" class="center"'.(!$retentionEnabled ? ' style="display: none;"' : '').'><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
print '</form>';

print dol_get_fiche_end();
llxFooter();
$db->close();
