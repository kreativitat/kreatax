<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/class/kreataxretentionsettlement.class.php
 * \ingroup kreatax
 * \brief   Retention settlement object for supplier withholding.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxsupplierinvoice.class.php';

/**
 * Retention settlement for supplier invoice withholding.
 */
class KreaTaxRetentionSettlement extends CommonObject
{
	const STATUS_PENDING = 'pending';
	const STATUS_SETTLEMENT_CREATED = 'settlement_created';
	const STATUS_ACCOUNTED = 'accounted';
	const STATUS_CANCELED = 'canceled';
	const STATUS_ERROR = 'error';

	public $element = 'kreatax_retention_settlement';
	public $table_element = 'kreatax_retention_settlement';
	public $picto = 'fa-percent';

	public $id;
	public $rowid;
	public $entity;
	public $fk_facture_fourn;
	public $fk_soc;
	public $fk_kreatax_supplier_invoice;
	public $fk_real_paiementfourn;
	public $fk_retention_paiementfourn;
	public $payment_mode_code;
	public $tax_type;
	public $amount;
	public $account_supplier;
	public $account_withholding;
	public $amount_invoice_ttc;
	public $amount_real_bank_payment;
	public $amount_total_settled;
	public $bookkeeping_generated;
	public $fk_accounting_bookkeeping_debit;
	public $fk_accounting_bookkeeping_credit;
	public $date_accounting;
	public $date_settlement;
	public $status;
	public $error_message;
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
	 * Fetch settlement by id.
	 *
	 * @param int $id Settlement id
	 * @return int
	 */
	public function fetch($id)
	{
		$sql = $this->selectSql();
		$sql .= " WHERE rowid = ".((int) $id)." AND entity IN (".getEntity('kreatax').")";
		return $this->fetchRecordWithSql($sql);
	}

	/**
	 * Fetch settlement by KreaTax withholding id.
	 *
	 * @param int $withholdingId KreaTax supplier invoice withholding id
	 * @return int
	 */
	public function fetchByWithholding($withholdingId)
	{
		global $conf;

		$sql = $this->selectSql();
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_kreatax_supplier_invoice = ".((int) $withholdingId);
		return $this->fetchRecordWithSql($sql);
	}

	/**
	 * Create or refresh a pending settlement marker without accounting.
	 *
	 * @param FactureFournisseur     $invoice     Supplier invoice
	 * @param KreaTaxSupplierInvoice $withholding Withholding record
	 * @param User                   $user        User
	 * @param PaiementFourn|null     $payment     Real bank payment
	 * @return int Settlement id, <0 on error
	 */
	public function ensurePendingForSupplierInvoice($invoice, KreaTaxSupplierInvoice $withholding, User $user, $payment = null)
	{
		return $this->saveFromSupplierInvoice($invoice, $withholding, $user, $payment, self::STATUS_PENDING, false);
	}

	/**
	 * Create the retained amount settlement using the configured accounting policy.
	 *
	 * @param FactureFournisseur     $invoice     Supplier invoice
	 * @param KreaTaxSupplierInvoice $withholding Withholding record
	 * @param User                   $user        User
	 * @param PaiementFourn|null     $payment     Real bank payment
	 * @return int Settlement id, <0 on error
	 */
	public function createSettlementForSupplierInvoice($invoice, KreaTaxSupplierInvoice $withholding, User $user, $payment = null)
	{
		if ($this->hasAccountingConfigurationForSupplierInvoice($invoice, $withholding)) {
			return $this->createAccountedSettlement($invoice, $withholding, $user, $payment);
		}

		if (!getDolGlobalInt('KREATAX_ALLOW_NET_SETTLEMENT_WITHOUT_ACCOUNTING', 0) || getDolGlobalInt('KREATAX_AUTO_CREATE_ACCOUNTING_ON_PAYMENT', 0)) {
			return $this->createAccountedSettlement($invoice, $withholding, $user, $payment);
		}

		return $this->createCommercialSettlement($invoice, $withholding, $user, $payment);
	}

