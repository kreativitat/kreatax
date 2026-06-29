<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/class/kreataxsupplierinvoice.class.php
 * \ingroup kreatax
 * \brief   Supplier invoice withholding DAO and calculation engine.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxrule.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxsupplierprofile.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxproductprofile.class.php';

/**
 * Supplier invoice withholding record.
 */
class KreaTaxSupplierInvoice extends CommonObject
{
	const DOCUMENT_TYPE_SUPPLIER = 'supplier_invoice';
	const DOCUMENT_TYPE_CUSTOMER = 'customer_invoice';

	const STATUS_DRAFT = 0;
	const STATUS_VALIDATED = 1;
	const STATUS_ACCOUNTED = 2;
	const STATUS_CANCELED = 9;

	public $element = 'kreatax_supplier_invoice';
	public $table_element = 'kreatax_supplier_invoice';
	public $picto = 'fa-percent';

	public $id;
	public $rowid;
	public $entity;
	public $fk_facture_fourn;
	public $fk_facture;
	public $fk_soc;
	public $document_type;
	public $fk_rule;
	public $supplier_withholding_enabled_snapshot;
	public $supplier_taxpayer_type_snapshot;
	public $supplier_dispensation_snapshot;
	public $dispensation_reason_snapshot;
	public $tax_type;
	public $rate;
	public $base_percent;
	public $total_invoice_ht;
	public $total_invoice_tva;
	public $total_invoice_ttc;
	public $total_eligible_ht;
	public $total_taxable_base;
	public $total_withholding;
	public $net_payable;
	public $taxable_base;
	public $amount;
	public $amount_manually_overridden;
	public $legal_reference;
	public $note;
	public $calculation_status;
	public $calculation_message;
	public $source;
	public $status;
	public $datec;
	public $fk_user_creat;
	public $fk_user_modif;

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
	 * Fetch withholding by id.
	 *
	 * @param int $id Row id
	 * @return int
	 */
	public function fetch($id)
	{
		$sql = $this->selectSql();
		$sql .= " WHERE rowid = ".((int) $id)." AND entity IN (".getEntity('kreatax').")";
		return $this->fetchRecordWithSql($sql);
	}

	/**
	 * Fetch withholding by supplier invoice id.
	 *
	 * @param int $invoiceId Supplier invoice id
	 * @return int
	 */
	public function fetchBySupplierInvoice($invoiceId)
	{
		global $conf;

		$sql = $this->selectSql();
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND document_type = '".self::DOCUMENT_TYPE_SUPPLIER."' AND fk_facture_fourn = ".((int) $invoiceId);
		return $this->fetchRecordWithSql($sql);
	}

	/**
	 * Fetch withholding by customer invoice id.
	 *
	 * @param int $invoiceId Customer invoice id
	 * @return int
	 */
	public function fetchByCustomerInvoice($invoiceId)
	{
		global $conf;

		$sql = $this->selectSql();
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND document_type = '".self::DOCUMENT_TYPE_CUSTOMER."' AND fk_facture = ".((int) $invoiceId);
		return $this->fetchRecordWithSql($sql);
	}

	/**
	 * Create or update withholding from supplier invoice object.
	 *
	 * @param FactureFournisseur $invoice Supplier invoice
	 * @param User              $user    User
	 * @param string            $source  Source
	 * @return int Existing/new withholding id, <0 on database error
	 */
	public function createFromSupplierInvoice($invoice, User $user, $source = 'auto_create')
	{
		if (getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
			return 0;
		}
		return $this->recalculateFromSupplierInvoice($invoice, $user, array('source' => $source, 'create_if_missing' => 1, 'document_type' => self::DOCUMENT_TYPE_SUPPLIER));
	}

	/**
	 * Create or update withholding from customer invoice object.
	 *
	 * @param Facture $invoice Customer invoice
	 * @param User    $user    User
	 * @param string  $source  Source
	 * @return int Existing/new withholding id, <0 on database error
	 */
	public function createFromCustomerInvoice($invoice, User $user, $source = 'auto_create')
	{
		if (getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
			return 0;
		}
		return $this->recalculateFromCustomerInvoice($invoice, $user, array('source' => $source, 'create_if_missing' => 1));
	}

	/**
	 * Recalculate non-manual withholding from supplier invoice lines.
	 *
	 * @param FactureFournisseur $invoice Supplier invoice
	 * @param User              $user    User
	 * @param array<string,mixed> $options Options
	 * @return int Withholding id on success, <0 on error
	 */
	public function recalculateFromSupplierInvoice($invoice, User $user, $options = array())
	{
		$options['document_type'] = self::DOCUMENT_TYPE_SUPPLIER;
		return $this->recalculateFromInvoice($invoice, $user, $options);
	}

	/**
	 * Recalculate non-manual withholding from customer invoice lines.
	 *
	 * @param Facture $invoice Customer invoice
	 * @param User    $user    User
	 * @param array<string,mixed> $options Options
	 * @return int Withholding id on success, <0 on error
	 */
	public function recalculateFromCustomerInvoice($invoice, User $user, $options = array())
	{
		$options['document_type'] = self::DOCUMENT_TYPE_CUSTOMER;
		return $this->recalculateFromInvoice($invoice, $user, $options);
	}

