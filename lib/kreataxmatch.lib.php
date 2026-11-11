<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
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
 * Prepare admin pages header.
 *
 * @return array<array{string,string,string}>
 */
function kreataxmatchAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load('kreataxmatch@kreatax');

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath('/custom/kreatax/admin/setup.php', 1);
	$head[$h][1] = $langs->trans('Settings');
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dol_buildpath('/custom/kreatax/admin/about.php', 1);
	$head[$h][1] = $langs->trans('About');
	$head[$h][2] = 'about';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'kreatax@kreatax');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'kreatax@kreatax', 'remove');

	return $head;
}

/**
 * Prepare operational pages header.
 *
 * @param string $mainmenu Current menu context (bank or billing)
 * @return array<array{string,string,string}>
 */
function kreataxmatchPrepareHead($mainmenu = 'billing')
{
	global $langs, $user;

	$langs->load('kreataxmatch@kreatax');

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath('/custom/kreatax/match.php', 1).'?mainmenu=billing&leftmenu=kreataxmatch&action=view';
	$head[$h][1] = $langs->trans('KreaTaxMatchInvoiceTab');
	$head[$h][2] = 'dashboard';
	$h++;

	$head[$h][0] = dol_buildpath('/custom/kreatax/documents.php', 1).'?mainmenu=billing&leftmenu=kreataxmatch';
	$head[$h][1] = $langs->trans('KreaTaxMatchDocumentsTab');
	$head[$h][2] = 'documents';
	$h++;

	$head[$h][0] = dol_buildpath('/custom/kreatax/download.php', 1).'?mainmenu=billing&leftmenu=kreataxmatch';
	$head[$h][2] = 'download';
	$head[$h][1] = $langs->trans('KreaTaxMatchDownloadTab');
	$h++;

	if (!empty($user->id) && empty($user->socid)
		&& isModEnabled('kreatax') && getDolGlobalInt('KREATAXMATCH_ENABLED', 1)
		&& isModEnabled('bank') && (isModEnabled('fournisseur') || isModEnabled('supplier_invoice'))
		&& $user->hasRight('kreatax', 'match', 'read') && $user->hasRight('banque', 'lire')
		&& (getDolGlobalString('MAIN_USE_NEW_SUPPLIERMOD')
			? $user->hasRight('supplier_invoice', 'lire')
			: $user->hasRight('fournisseur', 'facture', 'lire'))) {
		$bankMainmenu = $mainmenu === 'bank' ? 'bank' : 'billing';
		$bankLeftmenu = $bankMainmenu === 'bank' ? 'kreataxbankreport_bank' : 'kreataxbankreport';
		$head[$h][0] = dol_buildpath('/custom/kreatax/bankreconciliation.php', 1).'?mainmenu='.$bankMainmenu.'&leftmenu='.$bankLeftmenu.'&action=view';
		$head[$h][1] = $langs->trans('KreaTaxMatchBankReportTitle');
		$head[$h][2] = 'bankreport';
	}

	return $head;
}

/**
 * Validate anti-CSRF token with compatibility across Dolibarr versions.
 *
 * @param string|null $token CSRF token
 * @return bool
 */
function kreataxmatchIsTokenValid($token = null)
{
	$token = (string) ($token !== null ? $token : GETPOST('token', 'alphanohtml'));
	if ($token === '') {
		return false;
	}

	$currentToken = function_exists('currentToken') ? (string) currentToken() : '';
	$newToken = function_exists('newToken') ? (string) newToken() : '';

	if ($currentToken !== '' && hash_equals($currentToken, $token)) {
		return true;
	}
	if ($newToken !== '' && hash_equals($newToken, $token)) {
		return true;
	}

	return false;
}

/**
 * Bank reconciliation states with their label key, native badge class and sort rank.
 *
 * @return array<string,array{0:string,1:string,2:int}>
 */
function kreataxmatchBankStatuses()
{
	return array(
		'pending' => array('KreaTaxMatchBankPending', 'badge-warning', 1),
		'partial' => array('KreaTaxMatchBankPartial', 'badge-info', 2),
		'unavailable' => array('KreaTaxMatchBankUnavailable', 'badge-secondary', 3),
		'no_payment' => array('KreaTaxMatchBankNoPayment', 'badge-secondary', 4),
		'nonbank' => array('KreaTaxMatchBankNonbank', 'badge-secondary', 5),
		'reconciled' => array('KreaTaxMatchBankReconciled', 'badge-success', 6),
		'no_invoice' => array('KreaTaxMatchBankNoInvoice', 'badge-secondary', 7),
	);
}