	/**
	 * Whether the settlement can generate bookkeeping immediately.
	 *
	 * @param FactureFournisseur     $invoice     Supplier invoice
	 * @param KreaTaxSupplierInvoice $withholding Withholding record
	 * @return bool
	 */
	public function hasAccountingConfigurationForSupplierInvoice($invoice, KreaTaxSupplierInvoice $withholding)
	{
		if (!isModEnabled('accounting')) {
			return false;
		}

		$taxType = $this->resolveSettlementTaxType($withholding);
		$supplierAccount = $this->resolveSupplierAccount($invoice);
		$withholdingAccount = $this->resolveWithholdingAccount($taxType);
		return $supplierAccount !== '' && $withholdingAccount !== '' && getDolGlobalString('KREATAX_JOURNAL_CODE') !== '';
	}

	/**
	 * Create a commercial withholding settlement without bookkeeping.
	 *
	 * @param FactureFournisseur     $invoice     Supplier invoice
	 * @param KreaTaxSupplierInvoice $withholding Withholding record
	 * @param User                   $user        User
	 * @param PaiementFourn|null     $payment     Real bank payment
	 * @return int Settlement id, <0 on error
	 */
	public function createCommercialSettlement($invoice, KreaTaxSupplierInvoice $withholding, User $user, $payment = null)
	{
		$this->db->begin();
		$result = $this->saveFromSupplierInvoice($invoice, $withholding, $user, $payment, self::STATUS_SETTLEMENT_CREATED, false, false);
		if ($result <= 0) {
			$this->db->rollback();
			return $result;
		}
		$this->db->commit();

		$this->logSettlement('created commercial retention settlement without bookkeeping', LOG_WARNING, array(
			'invoice' => (int) $invoice->id,
			'settlement' => (int) $this->id,
			'amount' => (float) $this->amount,
		));
		return (int) $this->id;
	}

