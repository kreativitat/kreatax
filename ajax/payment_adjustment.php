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
 * \file    htdocs/custom/kreatax/ajax/payment_adjustment.php
 * \ingroup kreatax
 * \brief   Supplier payment net amount adjustment data.
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
if (!defined('NOBROWSERNOTIF')) {
	define('NOBROWSERNOTIF', '1');
}

require '../../../main.inc.php';

dol_include_once('/kreatax/class/actions_kreatax.class.php', 'ActionsKreatax');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->load('kreatax@kreatax');

top_httphead('application/json');

if (!isModEnabled('kreatax')) {
	http_response_code(403);
	print json_encode(array('error' => $langs->transnoentitiesnoconv('KreaTaxModuleNotEnabled')));
	exit;
}
if (getDolGlobalInt('KREATAX_RETENTION_DISABLED', 0) || !getDolGlobalInt('KREATAX_RETENTION_ENABLED', 0)) {
	print json_encode(array(
		'rows' => array(),
		'help' => '',
		'labels' => array(),
	));
	exit;
}

if ($user->socid > 0) {
	http_response_code(403);
	print json_encode(array('error' => $langs->transnoentitiesnoconv('KreaTaxExternalUsersNotAllowedPaymentAdjustments')));
	exit;
}

$usercanreadsupplierinvoice = ($user->hasRight('fournisseur', 'facture', 'lire') || $user->hasRight('supplier_invoice', 'lire'));
$usercancreatesupplierinvoicepayment = ($user->hasRight('fournisseur', 'facture', 'creer') || $user->hasRight('supplier_invoice', 'creer'));
if (!$usercanreadsupplierinvoice && !$usercancreatesupplierinvoicepayment) {
	http_response_code(403);
	print json_encode(array('error' => $langs->transnoentitiesnoconv('KreaTaxPermissionDenied')));
	exit;
}

$invoiceIds = array();
if (GETPOSTISARRAY('invoice_ids')) {
	$invoiceIds = GETPOST('invoice_ids', 'array:int');
} elseif (GETPOSTINT('invoice_id') > 0) {
	$invoiceIds[] = GETPOSTINT('invoice_id');
}

$cleanInvoiceIds = array();
foreach ($invoiceIds as $invoiceId) {
	$invoiceId = (int) $invoiceId;
	if ($invoiceId > 0) {
		$cleanInvoiceIds[$invoiceId] = $invoiceId;
	}
}

$actions = new ActionsKreatax($db);
$rows = empty($cleanInvoiceIds) ? array() : $actions->getSupplierPaymentAdjustmentRowsForInvoices(array_values($cleanInvoiceIds));

print json_encode(array(
	'rows' => $rows,
	'help' => $langs->transnoentitiesnoconv('KreaTaxSupplierPaymentNetHelp'),
	'labels' => array(
		'formula' => $langs->transnoentitiesnoconv('KreaTaxPaymentNetFormula'),
		'legal' => $langs->transnoentitiesnoconv('KreaTaxLegalRemainder'),
		'withheld' => $langs->transnoentitiesnoconv('KreaTaxWithheldAmount'),
		'net' => $langs->transnoentitiesnoconv('KreaTaxNetPayable'),
		'bank' => $langs->transnoentitiesnoconv('KreaTaxBankPaymentAmount'),
		'settlement' => $langs->transnoentitiesnoconv('KreaTaxRetentionSettlementToCreate'),
	),
), JSON_PARTIAL_OUTPUT_ON_ERROR);
