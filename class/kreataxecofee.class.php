<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    htdocs/custom/kreatax/class/kreataxecofee.class.php
 * \ingroup kreatax
 * \brief   KreaTax EcoFee service for document child lines and product cost synchronization.
 */

include_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture.class.php';
include_once DOL_DOCUMENT_ROOT . '/fourn/class/fournisseur.facture.class.php';
include_once DOL_DOCUMENT_ROOT . '/fourn/class/fournisseur.facture.ligne.class.php';
include_once DOL_DOCUMENT_ROOT . '/comm/propal/class/propal.class.php';
include_once DOL_DOCUMENT_ROOT . '/comm/propal/class/propaleligne.class.php';
include_once DOL_DOCUMENT_ROOT . '/commande/class/commande.class.php';
include_once DOL_DOCUMENT_ROOT . '/commande/class/orderline.class.php';
include_once DOL_DOCUMENT_ROOT . '/core/class/cunits.class.php';
include_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';
include_once DOL_DOCUMENT_ROOT . '/core/lib/price.lib.php';

/**
 *  KreaTax EcoFee service for document parent/child eco lines.
 */
class KreaEcoFeeEcoLineManager
{
	const KREAECOFEE_SPECIAL_CODE = 96691;
	const KREATAX_VOLTA_SPECIAL_CODE = 96692;
	const KREATAX_IEC_SPECIAL_CODE = 96693;
	const KREATAX_VOLTA_VAT_SRC_CODE = 'M99';
	const KREATAX_VOLTA_TOTAL_MODE_GROUPED = 'grouped';
	const KREATAX_VOLTA_TOTAL_MODE_INDEPENDENT = 'independent';
	const KREATAX_VISIBLE_FEE_PARENT_EXTRA_PARAM = 'kreatax_visible_fee_parent_line_id';

	/** @var DoliDB */
	var $db;
	var $error;

	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler
	 */
	function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Check if verbose cost debug logging is enabled.
	 *
	 * @return bool
	 */
	protected function isCostDebugEnabled()
	{
		return (bool) getDolGlobalInt('KREAECOFEE_COST_DEBUG');
	}

	/**
	 * Emit a cost debug log entry when enabled.
	 *
	 * @param string $message Message
	 * @return void
	 */
	protected function logCostDebug($message)
	{
		if (!$this->isCostDebugEnabled() || !function_exists('dol_syslog')) {
			return;
		}

		dol_syslog($message, LOG_DEBUG);
	}