/**
 * Resolve the bank state of one report row projection.
 *
 * @param array<string,mixed>|null $projection Null when no supplier invoice is matched
 * @return string
 */
function kreataxmatchBankStatusKey($projection)
{
	if ($projection === null) {
		return 'no_invoice';
	}
	$statuses = kreataxmatchBankStatuses();
	return (isset($projection['status']) && isset($statuses[$projection['status']]) && $projection['status'] !== 'no_invoice')
		? (string) $projection['status'] : 'unavailable';
}

/**
 * Add monetary values at the stored eight-decimal precision.
 *
 * @param string|int|float $left
 * @param string|int|float $right
 * @return string
 */
function kreataxmatchDecimalAdd($left, $right)
{
	$left = is_numeric($left) ? (string) $left : '0';
	$right = is_numeric($right) ? (string) $right : '0';
	if (stripos($left, 'e') !== false) {
		$left = sprintf('%.8F', (float) $left);
	}
	if (stripos($right, 'e') !== false) {
		$right = sprintf('%.8F', (float) $right);
	}
	if (function_exists('bcadd')) {
		return bcadd($left, $right, 8);
	}
	return (string) round((float) $left + (float) $right, 8);
}

/**
 * Render the compact bank reconciliation status cell for one invoice.
 *
 * @param array<string,mixed>|null $projection Null when no supplier invoice is matched
 * @return string One table cell
 */
function kreataxmatchBankStatusCell($projection)
{
	global $langs;

	$status = kreataxmatchBankStatusKey($projection);
	$state = kreataxmatchBankStatuses()[$status];
	$html = '<td class="krea-bank-cell krea-bank-status-cell"><span class="badge ' . $state[1] . '" title="'
		. dol_escape_htmltag($langs->trans('KreaTaxMatchBankScopeHelp')) . '">'
		. dol_escape_htmltag($langs->trans($state[0])) . '</span>';
	$payments = ($projection !== null && $status !== 'unavailable' && isset($projection['payments']) && is_array($projection['payments']))
		? $projection['payments'] : array();
	if (!empty($payments)) {
		$reconciledCount = 0;
		foreach ($payments as $payment) {
			if (!empty($payment['reconciled'])) {
				$reconciledCount++;
			}
		}
		$percent = (int) floor(100 * $reconciledCount / count($payments));
		$progressLabel = $langs->trans('KreaTaxMatchBankPaymentsProgress', $reconciledCount, count($payments));
		$html .= '<div class="krea-bank-progress" role="img" aria-label="' . dol_escape_htmltag($progressLabel) . '" title="' . dol_escape_htmltag($progressLabel) . '">'
			. '<span style="width:' . $percent . '%"></span></div>';
		$html .= '<div class="krea-bank-amounts">'
			. '<span class="nowraponall">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankReconciledShort')) . ' '
			. price(isset($projection['reconciled_amount']) ? $projection['reconciled_amount'] : 0, 0, $langs, 1, 2, 2) . '</span>'
			. '<span class="nowraponall' . ((isset($projection['pending_amount']) && (float) $projection['pending_amount'] != 0) ? ' krea-bank-pending' : ' opacitymedium') . '">'
			. dol_escape_htmltag($langs->trans('KreaTaxMatchBankPendingShort')) . ' '
			. price(isset($projection['pending_amount']) ? $projection['pending_amount'] : 0, 0, $langs, 1, 2, 2) . '</span>'
			. '</div>';
	}
	return $html . '</td>';
}

/**
 * Render every linked bank account, operation date and statement in one cell.
 *
 * @param array<string,mixed>|null $projection Null when no supplier invoice is matched
 * @return string One table cell
 */
function kreataxmatchBankEvidenceCell($projection)
{
	$status = kreataxmatchBankStatusKey($projection);
	if ($projection === null || $status === 'unavailable' || empty($projection['accounts'])) {
		return '<td class="krea-bank-cell opacitymedium">-</td>';
	}
	$accounts = array();
	foreach ($projection['accounts'] as $account) {
		$accounts[] = kreataxmatchBankAccountLink($account);
	}
	$details = array();
	foreach (array('operation_dates', 'statements') as $key) {
		$values = array();
		foreach (isset($projection[$key]) ? $projection[$key] : array() as $value) {
			$values[] = dol_escape_htmltag($value);
		}
		if ($values) {
			$details[] = implode(', ', $values);
		}
	}
	return '<td class="krea-bank-cell krea-bank-evidence-cell"><div>' . implode(', ', $accounts) . '</div>'
		. ($details ? '<div class="opacitymedium small">' . implode(' &middot; ', $details) . '</div>' : '') . '</td>';
}

