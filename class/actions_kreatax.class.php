<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/class/actions_kreatax.class.php
 * \ingroup kreatax
 * \brief   KreaTax hooks.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxsupplierinvoice.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxsupplierprofile.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxproductprofile.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxrule.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxaccounting.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxretentionsettlement.class.php';

/**
 * KreaTax hook implementation.
 */
class ActionsKreatax extends CommonHookActions
{
	public $db;
	public $error = '';
	public $errors = array();
	public $results = array();
	public $resprints;
	private $supplierPaymentStateCache = array();

	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Action hooks.
	 *
	 * @param array<string,mixed> $parameters Parameters
	 * @param CommonObject        $object     Object
	 * @param string              $action     Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		if (!$this->isRetentionFeatureEnabled()) {
			return 0;
		}

		$this->clearStaleSupplierInvoiceConfirmEditAction($object, $action);

		if ($action !== 'add_paiement' && !($action === 'confirm_paiement' && GETPOST('confirm', 'alpha') === 'yes')) {
			return 0;
		}

		$this->adjustSupplierPaymentPostedAmounts();
		return 0;
	}

	private function clearStaleSupplierInvoiceConfirmEditAction($object, &$action, $afterCoreAction = false)
	{
		if ($action !== 'confirm_edit' || GETPOST('confirm', 'alpha') !== 'yes') {
			return;
		}
		if (!is_object($object) || empty($object->id) || empty($object->element) || $object->element !== 'invoice_supplier') {
			return;
		}
		if (!$afterCoreAction && (int) $object->status === FactureFournisseur::STATUS_VALIDATED) {
			return;
		}

		$withholding = new KreaTaxSupplierInvoice($this->db);
		if ($withholding->fetchBySupplierInvoice((int) $object->id) <= 0) {
			return;
		}

		$action = '';
		unset($_GET['action'], $_POST['action'], $_REQUEST['action'], $_GET['confirm'], $_POST['confirm'], $_REQUEST['confirm']);
		dol_syslog('KreaTax cleared stale supplier invoice confirm_edit action invoice='.(int) $object->id.' status='.(int) $object->status, LOG_INFO);
	}

	/**
	 * Supplier payment DAO hook.
	 *
	 * @param array<string,mixed> $parameters  Parameters
	 * @param PaiementFourn       $object      Payment object
	 * @param string              $action      Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function createPayment($parameters, &$object, &$action, $hookmanager)
	{
		if (!$this->isRetentionFeatureEnabled()) {
			return 0;
		}
		if ($action !== 'CLOSEPAIDSUPPLIERINVOICE') {
			return 0;
		}
		if (!getDolGlobalInt('KREATAX_AUTO_CLOSE_NET_SETTLED_SUPPLIER_INVOICE', 1)) {
			return 0;
		}
		return $this->closeSupplierInvoiceSettledByWithholding($parameters, $object);
	}

	/**
	 * Card blocks.
	 *
	 * @param array<string,mixed> $parameters Parameters
	 * @param CommonObject        $object     Object
	 * @param string              $action     Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function formObjectOptions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		if (!$this->isRetentionFeatureEnabled()) {
			return 0;
		}

		$this->clearStaleSupplierInvoiceConfirmEditAction($object, $action, true);

		if (!$user->hasRight('kreatax', 'withholding', 'read')) {
			return 0;
		}

		$langs->load('kreatax@kreatax');
		$contexts = $this->contexts($parameters);
		if (in_array('invoicesuppliercard', $contexts, true)) {
			$this->resprints = $this->renderSupplierInvoiceBlock($object, $langs, $user);
		} elseif (in_array('thirdpartycard', $contexts, true)) {
			$this->resprints = $this->renderSupplierProfileBlock($object, $langs, $user);
		} elseif (in_array('productcard', $contexts, true) && !getDolGlobalInt('KREATAX_SIMPLE_SUPPLIER_RATE_MODE', 0)) {
			$this->resprints = $this->renderProductProfileBlock($object, $langs, $user);
		}
		return 0;
	}

	/**
	 * Supplier payment invoice net payable adjustment.
	 *
	 * @param array<string,mixed> $parameters Parameters
	 * @param CommonObject        $object     Object
	 * @param string              $action     Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function paymentsupplierinvoices($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if (!$this->isRetentionFeatureEnabled()) {
			return 0;
		}

		if ($action === 'add_paiement') {
			return 0;
		}
		$langs->load('kreatax@kreatax');

		$supplierId = $this->resolveSupplierPaymentSupplierId($parameters, $object);
		if ($supplierId <= 0) {
			return 0;
		}

		$withholdings = $this->fetchSupplierPaymentWithholdingRows($supplierId, $object);
		if (empty($withholdings)) {
			return 0;
		}

		$currentInvoiceId = !empty($parameters['facid']) ? (int) $parameters['facid'] : 0;
		$this->resprints = $this->renderSupplierPaymentAdjustment($withholdings, $langs, $currentInvoiceId);
		return 0;
	}

	/**
	 * Build supplier payment adjustment rows for supplier invoice ids.
	 *
	 * This method is used by the payment-page AJAX fallback because Dolibarr's
	 * supplier payment page collects but does not print the paymentsupplierinvoices
	 * hook output in some versions.
	 *
	 * @param int[] $invoiceIds Supplier invoice ids
	 * @return array<int,array<string,float|null>>
	 */
	public function getSupplierPaymentAdjustmentRowsForInvoices($invoiceIds)
	{
		$rows = array();
		if (!$this->isRetentionFeatureEnabled()) {
			return $rows;
		}
		if (!is_array($invoiceIds)) {
			return $rows;
		}

		foreach ($invoiceIds as $invoiceId) {
			$invoiceId = (int) $invoiceId;
			if ($invoiceId <= 0 || isset($rows[$invoiceId])) {
				continue;
			}

			$state = $this->fetchSupplierInvoicePaymentState($invoiceId);
			if (empty($state)) {
				continue;
			}

			$legalRemain = (float) price2num((float) $state['legal_remain'], 'MT');
			$withheld = (float) price2num((float) $state['withholding_amount'], 'MT');
			if ($legalRemain <= 0 || $withheld <= 0) {
				continue;
			}

			$multicurrencyWithheld = $this->convertMainAmountToSupplierInvoiceCurrency($state['invoice'], $withheld);
			$multicurrencyLegalRemain = $this->supplierInvoiceLegalRemainder($state['invoice'], true);
			$multicurrencyBankPayment = null;
			if ($multicurrencyWithheld !== false && (float) $multicurrencyLegalRemain > 0) {
				$multicurrencyBankPayment = (float) price2num(max(0, (float) $multicurrencyLegalRemain - (float) $multicurrencyWithheld), 'MT');
			}

			$rows[$invoiceId] = array(
				'legal_remain' => $legalRemain,
				'withheld' => $withheld,
				'bank_payment' => (float) price2num(max(0, $legalRemain - $withheld), 'MT'),
				'total_withholding' => (float) price2num((float) $state['total_withholding'], 'MT'),
				'settled_withholding' => (float) price2num((float) $state['settled_withholding'], 'MT'),
				'outstanding_withholding' => (float) price2num((float) $state['outstanding_withholding'], 'MT'),
				'withheld_multicurrency' => $multicurrencyWithheld === false ? null : (float) price2num((float) $multicurrencyWithheld, 'MT'),
				'multicurrency_legal_remain' => (float) price2num((float) $multicurrencyLegalRemain, 'MT'),
				'multicurrency_bank_payment' => $multicurrencyBankPayment,
			);
		}

		return $rows;
	}

	private function renderSupplierInvoiceBlock($object, $langs, $user)
	{
		$withholding = new KreaTaxSupplierInvoice($this->db);
		$result = $withholding->fetchBySupplierInvoice((int) $object->id);
		if ($result <= 0) {
			return '';
		}
		if (!$this->shouldRenderSupplierInvoiceSummary($withholding)) {
			return '';
		}

		$html = '<tr class="kreatax-summary-row">';
		$html .= '<td class="titlefield">'.$langs->trans('KreaTaxWithholding').'</td>';
		$html .= '<td colspan="3">';
		$html .= '<div class="inline-block marginrightonly"><strong>'.dol_escape_htmltag($withholding->calculation_status).'</strong></div>';
		if (!empty($withholding->tax_type) && $withholding->tax_type !== 'NONE') {
			$html .= '<div class="inline-block marginrightonly">'.$langs->trans('KreaTaxTaxType').': '.dol_escape_htmltag($withholding->tax_type).'</div>';
		}
		$html .= '<div class="inline-block marginrightonly">'.$langs->trans('KreaTaxInvoiceLegalTotal').': '.price($withholding->total_invoice_ttc).'</div>';
		if ((float) $withholding->total_eligible_ht > 0) {
			$html .= '<div class="inline-block marginrightonly">'.$langs->trans('KreaTaxEligibleHT').': '.price($withholding->total_eligible_ht).'</div>';
		}
		$html .= '<div class="inline-block marginrightonly">'.$langs->trans('KreaTaxWithheldAmount').': '.price($withholding->amount).'</div>';
		$html .= '<div class="inline-block marginrightonly"><strong>'.$langs->trans('KreaTaxNetPayable').': '.price($withholding->net_payable).'</strong></div>';
		$html .= '<a class="button small" href="'.dol_buildpath('/custom/kreatax/card.php?id='.(int) $withholding->id, 1).'">'.$langs->trans('KreaTaxOpenRecord').'</a>';
		if (!empty($withholding->calculation_message)) {
			$html .= '<br><span class="opacitymedium">'.dol_escape_htmltag($withholding->calculation_message).'</span>';
		}
		$html .= '</td></tr>';
		return $html;
	}

	private function shouldRenderSupplierInvoiceSummary(KreaTaxSupplierInvoice $withholding)
	{
		if ((float) $withholding->amount > 0 || !empty($withholding->amount_manually_overridden)) {
			return true;
		}
		if (!empty($withholding->supplier_withholding_enabled_snapshot)
			&& in_array($withholding->calculation_status, array('SUPPLIER_DISPENSED', 'DISPENSED_BELOW_25', 'CALCULATED'), true)) {
			return true;
		}
		return in_array($withholding->calculation_status, array('MISSING_RULE', 'ERROR', 'MANUAL_OVERRIDE'), true);
	}

	private function renderSupplierProfileBlock($object, $langs, $user)
	{
		if (empty($object->id)) {
			return '';
		}
		$profile = new KreaTaxSupplierProfile($this->db);
		$result = $profile->fetchBySoc((int) $object->id);
		$editUrl = dol_buildpath('/custom/kreatax/supplierprofile.php?fk_soc='.(int) $object->id, 1);

		$html = '<tr><td colspan="4"><table class="border centpercent tableforfield">';
		$html .= '<tr class="liste_titre"><td colspan="4">'.$langs->trans('KreaTaxSupplierProfile').'</td></tr>';
		if ($result <= 0) {
			$html .= '<tr><td colspan="4">'.$langs->trans('KreaTaxNoSupplierProfile').'</td></tr>';
		} else {
			$html .= '<tr><td>'.$langs->trans('KreaTaxProfileActive').'</td><td>'.yn($profile->active).'</td><td>'.$langs->trans('KreaTaxSupplierWithholdingEnabled').'</td><td>'.yn($profile->withholding_enabled).'</td></tr>';
			$html .= '<tr><td>'.$langs->trans('KreaTaxTaxpayerType').'</td><td>'.dol_escape_htmltag($profile->taxpayer_type).'</td><td>'.$langs->trans('KreaTaxDefaultTaxType').'</td><td>'.dol_escape_htmltag($profile->default_tax_type).'</td></tr>';
			$html .= '<tr><td>'.$langs->trans('KreaTaxDefaultRule').'</td><td>'.dol_escape_htmltag($this->supplierProfileRuleLabel($profile)).'</td><td>'.$langs->trans('KreaTaxSupplierDispensed').'</td><td>'.yn($profile->isDispensationActive()).'</td></tr>';
		}
		$html .= '<tr><td colspan="4"><a class="button small" href="'.$editUrl.'">'.$langs->trans('KreaTaxEditProfile').'</a></td></tr>';
		$html .= '</table></td></tr>';
		return $html;
	}

	private function supplierProfileRuleLabel(KreaTaxSupplierProfile $profile)
	{
		if (!empty($profile->fk_default_rule)) {
			$rule = new KreaTaxRule($this->db);
			if ($rule->fetch((int) $profile->fk_default_rule) > 0) {
				return $rule->code.' - '.$rule->label;
			}
		}
		return '';
	}

	private function adjustSupplierPaymentPostedAmounts()
	{
		if (empty($_POST) || !is_array($_POST)) {
			return;
		}

		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';

		foreach (array_keys($_POST) as $key) {
			if (strncmp($key, 'amount_', 7) === 0) {
				$invoiceId = (int) substr($key, 7);
				$netAmount = $this->calculateSupplierPaymentRewriteAmount($invoiceId, GETPOST($key), $key, false);
				if ($netAmount !== null) {
					$_POST[$key] = $netAmount;
					$_REQUEST[$key] = $netAmount;
				}
			} elseif (strncmp($key, 'multicurrency_amount_', 21) === 0) {
				$invoiceId = (int) substr($key, 21);
				$netAmount = $this->calculateSupplierPaymentRewriteAmount($invoiceId, GETPOST($key), $key, true);
				if ($netAmount !== null) {
					$_POST[$key] = $netAmount;
					$_REQUEST[$key] = $netAmount;
				}
			}
		}

		$this->adjustSupplierPaymentPostedAmountArray('amounts', false);
		$this->adjustSupplierPaymentPostedAmountArray('multicurrency_amounts', true);
	}

	private function adjustSupplierPaymentPostedAmountArray($fieldName, $isMulticurrency)
	{
		if (empty($_POST[$fieldName]) || !is_array($_POST[$fieldName])) {
			return;
		}

		foreach ($_POST[$fieldName] as $invoiceId => $postedAmount) {
			$invoiceId = (int) $invoiceId;
			$key = $fieldName.'['.$invoiceId.']';
			$netAmount = $this->calculateSupplierPaymentRewriteAmount($invoiceId, $postedAmount, $key, $isMulticurrency);
			if ($netAmount !== null) {
				$_POST[$fieldName][$invoiceId] = $netAmount;
				if (isset($_REQUEST[$fieldName]) && is_array($_REQUEST[$fieldName])) {
					$_REQUEST[$fieldName][$invoiceId] = $netAmount;
				}
			}
		}
	}

	private function calculateSupplierPaymentRewriteAmount($invoiceId, $postedAmount, $fieldName, $isMulticurrency)
	{
		$invoiceId = (int) $invoiceId;
		if ($invoiceId <= 0) {
			$this->logPaymentRewrite('skip invalid invoice id', LOG_DEBUG, array('field' => $fieldName), true);
			return null;
		}

		$postedAmount = price2num($postedAmount, 'MT');
		if ((float) $postedAmount <= 0) {
			$this->logPaymentRewrite('skip empty posted amount', LOG_DEBUG, array('invoice' => $invoiceId, 'field' => $fieldName, 'posted' => $postedAmount), true);
			return null;
		}

		$state = $this->fetchSupplierInvoicePaymentState($invoiceId);
		if (empty($state)) {
			$this->logPaymentRewrite('skip no applicable withholding state', LOG_DEBUG, array('invoice' => $invoiceId, 'field' => $fieldName, 'posted' => $postedAmount), true);
			return null;
		}

		$legalRemain = $isMulticurrency ? $this->supplierInvoiceLegalRemainder($state['invoice'], true) : $state['legal_remain'];
		$withheldAmount = $isMulticurrency ? $this->convertMainAmountToSupplierInvoiceCurrency($state['invoice'], (float) $state['withholding_amount']) : (float) $state['withholding_amount'];
		if ($withheldAmount === false) {
			$this->logPaymentRewrite('skip unsafe multicurrency withholding conversion', LOG_WARNING, array('invoice' => $invoiceId, 'field' => $fieldName, 'posted' => $postedAmount, 'legal_remaining' => $legalRemain));
			return null;
		}

		if ((float) $legalRemain <= 0 || (float) $withheldAmount <= 0) {
			$this->logPaymentRewrite('skip no outstanding withholding amount', LOG_DEBUG, array('invoice' => $invoiceId, 'field' => $fieldName, 'posted' => $postedAmount, 'legal_remaining' => $legalRemain, 'withholding' => $withheldAmount), true);
			return null;
		}

		$netAmount = price2num(max(0, (float) $legalRemain - (float) $withheldAmount), 'MT');
		$context = array(
			'invoice' => $invoiceId,
			'field' => $fieldName,
			'posted' => $postedAmount,
			'legal_remaining' => $legalRemain,
			'total_withholding' => $state['total_withholding'],
			'settled_withholding' => $state['settled_withholding'],
			'withholding_amount' => $withheldAmount,
			'net_remaining' => $netAmount,
		);

		if (abs((float) $postedAmount - (float) $netAmount) < 0.005) {
			$this->logPaymentRewrite('kept already adjusted real bank payment amount', LOG_INFO, $context);
			return null;
		}

		if (abs((float) $postedAmount - (float) $legalRemain) >= 0.005) {
			$this->logPaymentRewrite('skip manual partial payment', LOG_DEBUG, $context, true);
			return null;
		}

		$this->logPaymentRewrite('rewrote supplier payment amount', LOG_INFO, $context);
		return $netAmount;
	}

	private function refreshSupplierInvoiceWithholdingAmount($invoiceId, $fallbackAmount = null)
	{
		global $user;

		if (!getDolGlobalInt('KREATAX_SIMPLE_SUPPLIER_RATE_MODE', 0)) {
			return $fallbackAmount === null ? 0 : (float) price2num((float) $fallbackAmount, 'MT');
		}

		$withholding = new KreaTaxSupplierInvoice($this->db);
		if ($withholding->fetchBySupplierInvoice((int) $invoiceId) <= 0) {
			return $fallbackAmount === null ? 0 : (float) price2num((float) $fallbackAmount, 'MT');
		}
		if (!empty($withholding->amount_manually_overridden) || (int) $withholding->status === KreaTaxSupplierInvoice::STATUS_ACCOUNTED || (int) $withholding->status === KreaTaxSupplierInvoice::STATUS_CANCELED) {
			return (float) price2num((float) $withholding->amount, 'MT');
		}

		$invoice = new FactureFournisseur($this->db);
		if ($invoice->fetch((int) $invoiceId) <= 0 || !empty($invoice->paye)) {
			return (float) price2num((float) $withholding->amount, 'MT');
		}

		$result = $withholding->recalculateFromSupplierInvoice($invoice, $user, array('source' => !empty($withholding->source) ? $withholding->source : 'auto_create'));
		if ($result < 0) {
			dol_syslog('KreaTax payment refresh failed invoice='.(int) $invoiceId.' errors='.implode('; ', $withholding->errors), LOG_ERR);
			return (float) price2num((float) $withholding->amount, 'MT');
		}
		$withholding->fetchBySupplierInvoice((int) $invoiceId);
		return (float) price2num((float) $withholding->amount, 'MT');
	}

	private function fetchSupplierInvoicePaymentState($invoiceId)
	{
		global $conf;

		$invoiceId = (int) $invoiceId;
		if ($invoiceId <= 0) {
			return null;
		}
		if (array_key_exists($invoiceId, $this->supplierPaymentStateCache)) {
			return $this->supplierPaymentStateCache[$invoiceId];
		}

		$invoice = new FactureFournisseur($this->db);
		if ($invoice->fetch($invoiceId) <= 0 || (float) $invoice->total_ttc <= 0) {
			$this->supplierPaymentStateCache[$invoiceId] = null;
			return null;
		}
		if ((int) $invoice->entity !== (int) $conf->entity) {
			$this->logPaymentRewrite('skip invoice from another entity', LOG_WARNING, array('invoice' => $invoiceId, 'invoice_entity' => (int) $invoice->entity, 'current_entity' => (int) $conf->entity));
			$this->supplierPaymentStateCache[$invoiceId] = null;
			return null;
		}

		$this->refreshSupplierInvoiceWithholdingAmount($invoiceId, null);

		$withholding = new KreaTaxSupplierInvoice($this->db);
		if ($withholding->fetchBySupplierInvoice($invoiceId) <= 0) {
			$this->supplierPaymentStateCache[$invoiceId] = null;
			return null;
		}
		if ((int) $withholding->status === KreaTaxSupplierInvoice::STATUS_CANCELED || (float) $withholding->amount <= 0) {
			$this->supplierPaymentStateCache[$invoiceId] = null;
			return null;
		}

		$totalWithholding = (float) price2num((float) $withholding->amount, 'MT');
		$settledWithholding = $this->fetchSettledWithholdingAmount($withholding);
		$outstandingWithholding = (float) price2num(max(0, $totalWithholding - $settledWithholding), 'MT');
		if ($totalWithholding <= 0) {
			$this->supplierPaymentStateCache[$invoiceId] = null;
			return null;
		}

		$this->supplierPaymentStateCache[$invoiceId] = array(
			'invoice' => $invoice,
			'withholding' => $withholding,
			'total_withholding' => $totalWithholding,
			'withholding_amount' => $totalWithholding,
			'settled_withholding' => $settledWithholding,
			'outstanding_withholding' => $outstandingWithholding,
			'legal_remain' => $this->supplierInvoiceLegalRemainder($invoice, false),
		);
		return $this->supplierPaymentStateCache[$invoiceId];
	}

	private function supplierInvoiceLegalRemainder(FactureFournisseur $invoice, $isMulticurrency)
	{
		$total = $isMulticurrency ? (float) $invoice->multicurrency_total_ttc : (float) $invoice->total_ttc;
		$payments = (float) $invoice->getSommePaiement($isMulticurrency ? 1 : 0);
		$creditnotes = (float) $invoice->getSumCreditNotesUsed($isMulticurrency ? 1 : 0);
		$deposits = (float) $invoice->getSumDepositsUsed($isMulticurrency ? 1 : 0);
		return (float) price2num($total - $payments - $creditnotes - $deposits, 'MT');
	}

	private function fetchSettledWithholdingAmount(KreaTaxSupplierInvoice $withholding)
	{
		global $conf;

		if (empty($withholding->id)) {
			return 0;
		}

		$sql = "SELECT SUM(amount) as amount_withheld";
		$sql .= " FROM ".MAIN_DB_PREFIX."kreatax_retention_settlement";
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " AND fk_facture_fourn = ".((int) $withholding->fk_facture_fourn);
		$sql .= " AND fk_kreatax_supplier_invoice = ".((int) $withholding->id);
		$sql .= " AND status IN ('".KreaTaxRetentionSettlement::STATUS_SETTLEMENT_CREATED."', '".KreaTaxRetentionSettlement::STATUS_ACCOUNTED."')";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->logPaymentRewrite('failed to read settled withholding amount', LOG_ERR, array('invoice' => (int) $withholding->fk_facture_fourn, 'withholding' => (int) $withholding->id, 'error' => $this->db->lasterror()));
		} else {
			$obj = $this->db->fetch_object($resql);
			$this->db->free($resql);
			if (!empty($obj->amount_withheld)) {
				return (float) price2num((float) $obj->amount_withheld, 'MT');
			}
		}

		$sql = "SELECT SUM(amount_withheld) as amount_withheld";
		$sql .= " FROM ".MAIN_DB_PREFIX."kreatax_accounting";
		$sql .= " WHERE entity = ".((int) $conf->entity);
		$sql .= " AND fk_facture_fourn = ".((int) $withholding->fk_facture_fourn);
		$sql .= " AND fk_withholding = ".((int) $withholding->id);
		$sql .= " AND bookkeeping_generated = 1";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->logPaymentRewrite('failed to read legacy settled withholding amount', LOG_ERR, array('invoice' => (int) $withholding->fk_facture_fourn, 'withholding' => (int) $withholding->id, 'error' => $this->db->lasterror()));
			return 0;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		return !empty($obj->amount_withheld) ? (float) price2num((float) $obj->amount_withheld, 'MT') : 0;
	}

	private function convertMainAmountToSupplierInvoiceCurrency(FactureFournisseur $invoice, $amount)
	{
		global $conf;

		if (empty($invoice->multicurrency_code) || $invoice->multicurrency_code === $conf->currency) {
			return (float) price2num((float) $amount, 'MT');
		}
		if (empty($invoice->multicurrency_tx) || (float) $invoice->multicurrency_tx <= 0) {
			return false;
		}

		require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
		$converted = MultiCurrency::getAmountConversionFromInvoiceRate((int) $invoice->id, (float) $amount, 'dolibarr', 'facture_fourn', (float) $invoice->multicurrency_tx);
		if ($converted === false) {
			return false;
		}
		return (float) price2num((float) $converted, 'MT');
	}

	private function closeSupplierInvoiceSettledByWithholding($parameters, $payment)
	{
		global $user;

		$invoiceId = !empty($parameters['facid']) ? (int) $parameters['facid'] : 0;
		$remaintopay = isset($parameters['remaintopay']) ? (float) price2num($parameters['remaintopay'], 'MT') : null;
		if ($invoiceId <= 0 || $remaintopay === null || $remaintopay <= 0) {
			return 0;
		}

		$state = $this->fetchSupplierInvoicePaymentState($invoiceId);
		if (empty($state)) {
			return 0;
		}

		$withholding = $state['withholding'];
		$invoice = !empty($parameters['invoice']) && is_object($parameters['invoice']) ? $parameters['invoice'] : $state['invoice'];
		if ((int) $withholding->status < KreaTaxSupplierInvoice::STATUS_VALIDATED) {
			$this->logPaymentRewrite('skip close because withholding is not validated', LOG_WARNING, array('invoice' => $invoiceId, 'withholding_status' => (int) $withholding->status));
			return 0;
		}

		if (abs($remaintopay - (float) $state['withholding_amount']) >= 0.005) {
			$this->logPaymentRewrite('skip close because supplier remainder does not equal withholding amount', LOG_DEBUG, array('invoice' => $invoiceId, 'remaintopay' => $remaintopay, 'withholding' => $state['withholding_amount']), true);
			return 0;
		}

		if (!getDolGlobalInt('KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT', 1)) {
			$settlement = new KreaTaxRetentionSettlement($this->db);
			$settlement->ensurePendingForSupplierInvoice($invoice, $withholding, $user, $payment);
			$this->logPaymentRewrite('skip close because automatic retention settlement is disabled', LOG_WARNING, array('invoice' => $invoiceId, 'withholding' => $state['withholding_amount']));
			return 0;
		}

		$settlement = new KreaTaxRetentionSettlement($this->db);
		$result = $settlement->createSettlementForSupplierInvoice($invoice, $withholding, $user, $payment);
		if ($result < 0) {
			$this->error = 'KreaTax retention settlement failed: '.implode('; ', $settlement->errors);
			$this->errors = $settlement->errors;
			$this->logPaymentRewrite('failed to create retention settlement before supplier invoice close', LOG_ERR, array('invoice' => $invoiceId, 'payment' => !empty($payment->id) ? (int) $payment->id : 0, 'error' => $this->error));
			return -1;
		}
		$close = $settlement->closeSupplierInvoiceIfFullySettled($invoice, $withholding, $user);
		if ($close < 0) {
			$this->error = implode('; ', $settlement->errors);
			$this->errors = $settlement->errors;
			return -1;
		}
		return $close > 0 ? 1 : 0;
	}

	private function renderProductProfileBlock($object, $langs, $user)
	{
		if (empty($object->id)) {
			return '';
		}
		$profile = new KreaTaxProductProfile($this->db);
		$result = $profile->fetchByProduct((int) $object->id);
		$editUrl = dol_buildpath('/custom/kreatax/productprofile.php?fk_product='.(int) $object->id, 1);

		$html = '<tr><td colspan="4"><table class="border centpercent tableforfield">';
		$html .= '<tr class="liste_titre"><td colspan="4">'.$langs->trans('KreaTaxProductProfile').'</td></tr>';
		if ($result <= 0) {
			$html .= '<tr><td colspan="4">'.$langs->trans('KreaTaxNoProductProfile').'</td></tr>';
		} else {
			$html .= '<tr><td>'.$langs->trans('KreaTaxProductWithholdingApplicable').'</td><td>'.yn($profile->withholding_applicable).'</td><td>'.$langs->trans('KreaTaxWithholdingCategory').'</td><td>'.dol_escape_htmltag($profile->withholding_category).'</td></tr>';
			$html .= '<tr><td>'.$langs->trans('KreaTaxTaxableBasePercent').'</td><td>'.price($profile->taxable_base_percent).'%</td><td>'.$langs->trans('KreaTaxProfileActive').'</td><td>'.yn($profile->active).'</td></tr>';
		}
		$html .= '<tr><td colspan="4"><a class="button small" href="'.$editUrl.'">'.$langs->trans('KreaTaxEditProfile').'</a></td></tr>';
		$html .= '</table></td></tr>';
		return $html;
	}

	private function resolveSupplierPaymentSupplierId($parameters, $object)
	{
		global $conf;

		if (!empty($object->socid)) {
			return (int) $object->socid;
		}
		if (!empty($object->fk_soc)) {
			return (int) $object->fk_soc;
		}
		if (!empty($parameters['socid'])) {
			return (int) $parameters['socid'];
		}
		if (empty($parameters['facid'])) {
			return 0;
		}

		$sql = "SELECT fk_soc";
		$sql .= " FROM ".MAIN_DB_PREFIX."facture_fourn";
		$sql .= " WHERE rowid = ".((int) $parameters['facid']);
		$sql .= " AND entity = ".((int) $conf->entity);
		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog('KreaTax supplier payment supplier lookup failed: '.$this->db->lasterror(), LOG_ERR);
			return 0;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		return !empty($obj->fk_soc) ? (int) $obj->fk_soc : 0;
	}

	private function fetchSupplierPaymentWithholdingRows($supplierId, $invoice)
	{
		global $conf;

		$supplierWhere = array('f.fk_soc = '.((int) $supplierId));
		$thirdpartyId = (int) $supplierId;
		$thirdpartyParentId = 0;

		if (is_object($invoice) && method_exists($invoice, 'fetch_thirdparty')) {
			if (empty($invoice->thirdparty) || empty($invoice->thirdparty->id)) {
				$invoice->fetch_thirdparty();
			}
			if (!empty($invoice->thirdparty->id)) {
				$thirdpartyId = (int) $invoice->thirdparty->id;
			}
			if (!empty($invoice->thirdparty->parent)) {
				$thirdpartyParentId = (int) $invoice->thirdparty->parent;
			}
		}

		if (getDolGlobalString('FACTURE_PAYMENTS_ON_DIFFERENT_THIRDPARTIES_BILLS') && $thirdpartyParentId > 0) {
			$supplierWhere[] = 'f.fk_soc IN (SELECT rowid FROM '.MAIN_DB_PREFIX.'societe WHERE parent = '.$thirdpartyParentId.' AND entity IN ('.getEntity('societe').'))';
		}
		if (getDolGlobalString('FACTURE_PAYMENTS_ON_SUBSIDIARY_COMPANIES') && $thirdpartyId > 0) {
			$supplierWhere[] = 'f.fk_soc IN (SELECT rowid FROM '.MAIN_DB_PREFIX.'societe WHERE parent = '.$thirdpartyId.' AND entity IN ('.getEntity('societe').'))';
		}

		$sql = "SELECT k.fk_facture_fourn";
		$sql .= " FROM ".MAIN_DB_PREFIX."kreatax_supplier_invoice as k";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."facture_fourn as f ON f.rowid = k.fk_facture_fourn AND f.entity = k.entity";
		$sql .= " WHERE k.entity = ".((int) $conf->entity);
		$sql .= " AND (".implode(' OR ', $supplierWhere).")";
		$sql .= " AND f.paye = 0";
		$sql .= " AND f.fk_statut = 1";
		$sql .= " AND f.total_ttc > 0";
		$sql .= " AND k.amount > 0";
		$sql .= " AND k.status <> ".KreaTaxSupplierInvoice::STATUS_CANCELED;
		$sql .= " ORDER BY f.datef ASC, f.ref ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog('KreaTax supplier payment withholding lookup failed: '.$this->db->lasterror(), LOG_ERR);
			return array();
		}

		$invoiceIds = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$invoiceIds[] = (int) $obj->fk_facture_fourn;
		}
		$this->db->free($resql);

		return $this->getSupplierPaymentAdjustmentRowsForInvoices($invoiceIds);
	}

	private function renderSupplierPaymentAdjustment($withholdings, $langs, $currentInvoiceId)
	{
		$payload = json_encode($withholdings);
		if ($payload === false) {
			dol_syslog('KreaTax supplier payment withholding JSON encoding failed', LOG_ERR);
			return '';
		}

		$html = '<div class="info">'.$langs->trans('KreaTaxSupplierPaymentNetHelp').'</div>';
		$html .= "\n".'<script type="text/javascript">'."\n";
		$html .= 'jQuery(function($) {'."\n";
		$html .= '  var kreataxSupplierPaymentRows = '.$payload.';'."\n";
		$html .= '  var currentInvoiceId = '.((int) $currentInvoiceId).';'."\n";
		$html .= '  var labels = {'."\n";
		$html .= '    formula: "'.dol_escape_js($langs->transnoentitiesnoconv('KreaTaxPaymentNetFormula')).'",'."\n";
		$html .= '    legal: "'.dol_escape_js($langs->transnoentitiesnoconv('KreaTaxLegalRemainder')).'",'."\n";
		$html .= '    withheld: "'.dol_escape_js($langs->transnoentitiesnoconv('KreaTaxWithheldAmount')).'",'."\n";
		$html .= '    net: "'.dol_escape_js($langs->transnoentitiesnoconv('KreaTaxNetPayable')).'",'."\n";
		$html .= '    bank: "'.dol_escape_js($langs->transnoentitiesnoconv('KreaTaxBankPaymentAmount')).'",'."\n";
		$html .= '    settlement: "'.dol_escape_js($langs->transnoentitiesnoconv('KreaTaxRetentionSettlementToCreate')).'"'."\n";
		$html .= '  };'."\n";
		$html .= '  function parseKreaTaxAmount(value) {'."\n";
		$html .= '    value = String(value || "0").replace(/\s/g, "").replace(",", ".");'."\n";
		$html .= '    var parsed = parseFloat(value);'."\n";
		$html .= '    return isNaN(parsed) ? 0 : parsed;'."\n";
		$html .= '  }'."\n";
		$html .= '  function formatKreaTaxAmount(value) {'."\n";
		$html .= '    return (Math.round((value + Number.EPSILON) * 100) / 100).toFixed(2);'."\n";
		$html .= '  }'."\n";
		$html .= '  function applyKreaTaxPaymentRow(invoiceId, row, amountPrefix, remainPrefix, withheldValue, hintSuffix) {'."\n";
		$html .= '    var amountInput = $("input[name=\"" + amountPrefix + invoiceId + "\"]");'."\n";
		$html .= '    var remainInput = $("input[name=\"" + remainPrefix + invoiceId + "\"]");'."\n";
		$html .= '    if (!amountInput.length || !remainInput.length) {'."\n";
		$html .= '      return false;'."\n";
		$html .= '    }'."\n";
		$html .= '    var legalRemain = parseKreaTaxAmount(remainInput.val());'."\n";
		$html .= '    var withheld = parseKreaTaxAmount(withheldValue);'."\n";
		$html .= '    if (legalRemain <= 0 || withheld <= 0) {'."\n";
		$html .= '      return false;'."\n";
		$html .= '    }'."\n";
		$html .= '    var netRemain = Math.max(0, legalRemain - withheld);'."\n";
		$html .= '    var netRemainFormatted = formatKreaTaxAmount(netRemain);'."\n";
		$html .= '    var legalRemainFormatted = formatKreaTaxAmount(legalRemain);'."\n";
		$html .= '    var withheldFormatted = formatKreaTaxAmount(withheld);'."\n";
		$html .= '    var currentAmountValue = $.trim(amountInput.val());'."\n";
		$html .= '    if ((currentAmountValue === "" && parseInt(invoiceId, 10) === currentInvoiceId) || (currentAmountValue !== "" && Math.abs(parseKreaTaxAmount(currentAmountValue) - legalRemain) < 0.005)) {'."\n";
		$html .= '      amountInput.val(netRemainFormatted).trigger("change");'."\n";
		$html .= '    }'."\n";
		$html .= '    $(".AutoFillAmount[data-rowname=\"" + amountPrefix + invoiceId + "\"]").attr("data-value", netRemainFormatted).data("value", netRemainFormatted);'."\n";
		$html .= '    var amountCell = amountInput.closest("td");'."\n";
		$html .= '    var hintId = "kreatax_payment_hint_" + hintSuffix + "_" + invoiceId;'."\n";
		$html .= '    if (!$("#" + hintId).length) {'."\n";
		$html .= '      amountCell.append("<div id=\"" + hintId + "\" class=\"opacitymedium small\">" + labels.formula + ": " + labels.legal + " " + legalRemainFormatted + " - " + labels.withheld + " " + withheldFormatted + " = " + labels.bank + " " + netRemainFormatted + "<br>" + labels.settlement + ": " + withheldFormatted + "</div>");'."\n";
		$html .= '    }'."\n";
		$html .= '    var remainCell = amountCell.prev("td");'."\n";
		$html .= '    if (remainCell.length && !remainCell.find(".kreatax-payment-net-remain-" + hintSuffix).length) {'."\n";
		$html .= '      remainCell.append("<br><span class=\"opacitymedium small kreatax-payment-net-remain-" + hintSuffix + "\">" + labels.bank + ": " + netRemainFormatted + "</span>");'."\n";
		$html .= '    }'."\n";
		$html .= '    amountInput.trigger("change");'."\n";
		$html .= '    return true;'."\n";
		$html .= '  }'."\n";
		$html .= '  $.each(kreataxSupplierPaymentRows, function(invoiceId, row) {'."\n";
		$html .= '    applyKreaTaxPaymentRow(invoiceId, row, "amount_", "remain_", row.withheld, "main");'."\n";
		$html .= '    if (row.withheld_multicurrency !== null && row.withheld_multicurrency !== undefined) {'."\n";
		$html .= '      applyKreaTaxPaymentRow(invoiceId, row, "multicurrency_amount_", "multicurrency_remain_", row.withheld_multicurrency, "multicurrency");'."\n";
		$html .= '    }'."\n";
		$html .= '  });'."\n";
		$html .= '});'."\n";
		$html .= '</script>'."\n";

		return $html;
	}

	private function contexts($parameters)
	{
		$context = '';
		if (!empty($parameters['context'])) {
			$context = $parameters['context'];
		} elseif (!empty($parameters['currentcontext'])) {
			$context = $parameters['currentcontext'];
		}
		return $context !== '' ? explode(':', $context) : array();
	}

	private function isRetentionFeatureEnabled()
	{
		return !getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) && (bool) getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0);
	}

	private function statusLabel($status)
	{
		$map = array(0 => 'KreaTaxStatusDraft', 1 => 'KreaTaxStatusValidated', 2 => 'KreaTaxStatusAccounted', 9 => 'KreaTaxStatusCanceled');
		return isset($map[(int) $status]) ? $map[(int) $status] : 'KreaTaxStatusDraft';
	}

	private function logPaymentRewrite($message, $level, $context = array(), $debugOnly = false)
	{
		if ($debugOnly && !getDolGlobalInt('KREATAX_DEBUG_PAYMENT_REWRITE', 0)) {
			return;
		}

		$parts = array();
		foreach ($context as $key => $value) {
			if (is_scalar($value) || $value === null) {
				$parts[] = $key.'='.(string) $value;
			}
		}
		dol_syslog('KreaTax supplier payment '.$message.(empty($parts) ? '' : ' '.implode(' ', $parts)), $level);
	}
}
