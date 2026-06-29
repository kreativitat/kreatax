<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/list.php
 * \ingroup kreatax
 * \brief   KreaTax withholding list.
 */

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) $res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
if (!$res && file_exists('../main.inc.php')) $res = @include '../main.inc.php';
if (!$res && file_exists('../../main.inc.php')) $res = @include '../../main.inc.php';
if (!$res) die('Include of main fails');

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxsupplierinvoice.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxretentionsettlement.class.php';

$langs->loadLangs(array('kreatax@kreatax', 'bills', 'companies'));

if (!$user->hasRight('kreatax', 'withholding', 'read')) {
	accessforbidden();
}
if (getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
	accessforbidden($langs->trans('KreaTaxRetentionDisabled'));
}

$form = new Form($db);
$searchSocid = GETPOSTINT('search_socid');
$searchTaxType = strtoupper(GETPOST('search_tax_type', 'alphanohtml'));
$searchStatus = strtoupper(GETPOST('search_calculation_status', 'alphanohtml'));
$searchAccounting = GETPOST('search_accounting_generated', 'alpha');
$searchSettlementStatus = GETPOST('search_settlement_status', 'alphanohtml');
$searchDispensation = GETPOST('search_dispensation', 'alpha');
$searchPendingReview = GETPOSTINT('search_pending_review');
$dateStart = GETPOST('date_start', 'alpha');
$dateEnd = GETPOST('date_end', 'alpha');

llxHeader('', $langs->trans('KreaTaxWithholdings'));
print load_fiche_titre($langs->trans('KreaTaxWithholdings'), '', 'fa-percent');

print '<form method="GET" action="'.$_SERVER['PHP_SELF'].'">';
print '<div class="fichecenter">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td colspan="6">'.$langs->trans('Filters').'</td></tr>';
print '<tr class="oddeven">';
print '<td>'.$langs->trans('Company').'</td><td>'.$form->select_company($searchSocid, 'search_socid', '', 1, 0, 0, array(), 0, 'minwidth200').'</td>';
print '<td>'.$langs->trans('DateStart').'</td><td><input class="flat" type="date" name="date_start" value="'.dol_escape_htmltag($dateStart).'"></td>';
print '<td>'.$langs->trans('DateEnd').'</td><td><input class="flat" type="date" name="date_end" value="'.dol_escape_htmltag($dateEnd).'"></td>';
print '</tr>';
print '<tr class="oddeven">';
print '<td>'.$langs->trans('KreaTaxTaxType').'</td><td>'.$form->selectarray('search_tax_type', array('' => '', 'IRS' => 'IRS', 'IRC' => 'IRC', 'MIXED' => 'MIXED', 'NONE' => 'NONE'), $searchTaxType).'</td>';
$statusOptions = array('' => '');
foreach (KreaTaxSupplierInvoice::calculationStatuses() as $statusCode) {
	$statusOptions[$statusCode] = $statusCode;
}
print '<td>'.$langs->trans('KreaTaxCalculationStatus').'</td><td>'.$form->selectarray('search_calculation_status', $statusOptions, $searchStatus).'</td>';
print '<td>'.$langs->trans('KreaTaxAccountingGenerated').'</td><td>'.$form->selectarray('search_accounting_generated', array('' => '', '1' => $langs->trans('Yes'), '0' => $langs->trans('No')), $searchAccounting).'</td>';
print '</tr>';
print '<tr class="oddeven">';
$settlementStatusOptions = array('' => '', 'none' => $langs->trans('KreaTaxSettlementPending'));
foreach (KreaTaxRetentionSettlement::statuses() as $settlementStatusCode) {
	$settlementStatusOptions[$settlementStatusCode] = $settlementStatusCode;
}
print '<td>'.$langs->trans('KreaTaxSettlementStatus').'</td><td>'.$form->selectarray('search_settlement_status', $settlementStatusOptions, $searchSettlementStatus).'</td>';
print '<td>'.$langs->trans('KreaTaxSupplierDispensed').'</td><td>'.$form->selectarray('search_dispensation', array('' => '', '1' => $langs->trans('Yes'), '0' => $langs->trans('No')), $searchDispensation).'</td>';
print '<td>'.$langs->trans('KreaTaxOnlyPendingReview').'</td><td>'.$form->selectyesno('search_pending_review', $searchPendingReview, 1).'</td>';
print '<td class="right"><input type="submit" class="button" value="'.$langs->trans('Search').'"></td>';
print '</tr>';
print '</table></div>';
print '</form>';

