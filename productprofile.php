<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/productprofile.php
 * \ingroup kreatax
 * \brief   Product/service withholding profile card.
 */

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) $res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
if (!$res && file_exists('../main.inc.php')) $res = @include '../main.inc.php';
if (!$res && file_exists('../../main.inc.php')) $res = @include '../../main.inc.php';
if (!$res) die('Include of main fails');

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxproductprofile.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxrule.class.php';

$langs->loadLangs(array('kreatax@kreatax', 'products'));

if (!$user->hasRight('kreatax', 'withholding', 'read')) {
	accessforbidden();
}
if (getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
	accessforbidden($langs->trans('KreaTaxRetentionDisabled'));
}

$fkProduct = GETPOSTINT('fk_product') ?: GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');
$token = GETPOST('token', 'alpha');
$canWrite = $user->hasRight('kreatax', 'productprofile', 'write') || $user->hasRight('kreatax', 'setup', 'admin');
$form = new Form($db);

if ($fkProduct <= 0) {
	accessforbidden('Product/service id is required');
}

$product = new Product($db);
if ($product->fetch($fkProduct) <= 0) {
	accessforbidden('Product/service not found');
}

$profile = new KreaTaxProductProfile($db);
$profileResult = $profile->fetchByProduct($fkProduct);
if ($profileResult <= 0) {
	$profile->fk_product = $fkProduct;
	$profile->withholding_applicable = 0;
	$profile->withholding_category = 'NONE';
	$profile->taxable_base_percent = 100;
	$profile->active = 1;
}

if ($action === 'save') {
	if (!$canWrite) {
		accessforbidden();
	}
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden('Bad token');
	}

	$profile->fk_product = $fkProduct;
	$profile->withholding_applicable = GETPOSTINT('withholding_applicable');
	$profile->withholding_category = GETPOST('withholding_category', 'alphanohtml');
	$profile->fk_default_rule = GETPOSTINT('fk_default_rule');
	$profile->taxable_base_percent = price2num(GETPOST('taxable_base_percent', 'alphanohtml'), 'MU');
	$profile->notes = GETPOST('notes', 'restricthtml');
	$profile->active = GETPOSTINT('active');

	if ($profile->createOrUpdate($user) > 0) {
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
		$profile->fetchByProduct($fkProduct);
	} else {
		setEventMessages($profile->error, $profile->errors, 'errors');
	}
}

function kreatax_rule_options_for_product_profile($db)
{
	$options = array(0 => '');
	$ruleDao = new KreaTaxRule($db);
	foreach ($ruleDao->listActive() as $rule) {
		$options[(int) $rule->id] = $rule->code.' - '.$rule->label;
	}
	return $options;
}

llxHeader('', $langs->trans('KreaTaxProductProfile'));

$linkback = '<a href="'.DOL_URL_ROOT.'/product/card.php?id='.(int) $fkProduct.'">'.$langs->trans('BackToList').'</a>';
print load_fiche_titre($langs->trans('KreaTaxProductProfile').' - '.dol_escape_htmltag($product->ref), $linkback, 'fa-percent');

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'?fk_product='.(int) $fkProduct.'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save">';
print '<table class="border centpercent tableforfield">';
print '<tr><td>'.$langs->trans('KreaTaxProfileActive').'</td><td>'.$form->selectyesno('active', $profile->active, 1, !$canWrite).'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxProductWithholdingApplicable').'</td><td>'.$form->selectyesno('withholding_applicable', $profile->withholding_applicable, 1, !$canWrite).'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxWithholdingCategory').'</td><td>'.$form->selectarray('withholding_category', array_combine(KreaTaxProductProfile::withholdingCategories(), KreaTaxProductProfile::withholdingCategories()), $profile->withholding_category, 0, 0, 0, '', 0, 0, 0, '', 'minwidth500').'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxDefaultRule').'</td><td>'.$form->selectarray('fk_default_rule', kreatax_rule_options_for_product_profile($db), $profile->fk_default_rule, 0, 0, 0, '', 0, 0, 0, '', 'minwidth500').'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxTaxableBasePercent').'</td><td><input class="flat maxwidth75" name="taxable_base_percent" value="'.dol_escape_htmltag(price($profile->taxable_base_percent)).'"'.($canWrite ? '' : ' disabled').'> %</td></tr>';
print '<tr><td>'.$langs->trans('Note').'</td><td><textarea class="flat centpercent" name="notes"'.($canWrite ? '' : ' disabled').'>'.dol_escape_htmltag($profile->notes).'</textarea></td></tr>';
print '</table>';
if ($canWrite) {
	print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
}
print '</form>';

llxFooter();
$db->close();