/**
 * Link one owned bank account to its native movement list.
 *
 * @param array{id:int,ref:string} $account
 * @return string
 */
function kreataxmatchBankAccountLink($account)
{
	return '<a target="_blank" rel="noopener noreferrer" href="' . DOL_URL_ROOT
		. '/compta/bank/bankentries_list.php?id=' . ((int) $account['id']) . '">'
		. dol_escape_htmltag($account['ref']) . '</a>';
}

/**
 * Render the per-payment allocation detail of one invoice.
 *
 * @param array<string,mixed> $projection Invoice bank projection with payments
 * @return string Native list table
 */
function kreataxmatchBankPaymentsTable($projection)
{
	global $langs;

	$html = '<table class="noborder centpercent krea-bank-payments">';
	$html .= '<tr class="liste_titre">';
	foreach (array('Payment', 'DatePayment', 'KreaTaxMatchBankAccount', 'KreaTaxMatchBankDate', 'KreaTaxMatchBankStatement') as $labelKey) {
		$html .= '<th>' . dol_escape_htmltag($langs->trans($labelKey)) . '</th>';
	}
	$html .= '<th class="right">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankAllocation')) . '</th>';
	$html .= '<th>' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankStatus')) . '</th>';
	$html .= '</tr>';
	foreach ($projection['payments'] as $payment) {
		$html .= '<tr class="oddeven">';
		$html .= '<td>' . ((int) $payment['payment_id'] > 0
			? '<a target="_blank" rel="noopener noreferrer" href="' . DOL_URL_ROOT . '/fourn/paiement/card.php?id=' . ((int) $payment['payment_id']) . '">'
				. dol_escape_htmltag($payment['payment_ref'] !== '' ? $payment['payment_ref'] : ('#' . (int) $payment['payment_id'])) . '</a>'
			: '<span class="opacitymedium">-</span>') . '</td>';
		$html .= '<td>' . ($payment['payment_date'] !== '' ? dol_escape_htmltag($payment['payment_date']) : '-') . '</td>';
		$html .= '<td>' . (!empty($payment['account']) ? kreataxmatchBankAccountLink($payment['account']) : '<span class="opacitymedium">-</span>') . '</td>';
		$html .= '<td>' . ((int) $payment['bank_line_id'] > 0 && $payment['operation_date'] !== ''
			? '<a target="_blank" rel="noopener noreferrer" href="' . DOL_URL_ROOT . '/compta/bank/line.php?rowid=' . ((int) $payment['bank_line_id']) . '">'
				. dol_escape_htmltag($payment['operation_date']) . '</a>'
			: '<span class="opacitymedium">-</span>') . '</td>';
		$html .= '<td>' . ($payment['statement'] !== '' ? dol_escape_htmltag($payment['statement']) : '<span class="opacitymedium">-</span>') . '</td>';
		$html .= '<td class="right amount nowraponall">' . price($payment['amount'], 0, $langs, 1, 2, 2) . '</td>';
		$html .= '<td><span class="badge ' . (!empty($payment['reconciled']) ? 'badge-success' : 'badge-warning') . '">'
			. dol_escape_htmltag($langs->trans(!empty($payment['reconciled']) ? 'KreaTaxMatchBankPaymentReconciled' : 'KreaTaxMatchBankPending')) . '</span></td>';
		$html .= '</tr>';
	}
	$html .= '</table>';
	$html .= '<div class="opacitymedium small">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankAllocationHelp')) . '</div>';
	return $html;
}

/**
 * Neutralize spreadsheet formula prefixes in one exported text value.
 *
 * @param mixed $value
 * @return string
 */
function kreataxmatchCsvValue($value)
{
	$value = (string) $value;
	if ($value === '') {
		return '';
	}
	if (strpos("\t\r", $value[0]) !== false) {
		return "'" . $value;
	}
	if (is_numeric($value) || preg_match('/^[+-]?[0-9]+,[0-9]+$/D', $value)) {
		return $value;
	}
	$trimmed = ltrim($value);
	if ($trimmed !== '' && strpos('=+-@', $trimmed[0]) !== false) {
		return "'" . $value;
	}
	return $value;
}

/**
 * Build the bank report CSV header and lines for already filtered and sorted rows.
 *
 * @param array<int,array<string,mixed>> $rows Report rows carrying 'bank' and 'bank_status'
 * @param array<string,string> $statusLabels Translated fiscal status labels
 * @param bool $showAccountingColumn Whether the accountant-delivery column is enabled
 * @param string $currency Company currency code
 * @param string $decimalSeparator Decimal separator of the user's language ('.' or ',')
 * @return array<int,array<int,string>>
 */
