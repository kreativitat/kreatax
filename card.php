<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/card.php
 * \ingroup kreatax
 * \brief   KreaTax withholding card.
 */

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) $res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
if (!$res && file_exists('../main.inc.php')) $res = @include '../main.inc.php';
if (!$res && file_exists('../../main.inc.php')) $res = @include '../../main.inc.php';
if (!$res) die('Include of main fails');

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/fourn.lib.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxsupplierinvoice.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxaccounting.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxretentionsettlement.class.php';

$langs->loadLangs(array('kreatax@kreatax', 'bills'));

if (!$user->hasRight('kreatax', 'withholding', 'read')) {
	accessforbidden();
}
if (getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
	accessforbidden($langs->trans('KreaTaxRetentionDisabled'));
}

$id = GETPOSTINT('id');
$fkFactureFourn = GETPOSTINT('fk_facture_fourn');
$fkFacture = GETPOSTINT('fk_facture');
$action = GETPOST('action', 'aZ09');
$token = GETPOST('token', 'alpha');
$form = new Form($db);
$object = new KreaTaxSupplierInvoice($db);
$canWrite = $user->hasRight('kreatax', 'withholding', 'write');
$canManualOverride = $user->hasRight('kreatax', 'withholding', 'manualoverride');
$canCreateSettlement = $user->hasRight('kreatax', 'settlement', 'create') || $user->hasRight('kreatax', 'accounting', 'generate');
$canCancelSettlement = $user->hasRight('kreatax', 'settlement', 'cancel') || $user->hasRight('kreatax', 'withholding', 'delete');

if ($id > 0) {
	$object->fetch($id);
} elseif ($fkFactureFourn > 0) {
	$object->fetchBySupplierInvoice($fkFactureFourn);
} elseif ($fkFacture > 0) {
	$object->fetchByCustomerInvoice($fkFacture);
}
if (!empty($object->fk_facture_fourn)) {
	$fkFactureFourn = (int) $object->fk_facture_fourn;
}
if (!empty($object->fk_facture)) {
	$fkFacture = (int) $object->fk_facture;
}

$supplierInvoice = null;
if ($fkFactureFourn > 0) {
	restrictedArea($user, 'fournisseur', $fkFactureFourn, 'facture_fourn', 'facture');
	$supplierInvoice = new FactureFournisseur($db);
	if ($supplierInvoice->fetch($fkFactureFourn) <= 0) {
		accessforbidden($langs->trans('ErrorRecordNotFound'));
	}
	$supplierInvoice->fetch_thirdparty();
}

if (in_array($action, array('update', 'recalculate', 'generateaccounting', 'createsettlement', 'cancelsettlement', 'cancel'), true)) {
	if (empty($_SESSION['newtoken']) || $token !== $_SESSION['newtoken']) {
		accessforbidden($langs->trans('KreaTaxBadToken'));
	}
}

if ($action === 'update' && $canWrite) {
	$requestedManual = GETPOSTINT('amount_manually_overridden');
	if ($requestedManual && (!getDolGlobalInt('KREATAX_ALLOW_MANUAL_AMOUNT_OVERRIDE', 1) || !$canManualOverride)) {
		setEventMessages($langs->trans('KreaTaxManualOverrideDisabled'), null, 'errors');
	} else {
		$object->amount = price2num(GETPOST('amount', 'alphanohtml'), 'MT');
		$object->amount_manually_overridden = $requestedManual;
		$object->total_withholding = $object->amount;
		$object->net_payable = price2num((float) $object->total_invoice_ttc - (float) $object->amount, 'MT');
		$object->calculation_status = $requestedManual ? 'MANUAL_OVERRIDE' : $object->calculation_status;
		$object->legal_reference = GETPOST('legal_reference', 'restricthtml');
		$object->note = GETPOST('note', 'restricthtml');
		if ($object->update($user) > 0) {
			setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
		} else {
			setEventMessages($object->error, $object->errors, 'errors');
		}
	}
}

