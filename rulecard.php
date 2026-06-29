<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/rulecard.php
 * \ingroup kreatax
 * \brief   Withholding rule card.
 */

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) $res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
if (!$res && file_exists('../main.inc.php')) $res = @include '../main.inc.php';
if (!$res && file_exists('../../main.inc.php')) $res = @include '../../main.inc.php';
if (!$res) die('Include of main fails');

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxrule.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxsupplierprofile.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxproductprofile.class.php';

$langs->loadLangs(array('kreatax@kreatax'));

if (!$user->hasRight('kreatax', 'withholding', 'read')) {
	accessforbidden();
}
if (getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
	accessforbidden($langs->trans('KreaTaxRetentionDisabled'));
}

$id = GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');
$token = GETPOST('token', 'alpha');
$canWrite = $user->hasRight('kreatax', 'withholding', 'write') || $user->hasRight('kreatax', 'setup', 'admin');
$form = new Form($db);
$object = new KreaTaxRule($db);

if ($id > 0) {
	$object->fetch($id);
} else {
	$object->tax_type = 'IRS';
	$object->base_percent = 100;
	$object->allow_below_threshold_dispense = 1;
	$object->active = 1;
	$object->priority = 100;
}

if ($action === 'save') {
	if (!$canWrite) {
		accessforbidden();
	}
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}

	$object->code = GETPOST('code', 'alphanohtml');
	$object->label = GETPOST('label', 'restricthtml');
	$object->tax_type = GETPOST('tax_type', 'alphanohtml');
	$object->income_category = GETPOST('income_category', 'alphanohtml');
	$object->applies_to_taxpayer_type = GETPOST('applies_to_taxpayer_type', 'alphanohtml');
	$object->applies_to_product_category = GETPOST('applies_to_product_category', 'alphanohtml');
	$object->rate = price2num(GETPOST('rate', 'alphanohtml'), 'MU');
	$object->base_percent = price2num(GETPOST('base_percent', 'alphanohtml'), 'MU');
	$object->legal_reference = GETPOST('legal_reference', 'restricthtml');
	$object->is_final_withholding = GETPOSTINT('is_final_withholding');
	$object->allow_below_threshold_dispense = GETPOSTINT('allow_below_threshold_dispense');
	$object->active = GETPOSTINT('active');
	$object->auto_apply = GETPOSTINT('auto_apply');
	$object->priority = GETPOSTINT('priority');

	$result = empty($object->id) ? $object->create($user) : $object->update($user);
	if ($result > 0) {
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
		if (empty($id)) {
			header('Location: '.dol_buildpath('/custom/kreatax/rulecard.php?id='.(int) $object->id, 1));
			exit;
		}
		$object->fetch((int) $object->id);
	} else {
		setEventMessages($object->error, $object->errors, 'errors');
	}
}

function kreatax_select_options_from_values($values)
{
	$options = array('' => '');
	foreach ($values as $value) {
		$options[$value] = $value;
	}
	return $options;
}

llxHeader('', $langs->trans('KreaTaxRule'));

$linkback = '<a href="'.dol_buildpath('/custom/kreatax/rulelist.php', 1).'">'.$langs->trans('BackToList').'</a>';
print load_fiche_titre($langs->trans('KreaTaxRule'), $linkback, 'fa-percent');

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].($object->id ? '?id='.(int) $object->id : '').'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save">';
print '<table class="border centpercent tableforfield">';
print '<tr><td>'.$langs->trans('Code').'</td><td><input class="flat minwidth300" name="code" value="'.dol_escape_htmltag($object->code).'"></td></tr>';
print '<tr><td>'.$langs->trans('Label').'</td><td><input class="flat minwidth500" name="label" value="'.dol_escape_htmltag($object->label).'"></td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxTaxType').'</td><td>'.$form->selectarray('tax_type', array('IRS' => 'IRS', 'IRC' => 'IRC'), $object->tax_type, 0, 0, 0, '', 0, 0, 0, '', 'minwidth100').'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxIncomeCategory').'</td><td>'.$form->selectarray('income_category', kreatax_select_options_from_values(KreaTaxProductProfile::withholdingCategories()), $object->income_category, 0, 0, 0, '', 0, 0, 0, '', 'minwidth500').'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxAppliesToTaxpayerType').'</td><td>'.$form->selectarray('applies_to_taxpayer_type', kreatax_select_options_from_values(KreaTaxSupplierProfile::taxpayerTypes()), $object->applies_to_taxpayer_type, 0, 0, 0, '', 0, 0, 0, '', 'minwidth300').'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxAppliesToProductCategory').'</td><td>'.$form->selectarray('applies_to_product_category', kreatax_select_options_from_values(KreaTaxProductProfile::withholdingCategories()), $object->applies_to_product_category, 0, 0, 0, '', 0, 0, 0, '', 'minwidth500').'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxRate').'</td><td><input class="flat maxwidth75" name="rate" value="'.dol_escape_htmltag(price($object->rate)).'"> %</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxBasePercent').'</td><td><input class="flat maxwidth75" name="base_percent" value="'.dol_escape_htmltag(price($object->base_percent)).'"> %</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxLegalReference').'</td><td><input class="flat minwidth500" name="legal_reference" value="'.dol_escape_htmltag($object->legal_reference).'"></td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxFinalWithholding').'</td><td>'.$form->selectyesno('is_final_withholding', $object->is_final_withholding, 1).'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxAllowBelowThresholdDispense').'</td><td>'.$form->selectyesno('allow_below_threshold_dispense', $object->allow_below_threshold_dispense, 1).'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxAutoApply').'</td><td>'.$form->selectyesno('auto_apply', $object->auto_apply, 1).'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxPriority').'</td><td><input class="flat maxwidth75" name="priority" value="'.((int) $object->priority).'"></td></tr>';
print '<tr><td>'.$langs->trans('Status').'</td><td>'.$form->selectyesno('active', $object->active, 1).'</td></tr>';
print '</table>';
if ($canWrite) {
	print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
}
print '</form>';

llxFooter();
$db->close();
