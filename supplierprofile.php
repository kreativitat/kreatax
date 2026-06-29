<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/supplierprofile.php
 * \ingroup kreatax
 * \brief   Supplier withholding profile card.
 */

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) $res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
if (!$res && file_exists('../main.inc.php')) $res = @include '../main.inc.php';
if (!$res && file_exists('../../main.inc.php')) $res = @include '../../main.inc.php';
if (!$res) die('Include of main fails');

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxsupplierprofile.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxrule.class.php';

$langs->loadLangs(array('kreatax@kreatax', 'companies'));

if (!$user->hasRight('kreatax', 'withholding', 'read')) {
	accessforbidden();
}
if (getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
	accessforbidden($langs->trans('KreaTaxRetentionDisabled'));
}

$fkSoc = GETPOSTINT('fk_soc') ?: GETPOSTINT('socid');
$action = GETPOST('action', 'aZ09');
$token = GETPOST('token', 'alpha');
$canWrite = $user->hasRight('kreatax', 'supplierprofile', 'write') || $user->hasRight('kreatax', 'setup', 'admin');
$form = new Form($db);

if ($fkSoc <= 0) {
	accessforbidden($langs->trans('KreaTaxSupplierIdRequired'));
}

$thirdparty = new Societe($db);
if ($thirdparty->fetch($fkSoc) <= 0) {
	accessforbidden($langs->trans('KreaTaxSupplierNotFound'));
}

$profile = new KreaTaxSupplierProfile($db);
$profileResult = $profile->fetchBySoc($fkSoc);
if ($profileResult <= 0) {
	$profile->fk_soc = $fkSoc;
	$profile->withholding_enabled = 0;
	$profile->taxpayer_type = 'IRS_INDIVIDUAL';
	$profile->default_tax_type = 'IRS';
	$profile->has_dispensation = 0;
	$profile->article_101b_small_taxpayer = 0;
	$profile->article_53_civa_declaration = 0;
	$profile->force_withholding = 0;
	$profile->active = 1;
}

function kreatax_supplier_profile_rule_options($db)
{
	$options = array(0 => '');
	$ruleDao = new KreaTaxRule($db);
	foreach ($ruleDao->listActive() as $rule) {
		$options[(int) $rule->id] = $rule->code.' - '.$rule->label;
	}
	return $options;
}

if ($action === 'save') {
	if (!$canWrite) {
		accessforbidden();
	}
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}

	$profile->fk_soc = $fkSoc;
	$profile->withholding_enabled = GETPOSTINT('withholding_enabled');
	$profile->taxpayer_type = GETPOST('taxpayer_type', 'alphanohtml');
	$profile->default_tax_type = GETPOST('default_tax_type', 'alphanohtml');
	$profile->fk_default_rule = GETPOSTINT('fk_default_rule');
	$profile->has_dispensation = GETPOSTINT('has_dispensation');
	$profile->dispensation_reason = GETPOST('dispensation_reason', 'alphanohtml');
	$profile->dispensation_legal_reference = GETPOST('dispensation_legal_reference', 'restricthtml');
	$profile->dispensation_valid_from = GETPOST('dispensation_valid_from', 'alpha') ?: null;
	$profile->dispensation_valid_to = GETPOST('dispensation_valid_to', 'alpha') ?: null;
	$profile->article_101b_small_taxpayer = GETPOSTINT('article_101b_small_taxpayer');
	$profile->article_53_civa_declaration = GETPOSTINT('article_53_civa_declaration');
	$profile->force_withholding = GETPOSTINT('force_withholding');
	$profile->notes = GETPOST('notes', 'restricthtml');
	$profile->active = GETPOSTINT('active');

	if ($profile->createOrUpdate($user) > 0) {
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
		$profile->fetchBySoc($fkSoc);
	} else {
		setEventMessages($profile->error, $profile->errors, 'errors');
	}
}

llxHeader('', $langs->trans('KreaTaxSupplierProfile'));

$linkback = '<a href="'.DOL_URL_ROOT.'/societe/card.php?socid='.(int) $fkSoc.'">'.$langs->trans('BackToList').'</a>';
print load_fiche_titre($langs->trans('KreaTaxSupplierProfile').' - '.dol_escape_htmltag($thirdparty->name), $linkback, 'fa-percent');

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'?fk_soc='.(int) $fkSoc.'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save">';
print '<table class="border centpercent tableforfield">';
print '<tr><td class="titlefield">'.$langs->trans('KreaTaxProfileActive').'</td><td>'.$form->selectyesno('active', $profile->active, 1, !$canWrite).'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxSupplierWithholdingEnabled').'</td><td>'.$form->selectyesno('withholding_enabled', $profile->withholding_enabled, 1, !$canWrite).'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxTaxpayerType').'</td><td>'.$form->selectarray('taxpayer_type', array_combine(KreaTaxSupplierProfile::taxpayerTypes(), KreaTaxSupplierProfile::taxpayerTypes()), $profile->taxpayer_type, 0, 0, 0, '', 0, 0, 0, '', 'minwidth300').'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxDefaultTaxType').'</td><td>'.$form->selectarray('default_tax_type', array('' => '', 'IRS' => 'IRS', 'IRC' => 'IRC'), $profile->default_tax_type, 0, 0, 0, '', 0, 0, 0, '', 'minwidth100').'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxDefaultRule').'</td><td>'.$form->selectarray('fk_default_rule', kreatax_supplier_profile_rule_options($db), $profile->fk_default_rule, 0, 0, 0, '', 0, 0, 0, '', 'minwidth500').'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxHasDispensation').'</td><td>'.$form->selectyesno('has_dispensation', $profile->has_dispensation, 1, !$canWrite).'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxDispensationReason').'</td><td><input class="flat minwidth300" name="dispensation_reason" value="'.dol_escape_htmltag($profile->dispensation_reason).'"'.($canWrite ? '' : ' disabled').'></td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxDispensationLegalReference').'</td><td><input class="flat minwidth500" name="dispensation_legal_reference" value="'.dol_escape_htmltag($profile->dispensation_legal_reference).'"'.($canWrite ? '' : ' disabled').'></td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxDispensationValidFrom').'</td><td><input class="flat" type="date" name="dispensation_valid_from" value="'.dol_escape_htmltag($profile->dispensation_valid_from).'"'.($canWrite ? '' : ' disabled').'></td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxDispensationValidTo').'</td><td><input class="flat" type="date" name="dispensation_valid_to" value="'.dol_escape_htmltag($profile->dispensation_valid_to).'"'.($canWrite ? '' : ' disabled').'></td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxArticle101BSmallTaxpayer').'</td><td>'.$form->selectyesno('article_101b_small_taxpayer', $profile->article_101b_small_taxpayer, 1, !$canWrite).'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxArticle53CivaDeclaration').'</td><td>'.$form->selectyesno('article_53_civa_declaration', $profile->article_53_civa_declaration, 1, !$canWrite).'</td></tr>';
print '<tr><td>'.$langs->trans('KreaTaxForceWithholding').'</td><td>'.$form->selectyesno('force_withholding', $profile->force_withholding, 1, !$canWrite).'</td></tr>';
print '<tr><td>'.$langs->trans('Note').'</td><td><textarea class="flat centpercent" name="notes"'.($canWrite ? '' : ' disabled').'>'.dol_escape_htmltag($profile->notes).'</textarea></td></tr>';
print '</table>';
if ($canWrite) {
	print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
}
print '</form>';

llxFooter();
$db->close();