	/**
	 * Recalculate non-manual withholding from invoice lines.
	 *
	 * @param CommonObject $invoice Invoice object
	 * @param User         $user    User
	 * @param array<string,mixed> $options Options
	 * @return int Withholding id on success, <0 on error
	 */
	private function recalculateFromInvoice($invoice, User $user, $options = array())
	{
		global $conf;

		if (getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
			return 0;
		}

		if (empty($invoice->id)) {
			$this->errors[] = 'Invoice id is required';
			return -1;
		}

		$documentType = !empty($options['document_type']) ? (string) $options['document_type'] : self::DOCUMENT_TYPE_SUPPLIER;
		$existing = 0;
		if (empty($this->id)) {
			$existing = ($documentType === self::DOCUMENT_TYPE_CUSTOMER) ? $this->fetchByCustomerInvoice((int) $invoice->id) : $this->fetchBySupplierInvoice((int) $invoice->id);
			if ($existing < 0) {
				return -1;
			}
		}

		$this->hydrateHeaderFromInvoice($invoice, !empty($options['source']) ? (string) $options['source'] : 'auto_create', $documentType);
		if (empty($this->status)) {
			$this->status = self::STATUS_DRAFT;
		}

		if (!empty($this->amount_manually_overridden) && empty($options['force'])) {
			$this->calculation_status = 'MANUAL_OVERRIDE';
			$this->calculation_message = 'Manual amount override is enabled';
			$this->net_payable = price2num((float) $this->total_invoice_ttc - (float) $this->amount, 'MT');
			return $this->saveHeader($user);
		}

		$lines = $this->loadInvoiceLines($invoice);

		$supplierProfile = new KreaTaxSupplierProfile($this->db);
		$profileResult = $this->fk_soc > 0 ? $supplierProfile->fetchBySoc((int) $this->fk_soc) : 0;
		if ($profileResult < 0) {
			$this->errors = array_merge($this->errors, $supplierProfile->errors);
			return -1;
		}

		if ($profileResult > 0) {
			$this->supplier_withholding_enabled_snapshot = (int) $supplierProfile->withholding_enabled;
			$this->supplier_taxpayer_type_snapshot = $supplierProfile->taxpayer_type;
			$this->supplier_dispensation_snapshot = $supplierProfile->isDispensationActive() ? 1 : 0;
			$this->dispensation_reason_snapshot = $supplierProfile->dispensation_reason;
		} else {
			$this->supplier_withholding_enabled_snapshot = 0;
			$this->supplier_taxpayer_type_snapshot = null;
			$this->supplier_dispensation_snapshot = 0;
			$this->dispensation_reason_snapshot = null;
		}

		if ($profileResult <= 0 && getDolGlobalInt('KREATAX_REQUIRE_SUPPLIER_PROFILE', 1)) {
			return $this->ignoreMissingSupplierProfile($invoice, $user, $documentType);
		}

		$this->db->begin();
		if ($this->saveHeader($user) <= 0) {
			$this->db->rollback();
			return -1;
		}

		$lineSnapshots = array();
		if (empty($lines)) {
			$this->resetCalculation($this->defaultEmptyInvoiceCalculationStatus(), 'Invoice has no lines yet');
		} elseif ($profileResult <= 0 || empty($supplierProfile->active) || empty($supplierProfile->withholding_enabled)) {
			$lineSnapshots = $this->buildExcludedLineSnapshots($lines, 'SUPPLIER_NOT_SUBJECT');
			$this->resetCalculation('SUPPLIER_NOT_SUBJECT', 'Supplier is not configured as subject to withholding');
		} elseif ($supplierProfile->isDispensationActive() && empty($supplierProfile->force_withholding)) {
			$lineSnapshots = $this->buildExcludedLineSnapshots($lines, 'SUPPLIER_DISPENSED');
			$this->resetCalculation('SUPPLIER_DISPENSED', 'Supplier has an active withholding dispensation');
		} else {
			$calculation = $this->calculateLineSnapshots($lines, $supplierProfile);
			$lineSnapshots = $calculation['lines'];
			$this->applyCalculationTotals($calculation);
		}

		if ($this->replaceLineSnapshots($lineSnapshots, $user) < 0 || $this->update($user) < 0) {
			$this->db->rollback();
			return -1;
		}

		$this->db->commit();
		dol_syslog('KreaTax recalculated '.$documentType.' invoice='.(int) $invoice->id.' withholding='.(int) $this->id.' status='.$this->calculation_status.' entity='.(int) $conf->entity, LOG_INFO);
		return (int) $this->id;
	}