$sql = "SELECT k.rowid, k.document_type, k.fk_facture_fourn, k.fk_facture, k.fk_soc, k.tax_type, k.total_eligible_ht, k.total_taxable_base, k.total_withholding, k.net_payable, k.amount, k.source, k.status, k.calculation_status, k.supplier_dispensation_snapshot,";
$sql .= " COALESCE(ff.ref, fc.ref) as invoice_ref, COALESCE(ff.datef, fc.datef) as invoice_date, COALESCE(ff.total_ttc, fc.total_ttc) as total_ttc, s.nom as company_name, s.tva_intra,";
$sql .= " rs.rowid as settlement_id, rs.status as settlement_status, rs.bookkeeping_generated, rs.amount as settlement_amount";
$sql .= " FROM ".MAIN_DB_PREFIX."kreatax_supplier_invoice as k";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."facture_fourn as ff ON ff.rowid = k.fk_facture_fourn AND k.document_type = 'supplier_invoice'";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."facture as fc ON fc.rowid = k.fk_facture AND k.document_type = 'customer_invoice'";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe as s ON s.rowid = k.fk_soc";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."kreatax_retention_settlement as rs ON rs.fk_kreatax_supplier_invoice = k.rowid AND rs.entity = k.entity";
$sql .= " WHERE k.entity = ".((int) $conf->entity);
if ($searchSocid > 0) {
	$sql .= " AND k.fk_soc = ".((int) $searchSocid);
}
if ($searchTaxType !== '') {
	$sql .= " AND k.tax_type = '".$db->escape($searchTaxType)."'";
}
if ($searchStatus !== '') {
	$sql .= " AND k.calculation_status = '".$db->escape($searchStatus)."'";
}
if ($searchAccounting !== '') {
	$sql .= ((int) $searchAccounting === 1) ? " AND rs.bookkeeping_generated = 1" : " AND (rs.bookkeeping_generated IS NULL OR rs.bookkeeping_generated = 0)";
}
if ($searchSettlementStatus !== '') {
	if ($searchSettlementStatus === 'none') {
		$sql .= " AND rs.rowid IS NULL";
	} else {
		$sql .= " AND rs.status = '".$db->escape($searchSettlementStatus)."'";
	}
}
if ($searchDispensation !== '') {
	$sql .= " AND k.supplier_dispensation_snapshot = ".((int) $searchDispensation);
}
if ($searchPendingReview) {
	$sql .= " AND k.calculation_status IN ('PENDING_LINES', 'NO_SUPPLIER_PROFILE', 'MISSING_RULE', 'ERROR')";
}
if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $dateStart)) {
	$sql .= " AND COALESCE(ff.datef, fc.datef) >= '".$db->escape($dateStart)."'";
}
if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $dateEnd)) {
	$sql .= " AND COALESCE(ff.datef, fc.datef) <= '".$db->escape($dateEnd)."'";
}
$sql .= " ORDER BY k.rowid DESC";

$resql = $db->query($sql);
if (!$resql) {
	setEventMessages($db->lasterror(), null, 'errors');
} else {
	print '<div class="div-table-responsive">';
	print '<table class="tagtable liste">';
	print '<tr class="liste_titre">';
	print '<th>'.$langs->trans('Company').'</th><th>'.$langs->trans('KreaTaxSupplierNIF').'</th><th>'.$langs->trans('Bill').'</th><th>'.$langs->trans('Date').'</th>';
	print '<th>'.$langs->trans('KreaTaxTaxType').'</th><th>'.$langs->trans('KreaTaxCalculationStatus').'</th><th class="right">'.$langs->trans('KreaTaxEligibleHT').'</th><th class="right">'.$langs->trans('KreaTaxTaxableBase').'</th><th class="right">'.$langs->trans('KreaTaxWithheldAmount').'</th><th class="right">'.$langs->trans('KreaTaxNetPayable').'</th>';
	print '<th>'.$langs->trans('KreaTaxSettlementStatus').'</th><th>'.$langs->trans('KreaTaxSupplierDispensed').'</th><th>'.$langs->trans('KreaTaxAccountingGenerated').'</th><th>&nbsp;</th>';
	print '</tr>';
	while ($obj = $db->fetch_object($resql)) {
		print '<tr class="oddeven">';
		$invoiceLink = ((string) $obj->document_type === KreaTaxSupplierInvoice::DOCUMENT_TYPE_CUSTOMER)
			? DOL_URL_ROOT.'/compta/facture/card.php?facid='.(int) $obj->fk_facture
			: DOL_URL_ROOT.'/fourn/facture/card.php?facid='.(int) $obj->fk_facture_fourn;
		print '<td>'.dol_escape_htmltag($obj->company_name).'</td>';
		print '<td>'.dol_escape_htmltag($obj->tva_intra).'</td>';
		print '<td><a href="'.$invoiceLink.'">'.dol_escape_htmltag($obj->invoice_ref).'</a></td>';
		print '<td>'.dol_print_date($db->jdate($obj->invoice_date), 'day').'</td>';
		print '<td>'.dol_escape_htmltag($obj->tax_type).'</td>';
		print '<td>'.dol_escape_htmltag($obj->calculation_status).'</td>';
		print '<td class="right">'.price($obj->total_eligible_ht).'</td>';
		print '<td class="right">'.price($obj->total_taxable_base).'</td>';
		print '<td class="right">'.price($obj->amount).'</td>';
		print '<td class="right">'.price($obj->net_payable).'</td>';
		print '<td>'.dol_escape_htmltag(!empty($obj->settlement_status) ? $obj->settlement_status : $langs->trans('KreaTaxSettlementPending')).'</td>';
		print '<td>'.yn($obj->supplier_dispensation_snapshot).'</td>';
		print '<td>'.yn($obj->bookkeeping_generated).'</td>';
		print '<td class="right"><a class="button small" href="'.dol_buildpath('/custom/kreatax/card.php?id='.(int) $obj->rowid, 1).'">'.$langs->trans('View').'</a></td>';
		print '</tr>';
	}
	print '</table></div>';
}

llxFooter();
$db->close();
