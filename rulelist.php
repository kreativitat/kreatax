<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/rulelist.php
 * \ingroup kreatax
 * \brief   Withholding rule list.
 */

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) $res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
if (!$res && file_exists('../main.inc.php')) $res = @include '../main.inc.php';
if (!$res && file_exists('../../main.inc.php')) $res = @include '../../main.inc.php';
if (!$res) die('Include of main fails');

require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxrule.class.php';

$langs->loadLangs(array('kreatax@kreatax'));

if (!$user->hasRight('kreatax', 'withholding', 'read')) {
	accessforbidden();
}
if (getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
	accessforbidden($langs->trans('KreaTaxRetentionDisabled'));
}

$canWrite = $user->hasRight('kreatax', 'withholding', 'write') || $user->hasRight('kreatax', 'setup', 'admin');
$ruleDao = new KreaTaxRule($db);
$rules = $ruleDao->fetchAll();

llxHeader('', $langs->trans('KreaTaxRules'));
print load_fiche_titre($langs->trans('KreaTaxRules'), $canWrite ? '<a class="button" href="'.dol_buildpath('/custom/kreatax/rulecard.php?action=create', 1).'">'.$langs->trans('New').'</a>' : '', 'fa-percent');

print '<div class="div-table-responsive">';
print '<table class="tagtable liste">';
print '<tr class="liste_titre">';
print '<th>'.$langs->trans('Code').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('KreaTaxTaxType').'</th><th>'.$langs->trans('KreaTaxWithholdingCategory').'</th>';
print '<th class="right">'.$langs->trans('KreaTaxRate').'</th><th class="right">'.$langs->trans('KreaTaxBasePercent').'</th><th>'.$langs->trans('KreaTaxAutoApply').'</th><th>'.$langs->trans('KreaTaxPriority').'</th><th>'.$langs->trans('Status').'</th><th>&nbsp;</th>';
print '</tr>';
foreach ($rules as $rule) {
	print '<tr class="oddeven">';
	print '<td>'.dol_escape_htmltag($rule->code).'</td>';
	print '<td>'.dol_escape_htmltag($rule->label).'</td>';
	print '<td>'.dol_escape_htmltag($rule->tax_type).'</td>';
	print '<td>'.dol_escape_htmltag($rule->applies_to_product_category).'</td>';
	print '<td class="right">'.price($rule->rate).'%</td>';
	print '<td class="right">'.price($rule->base_percent).'%</td>';
	print '<td>'.yn($rule->auto_apply).'</td>';
	print '<td>'.((int) $rule->priority).'</td>';
	print '<td>'.yn($rule->active).'</td>';
	print '<td class="right"><a class="button small" href="'.dol_buildpath('/custom/kreatax/rulecard.php?id='.(int) $rule->id, 1).'">'.$langs->trans('View').'</a></td>';
	print '</tr>';
}
print '</table></div>';

llxFooter();
$db->close();