	/**
	 * Mark withholding as validated.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function markValidated(User $user)
	{
		$this->status = self::STATUS_VALIDATED;
		return $this->update($user);
	}

	/**
	 * Mark withholding as accounted.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function markAccounted(User $user)
	{
		$this->status = self::STATUS_ACCOUNTED;
		$this->calculation_status = 'ACCOUNTED';
		return $this->update($user);
	}

	/**
	 * Cancel withholding without deleting accounting history.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function cancelSafely(User $user)
	{
		if ($this->hasGeneratedAccounting()) {
			$this->status = self::STATUS_CANCELED;
			$this->calculation_status = 'CANCELED';
			return $this->update($user);
		}
		return $this->delete($user);
	}

	/**
	 * Delete withholding if no accounting was generated.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function delete(User $user)
	{
		global $conf;

		if (empty($this->id)) {
			return -1;
		}
		if ($this->hasGeneratedAccounting()) {
			$this->errors[] = 'Withholding has generated accounting and cannot be deleted';
			return -1;
		}
		$this->db->begin();
		$sql = "DELETE FROM ".MAIN_DB_PREFIX."kreatax_supplier_invoice_line";
		$sql .= " WHERE fk_kreatax_supplier_invoice = ".((int) $this->id)." AND entity = ".((int) $conf->entity);
		if (!$this->db->query($sql)) {
			$this->errors[] = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}
		$sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE rowid = ".((int) $this->id)." AND entity = ".((int) $conf->entity);
		if (!$this->db->query($sql)) {
			$this->errors[] = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Create withholding row.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function create(User $user)
	{
		if (!$this->validate()) {
			return -1;
		}
		$sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " (entity, document_type, fk_facture_fourn, fk_facture, fk_soc, fk_rule, supplier_withholding_enabled_snapshot, supplier_taxpayer_type_snapshot, supplier_dispensation_snapshot, dispensation_reason_snapshot, tax_type, rate, base_percent, total_invoice_ht, total_invoice_tva, total_invoice_ttc, total_eligible_ht, total_taxable_base, total_withholding, net_payable, taxable_base, amount, amount_manually_overridden, legal_reference, note, calculation_status, calculation_message, source, status, datec, fk_user_creat)";
		$sql .= " VALUES (";
		$sql .= ((int) $this->entity).",";
		$sql .= " '".$this->db->escape($this->document_type)."',";
		$sql .= " ".((int) $this->fk_facture_fourn).",";
		$sql .= " ".((int) $this->fk_facture).",";
		$sql .= " ".($this->fk_soc ? (int) $this->fk_soc : 'null').",";
		$sql .= " ".($this->fk_rule ? (int) $this->fk_rule : 'null').",";
		$sql .= " ".((int) $this->supplier_withholding_enabled_snapshot).",";
		$sql .= " ".$this->sqlNullableString($this->supplier_taxpayer_type_snapshot).",";
		$sql .= " ".((int) $this->supplier_dispensation_snapshot).",";
		$sql .= " ".$this->sqlNullableString($this->dispensation_reason_snapshot).",";
		$sql .= " '".$this->db->escape($this->tax_type)."',";
		$sql .= " ".((float) $this->rate).",";
		$sql .= " ".((float) $this->base_percent).",";
		$sql .= " ".((float) $this->total_invoice_ht).",";
		$sql .= " ".((float) $this->total_invoice_tva).",";
		$sql .= " ".((float) $this->total_invoice_ttc).",";
		$sql .= " ".((float) $this->total_eligible_ht).",";
		$sql .= " ".((float) $this->total_taxable_base).",";
		$sql .= " ".((float) $this->total_withholding).",";
		$sql .= " ".((float) $this->net_payable).",";
		$sql .= " ".((float) $this->taxable_base).",";
		$sql .= " ".((float) $this->amount).",";
		$sql .= " ".((int) $this->amount_manually_overridden).",";
		$sql .= " ".$this->sqlNullableString($this->legal_reference).",";
		$sql .= " ".$this->sqlNullableString($this->note).",";
		$sql .= " '".$this->db->escape($this->calculation_status)."',";
		$sql .= " ".$this->sqlNullableString($this->calculation_message).",";
		$sql .= " '".$this->db->escape($this->source)."',";
		$sql .= " ".((int) $this->status).",";
		$sql .= " '".$this->db->idate(dol_now())."',";
		$sql .= " ".((int) $user->id).")";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX.$this->table_element);
		$this->rowid = $this->id;
		return $this->id;
	}

	/**
	 * Update withholding row.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function update(User $user)
	{
		global $conf;

		if (empty($this->id) || !$this->validate()) {
			return -1;
		}
		$sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET";
		$sql .= " document_type = '".$this->db->escape($this->document_type)."',";
		$sql .= " fk_facture_fourn = ".((int) $this->fk_facture_fourn).",";
		$sql .= " fk_facture = ".((int) $this->fk_facture).",";
		$sql .= " fk_soc = ".($this->fk_soc ? (int) $this->fk_soc : 'null').",";
		$sql .= " fk_rule = ".($this->fk_rule ? (int) $this->fk_rule : 'null').",";
		$sql .= " supplier_withholding_enabled_snapshot = ".((int) $this->supplier_withholding_enabled_snapshot).",";
		$sql .= " supplier_taxpayer_type_snapshot = ".$this->sqlNullableString($this->supplier_taxpayer_type_snapshot).",";
		$sql .= " supplier_dispensation_snapshot = ".((int) $this->supplier_dispensation_snapshot).",";
		$sql .= " dispensation_reason_snapshot = ".$this->sqlNullableString($this->dispensation_reason_snapshot).",";
		$sql .= " tax_type = '".$this->db->escape($this->tax_type)."',";
		$sql .= " rate = ".((float) $this->rate).",";
		$sql .= " base_percent = ".((float) $this->base_percent).",";
		$sql .= " total_invoice_ht = ".((float) $this->total_invoice_ht).",";
		$sql .= " total_invoice_tva = ".((float) $this->total_invoice_tva).",";
		$sql .= " total_invoice_ttc = ".((float) $this->total_invoice_ttc).",";
		$sql .= " total_eligible_ht = ".((float) $this->total_eligible_ht).",";
		$sql .= " total_taxable_base = ".((float) $this->total_taxable_base).",";
		$sql .= " total_withholding = ".((float) $this->total_withholding).",";
		$sql .= " net_payable = ".((float) $this->net_payable).",";
		$sql .= " taxable_base = ".((float) $this->taxable_base).",";
		$sql .= " amount = ".((float) $this->amount).",";
		$sql .= " amount_manually_overridden = ".((int) $this->amount_manually_overridden).",";
		$sql .= " legal_reference = ".$this->sqlNullableString($this->legal_reference).",";
		$sql .= " note = ".$this->sqlNullableString($this->note).",";
		$sql .= " calculation_status = '".$this->db->escape($this->calculation_status)."',";
		$sql .= " calculation_message = ".$this->sqlNullableString($this->calculation_message).",";
		$sql .= " source = '".$this->db->escape($this->source)."',";
		$sql .= " status = ".((int) $this->status).",";
		$sql .= " fk_user_modif = ".((int) $user->id);
		$sql .= " WHERE rowid = ".((int) $this->id)." AND entity = ".((int) $conf->entity);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Validate fields.
	 *
	 * @return bool
	 */
	public function validate()
	{
		$this->errors = array();
		$this->tax_type = strtoupper(trim((string) $this->tax_type));
		$this->calculation_status = strtoupper(trim((string) $this->calculation_status));
		$this->document_type = trim((string) $this->document_type);
		if ($this->document_type === '') {
			$this->document_type = self::DOCUMENT_TYPE_SUPPLIER;
		}
		$this->source = trim((string) $this->source);
		$this->rate = ($this->rate === null || $this->rate === '') ? 0 : (float) $this->rate;
		$this->base_percent = ($this->base_percent === null || $this->base_percent === '') ? 100 : (float) $this->base_percent;
		$this->supplier_withholding_enabled_snapshot = !empty($this->supplier_withholding_enabled_snapshot) ? 1 : 0;
		$this->supplier_dispensation_snapshot = !empty($this->supplier_dispensation_snapshot) ? 1 : 0;
		$this->amount_manually_overridden = !empty($this->amount_manually_overridden) ? 1 : 0;

		if (!in_array($this->tax_type, array('IRS', 'IRC', 'MIXED', 'NONE'), true)) {
			$this->errors[] = 'Invalid withholding tax type';
		}
		if (!in_array($this->document_type, array(self::DOCUMENT_TYPE_SUPPLIER, self::DOCUMENT_TYPE_CUSTOMER), true)) {
			$this->errors[] = 'Invalid withholding document type';
		}
		if ($this->document_type === self::DOCUMENT_TYPE_SUPPLIER && empty($this->fk_facture_fourn)) {
			$this->errors[] = 'Supplier invoice id is required';
		}
		if ($this->document_type === self::DOCUMENT_TYPE_CUSTOMER && empty($this->fk_facture)) {
			$this->errors[] = 'Customer invoice id is required';
		}
		if ((float) $this->rate < 0 || (float) $this->base_percent < 0 || (float) $this->base_percent > 100) {
			$this->errors[] = 'Invalid withholding rate or base percent';
		}
		if (!in_array($this->source, array('auto_create', 'manual', 'imported'), true)) {
			$this->errors[] = 'Invalid withholding source';
		}
		if (!in_array($this->calculation_status, self::calculationStatuses(), true)) {
			$this->errors[] = 'Invalid withholding calculation status';
		}
		return empty($this->errors);
	}

