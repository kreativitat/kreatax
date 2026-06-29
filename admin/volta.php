<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/admin/volta.php
 * \ingroup kreatax
 * \brief   KreaTax Taxa Volta setup page.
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

$voltaConstants = array(
	'KREATAX_VOLTA_USE_ON_PROPOSAL' => 0,
	'KREATAX_VOLTA_USE_ON_CUSTOMER_ORDER' => 0,
	'KREATAX_VOLTA_USE_ON_CUSTOMER_INVOICE' => 0,
	'KREATAX_VOLTA_USE_ON_SUPPLIER_INVOICE' => 0,
);
$voltaTotalModeOptions = array(
	'grouped' => $langs->trans('KreaTaxVoltaTotalModeGrouped'),
	'independent' => $langs->trans('KreaTaxVoltaTotalModeIndependent'),
);

$voltaEnabled = (bool) getDolGlobalInt('KREATAX_VOLTA_ENABLED', 0);

if ($action === 'enable_volta' || $action === 'disable_volta') {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}
	$value = ($action === 'enable_volta') ? 1 : 0;
	$result = dolibarr_set_const($db, 'KREATAX_VOLTA_ENABLED', $value, 'chaine', 0, '', $conf->entity);
	if ($result <= 0) {
		setEventMessages($db->lasterror(), null, 'errors');
	} else {
		$voltaEnabled = (bool) $value;
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
}

if ($action === 'update') {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}
	if (!$voltaEnabled) {
		accessforbidden($langs->trans('KreaTaxVoltaDisabled'));
	}

	$error = 0;
	$depositAmount = price2num(GETPOST('KREATAX_VOLTA_DEPOSIT_AMOUNT', 'alphanohtml'), 'MU');
	if ($depositAmount <= 0) {
		setEventMessages($langs->trans('KreaTaxVoltaInvalidDepositAmount'), null, 'errors');
		$error++;
	} else {
		$depositAmountFormatted = number_format((float) $depositAmount, 2, '.', '');
		$result = dolibarr_set_const($db, 'KREATAX_VOLTA_DEPOSIT_AMOUNT', $depositAmountFormatted, 'chaine', 0, '', $conf->entity);
		if ($result <= 0) {
			setEventMessages($db->lasterror(), null, 'errors');
			$error++;
		}
	}

	$totalMode = GETPOST('KREATAX_VOLTA_TOTAL_MODE', 'alpha');
	if (!array_key_exists($totalMode, $voltaTotalModeOptions)) {
		setEventMessages($langs->trans('KreaTaxVoltaInvalidTotalMode'), null, 'errors');
		$error++;
	} else {
		$result = dolibarr_set_const($db, 'KREATAX_VOLTA_TOTAL_MODE', $totalMode, 'chaine', 0, '', $conf->entity);
		if ($result <= 0) {
			setEventMessages($db->lasterror(), null, 'errors');
			$error++;
		}
	}

	foreach ($voltaConstants as $name => $default) {
		$result = dolibarr_set_const($db, $name, GETPOSTINT($name), 'chaine', 0, '', $conf->entity);
		if ($result <= 0) {
			setEventMessages($db->lasterror(), null, 'errors');
			$error++;
		}
	}
	if (!$error) {
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
}

llxHeader('', $langs->trans('KreaTaxVolta'));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('KreaTaxVolta'), $linkback, 'title_setup');

$head = kreataxAdminPrepareHead();
print dol_get_fiche_head($head, 'volta', $langs->trans('ModuleKreaTaxName'), -1, '');

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
print '<tr class="oddeven"><td>'.kreataxAdminHelpLabel($form, $langs, 'KREATAX_VOLTA_ENABLED').'</td><td>';
if ($voltaEnabled) {
	print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=disable_volta&token='.newToken().'">'.img_picto($langs->trans('Enabled'), 'switch_on').'</a>';
} else {
	print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=enable_volta&token='.newToken().'">'.img_picto($langs->trans('Disabled'), 'switch_off').'</a>';
}
print '</td></tr>';
print '</table>';

if ($voltaEnabled) {
	$depositAmountValue = number_format((float) price2num(getDolGlobalString('KREATAX_VOLTA_DEPOSIT_AMOUNT', '0.10'), 'MU'), 2, '.', '');
	print info_admin($langs->trans('KreaTaxVoltaSetupHelp'));
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="update">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
	print '<tr class="oddeven"><td>'.kreataxAdminHelpLabel($form, $langs, 'KREATAX_VOLTA_DEPOSIT_AMOUNT').'</td><td><input class="flat maxwidth75" name="KREATAX_VOLTA_DEPOSIT_AMOUNT" value="'.dol_escape_htmltag($depositAmountValue).'"> '.$conf->currency.'</td></tr>';
	print '<tr class="oddeven"><td>'.kreataxAdminHelpLabel($form, $langs, 'KREATAX_VOLTA_TOTAL_MODE').'</td><td>';
	print $form->selectarray('KREATAX_VOLTA_TOTAL_MODE', $voltaTotalModeOptions, getDolGlobalString('KREATAX_VOLTA_TOTAL_MODE', 'grouped'), 0, 0, 0, '', 0, 0, 0, '', 'flat minwidth300');
	print '</td></tr>';
	foreach ($voltaConstants as $name => $default) {
		print '<tr class="oddeven"><td>'.kreataxAdminHelpLabel($form, $langs, $name).'</td><td>';
		print $form->selectyesno($name, getDolGlobalInt($name, $default), 1);
		print '</td></tr>';
	}
	print '</table>';
	print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
	print '</form>';
} else {
	print info_admin($langs->trans('KreaTaxVoltaDisabled'));
}

print dol_get_fiche_end();
llxFooter();
$db->close();