	/**
	 * Trigger entry point.
	 *
	 * @param string     $action Action code
	 * @param Object     $object Object concerned
	 * @param User       $user   User
	 * @param Translate  $langs  Langs
	 * @param Conf       $conf   Conf
	 * @return int               <0 if KO, 0 if nothing is done, >0 if OK
	 */
	public function handleLineTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('kreatax') || !$this->isVisibleFeeFeatureEnabled()) {
			return 0;
		}

		$context = $this->getInvoiceContext($action);
		if (empty($context)) {
			return 0;
		}

		if (!$this->isContextEnabled($context)) {
			return 0;
		}

		if (!is_object($object)) {
			return 0;
		}
		if (!empty($object->context['kreaecofee_cost_sync'])) {
			return 0;
		}

		// Prevent recursion on eco child lines.
		if ($this->isEcoChildLine($object)) {
			return 0;
		}
		if (!empty($object->fk_parent_line)) {
			return 0;
		}
		if (!empty($object->oldline) && is_object($object->oldline) && !empty($object->oldline->fk_parent_line)) {
			return 0;
		}

		$invoiceId = $this->getInvoiceId($object);
		if (empty($invoiceId)) {
			return 0;
		}

		$invoiceClass = $context['invoice_class'];
		$fac = new $invoiceClass($this->db);
		if ($fac->fetch($invoiceId) <= 0) {
			$this->error = $fac->error;
			return -1;
		}

		if (!$this->isDraftInvoice($fac)) {
			return 0;
		}

		if ($action === $context['delete_action']) {
			return $this->cascadeDeleteEcoChildren($fac, $object, $user, $context);
		}

		return $this->syncEcoChildLinesForInvoice($fac, $user, $langs, $context);
	}

	/**
	 * Handle product triggers to update cost price including EcoFee.
	 *
	 * @param string     $action Action code
	 * @param Object     $object Product object
	 * @param User       $user   User
	 * @param Translate  $langs  Langs
	 * @param Conf       $conf   Conf
	 * @return int               <0 if KO, 0 if nothing is done, >0 if OK
	 */
	public function handleProductTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('kreatax') || !$this->isVisibleFeeFeatureEnabled()) {
			return 0;
		}
		if (!getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0)) {
			return 0;
		}
		if (!getDolGlobalInt('KREAECOFEE_UPDATE_PRODUCT_COST_PRICE')) {
			$this->logCostDebug('[KREAECOFEE_COST_DEBUG] skip product trigger (cost update disabled)');
			return 0;
		}
		if (!is_object($object)) {
			return 0;
		}
		if ($this->isCostDebugEnabled()) {
			$pid = (int) ($object->id ?? 0);
			$pref = isset($object->ref) ? $object->ref : '';
			$pcost = isset($object->cost_price) ? $object->cost_price : 'n/a';
			$this->logCostDebug('[KREAECOFEE_COST_DEBUG] handleProductTrigger action=' . $action . ' product_id=' . $pid . ' ref=' . $pref . ' cost=' . $pcost);
		}
		if (!in_array($action, array('PRODUCT_CREATE', 'PRODUCT_MODIFY', 'PRODUCT_PRICE_MODIFY'), true)) {
			return 0;
		}

		return $this->syncProductCostPriceForProduct($object);
	}

	/**
	 * Handle stock movement triggers to update cost price from purchase moves.
	 *
	 * @param string     $action Action code
	 * @param Object     $object Stock movement object
	 * @param User       $user   User
	 * @param Translate  $langs  Langs
	 * @param Conf       $conf   Conf
	 * @return int               <0 if KO, 0 if nothing is done, >0 if OK
	 */
	public function handleStockMovementTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('kreatax') || !$this->isVisibleFeeFeatureEnabled()) {
			return 0;
		}
		if (!getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0)) {
			return 0;
		}
		if (!getDolGlobalInt('KREAECOFEE_UPDATE_PRODUCT_COST_PRICE')) {
			return 0;
		}
		if (!is_object($object)) {
			return 0;
		}

		$productId = 0;
		if (!empty($object->product_id)) {
			$productId = (int) $object->product_id;
		} elseif (!empty($object->fk_product)) {
			$productId = (int) $object->fk_product;
		}
		if ($productId <= 0) {
			return 0;
		}

		$movementType = null;
		if (isset($object->type)) {
			$movementType = (int) $object->type;
		} elseif (isset($object->type_mouvement)) {
			$movementType = (int) $object->type_mouvement;
		}
		if ($movementType === null || !in_array($movementType, array(0, 3), true)) {
			return 0;
		}

		$originType = '';
		if (!empty($object->origin_type)) {
			$originType = $object->origin_type;
		} elseif (!empty($object->origintype)) {
			$originType = $object->origintype;
		}
		if (!empty($originType) && !in_array($originType, array('invoice_supplier', 'order_supplier'), true)) {
			return 0;
		}

		$product = new Product($this->db);
		if ($product->fetch($productId) <= 0) {
			$this->error = $product->error;
			return -1;
		}
		$product->fetch_optionals();

		$originId = 0;
		if (!empty($object->origin_id)) {
			$originId = (int) $object->origin_id;
		} elseif (!empty($object->fk_origin)) {
			$originId = (int) $object->fk_origin;
		}
		if ($originType === 'invoice_supplier' && $originId > 0) {
			$invoice = new FactureFournisseur($this->db);
			if ($invoice->fetch($originId) > 0) {
				if (empty($invoice->lines) || !is_array($invoice->lines)) {
					if (method_exists($invoice, 'fetch_lines')) {
						$invoice->fetch_lines();
					}
				}
				$lineCosts = $this->buildSupplierInvoiceCostMap($invoice);
				if (!empty($lineCosts[$productId])) {
					if ($this->isCostDebugEnabled()) {
						$pref = isset($product->ref) ? $product->ref : '';
						$this->logCostDebug('[KREAECOFEE_COST_DEBUG] handleStockMovement invoice_supplier product_id=' . $productId . ' ref=' . $pref);
					}
					return $this->updateProductCostFromCostData($product, $lineCosts[$productId]);
				}
			}
		}

		$baseCost = isset($object->price) ? price2num($object->price, 'MU') : 0;
		if ($baseCost <= 0) {
			return 0;
		}

		if ($this->isCostDebugEnabled()) {
			$pref = isset($product->ref) ? $product->ref : '';
			$this->logCostDebug('[KREAECOFEE_COST_DEBUG] handleStockMovement product_id=' . $productId . ' ref=' . $pref . ' base=' . $baseCost);
		}

		return $this->syncProductCostPriceFromBaseCost($product, $baseCost);
	}

	/**
	 * Handle supplier invoice validation to update cost price from invoice lines.
	 *
	 * @param string     $action Action code
	 * @param Object     $object Supplier invoice object
	 * @param User       $user   User
	 * @param Translate  $langs  Langs
	 * @param Conf       $conf   Conf
	 * @return int               <0 if KO, 0 if nothing is done, >0 if OK
	 */
	public function handleSupplierInvoiceTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('kreatax') || !$this->isVisibleFeeFeatureEnabled()) {
			return 0;
		}
		if (!getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0)) {
			return 0;
		}
		if (!getDolGlobalInt('KREAECOFEE_UPDATE_PRODUCT_COST_PRICE')) {
			return 0;
		}
		if (!is_object($object)) {
			return 0;
		}

		if (empty($object->lines) || !is_array($object->lines)) {
			if (method_exists($object, 'fetch_lines')) {
				$object->fetch_lines();
			}
		}
		if (empty($object->lines) || !is_array($object->lines)) {
			return 0;
		}

		$lineCosts = $this->buildSupplierInvoiceCostMap($object);

		if (empty($lineCosts)) {
			return 0;
		}

		$updated = 0;
		foreach ($lineCosts as $productId => $costData) {
			$product = new Product($this->db);
			if ($product->fetch($productId) <= 0) {
				$this->error = $product->error;
				return -1;
			}
			$product->fetch_optionals();
			$result = $this->updateProductCostFromCostData($product, $costData);
			if ($result < 0) {
				return -1;
			}
			if ($result > 0) {
				$updated++;
			}
		}

		return $updated > 0 ? 1 : 0;
	}

	/**
	 * Build base/eco cost map from supplier invoice lines.
	 *
	 * @param Object $invoice Supplier invoice
	 * @return array
	 */
	protected function buildSupplierInvoiceCostMap($invoice)
	{
		if (empty($invoice) || empty($invoice->lines) || !is_array($invoice->lines)) {
			return array();
		}

		$ecoTotals = array();
		foreach ($invoice->lines as $line) {
			if (!$this->isEcoChildLine($line)) {
				continue;
			}
			$parentId = isset($line->fk_parent_line) ? (int) $line->fk_parent_line : 0;
			if ($parentId <= 0) {
				continue;
			}
			$ecoTotal = $this->getLineTotalHt($line);
			if ($ecoTotal === null) {
				$ecoTotal = 0;
			}
			if (!isset($ecoTotals[$parentId])) {
				$ecoTotals[$parentId] = 0;
			}
			$ecoTotals[$parentId] = price2num($ecoTotals[$parentId] + $ecoTotal, 'MU');
		}

		$lineCosts = array();
		foreach ($invoice->lines as $line) {
			if ($this->isEcoChildLine($line)) {
				continue;
			}
			if (!empty($line->fk_parent_line)) {
				continue;
			}
			if (empty($line->fk_product)) {
				continue;
			}
			if (!empty($line->product_type) && (int) $line->product_type === 9) {
				continue;
			}
			$baseCost = null;
			if (isset($line->subprice)) {
				$baseCost = $line->subprice;
			} elseif (isset($line->pu_ht)) {
				$baseCost = $line->pu_ht;
			}
			$baseCost = price2num($baseCost, 'MU');
			if ($baseCost <= 0) {
				continue;
			}
			$parentLineId = $this->getLineId($line);
			$ecoPerUnit = null;
			if ($parentLineId > 0 && array_key_exists($parentLineId, $ecoTotals)) {
				$qty = $this->getLineQty($line);
				if ($qty > 0) {
					$ecoPerUnit = price2num($ecoTotals[$parentLineId] / $qty, 'MU');
				} else {
					$ecoPerUnit = price2num($ecoTotals[$parentLineId], 'MU');
				}
			}
			$lineCosts[(int) $line->fk_product] = array(
				'base' => $baseCost,
				'eco' => $ecoPerUnit,
			);
		}

		return $lineCosts;
	}

	/**
	 * Update product cost price from base/eco cost data.
	 *
	 * @param Product $product Product
	 * @param array   $costData Cost data (base, eco)
	 * @return int             <0 if KO, 0 if nothing is done, >0 if OK
	 */
	protected function updateProductCostFromCostData($product, $costData)
	{
		$baseCost = price2num($costData['base'], 'MU');
		$ecoPerUnit = array_key_exists('eco', $costData) ? $costData['eco'] : null;

		if ($ecoPerUnit !== null) {
			$ecoPerUnit = price2num($ecoPerUnit, 'MU');
			$newCost = price2num($baseCost + $ecoPerUnit, 'MU');
			$currentCost = price2num($product->cost_price, 'MU');
			if ($newCost === $currentCost) {
				return 0;
			}
			return $this->persistProductCostPrice($product, $newCost);
		}

		return $this->syncProductCostPriceFromBaseCost($product, $baseCost);
	}

	/**
	 * Update product cost_price based on EcoFee settings.
	 *
	 * @param Product $product Product
	 * @return int            <0 if KO, 0 if nothing is done, >0 if OK
	 */
	public function syncProductCostPriceForProduct($product)
	{
		if (!getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0)) {
			return 0;
		}
		if (!getDolGlobalInt('KREAECOFEE_UPDATE_PRODUCT_COST_PRICE')) {
			return 0;
		}
		if (empty($product) || empty($product->id)) {
			return 0;
		}

		if (empty($product->array_options) || !is_array($product->array_options)) {
			$product->fetch_optionals();
		}

		if ($this->isCostDebugEnabled()) {
			$calc = (int) $this->getEcoOptionValue($product, 'calc', 0);
			$rate = $this->getEcoOptionValue($product, 'rate', '');
			$basis = $this->getEcoOptionValue($product, 'basis', '');
			$kgunit = $this->getEcoOptionValue($product, 'kg_per_unit', '');
			$pid = (int) $product->id;
			$pref = isset($product->ref) ? $product->ref : '';
			$this->logCostDebug('[KREAECOFEE_COST_DEBUG] syncProductCostPrice start product_id=' . $pid . ' ref=' . $pref . ' calc=' . $calc . ' rate=' . $rate . ' basis=' . $basis . ' kg_per_unit=' . $kgunit);
		}

		$newEcoCost = $this->computeEcoCostPerUnit($product);
		$oldEcoCost = 0;
		if (!empty($product->oldcopy) && is_object($product->oldcopy)) {
			if (empty($product->oldcopy->array_options) || !is_array($product->oldcopy->array_options)) {
				$product->oldcopy->fetch_optionals();
			}
			$oldEcoCost = $this->computeEcoCostPerUnit($product->oldcopy);
		}

		$currentCost = price2num($product->cost_price, 'MU');
		$baseCost = $currentCost;
		if ($oldEcoCost > 0 && $currentCost >= $oldEcoCost) {
			$baseCost = price2num($currentCost - $oldEcoCost, 'MU');
		}

		$newCost = price2num($baseCost + $newEcoCost, 'MU');
		if ($newCost === $currentCost) {
			return 0;
		}

		if ($this->isCostDebugEnabled()) {
			$pid = (int) $product->id;
			$pref = isset($product->ref) ? $product->ref : '';
			$this->logCostDebug('[KREAECOFEE_COST_DEBUG] syncProductCostPrice calc product_id=' . $pid . ' ref=' . $pref . ' current=' . $currentCost . ' base=' . $baseCost . ' oldEco=' . $oldEcoCost . ' newEco=' . $newEcoCost . ' new=' . $newCost);
		}

		$updateResult = $this->persistProductCostPrice($product, $newCost);
		if ($updateResult < 0) {
			return -1;
		}

		if ($this->isCostDebugEnabled()) {
			$pid = (int) $product->id;
			$pref = isset($product->ref) ? $product->ref : '';
			$this->logCostDebug('[KREAECOFEE_COST_DEBUG] syncProductCostPrice updated product_id=' . $pid . ' ref=' . $pref . ' new=' . $newCost);
		}
		return $updateResult;
	}

	/**
	 * Update product cost_price from a base cost value.
	 *
	 * @param Product $product  Product
	 * @param float   $baseCost Base cost (without EcoFee)
	 * @return int             <0 if KO, 0 if nothing is done, >0 if OK
	 */
	public function syncProductCostPriceFromBaseCost($product, $baseCost)
	{
		if (!getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0)) {
			return 0;
		}
		if (!getDolGlobalInt('KREAECOFEE_UPDATE_PRODUCT_COST_PRICE')) {
			return 0;
		}
		if (empty($product) || empty($product->id)) {
			return 0;
		}

		if (empty($product->array_options) || !is_array($product->array_options)) {
			$product->fetch_optionals();
		}

		$baseCost = price2num($baseCost, 'MU');
		if ($baseCost <= 0) {
			return 0;
		}

		$newEcoCost = $this->computeEcoCostPerUnit($product);
		$newCost = price2num($baseCost + $newEcoCost, 'MU');
		$currentCost = price2num($product->cost_price, 'MU');

		if ($newCost === $currentCost) {
			return 0;
		}

		$updateResult = $this->persistProductCostPrice($product, $newCost);
		if ($updateResult < 0) {
			return -1;
		}

		if ($this->isCostDebugEnabled()) {
			$pid = (int) $product->id;
			$pref = isset($product->ref) ? $product->ref : '';
			$this->logCostDebug('[KREAECOFEE_COST_DEBUG] syncProductCostPrice base product_id=' . $pid . ' ref=' . $pref . ' base=' . $baseCost . ' eco=' . $newEcoCost . ' new=' . $newCost);
		}

		return $updateResult;
	}

	/**
	 * Persist new cost_price on product.
	 *
	 * @param Product $product Product
	 * @param float   $newCost New cost
	 * @return int             <0 if KO, >0 if OK
	 */
	protected function persistProductCostPrice($product, $newCost)
	{
		$sql = 'UPDATE ' . MAIN_DB_PREFIX . "product";
		$sql .= " SET cost_price = " . ((float) $newCost) . ", tms = '" . $this->db->idate(dol_now()) . "'";
		$sql .= " WHERE rowid = " . ((int) $product->id);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		$product->cost_price = $newCost;
		return 1;
	}

	/**
	 * Sync eco child line for a document line (API helper).
	 *
	 * @param string     $docType Document type (invoice, supplier_invoice, proposal, order)
	 * @param Object     $line    Line object
	 * @param User       $user    User
	 * @param Translate  $langs   Langs
	 * @param Conf       $conf    Conf
	 * @return int               <0 if KO, 0 if nothing is done, >0 if OK
	 */
	public function syncEcoLineForDocType($docType, $line, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('kreatax') || !$this->isVisibleFeeFeatureEnabled()) {
			return 0;
		}

		$context = $this->getContextByDocType($docType);
		if (empty($context)) {
			return 0;
		}
		if (!$this->isContextEnabled($context)) {
			return 0;
		}
		if (!is_object($line)) {
			return 0;
		}

		if ($this->isEcoChildLine($line)) {
			return 0;
		}
		if (!empty($line->fk_parent_line)) {
			return 0;
		}
		if (!empty($line->oldline) && is_object($line->oldline) && !empty($line->oldline->fk_parent_line)) {
			return 0;
		}

		$documentId = $this->getDocumentIdFromLine($line, $context);
		if (empty($documentId)) {
			return 0;
		}

		$documentClass = $context['invoice_class'];
		$document = new $documentClass($this->db);
		if ($document->fetch($documentId) <= 0) {
			$this->error = $document->error;
			return -1;
		}

		if (!$this->isDraftInvoice($document)) {
			return 0;
		}

		return $this->addOrUpdateEcoChildLine($document, $line, $user, $langs, $context);
	}

	/**
	 * Get invoice context for a trigger action.
	 *
	 * @param string $action Action code
	 * @return array
	 */
	protected function getInvoiceContext($action)
	{
		$customerActions = array(
			'LINEBILL_INSERT',
			'LINEBILL_CREATE',
			'LINEBILL_MODIFY',
			'LINEBILL_UPDATE',
			'LINEBILL_DELETE',
		);
		$supplierActions = array(
			'LINEBILL_SUPPLIER_INSERT',
			'LINEBILL_SUPPLIER_CREATE',
			'LINEBILL_SUPPLIER_MODIFY',
			'LINEBILL_SUPPLIER_UPDATE',
			'LINEBILL_SUPPLIER_DELETE',
		);
		$proposalActions = array(
			'LINEPROPAL_INSERT',
			'LINEPROPAL_CREATE',
			'LINEPROPAL_MODIFY',
			'LINEPROPAL_UPDATE',
			'LINEPROPAL_DELETE',
		);
		$orderActions = array(
			'LINEORDER_INSERT',
			'LINEORDER_CREATE',
			'LINEORDER_MODIFY',
			'LINEORDER_UPDATE',
			'LINEORDER_DELETE',
		);

		if (in_array($action, $customerActions, true)) {
			return $this->getContextByDocType('invoice');
		}

		if (in_array($action, $supplierActions, true)) {
			return $this->getContextByDocType('supplier_invoice');
		}

		if (in_array($action, $proposalActions, true)) {
			return $this->getContextByDocType('proposal');
		}

		if (in_array($action, $orderActions, true)) {
			return $this->getContextByDocType('order');
		}

		return array();
	}

	/**
	 * Get context by document type (API helper).
	 *
	 * @param string $docType Document type
	 * @return array
	 */
	protected function getContextByDocType($docType)
	{
		switch ((string) $docType) {
			case 'invoice':
				return array(
					'doc_type' => 'invoice',
					'enabled_const' => 'KREAECOFEE_USE_ON_CUSTOMER_INVOICE',
					'volta_enabled_const' => 'KREATAX_VOLTA_USE_ON_CUSTOMER_INVOICE',
					'iec_enabled_const' => 'KREATAX_IEC_USE_ON_CUSTOMER_INVOICE',
					'is_supplier' => false,
					'invoice_class' => 'Facture',
					'line_class' => 'FactureLigne',
					'line_table' => 'facturedet',
					'invoice_fk_field' => 'fk_facture',
					'delete_action' => 'LINEBILL_DELETE',
					'update_with_user' => true,
					'delete_with_user' => true,
					'allow_updateline' => true,
				);
			case 'supplier_invoice':
				return array(
					'doc_type' => 'supplier_invoice',
					'enabled_const' => 'KREAECOFEE_USE_ON_SUPPLIER_INVOICE',
					'volta_enabled_const' => 'KREATAX_VOLTA_USE_ON_SUPPLIER_INVOICE',
					'iec_enabled_const' => 'KREATAX_IEC_USE_ON_SUPPLIER_INVOICE',
					'is_supplier' => true,
					'invoice_class' => 'FactureFournisseur',
					'line_class' => 'SupplierInvoiceLine',
					'line_table' => 'facture_fourn_det',
					'invoice_fk_field' => 'fk_facture_fourn',
					'delete_action' => 'LINEBILL_SUPPLIER_DELETE',
					'update_with_user' => false,
					'delete_with_user' => false,
					'allow_updateline' => false,
				);
			case 'proposal':
				return array(
					'doc_type' => 'proposal',
					'enabled_const' => 'KREAECOFEE_USE_ON_PROPOSAL',
					'volta_enabled_const' => 'KREATAX_VOLTA_USE_ON_PROPOSAL',
					'iec_enabled_const' => 'KREATAX_IEC_USE_ON_PROPOSAL',
					'is_supplier' => false,
					'invoice_class' => 'Propal',
					'line_class' => 'PropaleLigne',
					'line_table' => 'propaldet',
					'invoice_fk_field' => 'fk_propal',
					'delete_action' => 'LINEPROPAL_DELETE',
					'update_with_user' => false,
					'delete_with_user' => true,
					'allow_updateline' => false,
				);
			case 'order':
				return array(
					'doc_type' => 'order',
					'enabled_const' => 'KREAECOFEE_USE_ON_CUSTOMER_ORDER',
					'volta_enabled_const' => 'KREATAX_VOLTA_USE_ON_CUSTOMER_ORDER',
					'iec_enabled_const' => 'KREATAX_IEC_USE_ON_CUSTOMER_ORDER',
					'is_supplier' => false,
					'invoice_class' => 'Commande',
					'line_class' => 'OrderLine',
					'line_table' => 'commandedet',
					'invoice_fk_field' => 'fk_commande',
					'delete_action' => 'LINEORDER_DELETE',
					'update_with_user' => true,
					'delete_with_user' => true,
					'allow_updateline' => false,
				);
		}

		return array();
	}

	/**
	 * Check if context is enabled by configuration.
	 *
	 * @param array $context Context
	 * @return bool
	 */
	protected function isContextEnabled($context)
	{
		$ecoEnabled = !empty($context['enabled_const']) && getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0) && getDolGlobalString($context['enabled_const']);
		$voltaEnabled = !empty($context['volta_enabled_const']) && getDolGlobalInt('KREATAX_VOLTA_ENABLED', 0) && getDolGlobalString($context['volta_enabled_const']);
		$iecEnabled = !empty($context['iec_enabled_const']) && getDolGlobalInt('KREATAX_IEC_ENABLED', 0) && getDolGlobalString($context['iec_enabled_const']);
		if (!empty($context['enabled_const']) || !empty($context['volta_enabled_const']) || !empty($context['iec_enabled_const'])) {
			return (bool) ($ecoEnabled || $voltaEnabled || $iecEnabled);
		}
		return true;
	}

	/**
	 * Check if any KreaTax visible-fee engine feature is enabled.
	 *
	 * @return bool
	 */
	protected function isVisibleFeeFeatureEnabled()
	{
		return (bool) (getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0) || getDolGlobalInt('KREATAX_VOLTA_ENABLED', 0) || getDolGlobalInt('KREATAX_IEC_ENABLED', 0));
	}

	/**
	 * Sync eco child lines for all parent lines on an invoice.
	 *
	 * @param Facture   $fac   Invoice
	 * @param User      $user  User
	 * @param Translate $langs Langs
	 * @param array     $context Context
	 * @return int             <0 if KO, 0 if nothing is done, >0 if OK
	 */
	protected function syncEcoChildLinesForInvoice($fac, $user, $langs, $context)
	{
		if (empty($fac->lines) && method_exists($fac, 'fetch_lines')) {
			$fac->fetch_lines();
		}

		if (empty($fac->lines) || !is_array($fac->lines)) {
			return 0;
		}

		$changed = false;
		foreach ($fac->lines as $line) {
			if ($this->isEcoChildLine($line)) {
				continue;
			}
			if (!empty($line->fk_parent_line)) {
				continue;
			}
			$result = $this->addOrUpdateEcoChildLine($fac, $line, $user, $langs, $context);
			if ($result < 0) {
				return $result;
			}
			if ($result > 0) {
				$changed = true;
			}
		}

		return $changed ? 1 : 0;
	}

	/**
	 * Add or update eco child line for a parent invoice line.
	 *
	 * @param Facture   $fac        Invoice
	 * @param Object    $parentLine Parent invoice line
	 * @param User      $user       User
	 * @param Translate $langs      Langs
	 * @param array     $context    Context
	 * @return int                  <0 if KO, 0 if nothing is done, >0 if OK
	 */
	protected function addOrUpdateEcoChildLine($fac, $parentLine, $user, $langs, $context)
	{
		$parentLineId = $this->getLineId($parentLine);
		if ($parentLineId <= 0) {
			return 0;
		}
		if (!empty($parentLine->fk_parent_line)) {
			return 0;
		}

		$this->ensureInvoiceThirdparty($fac);

		$parentQty = $this->getLineQty($parentLine);

		$product = $this->loadProductForLine($parentLine);
		if (!$product) {
			$allChildIds = $this->findVisibleFeeChildLineIds($fac->id, $parentLineId, $context);
			if (!empty($allChildIds)) {
				$result = $this->deleteEcoChildrenByIds($allChildIds, $user, $context);
				if ($result < 0) {
					return $result;
				}
				if ($result > 0) {
					if ($this->updateInvoiceTotals($fac) < 0) {
						return -1;
					}
					$this->normalizeLineOrder($fac);
				}
				return $result;
			}
			return 0;
		}

		$allChildIds = $this->findVisibleFeeChildLineIds($fac->id, $parentLineId, $context);
		$profiles = $this->getVisibleFeeProfiles($product);
		if (empty($profiles)) {
			if (!empty($allChildIds)) {
				$result = $this->deleteEcoChildrenByIds($allChildIds, $user, $context);
				if ($result < 0) {
					return $result;
				}
				if ($result > 0) {
					if ($this->updateInvoiceTotals($fac) < 0) {
						return -1;
					}
					$this->normalizeLineOrder($fac);
				}
				return $result;
			}
			return 0;
		}

		$changed = false;
		$activeChildIds = array();
		$rang = $this->getEcoLineRang($parentLineId, $parentLine, $context);
		$rangForInsert = ($rang === null ? -1 : $rang);
		$situationPercent = $this->getLineSituationPercent($parentLine);

		foreach ($profiles as $profile) {
			$lineValues = $this->computeEcoLineValues($parentQty, $profile['rate'], $profile['basis'], $profile['kg_per_unit']);
			$subprice = $lineValues['subprice'];
			$lineQty = $lineValues['qty'];
			$fkUnit = $lineValues['fk_unit'];
			$childIds = $this->findEcoChildLineIds($fac->id, $parentLineId, $context, $profile['special_code']);

			if ($profile['rate'] < 0 || $parentQty <= 0 || $lineQty <= 0) {
				$deleted = $this->deleteEcoChildrenByIds($childIds, $user, $context);
				if ($deleted < 0) {
					return $deleted;
				}
				if ($deleted > 0) {
					$changed = true;
				}
				continue;
			}

			$lineProductId = (int) $profile['line_product'];
			$lineProductType = 1;
			$ecoLineProduct = null;
			if ($lineProductId > 0) {
				$ecoLineProduct = $this->loadProductById($lineProductId);
				if ($ecoLineProduct) {
					$lineProductType = $this->normalizeProductType($ecoLineProduct->type);
				} else {
					$lineProductId = 0;
				}
			}
			$lineLabel = trim((string) $profile['line_label']);
			if ($lineLabel !== '') {
				$lineProductId = 0;
				$lineProductType = 1;
				$ecoLineProduct = null;
			}

			$desc = $this->buildVisibleFeeDescription($parentLine, $product, $langs, $lineLabel, $ecoLineProduct, $profile);
			$linkToParentLine = $this->shouldLinkVisibleFeeToParentLine($profile);
			$tvaTx = $this->getLineVat($parentLine);
			$localtax1 = $this->getLineLocaltax1($parentLine);
			$localtax2 = $this->getLineLocaltax2($parentLine);
			if ($ecoLineProduct && !empty($profile['use_line_product_tax'])) {
				$tvaTx = isset($ecoLineProduct->tva_tx) ? price2num($ecoLineProduct->tva_tx, 'MU') : 0;
				$localtax1 = isset($ecoLineProduct->localtax1_tx) ? price2num($ecoLineProduct->localtax1_tx, 'MU') : 0;
				$localtax2 = isset($ecoLineProduct->localtax2_tx) ? price2num($ecoLineProduct->localtax2_tx, 'MU') : 0;
			}
			if (!empty($profile['vat_src_code'])) {
				$tvaTx = '0 (' . $profile['vat_src_code'] . ')';
				$localtax1 = 0;
				$localtax2 = 0;
			}

			if (!empty($childIds)) {
				$primaryId = (int) array_shift($childIds);
				$activeChildIds[] = $primaryId;
				$result = $this->updateEcoChildLine($fac, $primaryId, $parentLineId, $desc, $subprice, $lineQty, $tvaTx, $localtax1, $localtax2, $situationPercent, $rang, $fkUnit, $lineProductId, $lineProductType, $profile['special_code'], $user, $context, $linkToParentLine);
				if ($result < 0) {
					return $result;
				}
				if ($result > 0) {
					$changed = true;
				}
				$deleted = $this->deleteEcoChildrenByIds($childIds, $user, $context);
				if ($deleted < 0) {
					return $deleted;
				}
				if ($deleted > 0) {
					$changed = true;
				}
			} else {
				$result = $this->insertEcoChildLine($fac, $parentLineId, $desc, $subprice, $lineQty, $tvaTx, $localtax1, $localtax2, $situationPercent, $rangForInsert, $fkUnit, $lineProductId, $lineProductType, $profile['special_code'], $context, $linkToParentLine);
				if ($result < 0) {
					return $result;
				}
				if ($result > 0) {
					$activeChildIds[] = (int) $result;
					$changed = true;
				}
			}
		}

		$deletedOther = $this->deleteEcoChildrenByIds(array_diff($allChildIds, $activeChildIds), $user, $context);
		if ($deletedOther < 0) {
			return $deletedOther;
		}
		if ($deletedOther > 0) {
			$changed = true;
		}

		if ($changed) {
			if ($this->updateInvoiceTotals($fac) < 0) {
				return -1;
			}
			$this->normalizeLineOrder($fac);
			return 1;
		}

		return 0;
	}

	/**
	 * Delete all eco child lines for a parent line.
	 *
	 * @param Facture $fac        Invoice
	 * @param Object  $parentLine Parent line (being deleted)
	 * @param User    $user       User
	 * @param array   $context    Context
	 * @return int               <0 if KO, 0 if nothing is done, >0 if OK
	 */
	protected function cascadeDeleteEcoChildren($fac, $parentLine, $user, $context)
	{
		if (isset($parentLine->special_code) && $this->isVisibleFeeSpecialCode((int) $parentLine->special_code)) {
			return 0;
		}

		$parentLineId = $this->getLineId($parentLine);
		if ($parentLineId <= 0) {
			return 0;
		}

		$childIds = $this->findVisibleFeeChildLineIds($fac->id, $parentLineId, $context);
		if (empty($childIds)) {
			return 0;
		}

		$result = $this->deleteEcoChildrenByIds($childIds, $user, $context);
		if ($result < 0) {
			return $result;
		}
		if ($result > 0) {
			if ($this->updateInvoiceTotals($fac) < 0) {
				return -1;
			}
			$this->normalizeLineOrder($fac);
		}
		return $result;
	}

	/**
	 * Find eco child line IDs.
	 *
	 * @param int $invoiceId    Invoice id
	 * @param int $parentLineId Parent line id
	 * @param array $context    Context
	 * @return array
	 */
	protected function findEcoChildLineIds($invoiceId, $parentLineId, $context, $specialCode = self::KREAECOFEE_SPECIAL_CODE)
	{
		$ids = array();

		$sql = 'SELECT rowid, fk_parent_line, extraparams';
		$sql .= ' FROM ' . MAIN_DB_PREFIX . $context['line_table'];
		$sql .= ' WHERE ' . $context['invoice_fk_field'] . ' = ' . ((int) $invoiceId);
		$sql .= ' AND special_code = ' . ((int) $specialCode);
		$sql .= ' ORDER BY rang, rowid';

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return $ids;
		}

		while ($obj = $this->db->fetch_object($resql)) {
			if ($this->isVisibleFeeLineForParent($obj, $parentLineId)) {
				$ids[] = (int) $obj->rowid;
			}
		}

		return $ids;
	}

	/**
	 * Find all KreaTax visible-fee child line IDs for a parent line.
	 *
	 * @param int   $invoiceId    Invoice id
	 * @param int   $parentLineId Parent line id
	 * @param array $context      Context
	 * @return array
	 */
	protected function findVisibleFeeChildLineIds($invoiceId, $parentLineId, $context)
	{
		$ids = array();

		$sql = 'SELECT rowid, fk_parent_line, extraparams';
		$sql .= ' FROM ' . MAIN_DB_PREFIX . $context['line_table'];
		$sql .= ' WHERE ' . $context['invoice_fk_field'] . ' = ' . ((int) $invoiceId);
		$sql .= ' AND special_code IN (' . implode(', ', $this->visibleFeeSpecialCodes()) . ')';
		$sql .= ' ORDER BY rang, rowid';

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return $ids;
		}

		while ($obj = $this->db->fetch_object($resql)) {
			if ($this->isVisibleFeeLineForParent($obj, $parentLineId)) {
				$ids[] = (int) $obj->rowid;
			}
		}

		return $ids;
	}

	/**
	 * Check whether a generated visible-fee line belongs to a parent commercial line.
	 *
	 * Independent Volta lines deliberately do not use fk_parent_line, but keep an
	 * internal parent reference in extraparams so updates and deletions remain safe.
	 *
	 * @param Object $line         Candidate line row
	 * @param int    $parentLineId Parent line id
	 * @return bool
	 */
	protected function isVisibleFeeLineForParent($line, $parentLineId)
	{
		$parentLineId = (int) $parentLineId;
		if ($parentLineId <= 0) {
			return false;
		}
		if (isset($line->fk_parent_line) && (int) $line->fk_parent_line === $parentLineId) {
			return true;
		}

		$extraParentLineId = $this->getVisibleFeeParentLineIdFromExtraParams(isset($line->extraparams) ? $line->extraparams : '');

		return ($extraParentLineId === $parentLineId);
	}

	/**
	 * Decode line extraparams.
	 *
	 * @param string|null $rawExtraParams Raw extraparams JSON
	 * @return array
	 */
	protected function decodeLineExtraParams($rawExtraParams)
	{
		$rawExtraParams = trim((string) $rawExtraParams);
		if ($rawExtraParams === '') {
			return array();
		}

		$extraParams = json_decode($rawExtraParams, true);
		if (!is_array($extraParams)) {
			return array();
		}

		return $extraParams;
	}

	/**
	 * Extract the KreaTax visible-fee parent line id from line extraparams.
	 *
	 * @param string|null $rawExtraParams Raw extraparams JSON
	 * @return int
	 */
	protected function getVisibleFeeParentLineIdFromExtraParams($rawExtraParams)
	{
		$extraParams = $this->decodeLineExtraParams($rawExtraParams);
		if (empty($extraParams[self::KREATAX_VISIBLE_FEE_PARENT_EXTRA_PARAM])) {
			return 0;
		}

		return (int) $extraParams[self::KREATAX_VISIBLE_FEE_PARENT_EXTRA_PARAM];
	}

	/**
	 * Persist or clear the internal visible-fee parent link stored in extraparams.
	 *
	 * @param int   $lineId               Line id
	 * @param int   $parentLineId         Parent line id
	 * @param array $context              Context
	 * @param bool  $storeExtraParentLink Store parent link in extraparams
	 * @return int                        <0 if KO, 0 if nothing changed, >0 if changed
	 */
	protected function persistVisibleFeeParentLink($lineId, $parentLineId, $context, $storeExtraParentLink)
	{
		$lineId = (int) $lineId;
		$parentLineId = (int) $parentLineId;
		if ($lineId <= 0 || empty($context['line_table'])) {
			return 0;
		}

		$sql = 'SELECT extraparams FROM ' . MAIN_DB_PREFIX . $context['line_table'];
		$sql .= ' WHERE rowid = ' . $lineId;
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		$obj = $this->db->fetch_object($resql);
		$currentExtraParams = $obj ? $this->decodeLineExtraParams($obj->extraparams) : array();
		$extraParams = $currentExtraParams;

		if ($storeExtraParentLink) {
			$extraParams[self::KREATAX_VISIBLE_FEE_PARENT_EXTRA_PARAM] = $parentLineId;
		} else {
			unset($extraParams[self::KREATAX_VISIBLE_FEE_PARENT_EXTRA_PARAM]);
		}

		if ($extraParams === $currentExtraParams) {
			return 0;
		}

		$encodedExtraParams = json_encode($extraParams);
		if ($encodedExtraParams === false) {
			$encodedExtraParams = '{}';
		}

		$sql = 'UPDATE ' . MAIN_DB_PREFIX . $context['line_table'];
		$sql .= " SET extraparams = '" . $this->db->escape($encodedExtraParams) . "'";
		$sql .= ' WHERE rowid = ' . $lineId;
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return 1;
	}

	/**
	 * Delete eco lines by ids.
	 *
	 * @param array $ids  Line ids
	 * @param User  $user User
	 * @param array $context Context
	 * @return int        <0 if KO, 0 if nothing is done, >0 if OK
	 */
	protected function deleteEcoChildrenByIds($ids, $user, $context)
	{
		$result = 0;
		if (empty($ids)) {
			return 0;
		}

		foreach ($ids as $lineId) {
			$lineId = (int) $lineId;
			if ($lineId <= 0) {
				continue;
			}
			$lineClass = $context['line_class'];
			$line = new $lineClass($this->db);
			if ($line->fetch($lineId) <= 0) {
				continue;
			}
			if (!$this->isVisibleFeeSpecialCode((int) $line->special_code)) {
				continue;
			}
			$deleteWithUser = isset($context['delete_with_user']) ? (bool) $context['delete_with_user'] : empty($context['is_supplier']);
			if ($deleteWithUser) {
				$result = $line->delete($user, 1);
			} else {
				$result = $line->delete(1);
			}
			if ($result < 0) {
				$this->error = $line->error;
				return $result;
			}
		}

		return $result;
	}

	/**
	 * Insert eco child line.
	 *
	 * @param Facture $fac          Invoice
	 * @param int     $parentLineId Parent line id
	 * @param string  $desc         Description
	 * @param float   $subprice     Eco subprice HT
	 * @param float   $qty          Quantity
	 * @param float   $tvaTx        VAT
	 * @param float   $localtax1    Local tax 1
	 * @param float   $localtax2    Local tax 2
	 * @param float   $situationPercent Situation percent
	 * @param int     $rang         Rang
	 * @param int|null $fkUnit      Unit id
	 * @param int     $fkProduct    Eco line product id (optional)
	 * @param int     $productType  Eco line product type (0 product, 1 service)
	 * @param int     $specialCode  KreaTax visible-fee special code
	 * @param array   $context      Context
	 * @param bool    $linkToParentLine Use Dolibarr fk_parent_line relationship
	 * @return int                 <0 if KO, 0 if nothing is done, >0 if OK
	 */
	protected function insertEcoChildLine($fac, $parentLineId, $desc, $subprice, $qty, $tvaTx, $localtax1, $localtax2, $situationPercent, $rang, $fkUnit, $fkProduct, $productType, $specialCode, $context, $linkToParentLine = true)
	{
		if (!method_exists($fac, 'addline')) {
			$this->error = 'addline not available on Facture';
			return -1;
		}

		$fkProduct = (int) $fkProduct;
		$lineType = ($fkProduct > 0 ? $this->normalizeProductType($productType) : 1);
		$lineParentId = $linkToParentLine ? $parentLineId : 0;

		$prevNoTrigger = null;
		if (isset($fac->context['notrigger'])) {
			$prevNoTrigger = $fac->context['notrigger'];
		}
		$fac->context['notrigger'] = 1;

		$docType = !empty($context['doc_type']) ? $context['doc_type'] : (empty($context['is_supplier']) ? 'invoice' : 'supplier_invoice');

		if ($docType === 'supplier_invoice') {
			$result = $fac->addline(
				$desc,
				$subprice,
				$tvaTx,
				$localtax1,
				$localtax2,
				$qty,
				$fkProduct,
				0,
				'',
				'',
				0,
				0,
				'HT',
				$lineType,
				$rang,
				1,
				array(),
				$fkUnit,
				0,
				0,
				'',
				$specialCode,
				$lineParentId,
				0
			);
		} elseif ($docType === 'proposal') {
			$result = $fac->addline(
				$desc,
				$subprice,
				$qty,
				$tvaTx,
				$localtax1,
				$localtax2,
				$fkProduct,
				0,
				'HT',
				0,
				0,
				$lineType,
				$rang,
				$specialCode,
				$lineParentId,
				0,
				0,
				'',
				'',
				'',
				array(),
				$fkUnit,
				'',
				0,
				0,
				0,
				0
			);
		} elseif ($docType === 'order') {
			$result = $fac->addline(
				$desc,
				$subprice,
				$qty,
				$tvaTx,
				$localtax1,
				$localtax2,
				$fkProduct,
				0,
				0,
				0,
				'HT',
				0,
				'',
				'',
				$lineType,
				$rang,
				$specialCode,
				$lineParentId,
				0,
				0,
				'',
				array(),
				$fkUnit,
				'',
				0,
				0,
				'',
				0
			);
		} else {
			$result = $fac->addline(
				$desc,
				$subprice,
				$qty,
				$tvaTx,
				$localtax1,
				$localtax2,
				$fkProduct,
				0,
				'',
				'',
				0,
				0,
				0,
				'HT',
				0,
				$lineType,
				$rang,
				$specialCode,
				'',
				0,
				$lineParentId,
				null,
				0,
				'',
				array(),
				$situationPercent,
				0,
				$fkUnit,
				0,
				'',
				0
			);
		}

		if ($prevNoTrigger === null) {
			unset($fac->context['notrigger']);
		} else {
			$fac->context['notrigger'] = $prevNoTrigger;
		}

		if ($result <= 0) {
			$this->error = $fac->error;
		} else {
			$metadataResult = $this->persistVisibleFeeParentLink($result, $parentLineId, $context, !$linkToParentLine);
			if ($metadataResult < 0) {
				return -1;
			}
		}

		return $result;
	}

	/**
	 * Update eco child line.
	 *
	 * @param Facture $fac           Invoice
	 * @param int     $lineId        Line id
	 * @param int     $parentLineId  Parent line id
	 * @param string  $desc          Description
	 * @param float   $subprice      Eco subprice HT
	 * @param float   $qty           Quantity
	 * @param float   $tvaTx         VAT
	 * @param float   $localtax1     Local tax 1
	 * @param float   $localtax2     Local tax 2
	 * @param float   $situationPercent Situation percent
	 * @param int     $rang          Rang
	 * @param int|null $fkUnit       Unit id
	 * @param int     $fkProduct     Eco line product id (optional)
	 * @param int     $productType   Eco line product type (0 product, 1 service)
	 * @param int     $specialCode   KreaTax visible-fee special code
	 * @param User    $user          User
	 * @param array   $context       Context
	 * @param bool    $linkToParentLine Use Dolibarr fk_parent_line relationship
	 * @return int                  <0 if KO, 0 if nothing is done, >0 if OK
	 */
	protected function updateEcoChildLine($fac, $lineId, $parentLineId, $desc, $subprice, $qty, $tvaTx, $localtax1, $localtax2, $situationPercent, $rang, $fkUnit, $fkProduct, $productType, $specialCode, $user, $context, $linkToParentLine = true)
	{
		global $mysoc;

		$lineClass = $context['line_class'];
		$line = new $lineClass($this->db);
		if ($line->fetch($lineId) <= 0) {
			return 0;
		}

		if ($rang === null) {
			$rang = isset($line->rang) ? (int) $line->rang : 0;
		}

		$fkProduct = (int) $fkProduct;
		$lineType = ($fkProduct > 0 ? $this->normalizeProductType($productType) : 1);
		$currentProductId = isset($line->fk_product) ? (int) $line->fk_product : 0;
		$lineParentId = $linkToParentLine ? $parentLineId : 0;
		$allowUpdateline = !empty($context['allow_updateline']);
		$needsManualUpdate = (!$allowUpdateline || $context['is_supplier'] || ($fkProduct !== $currentProductId));

		if (!$needsManualUpdate && !$context['is_supplier'] && method_exists($fac, 'updateline')) {
			$result = $fac->updateline(
				$lineId,
				$desc,
				$subprice,
				$qty,
				0,
				'',
				'',
				$tvaTx,
				$localtax1,
				$localtax2,
				'HT',
				0,
				$lineType,
				$lineParentId,
				0,
				null,
				0,
				'',
				$specialCode,
				array(),
				$situationPercent,
				$fkUnit,
				0,
				1,
				'',
				$rang
			);
			if ($result < 0) {
				$this->error = $fac->error;
				return $result;
			}
			$metadataResult = $this->persistVisibleFeeParentLink($lineId, $parentLineId, $context, !$linkToParentLine);
			if ($metadataResult < 0) {
				return -1;
			}
			if ($metadataResult > 0 && $result == 0) {
				return 1;
			}
			return $result;
		}

		$line->desc = $desc;
		$line->description = $desc;
		$line->subprice = $subprice;
		$line->pu_ht = $subprice;
		$line->qty = $qty;
		$vatData = $this->splitVatRateAndCode($tvaTx);
		$line->vat_src_code = $vatData['code'];
		$line->tva_tx = $vatData['rate'];
		$line->localtax1_tx = $localtax1;
		$line->localtax2_tx = $localtax2;
		$line->special_code = $specialCode;
		$line->fk_parent_line = $lineParentId;
		$line->product_type = $lineType;
		$line->type = $lineType;
		$line->fk_product = $fkProduct;
		$line->fk_unit = $fkUnit;
		$line->remise_percent = 0;
		$line->situation_percent = $situationPercent;
		$line->rang = $rang;

		$this->ensureInvoiceThirdparty($fac);
		if ($context['is_supplier']) {
			$localtaxesType = getLocalTaxesFromRate($vatData['rate'], 0, $mysoc, $fac->thirdparty);
			$thirdpartyForPrice = $fac->thirdparty;
		} else {
			$localtaxesType = getLocalTaxesFromRate($vatData['rate'], 0, $fac->thirdparty, $mysoc);
			$thirdpartyForPrice = $mysoc;
		}
		$priceBaseType = 'HT';
		$infoBits = 0;
		$multicurrencyTx = !empty($fac->multicurrency_tx) ? $fac->multicurrency_tx : 1;
		$tabprice = calcul_price_total($qty, $subprice, 0, $vatData['rate'], $localtax1, $localtax2, 0, $priceBaseType, $infoBits, $line->product_type, $thirdpartyForPrice, $localtaxesType, $situationPercent, $multicurrencyTx);

		if (!empty($tabprice)) {
			$line->total_ht = $tabprice[0];
			$line->total_tva = $tabprice[1];
			$line->total_ttc = $tabprice[2];
			$line->total_localtax1 = $tabprice[9];
			$line->total_localtax2 = $tabprice[10];
			$line->multicurrency_subprice = $tabprice[19];
			$line->multicurrency_total_ht = $tabprice[16];
			$line->multicurrency_total_tva = $tabprice[17];
			$line->multicurrency_total_ttc = $tabprice[18];
		}
		if (!empty($localtaxesType)) {
			$line->localtax1_type = $localtaxesType[0];
			$line->localtax2_type = $localtaxesType[2];
		}

		$updateWithUser = isset($context['update_with_user']) ? (bool) $context['update_with_user'] : empty($context['is_supplier']);
		if ($updateWithUser) {
			$result = $line->update($user, 1);
		} else {
			$result = $line->update(1);
		}
		if ($result < 0) {
			$this->error = $line->error;
			return $result;
		}
		$metadataResult = $this->persistVisibleFeeParentLink($lineId, $parentLineId, $context, !$linkToParentLine);
		if ($metadataResult < 0) {
			return -1;
		}
		if ($metadataResult > 0 && $result == 0) {
			return 1;
		}
		return $result;
	}

	/**
	 * Split a Dolibarr VAT rate string into the numeric rate and VAT source code.
	 *
	 * @param float|string $tvaTx VAT rate, optionally formatted as "0 (M99)"
	 * @return array{rate:float|string, code:string}
	 */
	protected function splitVatRateAndCode($tvaTx)
	{
		$vatRate = $tvaTx;
		$vatSrcCode = '';
		$reg = array();
		if (preg_match('/\((.*)\)/', (string) $vatRate, $reg)) {
			$vatSrcCode = $reg[1];
			$vatRate = preg_replace('/\s*\(.*\)/', '', (string) $vatRate);
		}

		return array(
			'rate' => price2num($vatRate, 'MU'),
			'code' => $vatSrcCode,
		);
	}

	/**
	 * Build visible-fee line description.
	 *
	 * @param Object        $parentLine     Parent line
	 * @param Product|null  $product        Product (optional)
	 * @param Translate     $langs          Langs
	 * @param string        $overrideLabel  Label override from product extrafield (optional)
	 * @param Product|null  $ecoLineProduct Product used for eco line (optional)
	 * @param array         $profile        Visible-fee profile
	 * @return string
	 */
	protected function buildVisibleFeeDescription($parentLine, $product, $langs, $overrideLabel, $ecoLineProduct, $profile)
	{
		$overrideLabel = trim((string) $overrideLabel);
		if (!empty($profile['fixed_line_label_key'])) {
			if ($overrideLabel !== '') {
				return $overrideLabel;
			}
			$label = $langs->transnoentitiesnoconv($profile['fixed_line_label_key']);
			if ($label === $profile['fixed_line_label_key']) {
				return ': Deposito SDR - Valor nao sujeito a IVA - Dec. Lei n.o 152-D/2017, de 11/12';
			}
			return $label;
		}

		$base = $profile['label'];
		if (!empty($profile['label_text'])) {
			$base .= ' - ' . $profile['label_text'];
		} elseif (!empty($profile['label_key'])) {
			$translatedLabel = $langs->transnoentitiesnoconv($profile['label_key']);
			if ($translatedLabel !== $profile['label_key'] && $translatedLabel !== '') {
				$base .= ' - ' . $translatedLabel;
			}
		}

		$description = $this->buildEcoDescription($parentLine, $product, $langs, $overrideLabel, $ecoLineProduct, $base);
		if (!empty($profile['kind']) && $profile['kind'] === 'ecofee') {
			$details = $this->formatEcoFeeProfileDetails($profile, $langs);
			if ($details !== '') {
				$description .= ' (' . $details . ')';
			}
		}

		return $description;
	}

	/**
	 * Format EcoValor classification details for generated visible lines.
	 *
	 * @param array     $profile Visible-fee profile
	 * @param Translate $langs   Language handler
	 * @return string
	 */
	protected function formatEcoFeeProfileDetails($profile, $langs)
	{
		$parts = array();
		$prefixes = array(
			'scheme' => 'KreaTaxEcoFeeScheme',
			'stream' => 'KreaTaxEcoFeeStream',
			'material' => 'KreaTaxEcoFeeMaterial',
			'packaging_type' => 'KreaTaxEcoFeePackaging',
			'ecomodulation' => 'KreaTaxEcoFeeEcomodulation',
		);

		foreach ($prefixes as $key => $translationPrefix) {
			$code = !empty($profile[$key]) ? $this->normalizeEcoFeeCode($profile[$key]) : '';
			if ($code === '') {
				continue;
			}
			$parts[] = $this->translateEcoFeeCode($langs, $translationPrefix, $code);
		}

		$rateSource = !empty($profile['rate_source']) ? $this->sanitizeEcoFeeMetadataText($profile['rate_source'], 128) : '';
		if ($rateSource !== '') {
			$label = $langs->transnoentitiesnoconv('KreaTaxEcoFeeRateSourceShort');
			if ($label === 'KreaTaxEcoFeeRateSourceShort' || $label === '') {
				$label = 'Source';
			}
			$parts[] = $label . ': ' . $rateSource;
		}

		$parts = array_unique(array_filter($parts, 'strlen'));
		return implode('; ', $parts);
	}

	/**
	 * Translate an EcoValor classification code.
	 *
	 * @param Translate $langs  Language handler
	 * @param string    $prefix Translation key prefix
	 * @param string    $code   Stable code
	 * @return string
	 */
	protected function translateEcoFeeCode($langs, $prefix, $code)
	{
		$key = $prefix . $this->studlyEcoFeeCode($code);
		$label = $langs->transnoentitiesnoconv($key);
		return ($label !== $key && $label !== '') ? $label : $code;
	}

	/**
	 * Convert a stable EcoValor code to the translation-key suffix convention.
	 *
	 * @param string $code Stable code
	 * @return string
	 */
	protected function studlyEcoFeeCode($code)
	{
		$out = '';
		foreach (explode('_', strtolower($code)) as $part) {
			$out .= ucfirst($part);
		}
		return $out;
	}

	/**
	 * Build eco line description.
	 *
	 * @param Object        $parentLine     Parent line
	 * @param Product|null  $product        Product (optional)
	 * @param Translate     $langs          Langs
	 * @param string        $overrideLabel  Label override from product extrafield (optional)
	 * @param Product|null  $ecoLineProduct Product used for eco line (optional)
	 * @param string        $base           Line description prefix
	 * @return string
	 */
	protected function buildEcoDescription($parentLine, $product, $langs, $overrideLabel = '', $ecoLineProduct = null, $base = 'EcoValor')
	{
		$overrideLabel = trim((string) $overrideLabel);
		if ($overrideLabel !== '') {
			return $base . ' - ' . $overrideLabel;
		}

		$label = '';

		if ($product) {
			$parts = array();
			if (!empty($product->ref)) {
				$parts[] = $product->ref;
			}
			if (!empty($product->label)) {
				$parts[] = $product->label;
			}
			$label = trim(implode(' ', $parts));
		}

		if (empty($label)) {
			$parts = array();
			if (!empty($parentLine->product_ref)) {
				$parts[] = $parentLine->product_ref;
			}
			if (!empty($parentLine->product_label)) {
				$parts[] = $parentLine->product_label;
			}
			$label = trim(implode(' ', $parts));
		}

		if (empty($label)) {
			if (!empty($parentLine->label)) {
				$label = $parentLine->label;
			} elseif (!empty($parentLine->desc)) {
				$label = $parentLine->desc;
			} elseif (!empty($parentLine->description)) {
				$label = $parentLine->description;
			}
		}

		if (empty($label)) {
			return $base;
		}

		return $base . ' - ' . $label;
	}

	/**
	 * Compute eco line qty, unit price, and unit id.
	 *
	 * @param float       $parentQty Quantity on parent line
	 * @param float       $rate      Eco rate per unit or per kg
	 * @param string|int  $basis     Unit id or legacy UNIT/KG
	 * @param float       $kgPerUnit Kg per unit (only if basis is weight)
	 * @return array{qty:float, subprice:float, fk_unit:int|null}
	 */
	protected function computeEcoLineValues($parentQty, $rate, $basis, $kgPerUnit)
	{
		$qty = price2num($parentQty, 'MS');
		$rate = price2num($rate, 'MU');
		if ($qty <= 0 || $rate < 0) {
			return array('qty' => 0, 'subprice' => 0, 'fk_unit' => null);
		}

		$basisUnitId = (int) $basis;
		$basisIsWeight = false;
		$fkUnit = null;

		if ($basisUnitId > 0) {
			$unit = $this->getUnitById($basisUnitId);
			if ($unit) {
				$fkUnit = $basisUnitId;
				$basisIsWeight = ($unit->unit_type === 'weight');
			}
		} else {
			$basisLegacy = strtoupper(trim((string) $basis));
			if ($basisLegacy === 'UNIT_MULTIPLIER') {
				$fkUnit = $this->getUnitIdByCode('UN', 'qty');
				$multiplier = (int) round((float) price2num($kgPerUnit, 'MU'));
				if ($multiplier <= 0) {
					$multiplier = 1;
				}
				return array('qty' => price2num($qty * $multiplier, 'MS'), 'subprice' => $rate, 'fk_unit' => $fkUnit);
			} elseif ($basisLegacy === 'VOLUME_LITER') {
				$litersPerUnit = price2num($kgPerUnit, 'MU');
				if ($litersPerUnit <= 0) {
					return array('qty' => 0, 'subprice' => 0, 'fk_unit' => null);
				}
				return array('qty' => price2num($qty * $litersPerUnit, 'MS'), 'subprice' => $rate, 'fk_unit' => $this->getLiterUnitId());
			} elseif ($basisLegacy === 'KG') {
				$basisIsWeight = true;
				$fkUnit = $this->getKgUnitId();
			} elseif ($basisLegacy === 'UNIT') {
				$fkUnit = $this->getUnitIdByCode('UN', 'qty');
			}
		}

		if ($basisIsWeight) {
			$kgPerUnit = price2num($kgPerUnit, 'MU');
			if ($kgPerUnit <= 0) {
				$kgPerUnit = 1;
			}
			$ecoQty = price2num($qty * $kgPerUnit, 'MS');
			if ($ecoQty <= 0) {
				return array('qty' => 0, 'subprice' => 0, 'fk_unit' => $fkUnit);
			}

			if (!empty($fkUnit)) {
				$kgUnitId = $this->getKgUnitId();
				if ($kgUnitId > 0 && $kgUnitId !== $fkUnit) {
					$ecoQty = $this->convertUnitValue($ecoQty, $kgUnitId, $fkUnit);
				}
			}

			return array('qty' => $ecoQty, 'subprice' => $rate, 'fk_unit' => $fkUnit);
		}

		return array('qty' => $qty, 'subprice' => $rate, 'fk_unit' => $fkUnit);
	}

	/**
	 * Check whether a visible-fee line must use Dolibarr's parent-line link.
	 *
	 * @param array $profile Visible-fee profile
	 * @return bool
	 */
	protected function shouldLinkVisibleFeeToParentLine($profile)
	{
		if (!empty($profile['kind']) && $profile['kind'] === 'volta' && !empty($profile['total_mode']) && $profile['total_mode'] === self::KREATAX_VOLTA_TOTAL_MODE_INDEPENDENT) {
			return false;
		}

		return true;
	}

	/**
	 * Return the configured Taxa Volta total presentation mode.
	 *
	 * @return string
	 */
	protected function getVoltaTotalMode()
	{
		$mode = getDolGlobalString('KREATAX_VOLTA_TOTAL_MODE', self::KREATAX_VOLTA_TOTAL_MODE_GROUPED);
		if (!in_array($mode, array(self::KREATAX_VOLTA_TOTAL_MODE_GROUPED, self::KREATAX_VOLTA_TOTAL_MODE_INDEPENDENT), true)) {
			return self::KREATAX_VOLTA_TOTAL_MODE_GROUPED;
		}

		return $mode;
	}

	/**
	 * Build the visible IABA fee profile for a product.
	 *
	 * Internal constants and extrafield keys keep their historical IEC names for
	 * upgrade compatibility, but the generated fiscal line is IABA-specific.
	 *
	 * @param Product $product Product
	 * @return array<string,mixed>|null
	 */
	protected function buildIabaVisibleFeeProfile($product)
	{
		$iaba = $this->computeIabaAmountPerProductUnit($product);
		if (empty($iaba) || empty($iaba['amount']) || $iaba['amount'] <= 0) {
			return null;
		}

		$lineProduct = $this->loadProductByRef(getDolGlobalString('KREATAX_IEC_PRODUCT_REF', 'IABA'));

		return array(
			'kind' => 'iaba',
			'label' => 'IABA',
			'label_key' => !empty($iaba['label_key']) ? $iaba['label_key'] : '',
			'label_text' => !empty($iaba['label_text']) ? $iaba['label_text'] : '',
			'special_code' => self::KREATAX_IEC_SPECIAL_CODE,
			'rate' => price2num($iaba['amount'], 'MU'),
			'basis' => 'UNIT',
			'kg_per_unit' => 1,
			'line_product' => $lineProduct ? (int) $lineProduct->id : 0,
			'line_label' => $this->getIecOptionValue($product, 'line_label', ''),
			'use_line_product_tax' => false,
		);
	}

	/**
	 * Compute IABA amount represented by one sold product unit.
	 *
	 * @param Product $product Product
	 * @return array<string,mixed>
	 */
	protected function computeIabaAmountPerProductUnit($product)
	{
		$category = $this->normalizeIabaCategory($this->getIecOptionValue($product, 'category', ''));

		if ($category === '') {
			return $this->computeLegacyIabaManualAmountPerProductUnit($product);
		}

		$amount = 0.0;
		$rate = 0.0;
		$liters = $this->getIabaNumberOption($product, 'volume_liters', 0);

		switch ($category) {
			case 'BEER':
				$rate = $this->getIabaBeerRate(
					$this->getIabaNumberOption($product, 'abv_percent', 0),
					$this->getIabaNumberOption($product, 'plato', 0)
				);
				$rate = $this->applyIabaRateReductions($rate, $product, $category);
				$amount = ($liters > 0) ? ($liters / 100) * $rate : 0;
				break;

			case 'WINE':
				$rate = $this->applyIabaRateReductions($this->getIabaConfigRate('KREATAX_IABA_RATE_WINE', '0.00'), $product, $category);
				$amount = ($liters > 0) ? ($liters / 100) * $rate : 0;
				break;

			case 'OTHER_FERMENTED':
				$rate = $this->applyIabaRateReductions($this->getIabaConfigRate('KREATAX_IABA_RATE_OTHER_FERMENTED', '12.06'), $product, $category);
				$amount = ($liters > 0) ? ($liters / 100) * $rate : 0;
				break;

			case 'INTERMEDIATE':
				$rate = $this->applyIabaRateReductions($this->getIabaConfigRate('KREATAX_IABA_RATE_INTERMEDIATE', '87.92'), $product, $category);
				$amount = ($liters > 0) ? ($liters / 100) * $rate : 0;
				break;

			case 'SPIRIT':
			case 'ETHYL_ALCOHOL':
				$rateConst = 'KREATAX_IABA_RATE_SPIRIT_CONTINENT';
				$rateDefault = '1602.51';
				if ($this->normalizeIabaRegion($this->getIecOptionValue($product, 'region', 'CONTINENT')) === 'MADEIRA' && (int) $this->getIecOptionValue($product, 'madeira_spirit_rate', 0) > 0) {
					$rateConst = 'KREATAX_IABA_RATE_SPIRIT_MADEIRA';
					$rateDefault = '1253.70';
				}
				$rate = $this->applyIabaRateReductions($this->getIabaConfigRate($rateConst, $rateDefault), $product, $category);
				$amount = ($liters > 0) ? ($liters * $this->getIabaNumberOption($product, 'abv_percent', 0) * $rate) / 10000 : 0;
				break;

			case 'SWEETENED_DRINK':
				if ((int) $this->getIecOptionValue($product, 'exempt_non_alcoholic', 0) > 0 || (int) $this->getIecOptionValue($product, 'added_sugar_or_sweetener', 0) <= 0) {
					$amount = 0;
					break;
				}
				$rate = $this->getIabaSugarBandRate('sweetened', $this->getIabaNumberOption($product, 'sugar_g_per_l', 0));
				$amount = ($liters > 0) ? ($liters / 100) * $rate : 0;
				break;

			case 'LIQUID_CONCENTRATE':
				$rate = $this->getIabaSugarBandRate('liquid_concentrate', $this->getIabaNumberOption($product, 'sugar_g_per_l', 0));
				$amount = ($liters > 0) ? ($liters / 100) * $rate : 0;
				break;

			case 'SOLID_CONCENTRATE':
				$rate = $this->getIabaSugarBandRate('solid_concentrate', $this->getIabaNumberOption($product, 'sugar_g_per_l', 0));
				$netKg = $this->getIabaNumberOption($product, 'net_kg', 0);
				$amount = ($netKg > 0) ? ($netKg / 100) * $rate : 0;
				break;
		}

		return array(
			'amount' => (float) price2num($amount, 'MU'),
			'label_key' => $this->getIabaCategoryLabelKey($category),
			'label_text' => '',
		);
	}

	/**
	 * Compute legacy manual IABA amount from the former flat per-litre fields.
	 *
	 * @param Product $product Product
	 * @return array<string,mixed>
	 */
	protected function computeLegacyIabaManualAmountPerProductUnit($product)
	{
		$liters = $this->getIabaNumberOption($product, 'volume_liters', 0);
		$ratePerLiter = $this->getIabaNumberOption($product, 'rate_per_liter', 0);
		$legacyType = strtoupper(trim((string) $this->getIecOptionValue($product, 'type', '')));
		if ($legacyType === 'IABA' || $legacyType === 'IEC') {
			$legacyType = '';
		}

		return array(
			'amount' => (float) price2num($liters * $ratePerLiter, 'MU'),
			'label_key' => 'KreaTaxIabaCategoryManual',
			'label_text' => $legacyType,
		);
	}

	/**
	 * Normalize a product IABA category code.
	 *
	 * @param string $value Raw category
	 * @return string
	 */
	protected function normalizeIabaCategory($value)
	{
		$value = strtoupper(trim((string) $value));
		$value = str_replace(array('-', '/', ' '), '_', $value);
		$value = preg_replace('/_+/', '_', $value);

		$aliases = array(
			'IABA' => '',
			'IEC' => '',
			'BEER' => 'BEER',
			'CERVEJA' => 'BEER',
			'WINE' => 'WINE',
			'VINHO' => 'WINE',
			'OTHER_FERMENTED' => 'OTHER_FERMENTED',
			'OUTRAS_BEBIDAS_FERMENTADAS' => 'OTHER_FERMENTED',
			'INTERMEDIATE' => 'INTERMEDIATE',
			'INTERMEDIATE_PRODUCTS' => 'INTERMEDIATE',
			'PRODUTOS_INTERMEDIOS' => 'INTERMEDIATE',
			'SPIRIT' => 'SPIRIT',
			'SPIRITS' => 'SPIRIT',
			'BEBIDAS_ESPIRITUOSAS' => 'SPIRIT',
			'ETHYL_ALCOHOL' => 'ETHYL_ALCOHOL',
			'ETHANOL' => 'ETHYL_ALCOHOL',
			'ALCOOL_ETILICO' => 'ETHYL_ALCOHOL',
			'SWEETENED_DRINK' => 'SWEETENED_DRINK',
			'SWEETENED_NON_ALCOHOLIC_DRINK' => 'SWEETENED_DRINK',
			'BEBIDAS_ADICIONADAS_DE_ACUCAR_OU_EDULCORANTES' => 'SWEETENED_DRINK',
			'LIQUID_CONCENTRATE' => 'LIQUID_CONCENTRATE',
			'SOLID_CONCENTRATE' => 'SOLID_CONCENTRATE',
		);

		return array_key_exists($value, $aliases) ? $aliases[$value] : '';
	}

	/**
	 * Normalize an IABA region code.
	 *
	 * @param string $value Raw region
	 * @return string
	 */
	protected function normalizeIabaRegion($value)
	{
		$value = strtoupper(trim((string) $value));
		$value = str_replace(array('-', '/', ' '), '_', $value);

		$aliases = array(
			'CONTINENT' => 'CONTINENT',
			'CONTINENTE' => 'CONTINENT',
			'MAINLAND' => 'CONTINENT',
			'MADEIRA' => 'MADEIRA',
			'ACORES' => 'ACORES',
			'AZORES' => 'ACORES',
		);

		return array_key_exists($value, $aliases) ? $aliases[$value] : 'CONTINENT';
	}

	/**
	 * Read a non-negative numeric product IABA option.
	 *
	 * @param Product $product Product
	 * @param string  $suffix  Field suffix
	 * @param mixed   $default Default value
	 * @return float
	 */
	protected function getIabaNumberOption($product, $suffix, $default = 0)
	{
		$value = (float) price2num($this->getIecOptionValue($product, $suffix, $default), 'MU');
		return ($value > 0) ? $value : 0.0;
	}

	/**
	 * Read a configured IABA rate, falling back to the legal baseline default.
	 *
	 * @param string $name    Constant name
	 * @param string $default Default rate
	 * @return float
	 */
	protected function getIabaConfigRate($name, $default)
	{
		$rate = (float) price2num(getDolGlobalString($name, $default), 'MU');
		return ($rate > 0) ? $rate : 0.0;
	}

	/**
	 * Return the IABA beer band rate.
	 *
	 * @param float $abvPercent Alcohol by volume
	 * @param float $plato      Plato degree
	 * @return float
	 */
	protected function getIabaBeerRate($abvPercent, $plato)
	{
		if ($abvPercent <= 0.5) {
			return 0.0;
		}
		if ($abvPercent <= 3.5) {
			return $this->getIabaConfigRate('KREATAX_IABA_RATE_BEER_LOW_ABV', '9.64');
		}
		if ($plato <= 0) {
			return 0.0;
		}
		if ($plato <= 7) {
			return $this->getIabaConfigRate('KREATAX_IABA_RATE_BEER_PLATO_7', '12.06');
		}
		if ($plato <= 11) {
			return $this->getIabaConfigRate('KREATAX_IABA_RATE_BEER_PLATO_11', '19.29');
		}
		if ($plato <= 13) {
			return $this->getIabaConfigRate('KREATAX_IABA_RATE_BEER_PLATO_13', '24.13');
		}
		if ($plato <= 15) {
			return $this->getIabaConfigRate('KREATAX_IABA_RATE_BEER_PLATO_15', '28.95');
		}

		return $this->getIabaConfigRate('KREATAX_IABA_RATE_BEER_PLATO_OVER_15', '33.85');
	}

	/**
	 * Return an IABA sugar-band rate.
	 *
	 * @param string $rateFamily Rate family
	 * @param float  $sugarGPerL Sugar grams per litre
	 * @return float
	 */
	protected function getIabaSugarBandRate($rateFamily, $sugarGPerL)
	{
		$map = array(
			'sweetened' => array(
				'lt25' => array('KREATAX_IABA_RATE_SWEETENED_LT25', '1.16'),
				'25_50' => array('KREATAX_IABA_RATE_SWEETENED_25_50', '6.95'),
				'50_80' => array('KREATAX_IABA_RATE_SWEETENED_50_80', '9.26'),
				'ge80' => array('KREATAX_IABA_RATE_SWEETENED_GE80', '23.18'),
			),
			'liquid_concentrate' => array(
				'lt25' => array('KREATAX_IABA_RATE_LIQUID_CONCENTRATE_LT25', '6.95'),
				'25_50' => array('KREATAX_IABA_RATE_LIQUID_CONCENTRATE_25_50', '41.72'),
				'50_80' => array('KREATAX_IABA_RATE_LIQUID_CONCENTRATE_50_80', '55.62'),
				'ge80' => array('KREATAX_IABA_RATE_LIQUID_CONCENTRATE_GE80', '139.06'),
			),
			'solid_concentrate' => array(
				'lt25' => array('KREATAX_IABA_RATE_SOLID_CONCENTRATE_LT25', '11.59'),
				'25_50' => array('KREATAX_IABA_RATE_SOLID_CONCENTRATE_25_50', '69.53'),
				'50_80' => array('KREATAX_IABA_RATE_SOLID_CONCENTRATE_50_80', '92.71'),
				'ge80' => array('KREATAX_IABA_RATE_SOLID_CONCENTRATE_GE80', '231.78'),
			),
		);

		if (empty($map[$rateFamily])) {
			return 0.0;
		}
		if ($sugarGPerL < 25) {
			$key = 'lt25';
		} elseif ($sugarGPerL < 50) {
			$key = '25_50';
		} elseif ($sugarGPerL < 80) {
			$key = '50_80';
		} else {
			$key = 'ge80';
		}

		return $this->getIabaConfigRate($map[$rateFamily][$key][0], $map[$rateFamily][$key][1]);
	}

	/**
	 * Apply explicit IABA legal reduction flags.
	 *
	 * @param float   $rate     Base rate
	 * @param Product $product  Product
	 * @param string  $category IABA category
	 * @return float
	 */
	protected function applyIabaRateReductions($rate, $product, $category)
	{
		$rate = (float) $rate;
		if ($rate <= 0) {
			return 0.0;
		}

		if ((int) $this->getIecOptionValue($product, 'small_producer_reduction', 0) > 0 && in_array($category, array('BEER', 'OTHER_FERMENTED', 'INTERMEDIATE', 'SPIRIT', 'ETHYL_ALCOHOL'), true)) {
			$rate *= 0.5;
		}

		$specialRatePercent = $this->getIabaNumberOption($product, 'special_reduction_percent', 0);
		if ($specialRatePercent > 0 && $specialRatePercent <= 100) {
			$rate *= ($specialRatePercent / 100);
		}

		return $rate;
	}

	/**
	 * Return the translation key for an IABA category.
	 *
	 * @param string $category IABA category
	 * @return string
	 */
	protected function getIabaCategoryLabelKey($category)
	{
		$map = array(
			'BEER' => 'KreaTaxIabaCategoryBeer',
			'WINE' => 'KreaTaxIabaCategoryWine',
			'OTHER_FERMENTED' => 'KreaTaxIabaCategoryOtherFermented',
			'INTERMEDIATE' => 'KreaTaxIabaCategoryIntermediate',
			'SPIRIT' => 'KreaTaxIabaCategorySpirit',
			'ETHYL_ALCOHOL' => 'KreaTaxIabaCategoryEthylAlcohol',
			'SWEETENED_DRINK' => 'KreaTaxIabaCategorySweetenedDrink',
			'LIQUID_CONCENTRATE' => 'KreaTaxIabaCategoryLiquidConcentrate',
			'SOLID_CONCENTRATE' => 'KreaTaxIabaCategorySolidConcentrate',
		);

		return !empty($map[$category]) ? $map[$category] : 'KreaTaxIabaCategoryManual';
	}

	/**
	 * Return the visible-fee profiles that apply to a product.
	 *
	 * Taxa Volta is intentionally separate from EcoValor: it uses a global
	 * refundable deposit amount per eligible container product.
	 *
	 * @param Product $product Product
	 * @return array<int,array<string,mixed>>
	 */
	protected function getVisibleFeeProfiles($product)
	{
		$profiles = array();

		if (getDolGlobalInt('KREATAX_VOLTA_ENABLED', 0) && (int) $this->getVoltaOptionValue($product, 'calc', 0) > 0) {
			$amount = price2num(getDolGlobalString('KREATAX_VOLTA_DEPOSIT_AMOUNT', '0.10'), 'MU');
			$lineProduct = $this->loadProductByRef(getDolGlobalString('KREATAX_VOLTA_PRODUCT_REF', 'VOLTA_DEP'));
			$containersPerUnit = (int) round((float) price2num($this->getVoltaOptionValue($product, 'containers_per_unit', 1), 'MU'));
			if ($containersPerUnit <= 0) {
				$containersPerUnit = 1;
			}
			$profiles[] = array(
				'kind' => 'volta',
				'label' => 'Taxa Volta',
				'special_code' => self::KREATAX_VOLTA_SPECIAL_CODE,
				'rate' => $amount,
				'basis' => 'UNIT_MULTIPLIER',
				'kg_per_unit' => $containersPerUnit,
				'line_product' => $lineProduct ? (int) $lineProduct->id : 0,
				'line_label' => $this->getVoltaOptionValue($product, 'line_label', ''),
				'use_line_product_tax' => false,
				'vat_src_code' => self::KREATAX_VOLTA_VAT_SRC_CODE,
				'total_mode' => $this->getVoltaTotalMode(),
				'fixed_line_label_key' => 'KreaTaxVoltaDefaultLineLabel',
			);
		}

		if (getDolGlobalInt('KREATAX_IEC_ENABLED', 0) && (int) $this->getIecOptionValue($product, 'calc', 0) > 0) {
			$iabaProfile = $this->buildIabaVisibleFeeProfile($product);
			if (!empty($iabaProfile)) {
				$profiles[] = $iabaProfile;
			}
		}

		if (getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0) && (int) $this->getEcoOptionValue($product, 'calc', 0) > 0) {
			$kgPerUnit = price2num($this->getEcoOptionValue($product, 'kg_per_unit', 1), 'MU');
			if ($kgPerUnit <= 0) {
				$kgPerUnit = 1;
			}
			$profiles[] = array(
				'kind' => 'ecofee',
				'label' => 'EcoValor',
				'special_code' => self::KREAECOFEE_SPECIAL_CODE,
				'scheme' => $this->normalizeEcoFeeCode($this->getEcoOptionValue($product, 'scheme', '')),
				'stream' => $this->normalizeEcoFeeCode($this->getEcoOptionValue($product, 'stream', '')),
				'material' => $this->normalizeEcoFeeCode($this->getEcoOptionValue($product, 'material', '')),
				'packaging_type' => $this->normalizeEcoFeeCode($this->getEcoOptionValue($product, 'packaging_type', '')),
				'ecomodulation' => $this->normalizeEcoFeeCode($this->getEcoOptionValue($product, 'ecomodulation', '')),
				'rate_source' => $this->sanitizeEcoFeeMetadataText($this->getEcoOptionValue($product, 'rate_source', ''), 128),
				'rate' => price2num($this->getEcoOptionValue($product, 'rate', 0), 'MU'),
				'basis' => (string) $this->getEcoOptionValue($product, 'basis', ''),
				'kg_per_unit' => $kgPerUnit,
				'line_product' => (int) $this->getEcoOptionValue($product, 'line_product', 0),
				'line_label' => $this->getEcoOptionValue($product, 'line_label', ''),
				'use_line_product_tax' => (bool) getDolGlobalInt('KREAECOFEE_USE_LINE_PRODUCT_TAX', 0),
			);
		}

		return $profiles;
	}

	/**
	 * Return the first visible-fee profile that applies to a product.
	 *
	 * @param Product $product Product
	 * @return array|null
	 */
	protected function getVisibleFeeProfile($product)
	{
		$profiles = $this->getVisibleFeeProfiles($product);
		return empty($profiles) ? null : $profiles[0];
	}

	/**
	 * Get Taxa Volta extrafield value.
	 *
	 * @param Product $product Product
	 * @param string  $suffix  Field suffix
	 * @param mixed   $default Default value
	 * @return mixed
	 */
	protected function getVoltaOptionValue($product, $suffix, $default = null)
	{
		if (empty($product) || empty($product->array_options) || !is_array($product->array_options)) {
			return $default;
		}

		$key = 'options_kreatavolta_' . $suffix;
		if (array_key_exists($key, $product->array_options) && $product->array_options[$key] !== '') {
			return $product->array_options[$key];
		}

		return $default;
	}

	/**
	 * Get IABA extrafield value from legacy IEC-prefixed product keys.
	 *
	 * @param Product $product Product
	 * @param string  $suffix  Field suffix
	 * @param mixed   $default Default value
	 * @return mixed
	 */
	protected function getIecOptionValue($product, $suffix, $default = null)
	{
		if (empty($product) || empty($product->array_options) || !is_array($product->array_options)) {
			return $default;
		}

		$key = 'options_kreataxiec_' . $suffix;
		if (array_key_exists($key, $product->array_options) && $product->array_options[$key] !== '') {
			return $product->array_options[$key];
		}

		return $default;
	}

	/**
	 * Get EcoFee extrafield value with support for legacy/renamed keys.
	 *
	 * @param Product $product Product
	 * @param string  $suffix  Field suffix
	 * @param mixed   $default Default value
	 * @return mixed
	 */
	protected function getEcoOptionValue($product, $suffix, $default = null)
	{
		if (empty($product) || empty($product->array_options) || !is_array($product->array_options)) {
			return $default;
		}

		$legacyKey = 'options_kreaecofee_' . $suffix;
		$altKey = 'options_object_kreaecofee_' . $suffix;
		$legacyValue = array_key_exists($legacyKey, $product->array_options) ? $product->array_options[$legacyKey] : null;
		$altValue = array_key_exists($altKey, $product->array_options) ? $product->array_options[$altKey] : null;

		if ($legacyValue !== null && $legacyValue !== '') {
			return $legacyValue;
		}

		if ($altValue !== null && $altValue !== '') {
			return $altValue;
		}

		$legacyRate = null;
		if (array_key_exists('options_kreaecofee_unit_ht', $product->array_options)) {
			$legacyRate = $product->array_options['options_kreaecofee_unit_ht'];
		} elseif (array_key_exists('options_kreaecofee', $product->array_options)) {
			$legacyRate = $product->array_options['options_kreaecofee'];
		}

		if ($legacyRate !== null && $legacyRate !== '') {
			if ($suffix === 'rate') {
				return $legacyRate;
			}
			if ($suffix === 'calc') {
				return 1;
			}
			if ($suffix === 'basis') {
				return 'UNIT';
			}
		}

		if (array_key_exists($legacyKey, $product->array_options)) {
			return $legacyValue;
		}
		if (array_key_exists($altKey, $product->array_options)) {
			return $altValue;
		}

		return $default;
	}

	/**
	 * Normalize an EcoValor classification code.
	 *
	 * @param mixed $value Raw code
	 * @return string
	 */
	protected function normalizeEcoFeeCode($value)
	{
		$value = strtoupper(trim((string) $value));
		return preg_replace('/[^A-Z0-9_]/', '', $value);
	}

	/**
	 * Sanitize product metadata before it is reused in generated line descriptions.
	 *
	 * @param mixed $value Raw metadata text
	 * @param int   $limit Maximum length
	 * @return string
	 */
	protected function sanitizeEcoFeeMetadataText($value, $limit = 128)
	{
		$value = trim((string) $value);
		if ($value === '') {
			return '';
		}
		if (function_exists('dol_string_nohtmltag')) {
			$value = dol_string_nohtmltag($value, 1);
		} else {
			$value = strip_tags($value);
		}
		$value = trim(preg_replace('/\s+/', ' ', $value));
		if ($value === '') {
			return '';
		}
		if (function_exists('dol_trunc')) {
			return dol_trunc($value, $limit);
		}
		return substr($value, 0, $limit);
	}

	/**
	 * Compute EcoFee cost per product unit based on product extrafields.
	 *
	 * @param Product $product Product
	 * @return float
	 */
	protected function computeEcoCostPerUnit($product)
	{
		if (empty($product) || empty($product->array_options) || !is_array($product->array_options)) {
			return 0;
		}

		if ((int) $this->getEcoOptionValue($product, 'calc', 0) <= 0) {
			return 0;
		}

		$rate = price2num($this->getEcoOptionValue($product, 'rate', 0), 'MU');

		$basisValue = (string) $this->getEcoOptionValue($product, 'basis', '');

		$kgPerUnit = price2num($this->getEcoOptionValue($product, 'kg_per_unit', 1), 'MU');
		if ($kgPerUnit <= 0) {
			$kgPerUnit = 1;
		}

		$lineValues = $this->computeEcoLineValues(1, $rate, $basisValue, $kgPerUnit);
		$ecoCost = price2num($lineValues['qty'] * $lineValues['subprice'], 'MU');
		if ($ecoCost < 0) {
			$ecoCost = 0;
		}

		return $ecoCost;
	}

	/**
	 * Public helper to compute EcoFee cost per unit for a product.
	 *
	 * @param Product $product Product
	 * @return float
	 */
	public function getEcoCostPerUnitForProduct($product)
	{
		return $this->computeEcoCostPerUnit($product);
	}

	/**
	 * Fetch a unit by id (cached).
	 *
	 * @param int $unitId Unit id
	 * @return CUnits|null
	 */
	protected function getUnitById($unitId)
	{
		static $cache = array();
		$unitId = (int) $unitId;
		if ($unitId <= 0) {
			return null;
		}
		if (isset($cache[$unitId])) {
			return $cache[$unitId];
		}
		$unit = new CUnits($this->db);
		if ($unit->fetch($unitId) > 0) {
			$cache[$unitId] = $unit;
			return $unit;
		}
		$cache[$unitId] = null;
		return null;
	}

	/**
	 * Return kg unit id if available.
	 *
	 * @return int
	 */
	protected function getKgUnitId()
	{
		static $kgUnitId = null;
		if ($kgUnitId !== null) {
			return $kgUnitId;
		}
		$kgUnitId = $this->getUnitIdByCode('KG', 'weight');
		if ($kgUnitId <= 0) {
			$kgUnitId = 0;
		}
		return $kgUnitId;
	}

	/**
	 * Return unit id from dictionary by code and type.
	 *
	 * @param string $code Code (e.g. UN, KG)
	 * @param string $unitType Unit type (e.g. qty, weight)
	 * @return int
	 */
	protected function getUnitIdByCode($code, $unitType)
	{
		$unit = new CUnits($this->db);
		return (int) $unit->getUnitFromCode($code, 'code', $unitType);
	}

	/**
	 * Convert a unit value using Dolibarr unit converter.
	 *
	 * @param float $value     Value to convert
	 * @param int   $fromUnit  Unit id of value
	 * @param int   $toUnit    Target unit id
	 * @return float
	 */
	protected function convertUnitValue($value, $fromUnit, $toUnit)
	{
		$converter = new CUnits($this->db);
		return $converter->unitConverter($value, $fromUnit, $toUnit);
	}

	/**
	 * Return Liter unit id when available.
	 *
	 * @return int|null
	 */
	protected function getLiterUnitId()
	{
		$unitId = $this->getUnitIdByCode('L', 'volume');
		if ($unitId <= 0) {
			$unitId = $this->getUnitIdByCode('LTR', 'volume');
		}

		return $unitId > 0 ? $unitId : null;
	}

	/**
	 * Return all KreaTax visible-fee special codes.
	 *
	 * @return int[]
	 */
	protected function visibleFeeSpecialCodes()
	{
		return array(
			(int) self::KREAECOFEE_SPECIAL_CODE,
			(int) self::KREATAX_VOLTA_SPECIAL_CODE,
			(int) self::KREATAX_IEC_SPECIAL_CODE,
		);
	}

	/**
	 * Check whether a special code belongs to KreaTax generated visible-fee lines.
	 *
	 * @param int $specialCode Special code
	 * @return bool
	 */
	protected function isVisibleFeeSpecialCode($specialCode)
	{
		return in_array((int) $specialCode, $this->visibleFeeSpecialCodes(), true);
	}

	/**
	 * Check whether a line is an eco child line.
	 *
	 * @param Object $line Line
	 * @return bool
	 */
	protected function isEcoChildLine($line)
	{
		if (isset($line->special_code) && $this->isVisibleFeeSpecialCode((int) $line->special_code)) {
			return true;
		}
		if (!empty($line->oldline) && is_object($line->oldline) && isset($line->oldline->special_code)) {
			return $this->isVisibleFeeSpecialCode((int) $line->oldline->special_code);
		}
		return false;
	}

	/**
	 * Normalize product type to 0 (product) or 1 (service).
	 *
	 * @param int $productType Raw product type
	 * @return int
	 */
	protected function normalizeProductType($productType)
	{
		return ((int) $productType === 0 ? 0 : 1);
	}

	/**
	 * Load product by id.
	 *
	 * @param int $productId Product id
	 * @return Product|null
	 */
	protected function loadProductById($productId)
	{
		$productId = (int) $productId;
		if ($productId <= 0) {
			return null;
		}

		$product = new Product($this->db);
		if ($product->fetch($productId) <= 0) {
			return null;
		}

		return $product;
	}

	/**
	 * Load product by reference in the current entity scope.
	 *
	 * @param string $ref Product reference
	 * @return Product|null
	 */
	protected function loadProductByRef($ref)
	{
		global $conf;

		$ref = trim((string) $ref);
		if ($ref === '') {
			return null;
		}

		$sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . "product";
		$sql .= " WHERE ref = '" . $this->db->escape($ref) . "'";
		$sql .= ' AND entity IN (0, ' . ((int) $conf->entity) . ')';
		$sql .= ' ORDER BY entity DESC, rowid ASC';
		$sql .= $this->db->plimit(1);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return null;
		}

		$obj = $this->db->fetch_object($resql);
		if (!$obj) {
			return null;
		}

		return $this->loadProductById((int) $obj->rowid);
	}

	/**
	 * Load product for a line.
	 *
	 * @param Object $line Line
	 * @return Product|null
	 */
	protected function loadProductForLine($line)
	{
		if (empty($line->fk_product)) {
			return null;
		}

		$product = new Product($this->db);
		if ($product->fetch((int) $line->fk_product) <= 0) {
			return null;
		}
		$product->fetch_optionals();

		return $product;
	}

	/**
	 * Get parent line id.
	 *
	 * @param Object $line Line
	 * @return int
	 */
	protected function getLineId($line)
	{
		if (!empty($line->rowid)) {
			return (int) $line->rowid;
		}
		if (!empty($line->id)) {
			return (int) $line->id;
		}
		if (!empty($line->oldline) && is_object($line->oldline)) {
			if (!empty($line->oldline->rowid)) {
				return (int) $line->oldline->rowid;
			}
			if (!empty($line->oldline->id)) {
				return (int) $line->oldline->id;
			}
		}
		return 0;
	}

	/**
	 * Get invoice id from line.
	 *
	 * @param Object $line Line
	 * @return int
	 */
	protected function getInvoiceId($line)
	{
		if (!empty($line->fk_facture)) {
			return (int) $line->fk_facture;
		}
		if (!empty($line->fk_facture_fourn)) {
			return (int) $line->fk_facture_fourn;
		}
		if (!empty($line->fk_propal)) {
			return (int) $line->fk_propal;
		}
		if (!empty($line->fk_commande)) {
			return (int) $line->fk_commande;
		}
		if (!empty($line->commande_id)) {
			return (int) $line->commande_id;
		}
		if (!empty($line->fk_invoice)) {
			return (int) $line->fk_invoice;
		}
		if (!empty($line->oldline) && is_object($line->oldline)) {
			if (!empty($line->oldline->fk_facture)) {
				return (int) $line->oldline->fk_facture;
			}
			if (!empty($line->oldline->fk_facture_fourn)) {
				return (int) $line->oldline->fk_facture_fourn;
			}
			if (!empty($line->oldline->fk_propal)) {
				return (int) $line->oldline->fk_propal;
			}
			if (!empty($line->oldline->fk_commande)) {
				return (int) $line->oldline->fk_commande;
			}
			if (!empty($line->oldline->commande_id)) {
				return (int) $line->oldline->commande_id;
			}
			if (!empty($line->oldline->fk_invoice)) {
				return (int) $line->oldline->fk_invoice;
			}
		}
		return 0;
	}

	/**
	 * Get document id from line based on context.
	 *
	 * @param Object $line    Line
	 * @param array  $context Context
	 * @return int
	 */
	protected function getDocumentIdFromLine($line, $context)
	{
		if (!empty($context['invoice_fk_field'])) {
			$field = $context['invoice_fk_field'];
			if (!empty($line->$field)) {
				return (int) $line->$field;
			}
			if (!empty($line->oldline) && is_object($line->oldline) && !empty($line->oldline->$field)) {
				return (int) $line->oldline->$field;
			}
		}

		return $this->getInvoiceId($line);
	}

	/**
	 * Ensure invoice thirdparty is loaded when required by pricing.
	 *
	 * @param Facture $fac Invoice
	 * @return void
	 */
	protected function ensureInvoiceThirdparty($fac)
	{
		if (empty($fac->thirdparty) && !empty($fac->socid) && method_exists($fac, 'fetch_thirdparty')) {
			$fac->fetch_thirdparty();
		}
	}

	/**
	 * Recompute invoice totals.
	 *
	 * @param Facture $fac Invoice
	 * @return int         <0 if KO, 0 if nothing done, >0 if OK
	 */
	protected function updateInvoiceTotals($fac)
	{
		if (!method_exists($fac, 'update_price')) {
			return 0;
		}

		$result = $fac->update_price(0);
		if ($result < 0) {
			$this->error = $fac->error;
		}
		return $result;
	}

	/**
	 * Check if invoice is draft.
	 *
	 * @param Facture $fac Invoice
	 * @return bool
	 */
	protected function isDraftInvoice($fac)
	{
		$status = null;
		if (isset($fac->statut)) {
			$status = $fac->statut;
		} elseif (isset($fac->status)) {
			$status = $fac->status;
		}

		if ($status === null) {
			return false;
		}

		$class = get_class($fac);
		if (defined($class . '::STATUS_DRAFT')) {
			return ((int) $status === (int) constant($class . '::STATUS_DRAFT'));
		}

		return ((int) $status === 0);
	}

	/**
	 * Get VAT from parent line.
	 *
	 * @param Object $line Line
	 * @return float
	 */
	protected function getLineVat($line)
	{
		if (isset($line->tva_tx)) {
			return price2num($line->tva_tx, 'MU');
		}
		if (isset($line->vat_tx)) {
			return price2num($line->vat_tx, 'MU');
		}
		return 0;
	}

	/**
	 * Get local tax 1 from parent line.
	 *
	 * @param Object $line Line
	 * @return float
	 */
	protected function getLineLocaltax1($line)
	{
		if (isset($line->localtax1_tx)) {
			return price2num($line->localtax1_tx, 'MU');
		}
		if (isset($line->localtax1)) {
			return price2num($line->localtax1, 'MU');
		}
		return 0;
	}

	/**
	 * Get local tax 2 from parent line.
	 *
	 * @param Object $line Line
	 * @return float
	 */
	protected function getLineLocaltax2($line)
	{
		if (isset($line->localtax2_tx)) {
			return price2num($line->localtax2_tx, 'MU');
		}
		if (isset($line->localtax2)) {
			return price2num($line->localtax2, 'MU');
		}
		return 0;
	}

	/**
	 * Get quantity from line.
	 *
	 * @param Object $line Line
	 * @return float
	 */
	protected function getLineQty($line)
	{
		if (isset($line->qty)) {
			return price2num($line->qty, 'MS');
		}
		if (isset($line->quantity)) {
			return price2num($line->quantity, 'MS');
		}
		return 0;
	}

	/**
	 * Get total HT from line.
	 *
	 * @param Object $line Line
	 * @return float|null
	 */
	protected function getLineTotalHt($line)
	{
		if (isset($line->total_ht)) {
			return price2num($line->total_ht, 'MU');
		}

		$qty = $this->getLineQty($line);
		$unit = null;
		if (isset($line->subprice)) {
			$unit = $line->subprice;
		} elseif (isset($line->pu_ht)) {
			$unit = $line->pu_ht;
		}
		if ($unit === null) {
			return null;
		}

		return price2num($qty * price2num($unit, 'MU'), 'MU');
	}

	/**
	 * Get situation percent from line.
	 *
	 * @param Object $line Line
	 * @return float
	 */
	protected function getLineSituationPercent($line)
	{
		if (isset($line->situation_percent)) {
			return price2num($line->situation_percent, 'MU');
		}
		if (!empty($line->oldline) && is_object($line->oldline) && isset($line->oldline->situation_percent)) {
			return price2num($line->oldline->situation_percent, 'MU');
		}
		return 100;
	}

	/**
	 * Get rang for eco line.
	 *
	 * @param int    $parentLineId Parent line id
	 * @param Object $parentLine   Parent line
	 * @param array  $context      Context
	 * @return int|null
	 */
	protected function getEcoLineRang($parentLineId, $parentLine, $context)
	{
		if (isset($parentLine->rang)) {
			return ((int) $parentLine->rang) + 1;
		}

		$sql = 'SELECT rang FROM ' . MAIN_DB_PREFIX . $context['line_table'];
		$sql .= ' WHERE rowid = ' . ((int) $parentLineId);
		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			if ($obj && isset($obj->rang)) {
				return ((int) $obj->rang) + 1;
			}
		}

		return null;
	}

	/**
	 * Normalize invoice line order.
	 *
	 * @param Facture $fac Invoice
	 * @return void
	 */
	protected function normalizeLineOrder($fac)
	{
		if (method_exists($fac, 'line_order')) {
			$fac->line_order(true, 'ASC', true);
		}
	}
}