function kreataxmatchBankReportCsvLines(array $rows, array $statusLabels, $showAccountingColumn, $currency, $decimalSeparator = '.')
{
	global $langs;

	$decimalSeparator = in_array($decimalSeparator, array('.', ','), true) ? $decimalSeparator : '.';
	$amount = static function ($value) use ($decimalSeparator) {
		return str_replace('.', $decimalSeparator, (string) price2num($value, 'MT'));
	};

	$header = array(
		$langs->trans('Status'), $langs->trans('KreaTaxMatchAtDocumentId'), $langs->trans('ThirdParty'), $langs->trans('VATIntra'),
		$langs->trans('RefSupplier'), $langs->trans('Date') . ' (AT)', $langs->trans('AmountTTC') . ' (AT)', $langs->trans('SupplierInvoice'),
		$langs->trans('KreaTaxMatchBankStatus'), $langs->trans('KreaTaxMatchBankReconciledAmount') . ' (' . $currency . ')',
		$langs->trans('KreaTaxMatchBankPendingAmount') . ' (' . $currency . ')', $langs->trans('KreaTaxMatchBankAccount'),
		$langs->trans('KreaTaxMatchBankDate'), $langs->trans('KreaTaxMatchBankStatement'),
	);
	if ($showAccountingColumn) {
		$header[] = $langs->trans('KreaTaxMatchSentToAccountant');
	}
	$header[] = $langs->trans('Note');
	$lines = array($header);
	$bankStatuses = kreataxmatchBankStatuses();
	$exportedInvoiceAmounts = array();
	foreach ($rows as $row) {
		$at = (isset($row['at']) && is_array($row['at'])) ? $row['at'] : array();
		$dol = (isset($row['dolibarr']) && is_array($row['dolibarr'])) ? $row['dolibarr'] : array();
		$projection = isset($row['bank']) ? $row['bank'] : null;
		$bankStatus = (isset($row['bank_status']) && isset($bankStatuses[$row['bank_status']])) ? $row['bank_status'] : kreataxmatchBankStatusKey($projection);
		$withAmounts = $projection !== null && $bankStatus !== 'unavailable' && $bankStatus !== 'no_invoice';
		$invoiceId = isset($dol['rowid']) ? (int) $dol['rowid'] : 0;
		$includeBankAmounts = $withAmounts && $invoiceId > 0 && !isset($exportedInvoiceAmounts[$invoiceId]);
		if ($includeBankAmounts) {
			$exportedInvoiceAmounts[$invoiceId] = true;
		}
		$accountRefs = array();
		foreach (($withAmounts && isset($projection['accounts'])) ? $projection['accounts'] : array() as $account) {
			$accountRefs[] = $account['ref'];
		}
		$fiscalStatus = isset($row['status']) ? (string) $row['status'] : 'discrepancy';
		$line = array(
			isset($statusLabels[$fiscalStatus]) ? $statusLabels[$fiscalStatus] : $fiscalStatus,
			!empty($at['at_document_id']) ? (string) $at['at_document_id'] : '',
			!empty($at['supplier_name']) ? $at['supplier_name'] : (isset($dol['supplier_name']) ? $dol['supplier_name'] : ''),
			!empty($at['supplier_vat']) ? $at['supplier_vat'] : (isset($dol['supplier_vat']) ? $dol['supplier_vat'] : ''),
			isset($at['supplier_ref']) ? $at['supplier_ref'] : '',
			isset($at['invoice_date']) ? $at['invoice_date'] : '',
			(isset($at['total_ttc']) && is_numeric($at['total_ttc'])) ? $amount($at['total_ttc']) : '',
			isset($dol['ref']) ? $dol['ref'] : '',
			$langs->trans($bankStatuses[$bankStatus][0]),
			$includeBankAmounts && isset($projection['reconciled_amount']) ? $amount($projection['reconciled_amount']) : '',
			$includeBankAmounts && isset($projection['pending_amount']) ? $amount($projection['pending_amount']) : '',
			implode(', ', $accountRefs),
			$withAmounts && isset($projection['operation_dates']) ? implode(', ', $projection['operation_dates']) : '',
			$withAmounts && isset($projection['statements']) ? implode(', ', $projection['statements']) : '',
		);
		if ($showAccountingColumn) {
			$line[] = !empty($at['sent_to_accountant']) ? $langs->trans('Yes') : $langs->trans('No');
		}
		$line[] = isset($row['manual_match_note']) ? (string) $row['manual_match_note'] : '';
		$lines[] = array_map('strval', $line);
	}
	return $lines;
}
