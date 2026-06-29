<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/admin/iaba.php
 * \ingroup kreatax
 * \brief   KreaTax IABA setup page.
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

$iecConstants = array(
	'KREATAX_IEC_USE_ON_PROPOSAL' => 0,
	'KREATAX_IEC_USE_ON_CUSTOMER_ORDER' => 0,
	'KREATAX_IEC_USE_ON_CUSTOMER_INVOICE' => 0,
	'KREATAX_IEC_USE_ON_SUPPLIER_INVOICE' => 0,
);
$iabaRateSections = array(
	'KreaTaxIabaRateSectionAlcoholic' => array(
		'KREATAX_IABA_RATE_BEER_LOW_ABV' => '9.64',
		'KREATAX_IABA_RATE_BEER_PLATO_7' => '12.06',
		'KREATAX_IABA_RATE_BEER_PLATO_11' => '19.29',
		'KREATAX_IABA_RATE_BEER_PLATO_13' => '24.13',
		'KREATAX_IABA_RATE_BEER_PLATO_15' => '28.95',
		'KREATAX_IABA_RATE_BEER_PLATO_OVER_15' => '33.85',
		'KREATAX_IABA_RATE_WINE' => '0.00',
		'KREATAX_IABA_RATE_OTHER_FERMENTED' => '12.06',
		'KREATAX_IABA_RATE_INTERMEDIATE' => '87.92',
		'KREATAX_IABA_RATE_SPIRIT_CONTINENT' => '1602.51',
		'KREATAX_IABA_RATE_SPIRIT_MADEIRA' => '1253.70',
	),
	'KreaTaxIabaRateSectionSweetenedDrinks' => array(
		'KREATAX_IABA_RATE_SWEETENED_LT25' => '1.16',
		'KREATAX_IABA_RATE_SWEETENED_25_50' => '6.95',
		'KREATAX_IABA_RATE_SWEETENED_50_80' => '9.26',
		'KREATAX_IABA_RATE_SWEETENED_GE80' => '23.18',
	),
	'KreaTaxIabaRateSectionConcentrates' => array(
		'KREATAX_IABA_RATE_LIQUID_CONCENTRATE_LT25' => '6.95',
		'KREATAX_IABA_RATE_LIQUID_CONCENTRATE_25_50' => '41.72',
		'KREATAX_IABA_RATE_LIQUID_CONCENTRATE_50_80' => '55.62',
		'KREATAX_IABA_RATE_LIQUID_CONCENTRATE_GE80' => '139.06',
		'KREATAX_IABA_RATE_SOLID_CONCENTRATE_LT25' => '11.59',
		'KREATAX_IABA_RATE_SOLID_CONCENTRATE_25_50' => '69.53',
		'KREATAX_IABA_RATE_SOLID_CONCENTRATE_50_80' => '92.71',
		'KREATAX_IABA_RATE_SOLID_CONCENTRATE_GE80' => '231.78',
	),
);

$iecEnabled = (bool) getDolGlobalInt('KREATAX_IEC_ENABLED', 0);

if ($action === 'enable_iec' || $action === 'disable_iec') {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}
	$value = ($action === 'enable_iec') ? 1 : 0;
	$result = dolibarr_set_const($db, 'KREATAX_IEC_ENABLED', $value, 'chaine', 0, '', $conf->entity);
	if ($result <= 0) {
		setEventMessages($db->lasterror(), null, 'errors');
	} else {
		$iecEnabled = (bool) $value;
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
}

