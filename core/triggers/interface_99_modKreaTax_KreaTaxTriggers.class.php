<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/core/triggers/interface_99_modKreaTax_KreaTaxTriggers.class.php
 * \ingroup kreatax
 * \brief   KreaTax lifecycle triggers.
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

/**
 * Trigger class for KreaTax.
 */
class InterfaceKreaTaxTriggers extends DolibarrTriggers
{
	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		parent::__construct($db);
		$this->family = 'financial';
		$this->description = 'KreaTax supplier withholding triggers.';
		$this->version = self::VERSIONS['stable'];
		$this->picto = 'fa-percent';
	}

	/**
	 * Run trigger.
	 *
	 * @param string       $action Action code
	 * @param CommonObject $object Object
	 * @param User         $user   User
	 * @param Translate    $langs  Langs
	 * @param Conf         $conf   Conf
	 * @return int
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('kreatax') || getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
			return 0;
		}

		require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxsupplierinvoice.class.php';
		require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxaccounting.class.php';
		require_once DOL_DOCUMENT_ROOT.'/custom/kreatax/class/kreataxretentionsettlement.class.php';

		switch ($action) {
			case 'BILL_SUPPLIER_CREATE':
				return $this->onSupplierInvoiceCreate($object, $user, $conf);
			case 'LINEBILL_SUPPLIER_CREATE':
			case 'LINEBILL_SUPPLIER_MODIFY':
			case 'LINEBILL_SUPPLIER_DELETE':
				return $this->onSupplierInvoiceLineChange($object, $user, $conf, $action);
			case 'BILL_SUPPLIER_MODIFY':
				return $this->onSupplierInvoiceModify($object, $user, $conf);
			case 'BILL_SUPPLIER_VALIDATE':
				return $this->onSupplierInvoiceValidate($object, $user, $conf);
			case 'BILL_SUPPLIER_DELETE':
				return $this->onSupplierInvoiceDelete($object, $user, $conf);
			case 'PAYMENT_SUPPLIER_CREATE':
				return $this->onSupplierPaymentCreate($object, $user, $conf);
			case 'BILL_SUPPLIER_PAYED':
			case 'BILL_SUPPLIER_UNPAYED':
				dol_syslog('KreaTax trigger '.$action.' observed invoice='.(int) $object->id.' entity='.(int) $conf->entity, LOG_INFO);
				return 0;
		}

		return 0;
	}

	private function onSupplierInvoiceCreate($invoice, User $user, Conf $conf)
	{
		if (!getDolGlobalInt('KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE', 1)) {
			return 0;
		}
		$withholding = new KreaTaxSupplierInvoice($this->db);
		$result = $withholding->createFromSupplierInvoice($invoice, $user, 'auto_create');
		if ($result < 0) {
			dol_syslog('KreaTax create trigger failed invoice='.(int) $invoice->id.' entity='.(int) $conf->entity.' errors='.implode('; ', $withholding->errors), LOG_ERR);
			return 0;
		}
		dol_syslog('KreaTax create trigger completed invoice='.(int) $invoice->id.' withholding='.(int) $result.' entity='.(int) $conf->entity, LOG_INFO);
		return 0;
	}

	private function onSupplierInvoiceModify($invoice, User $user, Conf $conf)
	{
		$withholding = new KreaTaxSupplierInvoice($this->db);
		$result = $withholding->fetchBySupplierInvoice((int) $invoice->id);
		if ($result <= 0 && getDolGlobalInt('KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE', 1)) {
			$ret = $withholding->createFromSupplierInvoice($invoice, $user, 'auto_create');
			if ($ret < 0) {
				dol_syslog('KreaTax modify trigger create failed invoice='.(int) $invoice->id.' entity='.(int) $conf->entity.' errors='.implode('; ', $withholding->errors), LOG_ERR);
			}
		} elseif ($result > 0 && empty($withholding->amount_manually_overridden) && !$this->isSupplierInvoiceValidated($invoice)) {
			$ret = $withholding->recalculateFromSupplierInvoice($invoice, $user);
			if ($ret < 0) {
				dol_syslog('KreaTax modify trigger failed invoice='.(int) $invoice->id.' entity='.(int) $conf->entity.' errors='.implode('; ', $withholding->errors), LOG_ERR);
			}
		}
		return 0;
	}

	private function onSupplierInvoiceLineChange($line, User $user, Conf $conf, $action)
	{
		if (!getDolGlobalInt('KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE', 1)) {
			return 0;
		}
		$invoiceId = !empty($line->fk_facture_fourn) ? (int) $line->fk_facture_fourn : 0;
		if ($invoiceId <= 0) {
			dol_syslog('KreaTax '.$action.' ignored because supplier invoice id is missing on line='.(int) $line->id.' entity='.(int) $conf->entity, LOG_WARNING);
			return 0;
		}

		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';

		$invoice = new FactureFournisseur($this->db);
		if ($invoice->fetch($invoiceId) <= 0) {
			dol_syslog('KreaTax '.$action.' ignored because supplier invoice fetch failed invoice='.(int) $invoiceId.' entity='.(int) $conf->entity, LOG_WARNING);
			return 0;
		}
		if ($this->isSupplierInvoiceValidated($invoice)) {
			dol_syslog('KreaTax '.$action.' observed on validated supplier invoice='.(int) $invoiceId.'; explicit recalculation required entity='.(int) $conf->entity, LOG_INFO);
			return 0;
		}

		$withholding = new KreaTaxSupplierInvoice($this->db);
		if ($withholding->fetchBySupplierInvoice($invoiceId) > 0 && !empty($withholding->amount_manually_overridden)) {
			return 0;
		}

		$result = $withholding->recalculateFromSupplierInvoice($invoice, $user);
		if ($result < 0) {
			dol_syslog('KreaTax '.$action.' recalculation failed invoice='.(int) $invoiceId.' entity='.(int) $conf->entity.' errors='.implode('; ', $withholding->errors), LOG_ERR);
		}
		return 0;
	}

	private function onSupplierInvoiceValidate($invoice, User $user, Conf $conf)
	{
		$withholding = new KreaTaxSupplierInvoice($this->db);
		$result = $withholding->fetchBySupplierInvoice((int) $invoice->id);
		if ($result <= 0 && getDolGlobalInt('KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE', 1)) {
			$result = $withholding->createFromSupplierInvoice($invoice, $user, 'auto_create');
		} elseif ($result > 0 && getDolGlobalInt('KREATAX_AUTO_INSERT_RECALCULATE_ON_VALIDATE', 1) && empty($withholding->amount_manually_overridden)) {
			$withholding->recalculateFromSupplierInvoice($invoice, $user);
		}
		if ($result > 0) {
			if (getDolGlobalInt('KREATAX_BLOCK_VALIDATION_IF_REVIEW', 1) && in_array($withholding->calculation_status, array('PENDING_LINES', 'NO_SUPPLIER_PROFILE', 'MISSING_RULE', 'ERROR'), true)) {
				$this->errors[] = 'KreaTax supplier withholding requires review: '.$withholding->calculation_status;
				dol_syslog('KreaTax validate trigger blocks invoice='.(int) $invoice->id.' status='.$withholding->calculation_status.' entity='.(int) $conf->entity, LOG_ERR);
				return -1;
			}
			$withholding->markValidated($user);
		}
		if ($result < 0) {
			dol_syslog('KreaTax validate trigger failed invoice='.(int) $invoice->id.' entity='.(int) $conf->entity.' errors='.implode('; ', $withholding->errors), LOG_ERR);
		}
		return 0;
	}

	private function onSupplierInvoiceDelete($invoice, User $user, Conf $conf)
	{
		$withholding = new KreaTaxSupplierInvoice($this->db);
		if ($withholding->fetchBySupplierInvoice((int) $invoice->id) > 0) {
			$result = $withholding->cancelSafely($user);
			if ($result < 0) {
				dol_syslog('KreaTax delete trigger refused invoice='.(int) $invoice->id.' entity='.(int) $conf->entity.' errors='.implode('; ', $withholding->errors), LOG_ERR);
				return -1;
			}
		}
		return 0;
	}

	private function onSupplierPaymentCreate($payment, User $user, Conf $conf)
	{
		if (empty($payment->amounts) || !is_array($payment->amounts)) {
			return 0;
		}

		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';

		foreach ($payment->amounts as $invoiceId => $amount) {
			if ((float) $amount == 0) {
				continue;
			}
			$invoice = new FactureFournisseur($this->db);
			if ($invoice->fetch((int) $invoiceId) <= 0) {
				continue;
			}
			$invoice->fetch_thirdparty();
			$withholding = new KreaTaxSupplierInvoice($this->db);
			if ($withholding->fetchBySupplierInvoice((int) $invoiceId) <= 0 || (float) $withholding->amount <= 0) {
				continue;
			}
			if ((int) $withholding->status === KreaTaxSupplierInvoice::STATUS_CANCELED) {
				continue;
			}

			$settlement = new KreaTaxRetentionSettlement($this->db);
			if (!$settlement->isFullNetPaymentReached($invoice, $withholding)) {
				$settlement->ensurePendingForSupplierInvoice($invoice, $withholding, $user, $payment);
				$this->logRetentionSettlement('skipped automatic settlement because real supplier payments have not reached net expected amount', LOG_INFO, array(
					'invoice' => (int) $invoiceId,
					'payment' => (int) $payment->id,
					'real_payments' => (float) $invoice->getSommePaiement(),
					'expected_real_payment' => $settlement->expectedRealBankPayment($invoice, $withholding),
					'withholding' => (float) $withholding->amount,
				));
				continue;
			}

			if (!getDolGlobalInt('KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT', 1)) {
				$settlement->ensurePendingForSupplierInvoice($invoice, $withholding, $user, $payment);
				$this->logRetentionSettlement('automatic retention settlement disabled; settlement left pending', LOG_WARNING, array('invoice' => (int) $invoiceId, 'payment' => (int) $payment->id));
				continue;
			}

			$result = $settlement->createSettlementForSupplierInvoice($invoice, $withholding, $user, $payment);
			if ($result < 0) {
				dol_syslog('KreaTax retention settlement failed invoice='.(int) $invoiceId.' payment='.(int) $payment->id.' entity='.(int) $conf->entity.' errors='.implode('; ', $settlement->errors), LOG_ERR);
				$this->errors = array_merge($this->errors, $settlement->errors);
				return -1;
			}
			$close = $settlement->closeSupplierInvoiceIfFullySettled($invoice, $withholding, $user);
			if ($close < 0) {
				$this->errors = array_merge($this->errors, $settlement->errors);
				return -1;
			}
		}
		return 0;
	}

	private function closeSupplierInvoiceIfSettledByWithholding(FactureFournisseur $invoice, KreaTaxSupplierInvoice $withholding, User $user, Conf $conf, $payment)
	{
		$settlement = new KreaTaxRetentionSettlement($this->db);
		if (!$settlement->isFullNetPaymentReached($invoice, $withholding)) {
			return 0;
		}
		if (!getDolGlobalInt('KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT', 1)) {
			$settlement->ensurePendingForSupplierInvoice($invoice, $withholding, $user, $payment);
			return 0;
		}
		$result = $settlement->createSettlementForSupplierInvoice($invoice, $withholding, $user, $payment);
		if ($result < 0) {
			$this->errors = array_merge($this->errors, $settlement->errors);
			return -1;
		}
		$close = $settlement->closeSupplierInvoiceIfFullySettled($invoice, $withholding, $user);
		if ($close < 0) {
			$this->errors = array_merge($this->errors, $settlement->errors);
			return -1;
		}
		return $close;
	}

	private function logRetentionSettlement($message, $level, $context = array(), $debugOnly = false)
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

	private function isSupplierInvoiceValidated($invoice)
	{
		if (isset($invoice->statut)) {
			return (int) $invoice->statut > 0;
		}
		if (isset($invoice->status)) {
			return (int) $invoice->status > 0;
		}
		return false;
	}
}