	/**
	 * Check accounting state.
	 *
	 * @return bool
	 */
	public function hasGeneratedAccounting()
	{
		global $conf;

		if (empty($this->id)) {
			return false;
		}
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."kreatax_accounting";
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_withholding = ".((int) $this->id)." AND bookkeeping_generated = 1";
		$resql = $this->db->query($sql);
		if ($resql && $this->db->num_rows($resql) > 0) {
			return true;
		}

		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."kreatax_retention_settlement";
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_kreatax_supplier_invoice = ".((int) $this->id)." AND bookkeeping_generated = 1";
		$resql = $this->db->query($sql);
		return ($resql && $this->db->num_rows($resql) > 0);
	}

	/**
	 * Fetch stored calculation line snapshots.
	 *
	 * @return stdClass[]
	 */
	public function fetchLineSnapshots()
	{
		global $conf;

		$out = array();
		if (empty($this->id)) {
			return $out;
		}
		$sql = "SELECT rowid, entity, fk_kreatax_supplier_invoice, fk_facture_fourn, fk_facture_fourn_det, fk_facture, fk_facture_det, fk_product, line_description, withholding_applicable, withholding_category, fk_rule, tax_type, rate, base_percent, line_total_ht, taxable_base, amount, exclusion_reason, manually_overridden";
		$sql .= " FROM ".MAIN_DB_PREFIX."kreatax_supplier_invoice_line";
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_kreatax_supplier_invoice = ".((int) $this->id);
		$sql .= " ORDER BY rowid ASC";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return $out;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$out[] = $obj;
		}
		return $out;
	}

	/**
	 * Return tax types with positive withholding amount.
	 *
	 * @return string[]
	 */
	public function fetchPositiveTaxTypes()
	{
		global $conf;

		$out = array();
		if (empty($this->id)) {
			return $out;
		}
		$sql = "SELECT DISTINCT tax_type FROM ".MAIN_DB_PREFIX."kreatax_supplier_invoice_line";
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_kreatax_supplier_invoice = ".((int) $this->id)." AND amount > 0";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return $out;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			if (!empty($obj->tax_type)) {
				$out[] = $obj->tax_type;
			}
		}
		return $out;
	}

	/**
	 * Valid calculation statuses.
	 *
	 * @return string[]
	 */
	public static function calculationStatuses()
	{
		return array(
			'PENDING_LINES',
			'NO_SUPPLIER_PROFILE',
			'SUPPLIER_NOT_SUBJECT',
			'SUPPLIER_DISPENSED',
			'NO_ELIGIBLE_LINES',
			'MISSING_RULE',
			'DISPENSED_BELOW_THRESHOLD',
			'DISPENSED_BELOW_25',
			'CALCULATED',
			'MANUAL_OVERRIDE',
			'VALIDATED',
			'ACCOUNTED',
			'CANCELED',
			'ERROR',
		);
	}

	private function hydrateHeaderFromInvoice($invoice, $source, $documentType = self::DOCUMENT_TYPE_SUPPLIER)
	{
		global $conf;

		$this->entity = (int) $conf->entity;
		$this->document_type = $documentType;
		// Customer rows keep a negative legacy supplier invoice key so older unique indexes on fk_facture_fourn do not block multiple customer records.
		$this->fk_facture_fourn = ($documentType === self::DOCUMENT_TYPE_SUPPLIER) ? (int) $invoice->id : -((int) $invoice->id);
		$this->fk_facture = ($documentType === self::DOCUMENT_TYPE_CUSTOMER) ? (int) $invoice->id : 0;
		$this->fk_soc = !empty($invoice->socid) ? (int) $invoice->socid : (!empty($invoice->fk_soc) ? (int) $invoice->fk_soc : 0);
		$this->fk_rule = !empty($this->fk_rule) ? (int) $this->fk_rule : null;
		$this->tax_type = !empty($this->tax_type) ? $this->tax_type : 'NONE';
		$this->rate = ($this->rate === null || $this->rate === '') ? 0 : (float) $this->rate;
		$this->base_percent = ($this->base_percent === null || $this->base_percent === '') ? 100 : (float) $this->base_percent;
		$this->total_invoice_ht = price2num(!empty($invoice->total_ht) ? (float) $invoice->total_ht : 0, 'MT');
		$this->total_invoice_tva = price2num(!empty($invoice->total_tva) ? (float) $invoice->total_tva : 0, 'MT');
		$this->total_invoice_ttc = price2num(!empty($invoice->total_ttc) ? (float) $invoice->total_ttc : 0, 'MT');
		$this->total_eligible_ht = 0;
		$this->total_taxable_base = 0;
		$this->total_withholding = 0;
		$this->net_payable = $this->total_invoice_ttc;
		$this->taxable_base = 0;
		$this->amount = empty($this->amount_manually_overridden) ? 0 : (float) $this->amount;
		$this->amount_manually_overridden = !empty($this->amount_manually_overridden) ? 1 : 0;
		$this->calculation_status = !empty($this->calculation_status) ? $this->calculation_status : 'PENDING_LINES';
		$this->source = $source !== '' ? $source : 'auto_create';
		$this->status = $this->status === null ? self::STATUS_DRAFT : (int) $this->status;
	}

	private function saveHeader(User $user)
	{
		return empty($this->id) ? $this->create($user) : $this->update($user);
	}

	private function ignoreMissingSupplierProfile($invoice, User $user, $documentType = self::DOCUMENT_TYPE_SUPPLIER)
	{
		global $conf;

		if (!empty($this->id) && $this->canDeleteAutomaticDraftRecord()) {
			$result = $this->delete($user);
			if ($result < 0) {
				return -1;
			}
			$this->id = 0;
			$this->rowid = 0;
		}

		dol_syslog('KreaTax ignored '.$documentType.' invoice='.(int) $invoice->id.' because no withholding profile is configured entity='.(int) $conf->entity, LOG_INFO);
		return 0;
	}

	private function canDeleteAutomaticDraftRecord()
	{
		return !empty($this->id)
			&& (int) $this->status === self::STATUS_DRAFT
			&& $this->source === 'auto_create'
			&& empty($this->amount_manually_overridden)
			&& !$this->hasGeneratedAccounting();
	}

	private function resetCalculation($status, $message)
	{
		$this->fk_rule = null;
		$this->tax_type = 'NONE';
		$this->rate = 0;
		$this->base_percent = 100;
		$this->total_eligible_ht = 0;
		$this->total_taxable_base = 0;
		$this->total_withholding = 0;
		$this->taxable_base = 0;
		$this->amount = 0;
		$this->net_payable = price2num((float) $this->total_invoice_ttc, 'MT');
		$this->legal_reference = null;
		$this->calculation_status = $status;
		$this->calculation_message = $message;
	}

	private function loadInvoiceLines($invoice)
	{
		if ((empty($invoice->lines) || !is_array($invoice->lines)) && method_exists($invoice, 'fetch_lines')) {
			$invoice->fetch_lines();
		}
		return (!empty($invoice->lines) && is_array($invoice->lines)) ? $invoice->lines : array();
	}

	private function buildExcludedLineSnapshots($lines, $reason)
	{
		$out = array();
		foreach ($lines as $line) {
			$out[] = $this->buildLineSnapshot($line, array(
				'withholding_applicable' => 0,
				'withholding_category' => 'NONE',
				'exclusion_reason' => $reason,
			));
		}
		return $out;
	}

	private function calculateLineSnapshots($lines, KreaTaxSupplierProfile $supplierProfile)
	{
		if (getDolGlobalInt('KREATAX_SIMPLE_SUPPLIER_RATE_MODE', 0)) {
			return $this->calculateSupplierRateLineSnapshots($lines, $supplierProfile);
		}

		$snapshots = array();
		$totalEligible = 0;
		$totalTaxable = 0;
		$totalWithholding = 0;
		$hasMissingRule = false;
		$hasApplicable = false;
		$finalWithholding = false;
		$belowThresholdAllowed = true;
		$taxTypes = array();
		$firstRule = null;

		foreach ($lines as $line) {
			$lineTotalHt = price2num($this->lineTotalHt($line), 'MT');
			$fkProduct = $this->lineProductId($line);
			$productProfile = null;
			$productProfileResult = 0;
			if ($fkProduct > 0) {
				$productProfile = new KreaTaxProductProfile($this->db);
				$productProfileResult = $productProfile->fetchByProduct($fkProduct);
				if ($productProfileResult < 0) {
					$this->errors = array_merge($this->errors, $productProfile->errors);
					return array('lines' => array(), 'status' => 'ERROR', 'message' => 'Unable to fetch product withholding profile');
				}
			}

			if ($productProfileResult <= 0) {
				$missingBehavior = strtoupper(getDolGlobalString('KREATAX_PRODUCT_PROFILE_MISSING_BEHAVIOR', 'EXCLUDE'));
				if (!getDolGlobalInt('KREATAX_REQUIRE_PRODUCT_PROFILE', 1)) {
					$missingBehavior = 'USE_SUPPLIER_DEFAULT';
				}
				if ($missingBehavior === 'USE_SUPPLIER_DEFAULT' && !empty($supplierProfile->fk_default_rule)) {
					$category = 'CUSTOM';
					$rule = $this->resolveRule(null, $supplierProfile, $category);
					if ($rule) {
						$lineCalc = $this->calculateOneLine($line, $rule, 100, $category);
						$snapshots[] = $lineCalc['snapshot'];
						$totalEligible += $lineTotalHt;
						$totalTaxable += $lineCalc['snapshot']['taxable_base'];
						$totalWithholding += $lineCalc['snapshot']['amount'];
						$hasApplicable = true;
						$taxTypes[$rule->tax_type] = true;
						$firstRule = $firstRule ?: $rule;
						$finalWithholding = $finalWithholding || !empty($rule->is_final_withholding);
						$belowThresholdAllowed = $belowThresholdAllowed && !empty($rule->allow_below_threshold_dispense);
						continue;
					}
				}
				$reason = ($missingBehavior === 'REQUIRE_MANUAL_REVIEW') ? 'MISSING_PRODUCT_PROFILE' : 'PRODUCT_PROFILE_NOT_FOUND';
				if ($missingBehavior === 'REQUIRE_MANUAL_REVIEW') {
					$hasMissingRule = true;
				}
				$snapshots[] = $this->buildLineSnapshot($line, array('withholding_applicable' => 0, 'withholding_category' => 'NONE', 'exclusion_reason' => $reason));
				continue;
			}

			if (empty($productProfile->withholding_applicable) || $productProfile->withholding_category === 'NONE') {
				$snapshots[] = $this->buildLineSnapshot($line, array(
					'withholding_applicable' => 0,
					'withholding_category' => !empty($productProfile->withholding_category) ? $productProfile->withholding_category : 'NONE',
					'exclusion_reason' => 'PRODUCT_NOT_WITHHOLDING_APPLICABLE',
				));
				continue;
			}

			$hasApplicable = true;
			$totalEligible += $lineTotalHt;
			$rule = $this->resolveRule($productProfile, $supplierProfile, $productProfile->withholding_category);
			if (!$rule) {
				$hasMissingRule = true;
				$snapshots[] = $this->buildLineSnapshot($line, array(
					'withholding_applicable' => 1,
					'withholding_category' => $productProfile->withholding_category,
					'exclusion_reason' => 'NO_RULE',
				));
				continue;
			}

			$lineCalc = $this->calculateOneLine($line, $rule, (float) $productProfile->taxable_base_percent, $productProfile->withholding_category);
			$snapshots[] = $lineCalc['snapshot'];
			$totalTaxable += $lineCalc['snapshot']['taxable_base'];
			$totalWithholding += $lineCalc['snapshot']['amount'];
			$taxTypes[$rule->tax_type] = true;
			$firstRule = $firstRule ?: $rule;
			$finalWithholding = $finalWithholding || !empty($rule->is_final_withholding);
			$belowThresholdAllowed = $belowThresholdAllowed && !empty($rule->allow_below_threshold_dispense);
		}

		$status = 'CALCULATED';
		$message = 'Withholding calculated from eligible supplier invoice lines';
		if (!$hasApplicable) {
			$status = 'NO_ELIGIBLE_LINES';
			$message = 'No invoice lines are configured as withholding-applicable';
		} elseif ($hasMissingRule) {
			$status = 'MISSING_RULE';
			$message = 'At least one eligible invoice line has no applicable withholding rule';
		}

		$totalWithholding = price2num($totalWithholding, 'MT');
		$belowDispenseThreshold = $this->belowDispenseThreshold();
		if ($status === 'CALCULATED' && $totalWithholding > 0 && $totalWithholding < $belowDispenseThreshold && getDolGlobalInt('KREATAX_APPLY_BELOW_THRESHOLD_DISPENSE', 1) && !$finalWithholding && $belowThresholdAllowed) {
			foreach ($snapshots as $idx => $snapshot) {
				if (!empty($snapshot['withholding_applicable']) && (float) $snapshot['amount'] > 0) {
					$snapshots[$idx]['amount'] = 0;
					$snapshots[$idx]['exclusion_reason'] = 'DISPENSED_BELOW_THRESHOLD';
				}
			}
			$totalWithholding = 0;
			$status = 'DISPENSED_BELOW_THRESHOLD';
			$message = 'Calculated withholding is below the configured EUR '.price($belowDispenseThreshold).' dispense threshold';
		}

		return array(
			'lines' => $snapshots,
			'total_eligible_ht' => price2num($totalEligible, 'MT'),
			'total_taxable_base' => price2num($totalTaxable, 'MT'),
			'total_withholding' => $totalWithholding,
			'tax_types' => array_keys($taxTypes),
			'first_rule' => $firstRule,
			'status' => $status,
			'message' => $message,
		);
	}

	private function calculateSupplierRateLineSnapshots($lines, KreaTaxSupplierProfile $supplierProfile)
	{
		$snapshots = array();
		$totalEligible = 0;
		$totalTaxable = 0;
		$totalWithholding = 0;
		$hasApplicable = false;
		$hasMissingRule = false;
		$taxTypes = array();
		$firstRule = null;
		$finalWithholding = false;
		$belowThresholdAllowed = true;
		$servicesOnly = getDolGlobalInt('KREATAX_SIMPLE_APPLY_SERVICES_ONLY', 1);

		$category = 'SUPPLIER_RATE';
		$rule = $this->resolveSupplierRateRule($supplierProfile);
		if (!$rule) {
			$hasMissingRule = true;
		} else {
			$finalWithholding = !empty($rule->is_final_withholding);
			$belowThresholdAllowed = !empty($rule->allow_below_threshold_dispense);
		}

		foreach ($lines as $line) {
			$lineTotalHt = price2num($this->lineTotalHt($line), 'MT');
			if ((float) $lineTotalHt <= 0) {
				$snapshots[] = $this->buildLineSnapshot($line, array('withholding_applicable' => 0, 'withholding_category' => 'NONE', 'exclusion_reason' => 'NON_POSITIVE_LINE'));
				continue;
			}

			if ($servicesOnly && !$this->isServiceOrFreeTextLine($line)) {
				$snapshots[] = $this->buildLineSnapshot($line, array('withholding_applicable' => 0, 'withholding_category' => 'NONE', 'exclusion_reason' => 'PRODUCT_NOT_SERVICE'));
				continue;
			}

			$hasApplicable = true;
			$totalEligible += $lineTotalHt;
			if (!$rule) {
				$snapshots[] = $this->buildLineSnapshot($line, array(
					'withholding_applicable' => 1,
					'withholding_category' => $category,
					'exclusion_reason' => 'NO_SUPPLIER_RATE_RULE',
				));
				continue;
			}

			$lineCalc = $this->calculateOneLine($line, $rule, 100, $category);
			$snapshots[] = $lineCalc['snapshot'];
			$totalTaxable += $lineCalc['snapshot']['taxable_base'];
			$totalWithholding += $lineCalc['snapshot']['amount'];
			$taxTypes[$rule->tax_type] = true;
			$firstRule = $firstRule ?: $rule;
		}

		$status = 'CALCULATED';
		$message = 'Withholding calculated from supplier retention rate';
		if (!$hasApplicable) {
			$status = 'NO_ELIGIBLE_LINES';
			$message = 'No service or free-text supplier invoice lines are eligible for withholding';
		} elseif ($hasMissingRule) {
			$status = 'MISSING_RULE';
			$message = 'Supplier retention is enabled but no active supplier retention rate is configured';
		}

		$totalWithholding = price2num($totalWithholding, 'MT');
		$belowDispenseThreshold = $this->belowDispenseThreshold();
		if ($status === 'CALCULATED' && $totalWithholding > 0 && $totalWithholding < $belowDispenseThreshold && getDolGlobalInt('KREATAX_APPLY_BELOW_THRESHOLD_DISPENSE', 1) && !$finalWithholding && $belowThresholdAllowed) {
			foreach ($snapshots as $idx => $snapshot) {
				if (!empty($snapshot['withholding_applicable']) && (float) $snapshot['amount'] > 0) {
					$snapshots[$idx]['amount'] = 0;
					$snapshots[$idx]['exclusion_reason'] = 'DISPENSED_BELOW_THRESHOLD';
				}
			}
			$totalWithholding = 0;
			$status = 'DISPENSED_BELOW_THRESHOLD';
			$message = 'Calculated withholding is below the configured EUR '.price($belowDispenseThreshold).' dispense threshold';
		}

		return array(
			'lines' => $snapshots,
			'total_eligible_ht' => price2num($totalEligible, 'MT'),
			'total_taxable_base' => price2num($totalTaxable, 'MT'),
			'total_withholding' => $totalWithholding,
			'tax_types' => array_keys($taxTypes),
			'first_rule' => $firstRule,
			'status' => $status,
			'message' => $message,
		);
	}

	private function defaultEmptyInvoiceCalculationStatus()
	{
		$status = strtoupper(trim(getDolGlobalString('KREATAX_DEFAULT_EMPTY_INVOICE_STATUS', 'PENDING_LINES')));
		$allowed = array('PENDING_LINES', 'NO_ELIGIBLE_LINES', 'MISSING_RULE');
		return in_array($status, $allowed, true) ? $status : 'PENDING_LINES';
	}

	private function belowDispenseThreshold()
	{
		$threshold = price2num(getDolGlobalString('KREATAX_BELOW_DISPENSE_THRESHOLD', '25.00'), 'MT');
		if ((float) $threshold <= 0) {
			return 25.0;
		}
		return (float) $threshold;
	}

	private function applyCalculationTotals($calculation)
	{
		$this->total_eligible_ht = (float) $calculation['total_eligible_ht'];
		$this->total_taxable_base = (float) $calculation['total_taxable_base'];
		$this->total_withholding = (float) $calculation['total_withholding'];
		$this->taxable_base = (float) $calculation['total_taxable_base'];
		$this->amount = (float) $calculation['total_withholding'];
		$this->net_payable = price2num((float) $this->total_invoice_ttc - (float) $this->amount, 'MT');
		$this->calculation_status = $calculation['status'];
		$this->calculation_message = $calculation['message'];

		$taxTypes = !empty($calculation['tax_types']) ? $calculation['tax_types'] : array();
		if (count($taxTypes) > 1) {
			$this->tax_type = 'MIXED';
		} elseif (count($taxTypes) === 1) {
			$this->tax_type = $taxTypes[0];
		} else {
			$this->tax_type = 'NONE';
		}

		if (!empty($calculation['first_rule']) && is_object($calculation['first_rule'])) {
			$this->fk_rule = (int) $calculation['first_rule']->id;
			$this->rate = (float) $calculation['first_rule']->rate;
			$this->base_percent = (float) $calculation['first_rule']->base_percent;
			$this->legal_reference = $calculation['first_rule']->legal_reference;
		} else {
			$this->fk_rule = null;
			$this->rate = 0;
			$this->base_percent = 100;
			$this->legal_reference = null;
		}
	}

	private function resolveRule($productProfile, KreaTaxSupplierProfile $supplierProfile, $category)
	{
		if ($productProfile && !empty($productProfile->fk_default_rule)) {
			$rule = new KreaTaxRule($this->db);
			if ($rule->fetch((int) $productProfile->fk_default_rule) > 0 && !empty($rule->active)) {
				return $rule;
			}
		}

		if (!empty($supplierProfile->fk_default_rule)) {
			$rule = new KreaTaxRule($this->db);
			if ($rule->fetch((int) $supplierProfile->fk_default_rule) > 0 && !empty($rule->active)) {
				return $rule;
			}
		}

		$taxType = $this->resolveTaxType($supplierProfile, $category);
		$defaultCode = $taxType === 'IRC' ? getDolGlobalString('KREATAX_DEFAULT_RULE_IRC') : getDolGlobalString('KREATAX_DEFAULT_RULE_IRS');
		if ($defaultCode !== '') {
			$rule = new KreaTaxRule($this->db);
			if ($rule->fetchByCode($defaultCode) > 0 && !empty($rule->active) && $this->ruleMatches($rule, $supplierProfile, $category)) {
				return $rule;
			}
		}

		$rule = new KreaTaxRule($this->db);
		return ($rule->fetchDefaultActive($taxType, $category, $supplierProfile->taxpayer_type) > 0) ? $rule : null;
	}

	private function resolveSupplierRateRule(KreaTaxSupplierProfile $supplierProfile)
	{
		if (!empty($supplierProfile->fk_default_rule)) {
			$rule = new KreaTaxRule($this->db);
			if ($rule->fetch((int) $supplierProfile->fk_default_rule) > 0 && !empty($rule->active)) {
				return $rule;
			}
		}

		$taxType = !empty($supplierProfile->default_tax_type) ? $supplierProfile->default_tax_type : $this->resolveTaxType($supplierProfile, 'SUPPLIER_RATE');
		$defaultCode = $taxType === 'IRC' ? getDolGlobalString('KREATAX_DEFAULT_RULE_IRC') : getDolGlobalString('KREATAX_DEFAULT_RULE_IRS');
		if ($defaultCode !== '') {
			$rule = new KreaTaxRule($this->db);
			if ($rule->fetchByCode($defaultCode) > 0 && !empty($rule->active)) {
				return $rule;
			}
		}

		$rule = new KreaTaxRule($this->db);
		return ($rule->fetchDefaultActive($taxType, '', $supplierProfile->taxpayer_type) > 0) ? $rule : null;
	}

	private function resolveTaxType(KreaTaxSupplierProfile $supplierProfile, $category)
	{
		if (!empty($supplierProfile->default_tax_type)) {
			return $supplierProfile->default_tax_type;
		}
		if (strpos($category, 'IRC_') === 0 || $supplierProfile->taxpayer_type === 'IRC_COMPANY') {
			return 'IRC';
		}
		return 'IRS';
	}

	private function ruleMatches(KreaTaxRule $rule, KreaTaxSupplierProfile $supplierProfile, $category)
	{
		if (!empty($rule->applies_to_taxpayer_type) && $rule->applies_to_taxpayer_type !== $supplierProfile->taxpayer_type) {
			return false;
		}
		if (!empty($rule->applies_to_product_category) && $rule->applies_to_product_category !== $category) {
			return false;
		}
		return true;
	}

	private function calculateOneLine($line, KreaTaxRule $rule, $productBasePercent, $category)
	{
		$lineTotalHt = price2num($this->lineTotalHt($line), 'MT');
		$effectiveBasePercent = price2num((float) $rule->base_percent * (float) $productBasePercent / 100, 'MU');
		$taxableBase = price2num($lineTotalHt * $effectiveBasePercent / 100, 'MT');
		$amount = price2num($taxableBase * (float) $rule->rate / 100, 'MT');

		return array('snapshot' => $this->buildLineSnapshot($line, array(
			'withholding_applicable' => 1,
			'withholding_category' => $category,
			'fk_rule' => (int) $rule->id,
			'tax_type' => $rule->tax_type,
			'rate' => (float) $rule->rate,
			'base_percent' => $effectiveBasePercent,
			'taxable_base' => $taxableBase,
			'amount' => $amount,
			'exclusion_reason' => null,
		)));
	}

	private function buildLineSnapshot($line, $values)
	{
		return array(
			'fk_facture_fourn_det' => $this->document_type === self::DOCUMENT_TYPE_SUPPLIER ? $this->lineId($line) : -$this->lineId($line),
			'fk_facture_det' => $this->document_type === self::DOCUMENT_TYPE_CUSTOMER ? $this->lineId($line) : 0,
			'fk_product' => $this->lineProductId($line) > 0 ? $this->lineProductId($line) : null,
			'line_description' => $this->lineDescription($line),
			'withholding_applicable' => !empty($values['withholding_applicable']) ? 1 : 0,
			'withholding_category' => !empty($values['withholding_category']) ? $values['withholding_category'] : 'NONE',
			'fk_rule' => !empty($values['fk_rule']) ? (int) $values['fk_rule'] : null,
			'tax_type' => !empty($values['tax_type']) ? $values['tax_type'] : null,
			'rate' => !empty($values['rate']) ? (float) $values['rate'] : 0,
			'base_percent' => isset($values['base_percent']) ? (float) $values['base_percent'] : 100,
			'line_total_ht' => price2num($this->lineTotalHt($line), 'MT'),
			'taxable_base' => !empty($values['taxable_base']) ? (float) $values['taxable_base'] : 0,
			'amount' => !empty($values['amount']) ? (float) $values['amount'] : 0,
			'exclusion_reason' => array_key_exists('exclusion_reason', $values) ? $values['exclusion_reason'] : null,
			'manually_overridden' => 0,
		);
	}

	private function replaceLineSnapshots($snapshots, User $user)
	{
		global $conf;

		$sql = "DELETE FROM ".MAIN_DB_PREFIX."kreatax_supplier_invoice_line";
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_kreatax_supplier_invoice = ".((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}

		foreach ($snapshots as $snapshot) {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."kreatax_supplier_invoice_line";
			$sql .= " (entity, fk_kreatax_supplier_invoice, fk_facture_fourn, fk_facture_fourn_det, fk_facture, fk_facture_det, fk_product, line_description, withholding_applicable, withholding_category, fk_rule, tax_type, rate, base_percent, line_total_ht, taxable_base, amount, exclusion_reason, manually_overridden, datec, fk_user_creat)";
			$sql .= " VALUES (";
			$sql .= ((int) $conf->entity).",";
			$sql .= " ".((int) $this->id).",";
			$sql .= " ".((int) $this->fk_facture_fourn).",";
			$sql .= " ".((int) $snapshot['fk_facture_fourn_det']).",";
			$sql .= " ".((int) $this->fk_facture).",";
			$sql .= " ".((int) $snapshot['fk_facture_det']).",";
			$sql .= " ".($snapshot['fk_product'] ? (int) $snapshot['fk_product'] : 'null').",";
			$sql .= " ".$this->sqlNullableString($snapshot['line_description']).",";
			$sql .= " ".((int) $snapshot['withholding_applicable']).",";
			$sql .= " '".$this->db->escape($snapshot['withholding_category'])."',";
			$sql .= " ".($snapshot['fk_rule'] ? (int) $snapshot['fk_rule'] : 'null').",";
			$sql .= " ".$this->sqlNullableString($snapshot['tax_type']).",";
			$sql .= " ".((float) $snapshot['rate']).",";
			$sql .= " ".((float) $snapshot['base_percent']).",";
			$sql .= " ".((float) $snapshot['line_total_ht']).",";
			$sql .= " ".((float) $snapshot['taxable_base']).",";
			$sql .= " ".((float) $snapshot['amount']).",";
			$sql .= " ".$this->sqlNullableString($snapshot['exclusion_reason']).",";
			$sql .= " ".((int) $snapshot['manually_overridden']).",";
			$sql .= " '".$this->db->idate(dol_now())."',";
			$sql .= " ".((int) $user->id).")";
			if (!$this->db->query($sql)) {
				$this->errors[] = $this->db->lasterror();
				return -1;
			}
		}
		return 1;
	}

	private function lineId($line)
	{
		if (!empty($line->id)) {
			return (int) $line->id;
		}
		if (!empty($line->rowid)) {
			return (int) $line->rowid;
		}
		return 0;
	}

	private function lineProductId($line)
	{
		if (!empty($line->fk_product)) {
			return (int) $line->fk_product;
		}
		if (!empty($line->fk_product_fournisseur)) {
			return (int) $line->fk_product_fournisseur;
		}
		return 0;
	}

	private function lineTotalHt($line)
	{
		return isset($line->total_ht) ? (float) $line->total_ht : 0;
	}

	private function isServiceOrFreeTextLine($line)
	{
		if (isset($line->product_type)) {
			return (int) $line->product_type === 1;
		}
		if (empty($this->lineProductId($line))) {
			return true;
		}
		return false;
	}

	private function lineDescription($line)
	{
		if (!empty($line->desc)) {
			return $line->desc;
		}
		if (!empty($line->description)) {
			return $line->description;
		}
		if (!empty($line->label)) {
			return $line->label;
		}
		return '';
	}

	private function selectSql()
	{
		return "SELECT rowid, entity, document_type, fk_facture_fourn, fk_facture, fk_soc, fk_rule, supplier_withholding_enabled_snapshot, supplier_taxpayer_type_snapshot, supplier_dispensation_snapshot, dispensation_reason_snapshot, tax_type, rate, base_percent, total_invoice_ht, total_invoice_tva, total_invoice_ttc, total_eligible_ht, total_taxable_base, total_withholding, net_payable, taxable_base, amount, amount_manually_overridden, legal_reference, note, calculation_status, calculation_message, source, status, datec, fk_user_creat, fk_user_modif FROM ".MAIN_DB_PREFIX.$this->table_element;
	}

	private function fetchRecordWithSql($sql)
	{
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		if (!$obj) {
			return 0;
		}
		foreach ($obj as $key => $value) {
			$this->{$key} = $value;
		}
		$this->id = (int) $obj->rowid;
		$this->rowid = (int) $obj->rowid;
		return 1;
	}

	private function sqlNullableString($value)
	{
		if ($value === null || $value === '') {
			return 'null';
		}
		return "'".$this->db->escape($value)."'";
	}
}