if ($action === 'recalculate' && $user->hasRight('kreatax', 'withholding', 'recalculate')) {
	if ($fkFacture > 0) {
		$invoice = new Facture($db);
		if ($invoice->fetch($fkFacture) > 0) {
			$result = $object->recalculateFromCustomerInvoice($invoice, $user, array('force' => 1));
			if ($result > 0) {
				$object->fetch((int) $result);
				setEventMessages($langs->trans('KreaTaxRecalculated'), null, 'mesgs');
			} else {
				setEventMessages($object->error, $object->errors, 'errors');
			}
		}
	} else {
		$invoice = new FactureFournisseur($db);
	}
	if ($fkFactureFourn > 0 && isset($invoice) && $invoice instanceof FactureFournisseur && $invoice->fetch($fkFactureFourn) > 0) {
		$result = $object->recalculateFromSupplierInvoice($invoice, $user, array('force' => 1));
		if ($result > 0) {
			$object->fetch((int) $result);
			setEventMessages($langs->trans('KreaTaxRecalculated'), null, 'mesgs');
		} else {
			setEventMessages($object->error, $object->errors, 'errors');
		}
	}
}

if ($action === 'generateaccounting' && $user->hasRight('kreatax', 'accounting', 'generate')) {
	$invoice = new FactureFournisseur($db);
	if ($object->document_type === KreaTaxSupplierInvoice::DOCUMENT_TYPE_SUPPLIER && $invoice->fetch((int) $object->fk_facture_fourn) > 0) {
		$invoice->fetch_thirdparty();
		$accounting = new KreaTaxAccounting($db);
		$result = $accounting->generateForSupplierInvoice($invoice, $object, $user);
		if ($result > 0) {
			$object->fetch((int) $object->id);
			setEventMessages($langs->trans('KreaTaxAccountingGenerated'), null, 'mesgs');
		} else {
			setEventMessages('', $accounting->errors, 'errors');
		}
	}
}

if ($action === 'createsettlement' && $canCreateSettlement) {
	$invoice = new FactureFournisseur($db);
	if ($object->document_type === KreaTaxSupplierInvoice::DOCUMENT_TYPE_SUPPLIER && $invoice->fetch((int) $object->fk_facture_fourn) > 0) {
		$invoice->fetch_thirdparty();
		$settlement = new KreaTaxRetentionSettlement($db);
		$result = $settlement->createSettlementForSupplierInvoice($invoice, $object, $user);
		if ($result > 0) {
			$settlement->closeSupplierInvoiceIfFullySettled($invoice, $object, $user);
			$object->fetch((int) $object->id);
			setEventMessages($langs->trans('KreaTaxRetentionSettlementCreated'), null, 'mesgs');
		} else {
			setEventMessages('', $settlement->errors, 'errors');
		}
	}
}

if ($action === 'cancelsettlement' && $canCancelSettlement) {
	$settlement = new KreaTaxRetentionSettlement($db);
	if ($settlement->fetchByWithholding((int) $object->id) > 0) {
		$result = $settlement->cancelSafely($user);
		if ($result > 0) {
			setEventMessages($langs->trans('KreaTaxRetentionSettlementCanceled'), null, 'mesgs');
		} else {
			setEventMessages('', $settlement->errors, 'errors');
		}
	}
}

if ($action === 'cancel' && $user->hasRight('kreatax', 'withholding', 'delete')) {
	if ($object->cancelSafely($user) > 0) {
		header('Location: '.dol_buildpath('/custom/kreatax/list.php', 1));
		exit;
	}
	setEventMessages($object->error, $object->errors, 'errors');
}

$newToken = newToken();

$pageTitle = is_object($supplierInvoice) ? $supplierInvoice->ref.' - '.$langs->trans('KreaTaxWithholding') : $langs->trans('KreaTaxWithholding');
llxHeader('', $pageTitle, '', '', 0, 0, '', '', '', is_object($supplierInvoice) ? 'mod-fourn-facture page-card_kreatax' : 'mod-kreatax page-card');

