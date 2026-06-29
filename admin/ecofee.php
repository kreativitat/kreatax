<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/admin/ecofee.php
 * \ingroup kreatax
 * \brief   KreaTax EcoFee setup page.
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

$ecoFeeConstants = array(
	'KREAECOFEE_USE_ON_PROPOSAL' => 0,
	'KREAECOFEE_USE_ON_CUSTOMER_ORDER' => 0,
	'KREAECOFEE_USE_ON_CUSTOMER_INVOICE' => 0,
	'KREAECOFEE_USE_ON_SUPPLIER_INVOICE' => 0,
	'KREAECOFEE_USE_LINE_PRODUCT_TAX' => 0,
	'KREAECOFEE_UPDATE_PRODUCT_COST_PRICE' => 0,
	'KREAECOFEE_ADD_ECOTAX_TO_SUPPLIER_COST' => 0,
);

$ecoFeeEnabled = (bool) getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0);

if ($action === 'enable_ecofee' || $action === 'disable_ecofee') {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}
	$value = ($action === 'enable_ecofee') ? 1 : 0;
	$result = dolibarr_set_const($db, 'KREATAX_ECOFEE_ENABLED', $value, 'chaine', 0, '', $conf->entity);
	if ($result <= 0) {
		setEventMessages($db->lasterror(), null, 'errors');
	} else {
		$ecoFeeEnabled = (bool) $value;
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
}

if ($action === 'update') {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}
	if (!$ecoFeeEnabled) {
		accessforbidden($langs->trans('KreaTaxEcoFeeDisabled'));
	}

	$error = 0;
	foreach ($ecoFeeConstants as $name => $default) {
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

llxHeader('', $langs->trans('KreaTaxEcoFee'));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('KreaTaxEcoFee'), $linkback, 'title_setup');

$head = kreataxAdminPrepareHead();
print dol_get_fiche_head($head, 'ecofee', $langs->trans('ModuleKreaTaxName'), -1, '');

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
print '<tr class="oddeven"><td>'.kreataxAdminHelpLabel($form, $langs, 'KREATAX_ECOFEE_ENABLED').'</td><td>';
if ($ecoFeeEnabled) {
	print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=disable_ecofee&token='.newToken().'">'.img_picto($langs->trans('Enabled'), 'switch_on').'</a>';
} else {
	print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=enable_ecofee&token='.newToken().'">'.img_picto($langs->trans('Disabled'), 'switch_off').'</a>';
}
print '</td></tr>';
print '</table>';
print info_admin($langs->trans('KreaTaxEcoFeeSetupHelp'));

if ($ecoFeeEnabled) {
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="update">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
	foreach ($ecoFeeConstants as $name => $default) {
		print '<tr class="oddeven"><td>'.kreataxAdminHelpLabel($form, $langs, $name).'</td><td>';
		print $form->selectyesno($name, getDolGlobalInt($name, $default), 1);
		print '</td></tr>';
	}
	print '</table>';
	print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
	print '</form>';
} else {
	print info_admin($langs->trans('KreaTaxEcoFeeDisabled'));
}

print dol_get_fiche_end();
llxFooter();
$db->close();
