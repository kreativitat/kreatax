<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/class/kreataxaccounting.class.php
 * \ingroup kreatax
 * \brief   Complementary withholding bookkeeping service.
 */

require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxsupplierinvoice.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxretentionsettlement.class.php';

/**
 * KreaTax accounting generator.
 */
class KreaTaxAccounting
{
	/** @var DoliDB */
	public $db;
	/** @var string[] */
	public $errors = array();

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
	 * Generate complementary withholding bookkeeping.
	 *
	 * @param FactureFournisseur     $invoice     Supplier invoice
	 * @param KreaTaxSupplierInvoice $withholding Withholding record
	 * @param User                   $user        User
	 * @param PaiementFourn|null     $payment     Supplier payment
	 * @return int Existing/new KreaTax accounting row id, 0 disabled, <0 error
	 */
	public function generateForSupplierInvoice($invoice, KreaTaxSupplierInvoice $withholding, User $user, $payment = null)
	{
		$settlement = new KreaTaxRetentionSettlement($this->db);
		$result = $settlement->createAccountedSettlement($invoice, $withholding, $user, $payment);
		if ($result < 0) {
			$this->errors = $settlement->errors;
			return -1;
		}
		if ($result === 0) {
			return 0;
		}
		$close = $settlement->closeSupplierInvoiceIfFullySettled($invoice, $withholding, $user);
		if ($close < 0) {
			$this->errors = array_merge($this->errors, $settlement->errors);
			return -1;
		}
		return $result;
	}

	/**
	 * Create one accounting_bookkeeping line using Dolibarr native object.
	 *
	 * This intentionally delegates fiscal period validation and duplicate checks
	 * to BookKeeping::create instead of inserting accountancy lines directly.
	 *
	 * @return int
	 */
	private function createBookkeepingLine($invoice, KreaTaxSupplierInvoice $withholding, User $user, $dateAccounting, $journal, $account, $accountLabel, $label, $debit, $credit)
	{
		$bk = new BookKeeping($this->db);
		$bk->doc_date = $dateAccounting;
		$bk->doc_type = 'kreatax_supplier_withholding';
		$bk->doc_ref = $invoice->ref;
		$bk->fk_doc = (int) $withholding->id;
		$bk->fk_docdet = 0;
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
		$bk->import_key = 'kreatax';

		$result = $bk->create($user, 1);
		if ($result < 0) {
			$this->errors = array_merge($this->errors, $bk->errors);
			if (!empty($bk->error)) {
				$this->errors[] = $bk->error;
			}
		}
		return $result;
	}

	private function fetchExisting($invoiceId, $withholdingId)
	{
		global $conf;

		$sql = "SELECT rowid, bookkeeping_generated FROM ".MAIN_DB_PREFIX."kreatax_accounting";
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_facture_fourn = ".((int) $invoiceId)." AND fk_withholding = ".((int) $withholdingId);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = $this->db->lasterror();
			return false;
		}
		return $this->db->fetch_object($resql);
	}

	private function createAccountingMetadata($invoice, KreaTaxSupplierInvoice $withholding, $journal, $supplierAccount, $withholdingAccount, $payment, User $user)
	{
		global $conf;

		$amountPaid = $this->resolvePaymentAmountForInvoice($payment, (int) $withholding->fk_facture_fourn);
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."kreatax_accounting (entity, fk_facture_fourn, fk_paiementfourn, fk_withholding, journal_code, account_supplier, account_bank, account_withholding, amount_invoice, amount_paid, amount_withheld, bookkeeping_generated, datec, fk_user_creat)";
		$sql .= " VALUES (".((int) $conf->entity).", ".((int) $withholding->fk_facture_fourn).", ".(!empty($payment->id) ? (int) $payment->id : "null").", ".((int) $withholding->id).", '".$this->db->escape($journal)."', '".$this->db->escape($supplierAccount)."', null, '".$this->db->escape($withholdingAccount)."', ".((float) $invoice->total_ttc).", ".((float) $amountPaid).", ".((float) $withholding->amount).", 0, '".$this->db->idate(dol_now())."', ".((int) $user->id).")";
		if (!$this->db->query($sql)) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		return $this->db->last_insert_id(MAIN_DB_PREFIX.'kreatax_accounting');
	}

	private function resolvePaymentAmountForInvoice($payment, $invoiceId)
	{
		if (is_object($payment) && !empty($payment->amounts) && is_array($payment->amounts) && isset($payment->amounts[$invoiceId])) {
			return (float) price2num((float) $payment->amounts[$invoiceId], 'MT');
		}
		if (is_object($payment) && !empty($payment->amount)) {
			return (float) price2num((float) $payment->amount, 'MT');
		}
		return 0;
	}

	private function resolveWithholdingAccount($taxType)
	{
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
}