	/**
	 * Create the retained amount settlement and generate its bookkeeping.
	 *
	 * @param FactureFournisseur     $invoice     Supplier invoice
	 * @param KreaTaxSupplierInvoice $withholding Withholding record
	 * @param User                   $user        User
	 * @param PaiementFourn|null     $payment     Real bank payment
	 * @return int Settlement id, <0 on error
	 */
	public function createAccountedSettlement($invoice, KreaTaxSupplierInvoice $withholding, User $user, $payment = null)
	{
		$this->db->begin();

		$result = $this->saveFromSupplierInvoice($invoice, $withholding, $user, $payment, self::STATUS_SETTLEMENT_CREATED, true, false);
		if ($result <= 0) {
			$this->db->rollback();
			return $result;
		}
		if (!empty($this->bookkeeping_generated)) {
			if ((int) $withholding->status !== KreaTaxSupplierInvoice::STATUS_ACCOUNTED && $withholding->markAccounted($user) <= 0) {
				$this->errors = array_merge($this->errors, $withholding->errors);
				if (!empty($withholding->error)) {
					$this->errors[] = $withholding->error;
				}
				$this->db->rollback();
				return -1;
			}
			$this->db->commit();
			return (int) $this->id;
		}

		$accounting = $this->generateBookkeeping($invoice, $withholding, $user, $payment);
		if ($accounting < 0) {
			$this->db->rollback();
			return -1;
		}
		$this->status = self::STATUS_ACCOUNTED;
		$this->bookkeeping_generated = 1;
		if ($this->update($user) <= 0) {
			$this->db->rollback();
			return -1;
		}
		if ($withholding->markAccounted($user) <= 0) {
			$this->errors = array_merge($this->errors, $withholding->errors);
			if (!empty($withholding->error)) {
				$this->errors[] = $withholding->error;
			}
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();

		$this->logSettlement('created accounted retention settlement', LOG_INFO, array(
			'invoice' => (int) $invoice->id,
			'settlement' => (int) $this->id,
			'amount' => (float) $this->amount,
		));
		return (int) $this->id;
	}

	/**
	 * Mark supplier invoice paid when real payments plus KreaTax retention settlement cover the legal total.
	 *
	 * @param FactureFournisseur     $invoice     Supplier invoice
	 * @param KreaTaxSupplierInvoice $withholding Withholding record
	 * @param User                   $user        User
	 * @return int 1 paid/settled, 0 not enough settlement, <0 error
	 */
	public function closeSupplierInvoiceIfFullySettled($invoice, KreaTaxSupplierInvoice $withholding, User $user)
	{
		if (!empty($invoice->paye)) {
			return 1;
		}
		if ($this->fetchByWithholding((int) $withholding->id) <= 0) {
			return 0;
		}
		if (!in_array($this->status, array(self::STATUS_SETTLEMENT_CREATED, self::STATUS_ACCOUNTED), true)) {
			return 0;
		}
		if ((float) $this->amount <= 0) {
			return 0;
		}

		$realPayments = (float) $invoice->getSommePaiement();
		$creditnotes = (float) $invoice->getSumCreditNotesUsed();
		$deposits = (float) $invoice->getSumDepositsUsed();
		$totalSettled = (float) price2num($realPayments + $creditnotes + $deposits + (float) $this->amount, 'MT');
		$legalTotal = (float) price2num((float) $invoice->total_ttc, 'MT');
		if ($totalSettled < $legalTotal - 0.005) {
			$this->logSettlement('supplier invoice not closed because total settlement is incomplete', LOG_INFO, array(
				'invoice' => (int) $invoice->id,
				'real_payments' => $realPayments,
				'retention' => (float) $this->amount,
				'total_settled' => $totalSettled,
				'legal_total' => $legalTotal,
			));
			return 0;
		}

		$result = $invoice->setPaid($user, '', '');
		if ($result < 0) {
			$this->errors[] = $invoice->error;
			$this->logSettlement('failed to close supplier invoice after retention settlement', LOG_ERR, array('invoice' => (int) $invoice->id, 'error' => $invoice->error));
			return -1;
		}

		$this->logSettlement('closed supplier invoice after real payment plus retention settlement', LOG_INFO, array('invoice' => (int) $invoice->id, 'total_settled' => $totalSettled));
		return 1;
	}

	/**
	 * Whether real supplier payments reached the expected net bank amount.
	 *
	 * @param FactureFournisseur     $invoice     Supplier invoice
	 * @param KreaTaxSupplierInvoice $withholding Withholding record
	 * @return bool
	 */
	public function isFullNetPaymentReached($invoice, KreaTaxSupplierInvoice $withholding)
	{
		$expected = $this->expectedRealBankPayment($invoice, $withholding);
		if ($expected <= 0) {
			return false;
		}
		$realPayments = (float) price2num((float) $invoice->getSommePaiement(), 'MT');
		return $realPayments >= $expected - 0.005;
	}

	/**
	 * Expected real bank amount after withholding.
	 *
	 * @param FactureFournisseur     $invoice     Supplier invoice
	 * @param KreaTaxSupplierInvoice $withholding Withholding record
	 * @return float
	 */
	public function expectedRealBankPayment($invoice, KreaTaxSupplierInvoice $withholding)
	{
		$creditnotes = (float) $invoice->getSumCreditNotesUsed();
		$deposits = (float) $invoice->getSumDepositsUsed();
		return (float) price2num(max(0, (float) $invoice->total_ttc - $creditnotes - $deposits - (float) $withholding->amount), 'MT');
	}

	/**
	 * Cancel settlement when no bookkeeping was generated.
	 *
	 * @param User $user User
	 * @return int
	 */
	public function cancelSafely(User $user)
	{
		if (empty($this->id)) {
			return -1;
		}
		if (!empty($this->bookkeeping_generated)) {
			$this->errors[] = 'Retention settlement has generated bookkeeping and cannot be canceled automatically';
			return -1;
		}
		$this->status = self::STATUS_CANCELED;
		return $this->update($user);
	}

	/**
	 * Valid statuses.
	 *
	 * @return string[]
	 */
	public static function statuses()
	{
		return array(self::STATUS_PENDING, self::STATUS_SETTLEMENT_CREATED, self::STATUS_ACCOUNTED, self::STATUS_CANCELED, self::STATUS_ERROR);
	}

	private function saveFromSupplierInvoice($invoice, KreaTaxSupplierInvoice $withholding, User $user, $payment, $status, $requireAccounts, $manageTransaction = true)
	{
		global $conf;

		if (empty($invoice->id) || empty($withholding->id)) {
			$this->errors[] = 'Supplier invoice and KreaTax withholding are required';
			return -1;
		}
		if ((int) $withholding->status === KreaTaxSupplierInvoice::STATUS_CANCELED || (float) $withholding->amount <= 0) {
			return 0;
		}

		$existing = $this->fetchByWithholding((int) $withholding->id);
		if ($existing < 0) {
			return -1;
		}
		if ($existing > 0 && !empty($this->bookkeeping_generated)) {
			return (int) $this->id;
		}

		$taxType = $this->resolveSettlementTaxType($withholding);
		$supplierAccount = $this->resolveSupplierAccount($invoice);
		$withholdingAccount = $this->resolveWithholdingAccount($taxType);
		if ($requireAccounts && !isModEnabled('accounting')) {
			$this->errors[] = 'Dolibarr accountancy module is not enabled';
			$this->logSettlement('retention settlement blocked because Dolibarr accountancy is disabled', LOG_ERR, array(
				'invoice' => (int) $invoice->id,
				'tax_type' => $taxType,
			));
			return -1;
		}
		if ($requireAccounts && ($supplierAccount === '' || $withholdingAccount === '' || getDolGlobalString('KREATAX_JOURNAL_CODE') === '')) {
			$this->errors[] = 'KreaTax retention settlement accounting configuration is incomplete';
			$this->logSettlement('retention settlement blocked by missing account configuration', LOG_ERR, array(
				'invoice' => (int) $invoice->id,
				'tax_type' => $taxType,
				'supplier_account' => $supplierAccount,
				'withholding_account' => $withholdingAccount,
				'journal' => getDolGlobalString('KREATAX_JOURNAL_CODE'),
			));
			return -1;
		}

		$this->entity = (int) $conf->entity;
		$this->fk_facture_fourn = (int) $invoice->id;
		$this->fk_soc = !empty($invoice->socid) ? (int) $invoice->socid : (!empty($invoice->fk_soc) ? (int) $invoice->fk_soc : 0);
		$this->fk_kreatax_supplier_invoice = (int) $withholding->id;
		$this->fk_real_paiementfourn = !empty($payment->id) ? (int) $payment->id : (!empty($this->fk_real_paiementfourn) ? (int) $this->fk_real_paiementfourn : null);
		$this->fk_retention_paiementfourn = null;
		$this->payment_mode_code = getDolGlobalString('KREATAX_RETENTION_PAYMENT_MODE_CODE', 'KREATAX_RETENTION');
		$this->tax_type = $taxType;
		$this->amount = (float) price2num((float) $withholding->amount, 'MT');
		$this->account_supplier = $supplierAccount;
		$this->account_withholding = $withholdingAccount;
		$this->amount_invoice_ttc = (float) price2num((float) $invoice->total_ttc, 'MT');
		$this->amount_real_bank_payment = (float) price2num((float) $invoice->getSommePaiement(), 'MT');
		$creditnotes = (float) $invoice->getSumCreditNotesUsed();
		$deposits = (float) $invoice->getSumDepositsUsed();
		$this->amount_total_settled = (float) price2num((float) $this->amount_real_bank_payment + $creditnotes + $deposits + (float) $this->amount, 'MT');
		$this->status = $status;
		$this->date_settlement = $status === self::STATUS_PENDING ? null : $this->db->idate(dol_now());

		if ($manageTransaction) {
			$this->db->begin();
		}
		$result = empty($this->id) ? $this->create($user) : $this->update($user);
		if ($result <= 0) {
			if ($manageTransaction) {
				$this->db->rollback();
			}
			return -1;
		}
		if ($manageTransaction) {
			$this->db->commit();
		}
		return (int) $this->id;
	}

	private function create(User $user)
	{
		if (!$this->validate()) {
			return -1;
		}

		$sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " (entity, fk_facture_fourn, fk_soc, fk_kreatax_supplier_invoice, fk_real_paiementfourn, fk_retention_paiementfourn, payment_mode_code, tax_type, amount, account_supplier, account_withholding, amount_invoice_ttc, amount_real_bank_payment, amount_total_settled, bookkeeping_generated, fk_accounting_bookkeeping_debit, fk_accounting_bookkeeping_credit, date_accounting, date_settlement, status, error_message, datec, fk_user_creat)";
		$sql .= " VALUES (";
		$sql .= ((int) $this->entity).",";
		$sql .= " ".((int) $this->fk_facture_fourn).",";
		$sql .= " ".($this->fk_soc ? (int) $this->fk_soc : 'null').",";
		$sql .= " ".((int) $this->fk_kreatax_supplier_invoice).",";
		$sql .= " ".($this->fk_real_paiementfourn ? (int) $this->fk_real_paiementfourn : 'null').",";
		$sql .= " ".($this->fk_retention_paiementfourn ? (int) $this->fk_retention_paiementfourn : 'null').",";
		$sql .= " '".$this->db->escape($this->payment_mode_code)."',";
		$sql .= " '".$this->db->escape($this->tax_type)."',";
		$sql .= " ".((float) $this->amount).",";
		$sql .= " ".$this->sqlNullableString($this->account_supplier).",";
		$sql .= " ".$this->sqlNullableString($this->account_withholding).",";
		$sql .= " ".((float) $this->amount_invoice_ttc).",";
		$sql .= " ".((float) $this->amount_real_bank_payment).",";
		$sql .= " ".((float) $this->amount_total_settled).",";
		$sql .= " ".((int) $this->bookkeeping_generated).",";
		$sql .= " ".($this->fk_accounting_bookkeeping_debit ? (int) $this->fk_accounting_bookkeeping_debit : 'null').",";
		$sql .= " ".($this->fk_accounting_bookkeeping_credit ? (int) $this->fk_accounting_bookkeeping_credit : 'null').",";
		$sql .= " ".$this->sqlNullableDate($this->date_accounting).",";
		$sql .= " ".$this->sqlNullableDatetime($this->date_settlement).",";
		$sql .= " '".$this->db->escape($this->status)."',";
		$sql .= " ".$this->sqlNullableString($this->error_message).",";
		$sql .= " '".$this->db->idate(dol_now())."',";
		$sql .= " ".((int) $user->id).")";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX.$this->table_element);
		$this->rowid = $this->id;
		return (int) $this->id;
	}