if (is_object($supplierInvoice)) {
	$head = facturefourn_prepare_head($supplierInvoice);
	print dol_get_fiche_head($head, 'kreatax', $langs->trans('SupplierInvoice'), -1, $supplierInvoice->picto);

	$linkback = '<a href="'.DOL_URL_ROOT.'/fourn/facture/list.php?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';
	$morehtmlref = '<div class="refidno">';
	$morehtmlref .= $form->editfieldkey('RefSupplierBill', 'ref_supplier', $supplierInvoice->ref_supplier, $supplierInvoice, 0, 'string', '', 0, 1);
	$morehtmlref .= $form->editfieldval('RefSupplierBill', 'ref_supplier', $supplierInvoice->ref_supplier, $supplierInvoice, 0, 'string', '', null, null, '', 1);
	$morehtmlref .= '<br>'.$supplierInvoice->thirdparty->getNomUrl(1, 'supplier');
	if (!getDolGlobalString('MAIN_DISABLE_OTHER_LINK') && $supplierInvoice->thirdparty->id > 0) {
		$morehtmlref .= ' <div class="inline-block valignmiddle">(<a class="valignmiddle" href="'.DOL_URL_ROOT.'/fourn/facture/list.php?socid='.((int) $supplierInvoice->thirdparty->id).'&search_company='.urlencode($supplierInvoice->thirdparty->name).'">'.$langs->trans('OtherBills').'</a>)</div>';
	}
	$morehtmlref .= '</div>';

	$supplierInvoice->totalpaid = $supplierInvoice->getSommePaiement();
	dol_banner_tab($supplierInvoice, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);
	print '<div class="fichecenter">';
	print '<div class="underbanner clearboth"></div>';
} else {
	print load_fiche_titre($langs->trans('KreaTaxWithholding'), '<a href="'.dol_buildpath('/custom/kreatax/list.php', 1).'">'.$langs->trans('BackToList').'</a>', 'fa-percent');
}

