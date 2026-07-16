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
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxecofee.class.php';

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
	private $lineRetentionPresentationCache = array();
	private $voltaLinePresentationPrinted = false;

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
		if ($action === 'update' && $this->isNativeProductCardContext($parameters) && $this->hasPostedProductProfileFields()) {
			return $this->saveProductProfileFromProductCard($object);
		}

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

		$contexts = $this->contexts($parameters);
		$isProductCard = in_array('productcard', $contexts, true);

		$this->renderEcoFeeProductOptions($parameters, $object, $action);

		if (!$this->isRetentionFeatureEnabled()) {
			return 0;
		}

		$this->clearStaleSupplierInvoiceConfirmEditAction($object, $action, true);

		$langs->load('kreatax@kreatax');
		if ($isProductCard) {
			if ($this->isProductCardViewMode($action) || getDolGlobalInt('KREATAX_SIMPLE_SUPPLIER_RATE_MODE', 0)) {
				return 0;
			}
			if ($this->canViewProductProfile($user)) {
				$this->resprints = $this->renderProductProfileBlock($object, $langs, $user);
			}
			return 0;
		}

		if (!$user->hasRight('kreatax', 'withholding', 'read')) {
			return 0;
		}

		if (in_array('invoicesuppliercard', $contexts, true)) {
			$this->resprints = $this->renderSupplierInvoiceBlock($object, $langs, $user);
		} elseif (in_array('invoicecard', $contexts, true)) {
			$this->resprints = $this->renderCustomerInvoiceBlock($object, $langs, $user);
		} elseif (in_array('thirdpartycard', $contexts, true)) {
			$this->resprints = $this->renderSupplierProfileBlock($object, $langs, $user);
		}
		return 0;
	}

	/**
	 * Supplier invoice card view hook.
	 *
	 * @param array<string,mixed> $parameters Parameters
	 * @param CommonObject        $object     Supplier invoice object
	 * @param string              $action     Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function tabContentViewSupplierInvoice($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		if (!$this->isRetentionFeatureEnabled() || !$user->hasRight('kreatax', 'withholding', 'read') || empty($object->id)) {
			return 0;
		}

		$langs->load('kreatax@kreatax');
		$withholding = new KreaTaxSupplierInvoice($this->db);
		if ($withholding->fetchBySupplierInvoice((int) $object->id) <= 0) {
			return 0;
		}

		print $this->buildSupplierInvoiceTotalsRetentionScript($object, $withholding, $langs);
		return 0;
	}

	/**
	 * Customer invoice card view hook.
	 *
	 * @param array<string,mixed> $parameters Parameters
	 * @param CommonObject        $object     Customer invoice object
	 * @param string              $action     Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function tabContentViewInvoice($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		if (!$this->isRetentionFeatureEnabled() || !$user->hasRight('kreatax', 'withholding', 'read') || empty($object->id)) {
			return 0;
		}

		$langs->load('kreatax@kreatax');
		$withholding = new KreaTaxSupplierInvoice($this->db);
		if ($withholding->fetchByCustomerInvoice((int) $object->id) <= 0) {
			return 0;
		}

		print $this->buildSupplierInvoiceTotalsRetentionScript($object, $withholding, $langs);
		return 0;
	}

	/**
	 * Update product cost price after an EcoFee extrafield changes.
	 *
	 * @param array<string,mixed> $parameters Parameters
	 * @param CommonObject        $object     Updated object
	 * @param string              $action     Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function updateExtraFieldBeforeCommit($parameters, &$object, &$action, $hookmanager)
	{
		if (!is_object($object) || $this->getObjectElement($object) !== 'product') {
			return 0;
		}

		$key = isset($parameters['key']) ? (string) $parameters['key'] : '';
		if (!$this->isEcoFeeFeatureEnabled() || !getDolGlobalInt('KREAECOFEE_UPDATE_PRODUCT_COST_PRICE', 0)) {
			return 0;
		}
		if ($key === '' || strpos($key, 'kreaecofee_') !== 0) {
			return 0;
		}
		if (!empty($object->context['kreaecofee_cost_sync'])) {
			return 0;
		}

		$object->context['kreaecofee_cost_sync'] = 1;
		$manager = new KreaEcoFeeEcoLineManager($this->db);
		$result = $manager->syncProductCostPriceForProduct($object);
		if ($result < 0) {
			$this->error = $manager->error;
			return -1;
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

	/**
	 * Return creator data for compatibility with the retired 1.26.8 endpoint.
	 *
	 * Overlay upgrades and persistent PHP opcode caches may keep the old
	 * ajax/socialcharge_creators.php caller executable after the current UI has
	 * stopped using it. Keep this method while the endpoint tombstone exists so
	 * mixed-version requests cannot trigger an undefined-method fatal error.
	 *
	 * @param int[] $chargeIds Social charge ids
	 * @return array<int,array{user_id:int,name:string,url:string}>
	 */
	public function getSocialChargeCreatorRowsForCharges($chargeIds)
	{
		global $conf;

		$rows = array();
		if (!is_array($chargeIds)) {
			return $rows;
		}

		$cleanChargeIds = array();
		foreach ($chargeIds as $chargeId) {
			$chargeId = (int) $chargeId;
			if ($chargeId > 0) {
				$cleanChargeIds[$chargeId] = $chargeId;
			}
		}
		if (empty($cleanChargeIds)) {
			return $rows;
		}

		$cleanChargeIds = array_slice(array_values($cleanChargeIds), 0, 1000);
		$sql = "SELECT cs.rowid, cs.fk_user_author, u.login, u.firstname, u.lastname";
		$sql .= " FROM ".MAIN_DB_PREFIX."chargesociales as cs";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."user as u ON u.rowid = cs.fk_user_author";
		$sql .= " WHERE cs.entity = ".((int) $conf->entity);
		$sql .= " AND cs.rowid IN (".implode(',', $cleanChargeIds).")";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			dol_syslog(__METHOD__.' failed: '.$this->error, LOG_ERR);
			return $rows;
		}

		while ($obj = $this->db->fetch_object($resql)) {
			$userId = (int) $obj->fk_user_author;
			$name = trim(dolGetFirstLastname((string) $obj->firstname, (string) $obj->lastname));
			if ($name === '') {
				$name = trim((string) $obj->login);
			}
			if ($name === '' && $userId > 0) {
				$name = '#'.$userId;
			}

			$rows[(int) $obj->rowid] = array(
				'user_id' => $userId,
				'name' => $name,
				'url' => $userId > 0 ? DOL_URL_ROOT.'/user/card.php?id='.$userId : '',
			);
		}
		$this->db->free($resql);

		return $rows;
	}

	private function renderSupplierInvoiceBlock($object, $langs, $user)
	{
		$withholding = new KreaTaxSupplierInvoice($this->db);
		$result = $withholding->fetchBySupplierInvoice((int) $object->id);
		if ($result <= 0) {
			return '';
		}

		return $this->buildSupplierInvoiceTotalsRetentionScriptRow($object, $withholding, $langs);
	}

	private function renderCustomerInvoiceBlock($object, $langs, $user)
	{
		$withholding = new KreaTaxSupplierInvoice($this->db);
		$result = $withholding->fetchByCustomerInvoice((int) $object->id);
		if ($result <= 0) {
			return '';
		}

		return $this->buildSupplierInvoiceTotalsRetentionScriptRow($object, $withholding, $langs);
	}

	private function buildSupplierInvoiceTotalsRetentionScriptRow($invoice, KreaTaxSupplierInvoice $withholding, $langs)
	{
		$script = $this->buildSupplierInvoiceTotalsRetentionScript($invoice, $withholding, $langs);
		if ($script === '') {
			return '';
		}

		return '<tr class="kreatax-retention-total-row-hook" style="display:none;"><td colspan="4">'.$script.'</td></tr>';
	}

	private function buildSupplierInvoiceTotalsRetentionScript($invoice, KreaTaxSupplierInvoice $withholding, $langs)
	{
		global $conf;

		$amount = (float) price2num((float) $withholding->amount, 'MT');
		if ($amount <= 0) {
			return '';
		}

		$mainAmountHtml = price(-abs($amount), 0, $langs, 0, -1, -1, $conf->currency);
		$multicurrencyAmountHtml = null;
		if ($withholding->document_type === KreaTaxSupplierInvoice::DOCUMENT_TYPE_SUPPLIER && isModEnabled('multicurrency') && !empty($invoice->multicurrency_code) && $invoice->multicurrency_code !== $conf->currency) {
			$convertedAmount = $this->convertMainAmountToSupplierInvoiceCurrency($invoice, abs($amount));
			$multicurrencyAmountHtml = ($convertedAmount === false) ? '' : price(-abs((float) $convertedAmount), 0, $langs, 0, -1, -1, $invoice->multicurrency_code);
		}

		$nonce = function_exists('getNonce') ? getNonce() : '';
		$nonceAttr = $nonce !== '' ? ' nonce="'.dol_escape_htmltag($nonce).'"' : '';
		$labelJson = json_encode($langs->transnoentitiesnoconv('KreaTaxWithholding'));
		$amountJson = json_encode($mainAmountHtml);
		$multicurrencyAmountJson = json_encode($multicurrencyAmountHtml);

		$script = '(function(){'
			. 'var label='.$labelJson.';'
			. 'var amount='.$amountJson.';'
			. 'var multicurrencyAmount='.$multicurrencyAmountJson.';'
			. 'function insertRetentionRow(){'
			. 'var tables=document.querySelectorAll(".fichehalfright table.border.tableforfield.centpercent");'
			. 'for(var i=0;i<tables.length;i++){'
			. 'var table=tables[i];'
			. 'if(table.querySelector("tr.kreatax-retention-total-row")){return;}'
			. 'var amountCells=table.querySelectorAll("td.amountcard.right");'
			. 'if(amountCells.length<3){continue;}'
			. 'var targetRow=null;'
			. 'for(var j=amountCells.length-1;j>=0;j--){'
			. 'var row=amountCells[j].closest?amountCells[j].closest("tr"):null;'
			. 'if(row&&row.parentNode){targetRow=row;break;}'
			. '}'
			. 'if(!targetRow){continue;}'
			. 'var tr=document.createElement("tr");'
			. 'tr.className="kreatax-retention-total-row";'
			. 'var labelTd=document.createElement("td");'
			. 'labelTd.textContent=label;'
			. 'var amountTd=document.createElement("td");'
			. 'amountTd.className="nowrap amountcard right";'
			. 'amountTd.innerHTML=amount;'
			. 'tr.appendChild(labelTd);'
			. 'tr.appendChild(amountTd);'
			. 'if(multicurrencyAmount!==null){'
			. 'var multicurrencyTd=document.createElement("td");'
			. 'multicurrencyTd.className="nowrap amountcard right";'
			. 'multicurrencyTd.innerHTML=multicurrencyAmount;'
			. 'tr.appendChild(multicurrencyTd);'
			. '}'
			. 'targetRow.parentNode.insertBefore(tr,targetRow.nextSibling);'
			. 'return;'
			. '}'
			. '}'
			. 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",insertRetentionRow);}else{insertRetentionRow();}'
			. 'setTimeout(insertRetentionRow,250);'
			. '})();';

		return '<script'.$nonceAttr.'>'.$script.'</script>';
	}

	private function buildInvoiceLineRetentionPresentationRows(KreaTaxSupplierInvoice $withholding, $langs)
	{
		$lines = $withholding->fetchLineSnapshots();
		if (empty($lines)) {
			return array();
		}

		$lineRows = array();
		foreach ($lines as $line) {
			$lineId = ($withholding->document_type === KreaTaxSupplierInvoice::DOCUMENT_TYPE_CUSTOMER) ? (int) $line->fk_facture_det : (int) $line->fk_facture_fourn_det;
			if ($lineId <= 0 || empty($line->withholding_applicable)) {
				continue;
			}

			$titleParts = array(
				$langs->transnoentitiesnoconv('KreaTaxWithholding'),
				$langs->transnoentitiesnoconv('KreaTaxWithholdingCategory').': '.(string) $line->withholding_category,
				$langs->transnoentitiesnoconv('KreaTaxTaxableBase').': '.price($line->taxable_base),
				$langs->transnoentitiesnoconv('KreaTaxRetentionRate').': '.price($line->rate).'%',
				$langs->transnoentitiesnoconv('KreaTaxWithheldAmount').': '.price($line->amount),
			);
			if (!empty($line->exclusion_reason)) {
				$titleParts[] = (string) $line->exclusion_reason;
			}

			$lineRows[$lineId] = array(
				'note' => $langs->transnoentitiesnoconv('KreaTaxWithholding').' '.price($line->amount),
				'title' => implode("\n", $titleParts),
			);
		}

		return $lineRows;
	}

	/**
	 * Inject non-blocking card presentation for invoice line tax metadata.
	 *
	 * @param array<string,mixed> $parameters  Hook parameters
	 * @param CommonObject        $object      Current document
	 * @param string              $action      Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function objectLineView_BeforeProduct($parameters, &$object, &$action, $hookmanager)
	{
		$this->resprints = '';
		if (!is_object($object) || empty($object->id)) {
			return 0;
		}

		if (!$this->voltaLinePresentationPrinted && getDolGlobalInt('KREATAX_VOLTA_ENABLED', 0)) {
			$contexts = $this->contexts($parameters);
			$context = $this->getVoltaDocumentLineContext($object, $contexts);
			if (!empty($context)) {
				$this->voltaLinePresentationPrinted = true;
				$this->resprints .= $this->buildVoltaLinePresentationScript($object, $context);
			}
		}

		return 0;
	}

	/**
	 * Inject line-level KreaTax retention note after the native product/description text.
	 *
	 * @param array<string,mixed> $parameters  Hook parameters
	 * @param CommonObject        $object      Current document
	 * @param string              $action      Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function objectLineView_BeforeProductExtrafield($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		$this->resprints = '';
		if (!is_object($object) || empty($object->id) || $this->getRetentionDocumentTypeFromObject($object) === '') {
			return 0;
		}
		if (!$this->isRetentionFeatureEnabled() || !$user->hasRight('kreatax', 'withholding', 'read')) {
			return 0;
		}

		$langs->load('kreatax@kreatax');
		$this->resprints = $this->renderInvoiceLineRetentionPresentation($parameters, $object, $langs);
		return 0;
	}

	private function renderInvoiceLineRetentionPresentation($parameters, $object, $langs)
	{
		if (empty($parameters['line']) || !is_object($parameters['line'])) {
			return '';
		}

		$lineId = $this->resolveRenderedLineId($parameters['line']);
		if ($lineId <= 0) {
			return '';
		}

		$lineRows = $this->getInvoiceLineRetentionPresentationRows($object, $langs);
		if (empty($lineRows[$lineId])) {
			return '';
		}

		$row = $lineRows[$lineId];
		return '<div class="opacitymedium small classfortooltip kreatax-line-retention-note" title="'.dol_escape_htmltag($row['title']).'">'.dol_escape_htmltag($row['note']).'</div>';
	}

	private function getInvoiceLineRetentionPresentationRows($object, $langs)
	{
		$documentType = $this->getRetentionDocumentTypeFromObject($object);
		if ($documentType === '') {
			return array();
		}

		$cacheKey = $documentType.':'.((int) $object->id);
		if (array_key_exists($cacheKey, $this->lineRetentionPresentationCache)) {
			return $this->lineRetentionPresentationCache[$cacheKey];
		}

		$withholding = new KreaTaxSupplierInvoice($this->db);
		$result = ($documentType === KreaTaxSupplierInvoice::DOCUMENT_TYPE_CUSTOMER) ? $withholding->fetchByCustomerInvoice((int) $object->id) : $withholding->fetchBySupplierInvoice((int) $object->id);
		if ($result <= 0) {
			$this->lineRetentionPresentationCache[$cacheKey] = array();
			return array();
		}

		$this->lineRetentionPresentationCache[$cacheKey] = $this->buildInvoiceLineRetentionPresentationRows($withholding, $langs);
		return $this->lineRetentionPresentationCache[$cacheKey];
	}

	private function getRetentionDocumentTypeFromObject($object)
	{
		if (!is_object($object) || empty($object->id) || empty($object->element)) {
			return '';
		}
		if ($object->element === 'invoice_supplier') {
			return KreaTaxSupplierInvoice::DOCUMENT_TYPE_SUPPLIER;
		}
		if ($object->element === 'facture') {
			return KreaTaxSupplierInvoice::DOCUMENT_TYPE_CUSTOMER;
		}
		return '';
	}

	private function resolveRenderedLineId($line)
	{
		if (!empty($line->id)) {
			return (int) $line->id;
		}
		if (!empty($line->rowid)) {
			return (int) $line->rowid;
		}
		return 0;
	}

	/**
	 * Build the Taxa Volta line presentation script.
	 *
	 * This remains display-only: stored line totals, VAT base, and SAF-T M99 source
	 * code are preserved on the generated deposit line.
	 *
	 * @param CommonObject         $object  Current document
	 * @param array<string,string> $context Line table context
	 * @return string
	 */
	private function buildVoltaLinePresentationScript($object, $context)
	{
		$voltaLines = $this->fetchVoltaPresentationLines($object, $context);
		if (empty($voltaLines)) {
			return '';
		}

		$groupedMode = $this->isVoltaGroupedMode();
		$lineIds = array();
		$hiddenLineIds = array();
		$totalsByParent = array();
		foreach ($voltaLines as $line) {
			$lineId = (int) $line->rowid;
			$lineIds[] = $lineId;
			$parentLineId = $this->getVoltaParentLineIdFromLine($line);
			if ($parentLineId <= 0) {
				continue;
			}
			if (!isset($totalsByParent[$parentLineId])) {
				$totalsByParent[$parentLineId] = array(
					'description' => '',
					'total_ht' => 0,
					'total_ttc' => 0,
					'multicurrency_total_ht' => 0,
					'multicurrency_total_ttc' => 0,
				);
			}
			if ($totalsByParent[$parentLineId]['description'] === '' && !empty($line->description)) {
				$totalsByParent[$parentLineId]['description'] = (string) $line->description;
			}
			$totalsByParent[$parentLineId]['total_ht'] += (float) price2num($line->total_ht, 'MT');
			$totalsByParent[$parentLineId]['total_ttc'] += (float) price2num($line->total_ttc, 'MT');
			$totalsByParent[$parentLineId]['multicurrency_total_ht'] += (float) price2num($line->multicurrency_total_ht, 'MT');
			$totalsByParent[$parentLineId]['multicurrency_total_ttc'] += (float) price2num($line->multicurrency_total_ttc, 'MT');
			if ($groupedMode) {
				$hiddenLineIds[] = $lineId;
			}
		}

		$parentRows = array();
		if ($groupedMode && !empty($totalsByParent)) {
			$parents = $this->fetchVoltaParentPresentationLines($object, $context, array_keys($totalsByParent));
			$displaySign = $this->getDocumentLineDisplaySign($object);
			foreach ($totalsByParent as $parentLineId => $totals) {
				if (empty($parents[$parentLineId])) {
					continue;
				}
				$parent = $parents[$parentLineId];
				$totalHt = (float) price2num($parent->total_ht, 'MT') + (float) $totals['total_ht'];
				$totalTtc = (float) price2num($parent->total_ttc, 'MT') + (float) $totals['total_ttc'];
				$multicurrencyTotalHt = (float) price2num($parent->multicurrency_total_ht, 'MT') + (float) $totals['multicurrency_total_ht'];
				$multicurrencyTotalTtc = (float) price2num($parent->multicurrency_total_ttc, 'MT') + (float) $totals['multicurrency_total_ttc'];

				$note = $this->formatVoltaGroupedNote((string) $totals['description'], (float) $totals['total_ttc']);

				$parentRows[(string) $parentLineId] = array(
					'total_ht' => price($displaySign * $totalHt),
					'total_ttc' => price($displaySign * $totalTtc),
					'multicurrency_total_ht' => price($displaySign * $multicurrencyTotalHt),
					'multicurrency_total_ttc' => price($displaySign * $multicurrencyTotalTtc),
					'note' => $note,
				);
			}
		}

		$payload = array(
			'lineIds' => array_values(array_unique($lineIds)),
			'hiddenLineIds' => array_values(array_unique($hiddenLineIds)),
			'parents' => $parentRows,
		);
		$payloadJson = json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
		if ($payloadJson === false) {
			dol_syslog('KreaTax Taxa Volta presentation payload encoding failed', LOG_ERR);
			return '';
		}

		$nonce = function_exists('getNonce') ? getNonce() : '';
		$nonceAttr = $nonce !== '' ? ' nonce="'.dol_escape_htmltag($nonce).'"' : '';
		$script = '(function(){'
			. 'var data='.$payloadJson.';'
			. 'function byId(id){return document.getElementById("row-"+id)||document.querySelector("#tablelines tr[data-id=\""+id+"\"]")||document.querySelector("tr[data-id=\""+id+"\"]");}'
			. 'function cleanM99(row){var cell=row?row.querySelector("td.linecolvat"):null;if(cell){cell.innerHTML=cell.innerHTML.replace(/\\s*\\(M99\\)/g,"");}}'
			. 'function setCell(row,selector,value){var cell=row?row.querySelector(selector):null;if(cell&&value!==null&&value!==undefined&&value!==""){cell.innerHTML=value;}}'
			. 'function applyVoltaPresentation(){'
			. '(data.lineIds||[]).forEach(function(id){cleanM99(byId(id));});'
			. '(data.hiddenLineIds||[]).forEach(function(id){var row=byId(id);if(row){row.style.display="none";row.classList.add("kreatax-volta-grouped-hidden");}});'
			. 'Object.keys(data.parents||{}).forEach(function(id){var row=byId(id);var item=data.parents[id];if(!row||!item){return;}'
			. 'setCell(row,"td.linecolht",item.total_ht);'
			. 'setCell(row,"td.linecolttc",item.total_ttc);'
			. 'setCell(row,"td.linecolutotalht_currency",item.multicurrency_total_ht);'
			. 'var desc=row.querySelector("td.linecoldescription");'
			. 'if(desc&&item.note&&!desc.querySelector(".kreatax-volta-grouped-note")){var note=document.createElement("div");note.className="opacitymedium small kreatax-volta-grouped-note";note.textContent=item.note;desc.appendChild(note);}'
			. '});'
			. '}'
			. 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",applyVoltaPresentation);}else{applyVoltaPresentation();}'
			. 'setTimeout(applyVoltaPresentation,250);'
			. 'setTimeout(applyVoltaPresentation,1000);'
			. '})();';

		return '<script'.$nonceAttr.'>'.$script.'</script>';
	}

	/**
	 * Fetch generated Taxa Volta lines for document-card presentation.
	 *
	 * @param CommonObject         $object  Current document
	 * @param array<string,string> $context Line table context
	 * @return array<int,Object>
	 */
	private function fetchVoltaPresentationLines($object, $context)
	{
		global $conf;

		$entityFilter = function_exists('getEntity') ? getEntity($context['entity_element']) : (string) ((int) $conf->entity);
		$sql = 'SELECT l.rowid, l.fk_parent_line, l.extraparams, l.description, l.total_ht, l.total_ttc, l.multicurrency_total_ht, l.multicurrency_total_ttc';
		$sql .= ' FROM '.MAIN_DB_PREFIX.$context['line_table'].' as l';
		$sql .= ' INNER JOIN '.MAIN_DB_PREFIX.$context['document_table'].' as d ON d.rowid = l.'.$context['invoice_fk_field'];
		$sql .= ' WHERE l.'.$context['invoice_fk_field'].' = '.((int) $object->id);
		$sql .= ' AND d.entity IN ('.$entityFilter.')';
		$sql .= ' AND l.special_code = '.((int) KreaEcoFeeEcoLineManager::KREATAX_VOLTA_SPECIAL_CODE);
		$sql .= ' ORDER BY l.rang, l.rowid';

		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog('KreaTax Taxa Volta presentation line lookup failed: '.$this->db->lasterror(), LOG_ERR);
			return array();
		}

		$lines = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$lines[] = $obj;
		}
		$this->db->free($resql);

		return $lines;
	}

	/**
	 * Fetch parent lines needed to display grouped Taxa Volta totals.
	 *
	 * @param CommonObject         $object        Current document
	 * @param array<string,string> $context       Line table context
	 * @param int[]                $parentLineIds Parent line ids
	 * @return array<int,Object>
	 */
	private function fetchVoltaParentPresentationLines($object, $context, $parentLineIds)
	{
		global $conf;

		$ids = array();
		foreach ($parentLineIds as $parentLineId) {
			$parentLineId = (int) $parentLineId;
			if ($parentLineId > 0) {
				$ids[$parentLineId] = $parentLineId;
			}
		}
		if (empty($ids)) {
			return array();
		}

		$entityFilter = function_exists('getEntity') ? getEntity($context['entity_element']) : (string) ((int) $conf->entity);
		$sql = 'SELECT p.rowid, p.total_ht, p.total_ttc, p.multicurrency_total_ht, p.multicurrency_total_ttc';
		$sql .= ' FROM '.MAIN_DB_PREFIX.$context['line_table'].' as p';
		$sql .= ' INNER JOIN '.MAIN_DB_PREFIX.$context['document_table'].' as d ON d.rowid = p.'.$context['invoice_fk_field'];
		$sql .= ' WHERE p.'.$context['invoice_fk_field'].' = '.((int) $object->id);
		$sql .= ' AND d.entity IN ('.$entityFilter.')';
		$sql .= ' AND p.rowid IN ('.implode(',', $ids).')';

		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog('KreaTax Taxa Volta parent presentation line lookup failed: '.$this->db->lasterror(), LOG_ERR);
			return array();
		}

		$parents = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$parents[(int) $obj->rowid] = $obj;
		}
		$this->db->free($resql);

		return $parents;
	}

	/**
	 * Format the grouped Taxa Volta note shown under the parent product line.
	 *
	 * @param string $description Generated Volta line description
	 * @param float  $amount      Generated Volta line total amount
	 * @return string
	 */
	private function formatVoltaGroupedNote($description, $amount)
	{
		global $conf, $langs;

		$note = trim((string) $description);
		if ($note === '') {
			return '';
		}

		$note = preg_replace('/^\s*:\s*/', '', $note);
		$currencySymbol = is_object($langs) ? $langs->getCurrencySymbol($conf->currency) : '';
		if ($currencySymbol === '') {
			$currencySymbol = '€';
		}
		$amountLabel = price((float) $amount, 0, $langs).$currencySymbol;

		$matches = array();
		if (preg_match('/^(Dep(?:ó|o)sito SDR)\s*-\s*(.+)$/u', $note, $matches)) {
			return $matches[1].' '.$amountLabel.' - '.$matches[2];
		}

		return $note.' '.$amountLabel;
	}

	/**
	 * Return the parent line id of a generated Taxa Volta line.
	 *
	 * @param Object $line Document line
	 * @return int
	 */
	private function getVoltaParentLineIdFromLine($line)
	{
		if (!empty($line->fk_parent_line)) {
			return (int) $line->fk_parent_line;
		}

		$extraParams = array();
		if (!empty($line->extraparams) && is_array($line->extraparams)) {
			$extraParams = $line->extraparams;
		} elseif (!empty($line->extraparams)) {
			$decoded = json_decode((string) $line->extraparams, true);
			if (is_array($decoded)) {
				$extraParams = $decoded;
			}
		}

		if (!empty($extraParams[KreaEcoFeeEcoLineManager::KREATAX_VISIBLE_FEE_PARENT_EXTRA_PARAM])) {
			return (int) $extraParams[KreaEcoFeeEcoLineManager::KREATAX_VISIBLE_FEE_PARENT_EXTRA_PARAM];
		}

		return 0;
	}

	/**
	 * Check if Taxa Volta should be grouped into displayed parent line totals.
	 *
	 * @return bool
	 */
	private function isVoltaGroupedMode()
	{
		return getDolGlobalString('KREATAX_VOLTA_TOTAL_MODE', KreaEcoFeeEcoLineManager::KREATAX_VOLTA_TOTAL_MODE_GROUPED) === KreaEcoFeeEcoLineManager::KREATAX_VOLTA_TOTAL_MODE_GROUPED;
	}

	/**
	 * Return line-table metadata for documents that can contain Taxa Volta lines.
	 *
	 * @param CommonObject $object   Current document
	 * @param string[]     $contexts Active hook contexts
	 * @return array<string,string>
	 */
	private function getVoltaDocumentLineContext($object, $contexts)
	{
		$element = $this->getObjectElement($object);
		if ($element === 'facture' || in_array('invoicecard', $contexts, true)) {
			return array('line_table' => 'facturedet', 'document_table' => 'facture', 'invoice_fk_field' => 'fk_facture', 'entity_element' => 'invoice');
		}
		if ($element === 'invoice_supplier' || in_array('invoicesuppliercard', $contexts, true)) {
			return array('line_table' => 'facture_fourn_det', 'document_table' => 'facture_fourn', 'invoice_fk_field' => 'fk_facture_fourn', 'entity_element' => 'supplier_invoice');
		}
		if ($element === 'propal' || in_array('propalcard', $contexts, true)) {
			return array('line_table' => 'propaldet', 'document_table' => 'propal', 'invoice_fk_field' => 'fk_propal', 'entity_element' => 'propal');
		}
		if ($element === 'commande' || in_array('ordercard', $contexts, true)) {
			return array('line_table' => 'commandedet', 'document_table' => 'commande', 'invoice_fk_field' => 'fk_commande', 'entity_element' => 'commande');
		}

		return array();
	}

	/**
	 * Return the sign used by Dolibarr for card line totals.
	 *
	 * @param CommonObject $object Current document
	 * @return int
	 */
	private function getDocumentLineDisplaySign($object)
	{
		$element = $this->getObjectElement($object);
		if (!getDolGlobalString('INVOICE_POSITIVE_CREDIT_NOTE_SCREEN') || !in_array($element, array('facture', 'invoice_supplier'), true) || !isset($object->type)) {
			return 1;
		}

		$class = get_class($object);
		if (defined($class.'::TYPE_CREDIT_NOTE') && (int) $object->type === (int) constant($class.'::TYPE_CREDIT_NOTE')) {
			return -1;
		}

		return 1;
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
		if (!empty($invoice->paye)) {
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
		if ((int) $withholding->status === KreaTaxSupplierInvoice::STATUS_ACCOUNTED) {
			$this->supplierPaymentStateCache[$invoiceId] = null;
			return null;
		}

		$totalWithholding = (float) price2num((float) $withholding->amount, 'MT');
		$settledWithholding = $this->fetchSettledWithholdingAmount($withholding);
		$outstandingWithholding = (float) price2num(max(0, $totalWithholding - $settledWithholding), 'MT');
		if ($totalWithholding <= 0 || $outstandingWithholding <= 0) {
			$this->supplierPaymentStateCache[$invoiceId] = null;
			return null;
		}

		$this->supplierPaymentStateCache[$invoiceId] = array(
			'invoice' => $invoice,
			'withholding' => $withholding,
			'total_withholding' => $totalWithholding,
			'withholding_amount' => $outstandingWithholding,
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
		if ($result <= 0) {
			$profile->fk_product = (int) $object->id;
			$profile->withholding_applicable = 0;
			$profile->withholding_category = 'NONE';
			$profile->fk_default_rule = 0;
			$profile->taxable_base_percent = 100;
		}

		require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
		$form = new Form($this->db);
		$canWrite = $user->hasRight('kreatax', 'productprofile', 'write') || $user->hasRight('kreatax', 'setup', 'admin');
		$disabled = $canWrite ? '' : ' disabled';

		if ($result <= 0 && !$canWrite) {
			return '<tr><td colspan="2">'.$langs->trans('KreaTaxNoProductProfile').'</td></tr>';
		}
		$html = '';
		$html .= '<tr><td>'.$this->productCardLabelWithHelp($form, $langs, 'KreaTaxProductWithholdingApplicable', 'KreaTaxProductWithholdingApplicableHelp').'</td><td>'.$form->selectyesno('kreatax_productprofile_withholding_applicable', $profile->withholding_applicable, 1, !$canWrite).'</td></tr>';
		$html .= '<tr><td>'.$this->productCardLabelWithHelp($form, $langs, 'KreaTaxWithholdingCategory', 'KreaTaxWithholdingCategoryHelp').'</td><td>'.$form->selectarray('kreatax_productprofile_withholding_category', KreaTaxProductProfile::withholdingCategoryOptions($langs), $profile->withholding_category, 0, 0, 0, '', 0, 0, 0, '', 'minwidth500', 1).'</td></tr>';
		$html .= '<tr><td>'.$this->productCardLabelWithHelp($form, $langs, 'KreaTaxDefaultRule', 'KreaTaxDefaultRuleHelp').'</td><td>'.$form->selectarray('kreatax_productprofile_fk_default_rule', $this->ruleOptionsForProductProfile($langs), $profile->fk_default_rule, 0, 0, 0, '', 0, 0, 0, '', 'minwidth500', 1).'</td></tr>';
		$html .= '<tr><td>'.$this->productCardLabelWithHelp($form, $langs, 'KreaTaxTaxableBasePercent', 'KreaTaxTaxableBasePercentHelp').'</td><td><input class="flat maxwidth75" name="kreatax_productprofile_taxable_base_percent" value="'.dol_escape_htmltag(price($profile->taxable_base_percent)).'"'.$disabled.'> %</td></tr>';
		return $html;
	}

	/**
	 * Render a product-card label with Dolibarr's native help icon.
	 *
	 * @param Form      $form     Dolibarr form helper
	 * @param Translate $langs    Language handler
	 * @param string    $labelKey Translation key for the label
	 * @param string    $helpKey  Translation key for the help tooltip
	 * @return string
	 */
	private function productCardLabelWithHelp($form, $langs, $labelKey, $helpKey)
	{
		$label = $langs->trans($labelKey);
		$help = $langs->trans($helpKey);

		if ($help === $helpKey || $help === '') {
			return $label;
		}

		return $form->textwithpicto($label, $help);
	}

	private function canViewProductProfile($user)
	{
		return $user->hasRight('kreatax', 'withholding', 'read') || $user->hasRight('kreatax', 'productprofile', 'write') || $user->hasRight('kreatax', 'setup', 'admin');
	}

	private function saveProductProfileFromProductCard($object)
	{
		global $langs, $user;

		if (empty($object->id) || $this->getObjectElement($object) !== 'product') {
			return 0;
		}
		if (!$this->isRetentionFeatureEnabled()) {
			return 0;
		}
		if (!$user->hasRight('kreatax', 'productprofile', 'write') && !$user->hasRight('kreatax', 'setup', 'admin')) {
			accessforbidden();
		}
		if (empty($_SESSION['newtoken']) || GETPOST('token', 'alpha') !== $_SESSION['newtoken']) {
			accessforbidden($langs->trans('KreaTaxBadToken'));
		}

		$profile = new KreaTaxProductProfile($this->db);
		$profile->fk_product = (int) $object->id;
		$profile->withholding_applicable = GETPOSTINT('kreatax_productprofile_withholding_applicable');
		$profile->withholding_category = GETPOST('kreatax_productprofile_withholding_category', 'alphanohtml');
		$profile->fk_default_rule = GETPOSTINT('kreatax_productprofile_fk_default_rule');
		$profile->taxable_base_percent = price2num(GETPOST('kreatax_productprofile_taxable_base_percent', 'alphanohtml'), 'MU');

		if ($profile->createOrUpdate($user) > 0) {
			setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
		} else {
			setEventMessages($profile->error, $profile->errors, 'errors');
		}

		return 0;
	}

	private function hasPostedProductProfileFields()
	{
		return GETPOST('kreatax_productprofile_withholding_category', 'alphanohtml') !== '';
	}

	private function ruleOptionsForProductProfile($langs)
	{
		$options = array(0 => '');
		$ruleDao = new KreaTaxRule($this->db);
		foreach ($ruleDao->listActive() as $rule) {
			$options[(int) $rule->id] = $rule->displayLabel($langs);
		}
		return $options;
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

	private function renderEcoFeeProductOptions($parameters, $object, $action = '')
	{
		if ((!$this->isEcoFeeFeatureEnabled() && !$this->isRetentionFeatureEnabled()) || !is_object($object) || $this->getObjectElement($object) !== 'product') {
			return;
		}

		global $extrafields, $langs;
		$langs->load('kreatax@kreatax');

		$contexts = $this->contexts($parameters);
		$isProductCardViewMode = in_array('productcard', $contexts, true) && $this->isProductCardViewMode($action);
		$tableElement = !empty($object->table_element) ? $object->table_element : 'product';
		$enabledVisibleFeePrefixes = $this->enabledProductCardVisibleFeePrefixes();
		$enabledProductCardPrefixes = $enabledVisibleFeePrefixes;
		if ($this->isRetentionFeatureEnabled()) {
			$enabledProductCardPrefixes[] = 'kreatax_productprofile_';
		}
		if (empty($enabledProductCardPrefixes) && !$isProductCardViewMode) {
			return;
		}

		$ecoLabels = array();
		if (is_object($extrafields)) {
			if ($isProductCardViewMode) {
				$this->filterProductCardKreaTaxExtraFields($extrafields, $tableElement, array());
				return;
			} else {
				$this->filterProductCardKreaTaxExtraFields($extrafields, $tableElement, $enabledVisibleFeePrefixes);
				$this->hydrateProductCardKreaTaxExtraFieldHelp($extrafields, $tableElement);
			}
		}
		if (is_object($extrafields) && !empty($extrafields->attributes[$tableElement]['label']) && is_array($extrafields->attributes[$tableElement]['label'])) {
			$labels = $extrafields->attributes[$tableElement]['label'];
			$otherLabels = array();
			foreach ($labels as $key => $label) {
				if ($this->startsWithAny((string) $key, $enabledVisibleFeePrefixes)) {
					$ecoLabels[$key] = $label;
				} else {
					$otherLabels[$key] = $label;
				}
			}
			if (!empty($ecoLabels) && !empty($otherLabels)) {
				$extrafields->attributes[$tableElement]['label'] = $otherLabels + $ecoLabels;
			}
		}

		if ($this->isNativeProductCardContext($parameters) && (!empty($ecoLabels) || $this->isRetentionFeatureEnabled())) {
			$groups = $this->productCardKreaTaxFieldGroups($langs);
			if (!empty($groups)) {
				print $this->buildProductCardKreaTaxGroupingScriptRow($this->moduleDisplayName($langs), $groups, $this->productCardIabaSubtypeConfig($langs), 2, 'kreatax-visible-fee');
			}
		}
	}

	/**
	 * Build product-card KreaTax field groups in the same order they should be displayed.
	 *
	 * @param Translate $langs Language handler
	 * @return array<int,array<string,mixed>>
	 */
	private function productCardKreaTaxFieldGroups($langs)
	{
		$groups = array();
		if (getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0)) {
			$groups[] = array(
				'key' => 'ecofee',
				'title' => $this->translatedProductCardTitle($langs, 'KreaTaxEcoFee', 'EcoValor'),
				'visibility' => 'toggle',
				'toggle_field' => 'kreaecofee_calc',
				'common_fields' => array('kreaecofee_calc'),
				'fields' => array(
					'kreaecofee_calc',
					'kreaecofee_scheme',
					'kreaecofee_stream',
					'kreaecofee_material',
					'kreaecofee_packaging_type',
					'kreaecofee_ecomodulation',
					'kreaecofee_rate_source',
					'kreaecofee_rate',
					'kreaecofee_basis',
					'kreaecofee_kg_per_unit',
					'kreaecofee_line_product',
					'kreaecofee_line_label',
				),
			);
		}
		if (getDolGlobalInt('KREATAX_VOLTA_ENABLED', 0)) {
			$groups[] = array(
				'key' => 'volta',
				'title' => $this->translatedProductCardTitle($langs, 'KreaTaxVolta', 'Taxa Volta'),
				'visibility' => 'toggle',
				'toggle_field' => 'kreatavolta_calc',
				'common_fields' => array('kreatavolta_calc'),
				'fields' => array(
					'kreatavolta_calc',
					'kreatavolta_containers_per_unit',
					'kreatavolta_line_label',
				),
			);
		}
		if (getDolGlobalInt('KREATAX_IEC_ENABLED', 0)) {
			$groups[] = array(
				'key' => 'iaba',
				'title' => $this->translatedProductCardTitle($langs, 'KreaTaxIec', 'IABA'),
				'visibility' => 'iaba',
				'fields' => array(
					'kreataxiec_calc',
					'kreataxiec_category',
					'kreataxiec_line_label',
					'kreataxiec_region',
					'kreataxiec_volume_liters',
					'kreataxiec_abv_percent',
					'kreataxiec_plato',
					'kreataxiec_sugar_g_per_l',
					'kreataxiec_net_kg',
					'kreataxiec_added_sugar_or_sweetener',
					'kreataxiec_exempt_non_alcoholic',
					'kreataxiec_small_producer_reduction',
					'kreataxiec_madeira_spirit_rate',
					'kreataxiec_special_reduction_percent',
					'kreataxiec_rate_per_liter',
					'kreataxiec_type',
				),
			);
		}
		if ($this->isRetentionFeatureEnabled()) {
			$groups[] = array(
				'key' => 'withholding',
				'title' => $this->translatedProductCardTitle($langs, 'KreaTaxWithholding', 'Withholding Tax'),
				'visibility' => 'toggle',
				'toggle_field' => 'kreatax_productprofile_withholding_applicable',
				'common_fields' => array('kreatax_productprofile_withholding_applicable'),
				'fields' => array(
					'kreatax_productprofile_withholding_applicable',
					'kreatax_productprofile_withholding_category',
					'kreatax_productprofile_fk_default_rule',
					'kreatax_productprofile_taxable_base_percent',
				),
			);
		}

		return $groups;
	}

	/**
	 * Return product-card IABA subtype visibility configuration.
	 *
	 * The stored extrafield keys remain IEC-prefixed for upgrade compatibility,
	 * but category selection is the single active IABA subtype for calculation.
	 *
	 * @param Translate $langs Language handler
	 * @return array<string,mixed>
	 */
	private function productCardIabaSubtypeConfig($langs)
	{
		return array(
			'calc_field' => 'kreataxiec_calc',
			'category_field' => 'kreataxiec_category',
			'common_fields' => array('kreataxiec_calc', 'kreataxiec_category', 'kreataxiec_line_label'),
			'default_title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaSubtypeDetails', 'IABA subtype settings'),
			'all_fields' => array(
				'kreataxiec_calc',
				'kreataxiec_category',
				'kreataxiec_line_label',
				'kreataxiec_region',
				'kreataxiec_volume_liters',
				'kreataxiec_abv_percent',
				'kreataxiec_plato',
				'kreataxiec_sugar_g_per_l',
				'kreataxiec_net_kg',
				'kreataxiec_added_sugar_or_sweetener',
				'kreataxiec_exempt_non_alcoholic',
				'kreataxiec_small_producer_reduction',
				'kreataxiec_madeira_spirit_rate',
				'kreataxiec_special_reduction_percent',
				'kreataxiec_rate_per_liter',
				'kreataxiec_type',
			),
			'fields_by_category' => array(
				'' => array(
					'title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaLegacySettings', 'IABA legacy manual settings'),
					'fields' => array('kreataxiec_volume_liters', 'kreataxiec_rate_per_liter', 'kreataxiec_type'),
				),
				'BEER' => array(
					'title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaAlcoholSettings', 'IABA alcoholic product settings'),
					'fields' => array('kreataxiec_region', 'kreataxiec_volume_liters', 'kreataxiec_abv_percent', 'kreataxiec_plato', 'kreataxiec_small_producer_reduction', 'kreataxiec_special_reduction_percent'),
				),
				'WINE' => array(
					'title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaAlcoholSettings', 'IABA alcoholic product settings'),
					'fields' => array('kreataxiec_region', 'kreataxiec_volume_liters', 'kreataxiec_special_reduction_percent'),
				),
				'OTHER_FERMENTED' => array(
					'title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaAlcoholSettings', 'IABA alcoholic product settings'),
					'fields' => array('kreataxiec_region', 'kreataxiec_volume_liters', 'kreataxiec_small_producer_reduction', 'kreataxiec_special_reduction_percent'),
				),
				'INTERMEDIATE' => array(
					'title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaAlcoholSettings', 'IABA alcoholic product settings'),
					'fields' => array('kreataxiec_region', 'kreataxiec_volume_liters', 'kreataxiec_small_producer_reduction', 'kreataxiec_special_reduction_percent'),
				),
				'SPIRIT' => array(
					'title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaAlcoholSettings', 'IABA alcoholic product settings'),
					'fields' => array('kreataxiec_region', 'kreataxiec_volume_liters', 'kreataxiec_abv_percent', 'kreataxiec_small_producer_reduction', 'kreataxiec_madeira_spirit_rate', 'kreataxiec_special_reduction_percent'),
				),
				'ETHYL_ALCOHOL' => array(
					'title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaAlcoholSettings', 'IABA alcoholic product settings'),
					'fields' => array('kreataxiec_region', 'kreataxiec_volume_liters', 'kreataxiec_abv_percent', 'kreataxiec_small_producer_reduction', 'kreataxiec_madeira_spirit_rate', 'kreataxiec_special_reduction_percent'),
				),
				'SWEETENED_DRINK' => array(
					'title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaSweetenedSettings', 'IABA sweetened drink settings'),
					'fields' => array('kreataxiec_volume_liters', 'kreataxiec_sugar_g_per_l', 'kreataxiec_added_sugar_or_sweetener', 'kreataxiec_exempt_non_alcoholic'),
				),
				'LIQUID_CONCENTRATE' => array(
					'title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaLiquidConcentrateSettings', 'IABA liquid concentrate settings'),
					'fields' => array('kreataxiec_volume_liters', 'kreataxiec_sugar_g_per_l'),
				),
				'SOLID_CONCENTRATE' => array(
					'title' => $this->translatedProductCardTitle($langs, 'KreaTaxProductCardIabaSolidConcentrateSettings', 'IABA solid concentrate settings'),
					'fields' => array('kreataxiec_net_kg', 'kreataxiec_sugar_g_per_l'),
				),
			),
		);
	}

	/**
	 * Return a translated product-card title with a safe fallback.
	 *
	 * @param Translate $langs    Language handler
	 * @param string    $key      Translation key
	 * @param string    $fallback Fallback label
	 * @return string
	 */
	private function translatedProductCardTitle($langs, $key, $fallback)
	{
		$label = $langs->transnoentitiesnoconv($key);
		return ($label === $key || $label === '') ? $fallback : $label;
	}

	/**
	 * Return translated module display name with a safe fallback.
	 *
	 * @param Translate $langs Language handler
	 * @return string
	 */
	private function moduleDisplayName($langs)
	{
		$label = $langs->transnoentitiesnoconv('ModuleKreaTaxName');
		return ($label === 'ModuleKreaTaxName' || $label === '') ? 'KreaTax' : $label;
	}

	/**
	 * Return active product-card visible-fee extrafield prefixes.
	 *
	 * @return string[]
	 */
	private function enabledProductCardVisibleFeePrefixes()
	{
		$prefixes = array();
		if (getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0)) {
			$prefixes[] = 'kreaecofee_';
		}
		if (getDolGlobalInt('KREATAX_VOLTA_ENABLED', 0)) {
			$prefixes[] = 'kreatavolta_';
		}
		if (getDolGlobalInt('KREATAX_IEC_ENABLED', 0)) {
			$prefixes[] = 'kreataxiec_';
		}
		return $prefixes;
	}

	/**
	 * Remove inactive KreaTax visible-fee extrafields from product-card rendering metadata.
	 *
	 * @param ExtraFields $extrafields     Dolibarr extrafields handler
	 * @param string      $tableElement    Product table element key
	 * @param string[]    $enabledPrefixes Active KreaTax visible-fee prefixes
	 * @return void
	 */
	private function filterProductCardKreaTaxExtraFields($extrafields, $tableElement, $enabledPrefixes)
	{
		if (empty($extrafields->attributes[$tableElement]) || !is_array($extrafields->attributes[$tableElement])) {
			return;
		}

		$knownPrefixes = array('kreaecofee_', 'kreatavolta_', 'kreataxiec_');
		foreach ($extrafields->attributes[$tableElement] as $attributeName => $values) {
			if (!is_array($values)) {
				continue;
			}
			foreach (array_keys($values) as $key) {
				$key = (string) $key;
				if ($this->startsWithAny($key, $knownPrefixes) && !$this->startsWithAny($key, $enabledPrefixes)) {
					unset($extrafields->attributes[$tableElement][$attributeName][$key]);
				}
			}
		}
	}

	/**
	 * Add KreaTax product-card help keys to runtime extrafield metadata.
	 *
	 * @param ExtraFields $extrafields  Dolibarr extrafields handler
	 * @param string      $tableElement Product table element key
	 * @return void
	 */
	private function hydrateProductCardKreaTaxExtraFieldHelp($extrafields, $tableElement)
	{
		if (empty($extrafields->attributes[$tableElement]) || !is_array($extrafields->attributes[$tableElement])) {
			return;
		}
		if (empty($extrafields->attributes[$tableElement]['label']) || !is_array($extrafields->attributes[$tableElement]['label'])) {
			return;
		}

		$helpByKey = array(
			'kreaecofee_calc' => 'KreaTaxEcoFeeCalculateHelp',
			'kreaecofee_scheme' => 'KreaTaxEcoFeeSchemeHelp',
			'kreaecofee_stream' => 'KreaTaxEcoFeeStreamHelp',
			'kreaecofee_material' => 'KreaTaxEcoFeeMaterialHelp',
			'kreaecofee_packaging_type' => 'KreaTaxEcoFeePackagingTypeHelp',
			'kreaecofee_ecomodulation' => 'KreaTaxEcoFeeEcomodulationHelp',
			'kreaecofee_rate_source' => 'KreaTaxEcoFeeRateSourceHelp',
			'kreaecofee_rate' => 'KreaTaxEcoFeeRateHelp',
			'kreaecofee_basis' => 'KreaTaxEcoFeeBasisHelp',
			'kreaecofee_kg_per_unit' => 'KreaTaxEcoFeeKgPerUnitHelp',
			'kreaecofee_line_product' => 'KreaTaxEcoFeeLineProductHelp',
			'kreaecofee_line_label' => 'KreaTaxEcoFeeLineLabelHelp',
			'kreatavolta_calc' => 'KreaTaxVoltaCalculateHelp',
			'kreatavolta_containers_per_unit' => 'KreaTaxVoltaContainersPerUnitHelp',
			'kreatavolta_line_label' => 'KreaTaxVoltaLineLabelHelp',
			'kreataxiec_calc' => 'KreaTaxIecCalculateHelp',
			'kreataxiec_category' => 'KreaTaxIecCategoryHelp',
			'kreataxiec_region' => 'KreaTaxIecRegionHelp',
			'kreataxiec_volume_liters' => 'KreaTaxIecVolumeLitersHelp',
			'kreataxiec_abv_percent' => 'KreaTaxIecAbvPercentHelp',
			'kreataxiec_plato' => 'KreaTaxIecPlatoHelp',
			'kreataxiec_sugar_g_per_l' => 'KreaTaxIecSugarGPerLHelp',
			'kreataxiec_net_kg' => 'KreaTaxIecNetKgHelp',
			'kreataxiec_added_sugar_or_sweetener' => 'KreaTaxIecAddedSugarOrSweetenerHelp',
			'kreataxiec_exempt_non_alcoholic' => 'KreaTaxIecExemptNonAlcoholicHelp',
			'kreataxiec_small_producer_reduction' => 'KreaTaxIecSmallProducerReductionHelp',
			'kreataxiec_madeira_spirit_rate' => 'KreaTaxIecMadeiraSpiritRateHelp',
			'kreataxiec_special_reduction_percent' => 'KreaTaxIecSpecialReductionPercentHelp',
			'kreataxiec_rate_per_liter' => 'KreaTaxIecRatePerLiterHelp',
			'kreataxiec_type' => 'KreaTaxIecTypeHelp',
			'kreataxiec_line_label' => 'KreaTaxIecLineLabelHelp',
		);

		if (empty($extrafields->attributes[$tableElement]['help']) || !is_array($extrafields->attributes[$tableElement]['help'])) {
			$extrafields->attributes[$tableElement]['help'] = array();
		}

		foreach ($helpByKey as $key => $helpKey) {
			if (array_key_exists($key, $extrafields->attributes[$tableElement]['label'])) {
				$extrafields->attributes[$tableElement]['help'][$key] = $helpKey;
			}
		}
	}

	/**
	 * Test if a value starts with any prefix.
	 *
	 * @param string   $value    Value to test
	 * @param string[] $prefixes Prefix list
	 * @return bool
	 */
	private function startsWithAny($value, $prefixes)
	{
		foreach ($prefixes as $prefix) {
			if ($prefix !== '' && strpos($value, $prefix) === 0) {
				return true;
			}
		}
		return false;
	}

	private function isNativeProductCardContext($parameters)
	{
		$context = implode(':', $this->contexts($parameters));
		if (strpos($context, 'productcard') === false) {
			return false;
		}

		$scriptPath = isset($_SERVER['PHP_SELF']) ? (string) $_SERVER['PHP_SELF'] : '';
		if ($scriptPath === '' && isset($_SERVER['SCRIPT_NAME'])) {
			$scriptPath = (string) $_SERVER['SCRIPT_NAME'];
		}

		return (strpos($scriptPath, '/product/card.php') !== false);
	}

	/**
	 * Product-card KreaTax fields are setup fields and must stay out of view mode.
	 *
	 * @param string $action Current Dolibarr action
	 * @return bool
	 */
	private function isProductCardViewMode($action)
	{
		return !in_array((string) $action, array('create', 'edit'), true);
	}

	private function buildProductCardKreaTaxGroupingScriptRow($title, $groups, $iabaConfig, $colspan, $marker)
	{
		$nonce = function_exists('getNonce') ? getNonce() : '';
		$nonceAttr = $nonce !== '' ? ' nonce="'.dol_escape_htmltag($nonce).'"' : '';
		$titleJson = json_encode((string) $title);
		$groupsJson = json_encode(array_values($groups));
		$iabaJson = json_encode($iabaConfig);
		$markerJson = json_encode((string) $marker);
		$colspanInt = (int) $colspan;

		$script = '(function(){'
			. 'var title='.$titleJson.';'
			. 'var groups='.$groupsJson.';'
			. 'var iaba='.$iabaJson.';'
			. 'var marker='.$markerJson.';'
			. 'var colspan='.$colspanInt.';'
			. 'function addNode(nodes,node){'
			. 'if(node&&nodes.indexOf(node)===-1){nodes.push(node);}'
			. '}'
			. 'function nodesForField(field){'
			. 'var nodes=[];'
			. 'if(!field){return nodes;}'
			. 'var names=["options_"+field,field];'
			. 'for(var i=0;i<names.length;i++){'
			. 'var named=document.getElementsByName(names[i]);'
			. 'for(var n=0;n<named.length;n++){addNode(nodes,named[n]);}'
			. 'addNode(nodes,document.getElementById(names[i]));'
			. '}'
			. 'return nodes;'
			. '}'
			. 'function closestRow(node){'
			. 'if(!node){return null;}'
			. 'if(node.closest){return node.closest("tr");}'
			. 'var cur=node;'
			. 'while(cur&&cur.tagName){if(String(cur.tagName).toLowerCase()==="tr"){return cur;}cur=cur.parentNode;}'
			. 'return null;'
			. '}'
			. 'function addRow(rows,row){'
			. 'if(row&&rows.indexOf(row)===-1){rows.push(row);}'
			. '}'
			. 'function rowsForField(field){'
			. 'var rows=[];'
			. 'if(!field){return rows;}'
			. 'var nodes=nodesForField(field);'
			. 'for(var n=0;n<nodes.length;n++){'
			. 'addRow(rows,closestRow(nodes[n]));'
			. '}'
			. 'return rows;'
			. '}'
			. 'function firstRowForField(field){'
			. 'var rows=rowsForField(field);'
			. 'return rows.length?rows[0]:null;'
			. '}'
			. 'function rowsForFields(fields){'
			. 'var rows=[];'
			. 'if(!Array.isArray(fields)){return rows;}'
			. 'for(var i=0;i<fields.length;i++){'
			. 'var fieldRows=rowsForField(fields[i]);'
			. 'for(var r=0;r<fieldRows.length;r++){addRow(rows,fieldRows[r]);}'
			. '}'
			. 'return rows;'
			. '}'
			. 'function blockForParent(blocks,parent){'
			. 'for(var i=0;i<blocks.length;i++){if(blocks[i].parent===parent){return blocks[i];}}'
			. 'var block={parent:parent,sections:[]};'
			. 'blocks.push(block);'
			. 'return block;'
			. '}'
			. 'function rowsByParent(rows){'
			. 'var blocks=[];'
			. 'for(var i=0;i<rows.length;i++){'
			. 'var parent=rows[i]&&rows[i].parentNode?rows[i].parentNode:null;'
			. 'if(!parent){continue;}'
			. 'var block=blockForParent(blocks,parent);'
			. 'addRow(block.rows||(block.rows=[]),rows[i]);'
			. '}'
			. 'return blocks;'
			. '}'
			. 'function ensureHeader(parent,className,text,before){'
			. 'if(!parent){return null;}'
			. 'var matches=parent.getElementsByClassName?parent.getElementsByClassName(className):[];'
			. 'var tr=matches.length?matches[0]:null;'
			. 'if(!tr){'
			. 'var isSectionHeader=className.indexOf("krea-module-subseparator-")===0||className==="krea-module-iaba-subtype";'
			. 'tr=document.createElement("tr");'
			. 'tr.className=(isSectionHeader?className:"liste_titre "+className);'
			. 'tr.style.setProperty("background","transparent","important");'
			. 'var td=document.createElement("td");'
			. 'td.setAttribute("colspan",String(colspan));'
			. 'td.style.setProperty("background","transparent","important");'
			. 'if(isSectionHeader){'
			. 'td.style.setProperty("border-top","1px solid #ddd","important");'
			. 'td.style.setProperty("border-bottom","0","important");'
			. 'td.style.setProperty("padding-top","12px","important");'
			. 'td.style.setProperty("padding-bottom","4px","important");'
			. '}'
			. 'tr.appendChild(td);'
			. 'parent.insertBefore(tr,before||parent.firstChild);'
			. '}'
			. 'if(tr.cells&&tr.cells.length){tr.cells[0].textContent=text;}'
			. 'return tr;'
			. '}'
			. 'function normalizeCategory(value){'
			. 'value=String(value||"").toUpperCase().replace(/[\\-\\/\\s]+/g,"_").replace(/_+/g,"_");'
			. 'if(value==="IABA"||value==="IEC"){return "";}'
			. 'return value;'
			. '}'
			. 'function getFieldValue(field){'
			. 'if(!field){return "";}'
			. 'var nodes=nodesForField(field);'
			. 'var hasCheckable=false;'
			. 'for(var n=0;n<nodes.length;n++){'
			. 'var node=nodes[n];'
			. 'var type=String(node.type||"").toLowerCase();'
			. 'if(type==="checkbox"||type==="radio"){'
			. 'hasCheckable=true;'
			. 'if(node.checked){return typeof node.value!=="undefined"&&node.value!==""?node.value:"1";}'
			. '}'
			. '}'
			. 'if(hasCheckable){return "0";}'
			. 'for(var i=0;i<nodes.length;i++){'
			. 'var input=nodes[i];'
			. 'var inputType=String(input.type||"").toLowerCase();'
			. 'if(inputType==="hidden"){continue;}'
			. 'if(typeof input.value!=="undefined"){return input.value;}'
			. '}'
			. 'for(var h=0;h<nodes.length;h++){'
			. 'if(typeof nodes[h].value!=="undefined"){return nodes[h].value;}'
			. '}'
			. 'return "";'
			. '}'
			. 'function isTruthyField(field){'
			. 'var value=String(getFieldValue(field)).toLowerCase();'
			. 'return value==="1"||value==="yes"||value==="true"||value==="on";'
			. '}'
			. 'function setFieldRowVisible(field,visible){'
			. 'var rows=rowsForField(field);'
			. 'for(var i=0;i<rows.length;i++){rows[i].style.display=visible?"":"none";}'
			. '}'
			. 'function bindFieldChange(field,callback,key){'
			. 'if(!field){return;}'
			. 'var nodes=nodesForField(field);'
			. 'var attr="data-kreatax-card-bound-"+String(key||"default");'
			. 'for(var n=0;n<nodes.length;n++){'
			. 'if(nodes[n].getAttribute(attr)==="1"){continue;}'
			. 'nodes[n].setAttribute(attr,"1");'
			. 'nodes[n].addEventListener("change",callback);'
			. 'nodes[n].addEventListener("input",callback);'
			. 'nodes[n].addEventListener("click",function(){window.setTimeout(callback,0);});'
			. 'if(window.jQuery){window.jQuery(nodes[n]).on("change.kreataxCard select2:select.kreataxCard select2:clear.kreataxCard",callback);}'
			. '}'
			. '}'
			. 'function groupRows(){'
			. 'try{'
			. 'if(!Array.isArray(groups)||!groups.length){return;}'
			. 'var blocks=[];'
			. 'for(var g=0;g<groups.length;g++){'
			. 'var group=groups[g];'
			. 'var rows=rowsForFields(group.fields||[]);'
			. 'var parentRows=rowsByParent(rows);'
			. 'for(var p=0;p<parentRows.length;p++){'
			. 'if(!parentRows[p].rows||!parentRows[p].rows.length){continue;}'
			. 'var parent=parentRows[p].parent;'
			. 'var className="krea-module-subseparator-"+String(group.key||g);'
			. 'var header=ensureHeader(parent,className,String(group.title||""),parentRows[p].rows[0]);'
			. 'blockForParent(blocks,parent).sections.push({header:header,rows:parentRows[p].rows});'
			. '}'
			. '}'
			. 'for(var b=0;b<blocks.length;b++){'
			. 'var block=blocks[b];'
			. 'if(!block.sections.length){continue;}'
			. 'var moduleHeader=ensureHeader(block.parent,"krea-module-separator-"+marker,title,block.sections[0].header);'
			. 'var anchor=moduleHeader;'
			. 'for(var s=0;s<block.sections.length;s++){'
			. 'var section=block.sections[s];'
			. 'if(section.header&&section.header!==anchor.nextSibling){block.parent.insertBefore(section.header,anchor.nextSibling);}'
			. 'anchor=section.header;'
			. 'for(var r=0;r<section.rows.length;r++){'
			. 'if(section.rows[r]!==anchor.nextSibling){block.parent.insertBefore(section.rows[r],anchor.nextSibling);}'
			. 'anchor=section.rows[r];'
			. '}'
			. '}'
			. '}'
			. '}catch(e){if(window.console&&console.warn){console.warn("KreaTax product-card grouping skipped",e);}}'
			. '}'
			. 'function fieldInList(field,fields){'
			. 'if(!Array.isArray(fields)){return false;}'
			. 'for(var i=0;i<fields.length;i++){if(fields[i]===field){return true;}}'
			. 'return false;'
			. '}'
			. 'function addField(fields,field){'
			. 'if(field&&fields.indexOf(field)===-1){fields.push(field);}'
			. '}'
			. 'function allKreaTaxProductCardFields(){'
			. 'var fields=[];'
			. 'if(Array.isArray(groups)){'
			. 'for(var g=0;g<groups.length;g++){'
			. 'var groupFields=Array.isArray(groups[g].fields)?groups[g].fields:[];'
			. 'for(var f=0;f<groupFields.length;f++){addField(fields,groupFields[f]);}'
			. 'if(groups[g].toggle_field){addField(fields,groups[g].toggle_field);}'
			. '}'
			. '}'
			. 'if(iaba){'
			. 'addField(fields,iaba.calc_field);'
			. 'addField(fields,iaba.category_field);'
			. 'var iabaFields=Array.isArray(iaba.all_fields)?iaba.all_fields:[];'
			. 'for(var i=0;i<iabaFields.length;i++){addField(fields,iabaFields[i]);}'
			. '}'
			. 'return fields;'
			. '}'
			. 'function applyGroupVisibility(){'
			. 'try{'
			. 'if(!Array.isArray(groups)){return;}'
			. 'for(var g=0;g<groups.length;g++){'
			. 'var group=groups[g];'
			. 'if(group.visibility!=="toggle"||!group.toggle_field){continue;}'
			. 'var toggleRow=firstRowForField(group.toggle_field);'
			. 'if(!toggleRow){continue;}'
			. 'var enabled=isTruthyField(group.toggle_field);'
			. 'var common=Array.isArray(group.common_fields)?group.common_fields:[group.toggle_field];'
			. 'var fields=Array.isArray(group.fields)?group.fields:[];'
			. 'for(var f=0;f<fields.length;f++){setFieldRowVisible(fields[f],enabled||fieldInList(fields[f],common));}'
			. '}'
			. '}catch(e){if(window.console&&console.warn){console.warn("KreaTax product-card group visibility skipped",e);}}'
			. '}'
			. 'function bindGroupVisibility(){'
			. 'if(!Array.isArray(groups)){return;}'
			. 'for(var g=0;g<groups.length;g++){'
			. 'var group=groups[g];'
			. 'if(group.visibility==="toggle"&&group.toggle_field){bindFieldChange(group.toggle_field,applyGroupVisibility,"group");}'
			. '}'
			. '}'
			. 'function refreshKreaTaxProductCardVisibility(){'
			. 'groupRows();'
			. 'applyGroupVisibility();'
			. 'applyIabaVisibility();'
			. '}'
			. 'function bindAllKreaTaxProductCardFields(){'
			. 'var fields=allKreaTaxProductCardFields();'
			. 'for(var f=0;f<fields.length;f++){bindFieldChange(fields[f],refreshKreaTaxProductCardVisibility,"all");}'
			. '}'
			. 'function applyIabaVisibility(){'
			. 'try{'
			. 'if(!iaba||!iaba.calc_field||!firstRowForField(iaba.calc_field)){return;}'
			. 'var calcEnabled=isTruthyField(iaba.calc_field);'
			. 'var category=normalizeCategory(getFieldValue(iaba.category_field));'
			. 'var common=Array.isArray(iaba.common_fields)?iaba.common_fields:[];'
			. 'var categories=iaba.fields_by_category||{};'
			. 'var detail=categories.hasOwnProperty(category)?categories[category]:categories[""];'
			. 'var allowed={};'
			. 'allowed[iaba.calc_field]=true;'
			. 'if(calcEnabled){'
			. 'for(var c=0;c<common.length;c++){allowed[common[c]]=true;}'
			. 'if(detail&&Array.isArray(detail.fields)){for(var d=0;d<detail.fields.length;d++){allowed[detail.fields[d]]=true;}}'
			. '}'
			. 'var all=Array.isArray(iaba.all_fields)?iaba.all_fields:[];'
			. 'for(var a=0;a<all.length;a++){setFieldRowVisible(all[a],!!allowed[all[a]]);}'
			. 'var visibleDetailRows=[];'
			. 'if(calcEnabled&&detail&&Array.isArray(detail.fields)){'
			. 'for(var f=0;f<detail.fields.length;f++){'
			. 'var rows=rowsForField(detail.fields[f]);'
			. 'for(var rr=0;rr<rows.length;rr++){if(rows[rr].style.display!=="none"){addRow(visibleDetailRows,rows[rr]);}}'
			. '}'
			. '}'
			. 'var headerClass="krea-module-iaba-subtype";'
			. 'var existing=document.getElementsByClassName?document.getElementsByClassName(headerClass):[];'
			. 'var subtypeHeader=existing.length?existing[0]:null;'
			. 'if(visibleDetailRows.length){'
			. 'var parent=visibleDetailRows[0].parentNode;'
			. 'subtypeHeader=ensureHeader(parent,headerClass,String((detail&&detail.title)||iaba.default_title||""),visibleDetailRows[0]);'
			. 'subtypeHeader.style.display="";'
			. 'if(subtypeHeader!==visibleDetailRows[0].previousSibling){parent.insertBefore(subtypeHeader,visibleDetailRows[0]);}'
			. '}else if(subtypeHeader){'
			. 'subtypeHeader.style.display="none";'
			. '}'
			. '}catch(e){if(window.console&&console.warn){console.warn("KreaTax IABA product-card visibility skipped",e);}}'
			. '}'
			. 'function bindIabaVisibility(){'
			. 'if(!iaba){return;}'
			. 'bindFieldChange(iaba.calc_field,applyIabaVisibility,"iaba");'
			. 'bindFieldChange(iaba.category_field,applyIabaVisibility,"iaba");'
			. '}'
			. 'function run(){refreshKreaTaxProductCardVisibility();bindGroupVisibility();bindIabaVisibility();bindAllKreaTaxProductCardFields();}'
			. 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",run);}else{run();}'
			. 'setTimeout(run,250);'
			. '})();';

		return '<tr class="krea-module-separator-hook-'.dol_escape_htmltag((string) $marker).'" style="display:none;"><td colspan="'.$colspanInt.'"><script'.$nonceAttr.'>'.$script.'</script></td></tr>';
	}

	private function getObjectElement($object)
	{
		if (!is_object($object)) {
			return '';
		}
		if (property_exists($object, 'element')) {
			return (string) $object->element;
		}
		if (method_exists($object, 'getElement')) {
			return (string) $object->getElement();
		}
		return '';
	}

	private function isRetentionFeatureEnabled()
	{
		return !getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) && (bool) getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0);
	}

	private function isEcoFeeFeatureEnabled()
	{
		return isModEnabled('kreatax') && (bool) (getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0) || getDolGlobalInt('KREATAX_VOLTA_ENABLED', 0) || getDolGlobalInt('KREATAX_IEC_ENABLED', 0));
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