	private function update(User $user)
	{
		global $conf;

		if (empty($this->id) || !$this->validate()) {
			return -1;
		}

		$sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET";
		$sql .= " fk_soc = ".($this->fk_soc ? (int) $this->fk_soc : 'null').",";
		$sql .= " fk_real_paiementfourn = ".($this->fk_real_paiementfourn ? (int) $this->fk_real_paiementfourn : 'null').",";
		$sql .= " fk_retention_paiementfourn = ".($this->fk_retention_paiementfourn ? (int) $this->fk_retention_paiementfourn : 'null').",";
		$sql .= " payment_mode_code = '".$this->db->escape($this->payment_mode_code)."',";
		$sql .= " tax_type = '".$this->db->escape($this->tax_type)."',";
		$sql .= " amount = ".((float) $this->amount).",";
		$sql .= " account_supplier = ".$this->sqlNullableString($this->account_supplier).",";
		$sql .= " account_withholding = ".$this->sqlNullableString($this->account_withholding).",";
		$sql .= " amount_invoice_ttc = ".((float) $this->amount_invoice_ttc).",";
		$sql .= " amount_real_bank_payment = ".((float) $this->amount_real_bank_payment).",";
		$sql .= " amount_total_settled = ".((float) $this->amount_total_settled).",";
		$sql .= " bookkeeping_generated = ".((int) $this->bookkeeping_generated).",";
		$sql .= " fk_accounting_bookkeeping_debit = ".($this->fk_accounting_bookkeeping_debit ? (int) $this->fk_accounting_bookkeeping_debit : 'null').",";
		$sql .= " fk_accounting_bookkeeping_credit = ".($this->fk_accounting_bookkeeping_credit ? (int) $this->fk_accounting_bookkeeping_credit : 'null').",";
		$sql .= " date_accounting = ".$this->sqlNullableDate($this->date_accounting).",";
		$sql .= " date_settlement = ".$this->sqlNullableDatetime($this->date_settlement).",";
		$sql .= " status = '".$this->db->escape($this->status)."',";
		$sql .= " error_message = ".$this->sqlNullableString($this->error_message).",";
		$sql .= " fk_user_modif = ".((int) $user->id);
		$sql .= " WHERE rowid = ".((int) $this->id)." AND entity = ".((int) $conf->entity);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	private function validate()
	{
		$this->errors = array();
		$this->payment_mode_code = trim((string) $this->payment_mode_code);
		$this->tax_type = strtoupper(trim((string) $this->tax_type));
		$this->status = strtolower(trim((string) $this->status));
		$this->bookkeeping_generated = !empty($this->bookkeeping_generated) ? 1 : 0;

		if (empty($this->entity) || empty($this->fk_facture_fourn) || empty($this->fk_kreatax_supplier_invoice)) {
			$this->errors[] = 'Retention settlement requires entity, supplier invoice, and KreaTax withholding ids';
		}
		if ($this->payment_mode_code === '') {
			$this->errors[] = 'Retention settlement payment mode code is required';
		}
		if (!in_array($this->tax_type, array('IRS', 'IRC', 'MIXED'), true)) {
			$this->errors[] = 'Invalid retention settlement tax type';
		}
		if ((float) $this->amount <= 0) {
			$this->errors[] = 'Retention settlement amount must be greater than zero';
		}
		if (!in_array($this->status, self::statuses(), true)) {
			$this->errors[] = 'Invalid retention settlement status';
		}
		return empty($this->errors);
	}

	private function generateBookkeeping($invoice, KreaTaxSupplierInvoice $withholding, User $user, $payment)
	{
		if (!isModEnabled('accounting')) {
			$this->errors[] = 'Dolibarr accountancy module is not enabled';
			return -1;
		}
		if ((float) $this->amount <= 0) {
			return 0;
		}
		if ($this->account_supplier === '' || $this->account_withholding === '' || getDolGlobalString('KREATAX_JOURNAL_CODE') === '') {
			$this->errors[] = 'KreaTax retention settlement accounting configuration is incomplete';
			return -1;
		}

		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeeping.class.php';

		$dateAccounting = !empty($payment->datepaye) ? $payment->datepaye : dol_now();
		$journal = getDolGlobalString('KREATAX_JOURNAL_CODE');
		$label = 'KreaTax '.$this->tax_type.' retention settlement - '.$invoice->ref;
		$amount = (float) price2num((float) $this->amount, 'MT');

		$debit = $this->createBookkeepingLine($invoice, $withholding, $user, $dateAccounting, $journal, $this->account_supplier, 'Supplier account', $label, $amount, 0);
		if ($debit <= 0) {
			return -1;
		}
		$credit = $this->createBookkeepingLine($invoice, $withholding, $user, $dateAccounting, $journal, $this->account_withholding, 'Withholding payable account', $label, 0, $amount);
		if ($credit <= 0) {
			return -1;
		}

		$this->fk_accounting_bookkeeping_debit = $debit;
		$this->fk_accounting_bookkeeping_credit = $credit;
		$this->date_accounting = $this->db->idate($dateAccounting);
		$this->date_settlement = $this->db->idate(dol_now());
		return 1;
	}

	private function createBookkeepingLine($invoice, KreaTaxSupplierInvoice $withholding, User $user, $dateAccounting, $journal, $account, $accountLabel, $label, $debit, $credit)
	{
		$bk = new BookKeeping($this->db);
		$bk->doc_date = $dateAccounting;
		$bk->doc_type = 'kreatax_retention_settlement';
		$bk->doc_ref = $invoice->ref;
		$bk->fk_doc = (int) $this->id;
		$bk->fk_docdet = (int) $withholding->id;
		$bk->thirdparty_code = !empty($invoice->thirdparty->code_fournisseur) ? $invoice->thirdparty->code_fournisseur : '';
		$bk->subledger_account = $this->resolveSupplierSubledger($invoice);
		$bk->subledger_label = !empty($invoice->thirdparty->name) ? $invoice->thirdparty->name : '';
		$bk->numero_compte = $account;
		$bk->label_compte = $accountLabel;
		$bk->label_operation = $label;
		$bk->debit = $debit;
		$bk->credit = $credit;
		$bk->montant = $debit > 0 ? $debit : $credit;
		$bk->sens = $debit > 0 ? 'D' : 'C';
		$bk->code_journal = $journal;
		$bk->journal_label = $journal;
		$bk->date_lim_reglement = !empty($invoice->date_echeance) ? $invoice->date_echeance : null;
		$bk->import_key = 'kreatax_retention_settlement_'.((int) $this->id);
		$bk->fk_user_author = (int) $user->id;
		$bk->entity = $this->entity;

		$existing = $this->fetchExistingBookkeepingLine($bk->doc_type, (int) $bk->fk_doc, $account, $label, $bk->subledger_account);
		if ($existing < 0) {
			return -1;
		}
		if ($existing > 0) {
			return $existing;
		}

		$result = $bk->create($user, 1);
		if ($result < 0) {
			$this->errors = array_merge($this->errors, $bk->errors);
			if (!empty($bk->error)) {
				$this->errors[] = $bk->error;
			}
		}
		return (int) $bk->id;
	}

	private function fetchExistingBookkeepingLine($docType, $fkDoc, $account, $label, $subledgerAccount)
	{
		global $conf;

		$sql = "SELECT rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."accounting_bookkeeping";
		$sql .= " WHERE doc_type = '".$this->db->escape($docType)."'";
		$sql .= " AND fk_doc = ".((int) $fkDoc);
		$sql .= " AND numero_compte = '".$this->db->escape($account)."'";
		$sql .= " AND label_operation = '".$this->db->escape($label)."'";
		$sql .= " AND entity = ".((int) $conf->entity);
		if ($subledgerAccount !== '') {
			$sql .= " AND subledger_account = '".$this->db->escape($subledgerAccount)."'";
		}

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		return !empty($obj->rowid) ? (int) $obj->rowid : 0;
	}

	private function resolveSettlementTaxType(KreaTaxSupplierInvoice $withholding)
	{
		$positiveTaxTypes = $withholding->fetchPositiveTaxTypes();
		if (count($positiveTaxTypes) === 1) {
			return $positiveTaxTypes[0];
		}
		return in_array($withholding->tax_type, array('IRS', 'IRC', 'MIXED'), true) ? $withholding->tax_type : 'MIXED';
	}

	private function resolveWithholdingAccount($taxType)
	{
		if ($taxType === 'MIXED') {
			return '';
		}
		return strtoupper($taxType) === 'IRC' ? getDolGlobalString('KREATAX_ACCOUNT_IRC_SUPPLIER') : getDolGlobalString('KREATAX_ACCOUNT_IRS_SUPPLIER');
	}

	private function resolveSupplierAccount($invoice)
	{
		if (empty($invoice->thirdparty) && method_exists($invoice, 'fetch_thirdparty')) {
			$invoice->fetch_thirdparty();
		}
		if (!empty($invoice->thirdparty->accountancy_code_supplier_general)) {
			return $invoice->thirdparty->accountancy_code_supplier_general;
		}
		if (!empty($invoice->thirdparty->code_compta_fournisseur)) {
			return $invoice->thirdparty->code_compta_fournisseur;
		}
		return getDolGlobalString('ACCOUNTING_ACCOUNT_SUPPLIER');
	}

	private function resolveSupplierSubledger($invoice)
	{
		if (empty($invoice->thirdparty) && method_exists($invoice, 'fetch_thirdparty')) {
			$invoice->fetch_thirdparty();
		}
		return !empty($invoice->thirdparty->code_compta_fournisseur) ? $invoice->thirdparty->code_compta_fournisseur : '';
	}

	private function selectSql()
	{
		return "SELECT rowid, entity, fk_facture_fourn, fk_soc, fk_kreatax_supplier_invoice, fk_real_paiementfourn, fk_retention_paiementfourn, payment_mode_code, tax_type, amount, account_supplier, account_withholding, amount_invoice_ttc, amount_real_bank_payment, amount_total_settled, bookkeeping_generated, fk_accounting_bookkeeping_debit, fk_accounting_bookkeeping_credit, date_accounting, date_settlement, status, error_message, datec, fk_user_creat, fk_user_modif FROM ".MAIN_DB_PREFIX.$this->table_element;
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

	private function sqlNullableDate($value)
	{
		if ($value === null || $value === '') {
			return 'null';
		}
		return "'".$this->db->escape($value)."'";
	}

	private function sqlNullableDatetime($value)
	{
		if ($value === null || $value === '') {
			return 'null';
		}
		return "'".$this->db->escape($value)."'";
	}

	private function logSettlement($message, $level, $context = array(), $debugOnly = false)
	{
		if ($debugOnly && !getDolGlobalInt('KREATAX_DEBUG_RETENTION_SETTLEMENT', 0)) {
			return;
		}

		$parts = array();
		foreach ($context as $key => $value) {
			if (is_scalar($value) || $value === null) {
				$parts[] = $key.'='.(string) $value;
			}
		}
		dol_syslog('KreaTax retention settlement '.$message.(empty($parts) ? '' : ' '.implode(' ', $parts)), $level);
	}
}