if (empty($object->id)) {
	print '<div class="opacitymedium">'.$langs->trans('KreaTaxNoRecordYet').'</div>';
	if ($fkFactureFourn > 0 && $user->hasRight('kreatax', 'withholding', 'recalculate')) {
		print '<div class="tabsAction"><a class="butAction" href="'.$_SERVER['PHP_SELF'].'?fk_facture_fourn='.(int) $fkFactureFourn.'&action=recalculate&token='.$newToken.'">'.$langs->trans('KreaTaxCreateOrRecalculate').'</a></div>';
	} elseif ($fkFacture > 0 && $user->hasRight('kreatax', 'withholding', 'recalculate')) {
		print '<div class="tabsAction"><a class="butAction" href="'.$_SERVER['PHP_SELF'].'?fk_facture='.(int) $fkFacture.'&action=recalculate&token='.$newToken.'">'.$langs->trans('KreaTaxCreateOrRecalculate').'</a></div>';
	}
} else {
	$isCustomerInvoice = ($object->document_type === KreaTaxSupplierInvoice::DOCUMENT_TYPE_CUSTOMER);
	$invoiceUrl = $isCustomerInvoice ? DOL_URL_ROOT.'/compta/facture/card.php?facid='.(int) $object->fk_facture : DOL_URL_ROOT.'/fourn/facture/card.php?facid='.(int) $object->fk_facture_fourn;
	$invoiceId = $isCustomerInvoice ? (int) $object->fk_facture : (int) $object->fk_facture_fourn;
	print '<table class="border centpercent tableforfield">';
	print '<tr><td>'.$langs->trans('KreaTaxCalculationStatus').'</td><td>'.dol_escape_htmltag($object->calculation_status).'</td><td>'.$langs->trans('KreaTaxLifecycleStatus').'</td><td>'.$langs->trans(kreatax_status_label($object->status)).'</td></tr>';
	print '<tr><td>'.$langs->trans('Bill').'</td><td><a href="'.$invoiceUrl.'">'.$invoiceId.'</a></td><td>'.$langs->trans('KreaTaxTaxType').'</td><td>'.dol_escape_htmltag($object->tax_type).'</td></tr>';
	print '<tr><td>'.$langs->trans('KreaTaxSupplierWithholdingEnabled').'</td><td>'.yn($object->supplier_withholding_enabled_snapshot).'</td><td>'.$langs->trans('KreaTaxTaxpayerType').'</td><td>'.dol_escape_htmltag($object->supplier_taxpayer_type_snapshot).'</td></tr>';
	print '<tr><td>'.$langs->trans('KreaTaxSupplierDispensed').'</td><td>'.yn($object->supplier_dispensation_snapshot).'</td><td>'.$langs->trans('KreaTaxDispensationReason').'</td><td>'.dol_escape_htmltag($object->dispensation_reason_snapshot).'</td></tr>';
	print '<tr><td>'.$langs->trans('KreaTaxInvoiceHT').'</td><td>'.price($object->total_invoice_ht).'</td><td>'.$langs->trans('KreaTaxInvoiceVAT').'</td><td>'.price($object->total_invoice_tva).'</td></tr>';
	print '<tr><td>'.$langs->trans('KreaTaxInvoiceLegalTotal').'</td><td>'.price($object->total_invoice_ttc).'</td><td>'.$langs->trans('KreaTaxEligibleHT').'</td><td>'.price($object->total_eligible_ht).'</td></tr>';
	print '<tr><td>'.$langs->trans('KreaTaxTaxableBase').'</td><td>'.price($object->total_taxable_base).'</td><td>'.$langs->trans('KreaTaxWithheldAmount').'</td><td>'.price($object->amount).'</td></tr>';
	print '<tr><td>'.$langs->trans('KreaTaxNetPayable').'</td><td>'.price($object->net_payable).'</td><td>'.$langs->trans('KreaTaxMessage').'</td><td>'.dol_escape_htmltag($object->calculation_message).'</td></tr>';
	print '<tr><td>'.$langs->trans('KreaTaxLegalReference').'</td><td colspan="3">'.dol_escape_htmltag($object->legal_reference).'</td></tr>';
	print '</table>';

	$invoiceForSettlement = new FactureFournisseur($db);
	$settlement = new KreaTaxRetentionSettlement($db);
	$settlementResult = $settlement->fetchByWithholding((int) $object->id);
	if (!$isCustomerInvoice && $invoiceForSettlement->fetch((int) $object->fk_facture_fourn) > 0) {
		$expectedRealBankPayment = $settlement->expectedRealBankPayment($invoiceForSettlement, $object);
		$realPayments = $invoiceForSettlement->getSommePaiement();
		print '<br><table class="border centpercent tableforfield">';
		print '<tr class="liste_titre"><td colspan="4">'.$langs->trans('KreaTaxRetentionSettlement').'</td></tr>';
		print '<tr><td>'.$langs->trans('KreaTaxInvoiceLegalTotal').'</td><td>'.price($object->total_invoice_ttc).'</td><td>'.$langs->trans('KreaTaxWithheldAmount').'</td><td>'.price($object->amount).'</td></tr>';
		print '<tr><td>'.$langs->trans('KreaTaxExpectedRealBankPayment').'</td><td>'.price($expectedRealBankPayment).'</td><td>'.$langs->trans('KreaTaxRealBankPayments').'</td><td>'.price($realPayments).'</td></tr>';
		print '<tr><td>'.$langs->trans('KreaTaxRetentionSettlementAmount').'</td><td>'.price($object->amount).'</td><td>'.$langs->trans('KreaTaxSettlementStatus').'</td><td>'.($settlementResult > 0 ? dol_escape_htmltag($settlement->status) : $langs->trans('KreaTaxSettlementPending')).'</td></tr>';
		if ($settlementResult > 0) {
			print '<tr><td>'.$langs->trans('KreaTaxAccountingGenerated').'</td><td>'.yn($settlement->bookkeeping_generated).'</td><td>'.$langs->trans('KreaTaxLinkedRealPayment').'</td><td>'.(!empty($settlement->fk_real_paiementfourn) ? '<a href="'.DOL_URL_ROOT.'/fourn/paiement/card.php?id='.(int) $settlement->fk_real_paiementfourn.'">'.((int) $settlement->fk_real_paiementfourn).'</a>' : '').'</td></tr>';
		}
		print '</table>';
	}

	$lines = $object->fetchLineSnapshots();
	if (!empty($lines)) {
		print '<br><div class="div-table-responsive"><table class="tagtable liste centpercent">';
		print '<tr class="liste_titre"><th>'.$langs->trans('Description').'</th><th>'.$langs->trans('KreaTaxWithholdingCategory').'</th><th class="right">'.$langs->trans('KreaTaxLineHT').'</th><th class="right">'.$langs->trans('KreaTaxBasePercent').'</th><th class="right">'.$langs->trans('KreaTaxTaxableBase').'</th><th class="right">'.$langs->trans('KreaTaxRate').'</th><th class="right">'.$langs->trans('KreaTaxWithheldAmount').'</th><th>'.$langs->trans('KreaTaxExclusionReason').'</th></tr>';
		foreach ($lines as $line) {
			print '<tr class="oddeven">';
			print '<td>'.dol_escape_htmltag($line->line_description).'</td>';
			print '<td>'.dol_escape_htmltag($line->withholding_category).'</td>';
			print '<td class="right">'.price($line->line_total_ht).'</td>';
			print '<td class="right">'.price($line->base_percent).'%</td>';
			print '<td class="right">'.price($line->taxable_base).'</td>';
			print '<td class="right">'.price($line->rate).'%</td>';
			print '<td class="right">'.price($line->amount).'</td>';
			print '<td>'.dol_escape_htmltag($line->exclusion_reason).'</td>';
			print '</tr>';
		}
		print '</table></div>';
	}

	if ($canWrite) {
		print '<br><form method="POST" action="'.$_SERVER['PHP_SELF'].'?id='.(int) $object->id.'">';
		print '<input type="hidden" name="token" value="'.$newToken.'">';
		print '<input type="hidden" name="action" value="update">';
		print '<table class="border centpercent tableforfield">';
		print '<tr class="liste_titre"><td colspan="2">'.$langs->trans('KreaTaxManualOverride').'</td></tr>';
		print '<tr><td>'.$langs->trans('KreaTaxManualOverride').'</td><td>'.$form->selectyesno('amount_manually_overridden', $object->amount_manually_overridden, 1, !$canManualOverride).'</td></tr>';
		print '<tr><td>'.$langs->trans('KreaTaxWithheldAmount').'</td><td><input class="flat maxwidth100" name="amount" value="'.dol_escape_htmltag(price($object->amount)).'"'.($canManualOverride ? '' : ' disabled').'></td></tr>';
		print '<tr><td>'.$langs->trans('KreaTaxLegalReference').'</td><td><input class="flat minwidth500" name="legal_reference" value="'.dol_escape_htmltag($object->legal_reference).'"></td></tr>';
		print '<tr><td>'.$langs->trans('Note').'</td><td><textarea class="flat centpercent" name="note">'.dol_escape_htmltag($object->note).'</textarea></td></tr>';
		print '</table>';
		print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div>';
		print '</form>';
	}

	print '<div class="tabsAction">';
	if ($user->hasRight('kreatax', 'withholding', 'recalculate')) print '<a class="butAction" href="'.$_SERVER['PHP_SELF'].'?id='.(int) $object->id.'&action=recalculate&token='.$newToken.'">'.$langs->trans('KreaTaxRecalculate').'</a>';
	if (!$isCustomerInvoice && $canCreateSettlement) print '<a class="butAction" href="'.$_SERVER['PHP_SELF'].'?id='.(int) $object->id.'&action=createsettlement&token='.$newToken.'">'.$langs->trans('KreaTaxCreateRetentionSettlementNow').'</a>';
	if (!$isCustomerInvoice && $user->hasRight('kreatax', 'accounting', 'generate')) print '<a class="butAction" href="'.$_SERVER['PHP_SELF'].'?id='.(int) $object->id.'&action=generateaccounting&token='.$newToken.'">'.$langs->trans('KreaTaxGenerateAccounting').'</a>';
	if (!$isCustomerInvoice && $canCancelSettlement) print '<a class="butActionDelete" href="'.$_SERVER['PHP_SELF'].'?id='.(int) $object->id.'&action=cancelsettlement&token='.$newToken.'">'.$langs->trans('KreaTaxCancelRetentionSettlement').'</a>';
	if ($user->hasRight('kreatax', 'withholding', 'delete')) print '<a class="butActionDelete" href="'.$_SERVER['PHP_SELF'].'?id='.(int) $object->id.'&action=cancel&token='.$newToken.'">'.$langs->trans('Cancel').'</a>';
	print '</div>';
}

if (is_object($supplierInvoice)) {
	print '</div>';
	print dol_get_fiche_end();
}

function kreatax_status_label($status)
{
	$map = array(0 => 'KreaTaxStatusDraft', 1 => 'KreaTaxStatusValidated', 2 => 'KreaTaxStatusAccounted', 9 => 'KreaTaxStatusCanceled');
	return isset($map[(int) $status]) ? $map[(int) $status] : 'KreaTaxStatusDraft';
}

llxFooter();
$db->close();