if ($action === 'update') {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}
	if (!$iecEnabled) {
		accessforbidden($langs->trans('KreaTaxIecDisabled'));
	}

	$error = 0;
	$productRef = trim(GETPOST('KREATAX_IEC_PRODUCT_REF', 'restricthtml'));
	if ($productRef === '') {
		setEventMessages($langs->trans('KreaTaxIecProductRefRequired'), null, 'errors');
		$error++;
	}

	$postedRates = array();
	foreach ($iabaRateSections as $rateConstants) {
		foreach ($rateConstants as $name => $default) {
			$rate = price2num(GETPOST($name, 'restricthtml'), 'MU');
			if ($rate < 0) {
				setEventMessages($langs->trans('KreaTaxIabaInvalidRate', $langs->trans($name)), null, 'errors');
				$error++;
				continue;
			}
			$postedRates[$name] = number_format((float) $rate, 2, '.', '');
		}
	}

	if (!$error) {
		$db->begin();

		$result = dolibarr_set_const($db, 'KREATAX_IEC_PRODUCT_REF', $productRef, 'chaine', 0, '', $conf->entity);
		if ($result <= 0) {
			setEventMessages($db->lasterror(), null, 'errors');
			$error++;
		}

		foreach ($postedRates as $name => $rate) {
			$result = dolibarr_set_const($db, $name, $rate, 'chaine', 0, '', $conf->entity);
			if ($result <= 0) {
				setEventMessages($db->lasterror(), null, 'errors');
				$error++;
			}
		}

		foreach ($iecConstants as $name => $default) {
			$result = dolibarr_set_const($db, $name, GETPOSTINT($name), 'chaine', 0, '', $conf->entity);
			if ($result <= 0) {
				setEventMessages($db->lasterror(), null, 'errors');
				$error++;
			}
		}

		if ($error) {
			$db->rollback();
		} else {
			$db->commit();
			setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
		}
	}
}

llxHeader('', $langs->trans('KreaTaxIec'));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('KreaTaxIec'), $linkback, 'title_setup');

$head = kreataxAdminPrepareHead();
print dol_get_fiche_head($head, 'iaba', $langs->trans('ModuleKreaTaxName'), -1, '');

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
print '<tr class="oddeven"><td>'.kreataxAdminHelpLabel($form, $langs, 'KREATAX_IEC_ENABLED').'</td><td>';
if ($iecEnabled) {
	print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=disable_iec&token='.newToken().'">'.img_picto($langs->trans('Enabled'), 'switch_on').'</a>';
} else {
	print '<a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=enable_iec&token='.newToken().'">'.img_picto($langs->trans('Disabled'), 'switch_off').'</a>';
}
print '</td></tr>';
print '</table>';

if ($iecEnabled) {
	print info_admin($langs->trans('KreaTaxIecSetupHelp'));
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="update">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
	print '<tr class="oddeven"><td>'.kreataxAdminHelpLabel($form, $langs, 'KREATAX_IEC_PRODUCT_REF').'</td><td><input class="flat minwidth200" name="KREATAX_IEC_PRODUCT_REF" value="'.dol_escape_htmltag(getDolGlobalString('KREATAX_IEC_PRODUCT_REF', 'IABA')).'"></td></tr>';
	foreach ($iecConstants as $name => $default) {
		print '<tr class="oddeven"><td>'.kreataxAdminHelpLabel($form, $langs, $name).'</td><td>';
		print $form->selectyesno($name, getDolGlobalInt($name, $default), 1);
		print '</td></tr>';
	}
	foreach ($iabaRateSections as $sectionLabel => $rateConstants) {
		print '<tr class="liste_titre"><td colspan="2">'.kreataxAdminHelpLabel($form, $langs, $sectionLabel).'</td></tr>';
		foreach ($rateConstants as $name => $default) {
			$rateValue = number_format((float) price2num(getDolGlobalString($name, $default), 'MU'), 2, '.', '');
			print '<tr class="oddeven"><td>'.kreataxAdminHelpLabel($form, $langs, $name).'</td><td><input class="flat maxwidth75 right" name="'.$name.'" value="'.dol_escape_htmltag($rateValue).'"></td></tr>';
		}
	}
	print '</table>';
	print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
	print '</form>';
} else {
	print info_admin($langs->trans('KreaTaxIecDisabled'));
}

print dol_get_fiche_end();
llxFooter();
$db->close();
