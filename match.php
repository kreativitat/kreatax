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
 * \file    kreatax/match.php
 * \ingroup kreatax
 * \brief   AT-centric reconciliation workspace.
 */

$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'] . '/main.inc.php';
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1)) . '/main.inc.php')) {
	$res = @include substr($tmp, 0, ($i + 1)) . '/main.inc.php';
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1))) . '/main.inc.php')) {
	$res = @include dirname(substr($tmp, 0, ($i + 1))) . '/main.inc.php';
}
if (!$res && file_exists('../main.inc.php')) {
	$res = @include '../main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = @include '../../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}

require_once DOL_DOCUMENT_ROOT . '/core/lib/security.lib.php';
require_once './lib/kreataxmatch.lib.php';
require_once './class/KreaTaxMatchMatcher.class.php';
require_once './class/KreaTaxMatchService.class.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('main', 'other', 'suppliers', 'companies', 'kreatax@kreatax', 'kreataxmatch@kreatax', 'bills', 'banks'));

if (!isModEnabled('kreatax')) {
	accessforbidden();
}
if (!getDolGlobalInt('KREATAXMATCH_ENABLED', 1)) {
	accessforbidden($langs->trans('KreaTaxMatchDisabled'));
}
if (!$user->hasRight('kreatax', 'match', 'read')) {
	accessforbidden();
}

$isBankReconciliationReport = defined('KREATAX_BANK_RECONCILIATION_REPORT') && KREATAX_BANK_RECONCILIATION_REPORT === true;
$reportPage = $isBankReconciliationReport ? '/custom/kreatax/bankreconciliation.php' : '/custom/kreatax/match.php';
$reportLeftmenu = $isBankReconciliationReport ? 'kreataxbankreport' : 'kreataxmatch';
$reportTitleKey = $isBankReconciliationReport ? 'KreaTaxMatchBankReportTitle' : 'KreaTaxMatchDashboardTitle';

// ---------------------------------------------------------------------------
// Request parameters
// ---------------------------------------------------------------------------
$action   = GETPOST('action',   'aZ09');
$mainmenu = GETPOST('mainmenu', 'aZ09');
$leftmenu = GETPOST('leftmenu', 'aZ09');
if ($isBankReconciliationReport) {
	$reportLeftmenu = $mainmenu === 'bank' ? 'kreataxbankreport_bank' : 'kreataxbankreport';
	$leftmenu = $reportLeftmenu;
}

// Date range — fundamental navigation parameter, not a text-search filter
$dateStart = GETPOST('date_start', 'alphanohtml');
$dateEnd   = GETPOST('date_end',   'alphanohtml');
if ($dateStart === '') {
	$dateStart = '';
}
if ($dateEnd === '') {
	$dateEnd = '';
}

// Sorting — Dolibarr list-framework convention (same as /compta/facture/list.php)
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = strtoupper((string) GETPOST('sortorder', 'aZ09comma'));
if (!$sortfield) {
	$sortfield = 'at_date';
}
if (!in_array($sortorder, array('ASC', 'DESC'), true)) {
	$sortorder = 'DESC';
}

// Pagination
$requestPage = GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1) : GETPOSTINT('page');
$page = max(0, (int) $requestPage);
$limit = (int) GETPOST('limit', 'int');
if ($limit <= 0) {
	$limit = (int) $conf->liste_limit;
}
if ($limit <= 0) {
	$limit = 25;
}

// Search filters — Dolibarr search_ naming convention
$searchStatus   = trim((string) GETPOST('search_status',   'aZ09'));
$searchSupplier = trim((string) GETPOST('search_supplier', 'restricthtml'));
$searchVat      = trim((string) GETPOST('search_vat',      'alphanohtml'));
$searchRef      = trim((string) GETPOST('search_ref',      'restricthtml'));
$searchAmount   = trim((string) GETPOST('search_amount',   'restricthtml'));
$searchDolRef   = trim((string) GETPOST('search_dol_ref',  'restricthtml'));
$searchNote     = trim((string) GETPOST('search_note',     'restricthtml'));

if (!in_array($searchStatus, array('all', 'matched', 'manual', 'missing', 'discrepancy'), true)) {
	$searchStatus = 'all';
}

// Bank report filters exist only behind the server-defined report flag.
$searchBankStatus  = 'all';
$searchBankAccount = 0;
$searchSent        = 'all';
$searchView        = 'all';
if ($isBankReconciliationReport) {
	$searchBankStatus  = trim((string) GETPOST('search_bank_status', 'aZ09'));
	$searchBankAccount = max(0, GETPOSTINT('search_bank_account'));
	$searchSent        = trim((string) GETPOST('search_sent', 'aZ09'));
	$searchView        = trim((string) GETPOST('search_view', 'aZ09'));
}
if (!in_array($searchBankStatus, array('all', 'has_reconciled'), true) && !array_key_exists($searchBankStatus, kreataxmatchBankStatuses())) {
	$searchBankStatus = 'all';
}
if (!in_array($searchSent, array('all', 'yes', 'no'), true)) {
	$searchSent = 'all';
}
if (!in_array($searchView, array('all', 'attention', 'awaiting', 'reconciled'), true)) {
	$searchView = 'all';
}

// Remove-filter / new-search resets to page 0
if (GETPOST('button_removefilter_x', 'alpha') !== '' || GETPOST('button_removefilter', 'alpha') !== '' || GETPOST('removefilter', 'alpha') !== '') {
	if (!$isBankReconciliationReport) {
		$searchStatus = 'all';
		$searchView = 'all';
	}
	$searchSupplier = '';
	$searchVat      = '';
	$searchRef      = '';
	$searchAmount   = '';
	$searchDolRef   = '';
	$searchNote     = '';
	$searchBankStatus  = 'all';
	$searchBankAccount = 0;
	$searchSent        = 'all';
	$page           = 0;
}
if (GETPOST('button_search_x', 'alpha') !== '' || GETPOST('button_search', 'alpha') !== '') {
	$page = 0;
}

// ---------------------------------------------------------------------------
// $param — appended to every pager / sort link.
// sortfield/sortorder are passed as separate arguments to print_barre_liste
// and print_liste_field_titre; the framework builds them into each link URL.
// ---------------------------------------------------------------------------
$param  = '&mainmenu=' . urlencode($mainmenu !== '' ? $mainmenu : 'billing');
$param .= '&leftmenu=' . urlencode($leftmenu !== '' ? $leftmenu : 'kreataxmatch');
$param .= '&action=view';
$param .= '&date_start=' . urlencode($dateStart);
$param .= '&date_end='   . urlencode($dateEnd);
if ($limit > 0 && $limit !== (int) $conf->liste_limit) {
	$param .= '&limit=' . ((int) $limit);
}
if ($searchStatus !== 'all') {
	$param .= '&search_status='   . urlencode($searchStatus);
}
if ($searchSupplier !== '') {
	$param .= '&search_supplier=' . urlencode($searchSupplier);
}
if ($searchVat !== '') {
	$param .= '&search_vat='      . urlencode($searchVat);
}
if ($searchRef !== '') {
	$param .= '&search_ref='      . urlencode($searchRef);
}
if ($searchAmount !== '') {
	$param .= '&search_amount='   . urlencode($searchAmount);
}
if ($searchDolRef !== '') {
	$param .= '&search_dol_ref='  . urlencode($searchDolRef);
}
if ($searchNote !== '') {
	$param .= '&search_note='     . urlencode($searchNote);
}
if ($searchBankStatus !== 'all') {
	$param .= '&search_bank_status='  . urlencode($searchBankStatus);
}
if ($searchBankAccount > 0) {
	$param .= '&search_bank_account=' . ((int) $searchBankAccount);
}
if ($searchSent !== 'all') {
	$param .= '&search_sent='         . urlencode($searchSent);
}
if ($searchView !== 'all') {
	$param .= '&search_view='         . urlencode($searchView);
}

// The separate report accepts consultation and export only, even for writers.
if ($isBankReconciliationReport && !in_array($action, array('', 'view', 'export_csv'), true)) {
	accessforbidden();
}

$service  = new KreaTaxMatchService($db, $isBankReconciliationReport);
$matcher  = new KreaTaxMatchMatcher();
$canWrite = !$isBankReconciliationReport && $user->hasRight('kreatax', 'match', 'write');
$showAccountingColumn = (getDolGlobalInt('KREATAXMATCH_ENABLE_ACCOUNTING_COLUMN', 1) > 0);
$canReadBankSupplierInvoices = getDolGlobalString('MAIN_USE_NEW_SUPPLIERMOD')
	? $user->hasRight('supplier_invoice', 'lire') : $user->hasRight('fournisseur', 'facture', 'lire');
$showBankReconciliationColumns = $isBankReconciliationReport && !empty($user->id) && empty($user->socid)
	&& $canReadBankSupplierInvoices
	&& $user->hasRight('banque', 'lire');
if ($isBankReconciliationReport && !$showBankReconciliationColumns) {
	accessforbidden();
}
$isAjaxRequest = (GETPOST('ajax', 'aZ09') === '1');

// ---------------------------------------------------------------------------
// Helper: build redirect URL preserving full list state (filter + sort + page)
// ---------------------------------------------------------------------------
$buildRedirectUrl = static function ($pageNum, array $overrides = array(), $urlAction = 'view') use ($reportPage, $mainmenu, $leftmenu, $dateStart, $dateEnd, $limit, $conf, $sortfield, $sortorder, $searchStatus, $searchSupplier, $searchVat, $searchRef, $searchAmount, $searchDolRef, $searchNote, $searchBankStatus, $searchBankAccount, $searchSent, $searchView) {
	$url  = dol_buildpath($reportPage, 1);
	$url .= '?mainmenu='  . urlencode($mainmenu !== '' ? $mainmenu : 'billing');
	$url .= '&leftmenu='  . urlencode($leftmenu !== '' ? $leftmenu : 'kreataxmatch');
	$url .= '&action='    . urlencode($urlAction);
	$url .= '&date_start=' . urlencode($dateStart);
	$url .= '&date_end='   . urlencode($dateEnd);
	$url .= '&page='       . ((int) $pageNum);
	if ($limit > 0 && $limit !== (int) $conf->liste_limit) {
		$url .= '&limit=' . ((int) $limit);
	}
	$url .= '&sortfield=' . urlencode($sortfield);
	$url .= '&sortorder=' . urlencode($sortorder);
	$state = array_merge(array(
		'search_status'       => $searchStatus,
		'search_supplier'     => $searchSupplier,
		'search_vat'          => $searchVat,
		'search_ref'          => $searchRef,
		'search_amount'       => $searchAmount,
		'search_dol_ref'      => $searchDolRef,
		'search_note'         => $searchNote,
		'search_bank_status'  => $searchBankStatus,
		'search_bank_account' => $searchBankAccount,
		'search_sent'         => $searchSent,
		'search_view'         => $searchView,
	), $overrides);
	$defaults = array('search_status' => 'all', 'search_bank_status' => 'all', 'search_bank_account' => '0', 'search_sent' => 'all', 'search_view' => 'all');
	foreach ($state as $key => $value) {
		if ((string) $value !== (isset($defaults[$key]) ? $defaults[$key] : '')) {
			$url .= '&' . $key . '=' . urlencode((string) $value);
		}
	}
	return $url;
};

// Bank list state carried by inline POST forms so redirects keep the same view.
$bankStateInputs = '';
if ($isBankReconciliationReport) {
	foreach (array('search_bank_status' => $searchBankStatus, 'search_bank_account' => (int) $searchBankAccount, 'search_sent' => $searchSent, 'search_view' => $searchView) as $stateName => $stateValue) {
		$bankStateInputs .= '<input type="hidden" name="' . $stateName . '" value="' . dol_escape_htmltag((string) $stateValue) . '">';
	}
}

$respondJson = static function (array $payload, $statusCode = 200) {
	if (!headers_sent()) {
		http_response_code((int) $statusCode);
		header('Content-Type: application/json; charset=UTF-8');
		header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
	}

	$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	if ($json === false) {
		$json = '{"success":false,"error":"JSON encoding error."}';
	}

	print $json;
	exit;
};

// ---------------------------------------------------------------------------
// POST actions
// ---------------------------------------------------------------------------
if ($action === 'save_manual_match') {
	if (!$canWrite) {
		accessforbidden();
	}
	if (!kreataxmatchIsTokenValid()) {
		accessforbidden('Invalid CSRF token');
	}

	$documentRowId = (int) GETPOST('document_rowid', 'int');
	$invoiceRowId  = (int) GETPOST('invoice_rowid',  'int');
	$manualNote    = trim((string) GETPOST('manual_note', 'restricthtml'));

	try {
		$service->saveManualMatch($documentRowId, $invoiceRowId, (int) $user->id, $manualNote);
		setEventMessages($langs->trans('KreaTaxMatchManualMatchSaved'), null, 'mesgs');
	} catch (Exception $e) {
		dol_syslog('KreaTaxMatch save manual match error: ' . $e->getMessage(), LOG_ERR);
		setEventMessages($e->getMessage(), null, 'errors');
	}

	header('Location: ' . $buildRedirectUrl($page));
	exit;
}

if ($action === 'save_manual_note') {
	if (!$canWrite) {
		accessforbidden();
	}
	if (!kreataxmatchIsTokenValid()) {
		accessforbidden('Invalid CSRF token');
	}

	$documentRowId = (int) GETPOST('document_rowid', 'int');
	$manualNote    = trim((string) GETPOST('manual_note', 'restricthtml'));

	try {
		$service->saveDocumentNote($documentRowId, $manualNote, (int) $user->id);
		setEventMessages($langs->trans('KreaTaxMatchManualNoteSaved'), null, 'mesgs');
	} catch (Exception $e) {
		dol_syslog('KreaTaxMatch save document note error: ' . $e->getMessage(), LOG_ERR);
		setEventMessages($e->getMessage(), null, 'errors');
	}

	header('Location: ' . $buildRedirectUrl($page));
	exit;
}

if ($action === 'save_document_sent_to_accountant') {
	if (!$canWrite) {
		if ($isAjaxRequest) {
			$respondJson(array('success' => false, 'error' => $langs->trans('ErrorForbidden')), 403);
		}
		accessforbidden();
	}
	if (!$showAccountingColumn) {
		if ($isAjaxRequest) {
			$respondJson(array('success' => false, 'error' => $langs->trans('ErrorForbidden')), 403);
		}
		accessforbidden();
	}
	if (!kreataxmatchIsTokenValid()) {
		if ($isAjaxRequest) {
			$respondJson(array('success' => false, 'error' => 'Invalid CSRF token'), 403);
		}
		accessforbidden('Invalid CSRF token');
	}

	$documentRowId = (int) GETPOST('document_rowid', 'int');
	$sentToAccountant = GETPOSTINT('sent_to_accountant') ? 1 : 0;

	try {
		$service->saveDocumentSentToAccountant($documentRowId, $sentToAccountant);
		if ($isAjaxRequest) {
			$respondJson(array(
				'success' => true,
				'sent_to_accountant' => $sentToAccountant,
				'message' => $langs->trans('KreaTaxMatchSentToAccountantSaved'),
			));
		}
		setEventMessages($langs->trans('KreaTaxMatchSentToAccountantSaved'), null, 'mesgs');
	} catch (Exception $e) {
		dol_syslog('KreaTaxMatch save accountant-delivery flag error: ' . $e->getMessage(), LOG_ERR);
		if ($isAjaxRequest) {
			$respondJson(array('success' => false, 'error' => $e->getMessage()), 500);
		}
		setEventMessages($e->getMessage(), null, 'errors');
	}

	header('Location: ' . $buildRedirectUrl($page));
	exit;
}

if ($action === 'delete_manual_match') {
	if (!$canWrite) {
		accessforbidden();
	}
	if (!kreataxmatchIsTokenValid()) {
		accessforbidden('Invalid CSRF token');
	}

	$documentRowId = (int) GETPOST('document_rowid', 'int');

	try {
		$service->deleteManualMatch($documentRowId);
		setEventMessages($langs->trans('KreaTaxMatchManualMatchDeleted'), null, 'mesgs');
	} catch (Exception $e) {
		dol_syslog('KreaTaxMatch delete manual match error: ' . $e->getMessage(), LOG_ERR);
		setEventMessages($e->getMessage(), null, 'errors');
	}

	header('Location: ' . $buildRedirectUrl($page));
	exit;
}

if ($action === '') {
	$action = 'view';
}
if ($action === 'export_csv' && !$isBankReconciliationReport) {
	$action = 'view';
}

// ---------------------------------------------------------------------------
// Fetch + match data
// ---------------------------------------------------------------------------
$matchResult           = null;
$documentsCount        = 0;
$invoiceCount          = 0;
$invoiceOptionByInvoiceId  = array();
$invoiceOptionsByPrimaryKey = array();
$invoiceOptionsByVat        = array();

if ($action === 'view' || $action === 'export_csv') {
	try {
		$dolibarrInvoices  = $service->fetchDolibarrSupplierInvoices($dateStart, $dateEnd);
		$storedAtDocuments = $service->fetchStoredAtDocuments($dateStart, $dateEnd);
		$invoiceCount      = count($dolibarrInvoices);
		$documentsCount    = count($storedAtDocuments);

		foreach ($dolibarrInvoices as $invoiceRow) {
			if (!is_array($invoiceRow) || empty($invoiceRow['rowid'])) {
				continue;
			}

			$invoiceRowId = (int) $invoiceRow['rowid'];
			$resolvedRef = $matcher->resolveDolibarrInvoiceReference($invoiceRow);
			$displaySupplierRef = $matcher->normalizeReference(isset($invoiceRow['ref_supplier']) ? $invoiceRow['ref_supplier'] : '');
			$labelParts = array();
			if ($displaySupplierRef !== '') {
				$labelParts[] = $displaySupplierRef;
			}
			$labelParts[] = !empty($invoiceRow['invoice_date']) ? (string) $invoiceRow['invoice_date'] : '-';
			$optionLabel = implode(' | ', $labelParts);
			$optionLabel .= ' | ' . (isset($invoiceRow['total_ttc']) ? price((float) $invoiceRow['total_ttc']) : '-');
			if (!empty($invoiceRow['supplier_name'])) {
				$optionLabel .= ' | ' . (string) $invoiceRow['supplier_name'];
			}
			$invoiceOptionByInvoiceId[$invoiceRowId] = $optionLabel;

			$vat = $matcher->normalizeVat(isset($invoiceRow['supplier_vat']) ? $invoiceRow['supplier_vat'] : '');
			$ref = $resolvedRef;
			if ($vat !== '' && $ref !== '') {
				$primaryKey = $vat . '|' . $ref;
				if (!isset($invoiceOptionsByPrimaryKey[$primaryKey])) {
					$invoiceOptionsByPrimaryKey[$primaryKey] = array();
				}
				$invoiceOptionsByPrimaryKey[$primaryKey][$invoiceRowId] = $optionLabel;
			}
			if ($vat !== '') {
				if (!isset($invoiceOptionsByVat[$vat])) {
					$invoiceOptionsByVat[$vat] = array();
				}
				$invoiceOptionsByVat[$vat][$invoiceRowId] = $optionLabel;
			}
		}

		$documentRowIds = array();
		foreach ($storedAtDocuments as $rawDocument) {
			if (!is_array($rawDocument)) {
				continue;
			}

			$normalizedAt  = $matcher->normalizeAtDocument($rawDocument);
			if (!empty($normalizedAt['stored_rowid'])) {
				$documentRowIds[] = (int) $normalizedAt['stored_rowid'];
			}
		}
		$manualMatchesByDocument = $service->getManualMatchesIndexed($documentRowIds);
		$matchResult = $matcher->match($storedAtDocuments, $dolibarrInvoices);
		$matchResult = $service->applyManualMatchesToResult($matchResult, $manualMatchesByDocument);
	} catch (Exception $e) {
		dol_syslog('KreaTaxMatch match page error: ' . $e->getMessage(), LOG_ERR);
		setEventMessages($e->getMessage(), null, 'errors');
	}
}

// ---------------------------------------------------------------------------
// List computation
// ---------------------------------------------------------------------------
$listReady = false;
$bankProjectionFailed = false;
if ($matchResult !== null && is_array($matchResult)) {
	$stats = isset($matchResult['stats']) && is_array($matchResult['stats']) ? $matchResult['stats'] : array();
	$rows  = isset($matchResult['rows'])  && is_array($matchResult['rows'])  ? $matchResult['rows']  : array();
	$statusLabels = array(
		'matched' => $langs->trans('KreaTaxMatchStatusMatched'),
		'manual' => $langs->trans('KreaTaxMatchStatusManual'),
		'missing' => $langs->trans('KreaTaxMatchStatusMissingInDolibarr'),
		'discrepancy' => $langs->trans('KreaTaxMatchStatusDiscrepancy'),
	);

	// -----------------------------------------------------------------------
	// In-memory filter
	// -----------------------------------------------------------------------
	$searchAmountNumeric = null;
	$searchAmountComparable = '';
	if ($searchAmount !== '') {
		$parsedAmount = function_exists('price2num') ? price2num($searchAmount, 'MT') : str_replace(',', '.', $searchAmount);
		if ($parsedAmount !== '' && is_numeric((string) $parsedAmount)) {
			$searchAmountNumeric = (float) $parsedAmount;
		} else {
			$searchAmountComparable = strtoupper($searchAmount);
		}
	}

	$filteredRows = array();
	foreach ($rows as $row) {
		$status = isset($row['status'])            ? (string) $row['status']            : 'discrepancy';
		$at     = (isset($row['at'])     && is_array($row['at']))     ? $row['at']     : array();
		$dol    = (isset($row['dolibarr']) && is_array($row['dolibarr'])) ? $row['dolibarr'] : array();
		$note   = isset($row['manual_match_note']) ? (string) $row['manual_match_note'] : '';
		$reason = isset($row['reason'])             ? (string) $row['reason']            : '';
		if ($reason !== '') {
			$t = $langs->trans($reason);
			if ($t !== $reason) {
				$reason = $t;
			}
		}

		if ($searchStatus !== 'all' && $status !== $searchStatus) {
			continue;
		}
		if ($searchSupplier !== '') {
			$hay = strtoupper(trim(
				(string) (isset($dol['supplier_name']) ? $dol['supplier_name'] : '') . ' ' .
				(string) (isset($at['supplier_name'])  ? $at['supplier_name']  : '')
			));
			if (strpos($hay, strtoupper($searchSupplier)) === false) {
				continue;
			}
		}
		if ($searchVat !== '') {
			$hay = strtoupper(trim(
				(string) (isset($dol['supplier_vat']) ? $dol['supplier_vat'] : '') . ' ' .
				(string) (isset($at['supplier_vat'])  ? $at['supplier_vat']  : '')
			));
			if (strpos($hay, strtoupper($searchVat)) === false) {
				continue;
			}
		}
		if ($searchRef !== '') {
			$dolSearchRef = $matcher->resolveDolibarrInvoiceReference($dol);
			$hay = strtoupper(trim(
				(string) $dolSearchRef . ' ' .
				(string) (isset($at['supplier_ref'])  ? $at['supplier_ref']  : '')
			));
			if (strpos($hay, strtoupper($searchRef)) === false) {
				continue;
			}
		}
		if ($searchAmount !== '') {
			$atAmount = isset($at['total_ttc']) ? $at['total_ttc'] : null;
			if ($atAmount === null || $atAmount === '') {
				continue;
			}

			if ($searchAmountNumeric !== null) {
				if (abs(((float) $atAmount) - $searchAmountNumeric) > 0.01) {
					continue;
				}
			} else {
				$hay = strtoupper(trim(sprintf('%.2F', (float) $atAmount) . ' ' . price((float) $atAmount)));
				if ($searchAmountComparable === '' || strpos($hay, $searchAmountComparable) === false) {
					continue;
				}
			}
		}
		if ($searchDolRef !== '') {
			$hay = strtoupper(trim(
				(string) (isset($dol['ref']) ? $dol['ref'] : '') . ' ' .
				(string) $matcher->resolveDolibarrInvoiceReference($dol)
			));
			if (strpos($hay, strtoupper($searchDolRef)) === false) {
				continue;
			}
		}
		if ($searchNote !== '') {
			$hay = strtoupper(trim($note));
			if (strpos($hay, strtoupper($searchNote)) === false) {
				continue;
			}
		}

		$filteredRows[] = $row;
	}
	$rows = $filteredRows;

	// -----------------------------------------------------------------------
	// Bank report: native evidence for every searched invoice, so bank
	// filters, views, totals and sorting cover the complete result set.
	// -----------------------------------------------------------------------
	$bankReconciliation = array();
	$bankProjectionFailed = false;
	$bankSummary = array();
	$bankViewCounts = array();
	$bankAccountOptions = array();
	if ($showBankReconciliationColumns) {
		$searchedInvoiceIds = array();
		foreach ($rows as $searchedRow) {
			if (!empty($searchedRow['dolibarr']['rowid'])) {
				$searchedInvoiceIds[] = (int) $searchedRow['dolibarr']['rowid'];
			}
		}
		try {
			$bankReconciliation = $service->fetchSupplierInvoiceBankReconciliation($searchedInvoiceIds);
		} catch (Exception $e) {
			$bankProjectionFailed = true;
			dol_syslog('KreaTaxMatch bank reconciliation projection failed: ' . $e->getMessage(), LOG_ERR);
			setEventMessages($langs->trans('KreaTaxMatchBankReconciliationUnavailable'), null, 'errors');
		}

		$bankSummary = array(
			'reconciled_amount' => '0', 'pending_amount' => '0', 'payments' => 0, 'reconciled_payments' => 0,
			'awaiting_invoices' => 0, 'no_payment' => 0, 'no_payment_invoice_amount' => '0',
			'discrepancy' => 0, 'missing' => 0, 'missing_at_amount' => '0',
		);
		$bankViewCounts = array('attention' => 0, 'awaiting' => 0, 'reconciled' => 0, 'all' => 0);
		$summarizedInvoices = array();
		$bankFilteredRows = array();
		foreach ($rows as $row) {
			$invoiceId = !empty($row['dolibarr']['rowid']) ? (int) $row['dolibarr']['rowid'] : 0;
			$projection = null;
			if ($invoiceId > 0) {
				$projection = isset($bankReconciliation[$invoiceId]) ? $bankReconciliation[$invoiceId] : array('status' => 'unavailable');
			}
			$bankStatus = kreataxmatchBankStatusKey($projection);
			$fiscalStatus = isset($row['status']) ? (string) $row['status'] : 'discrepancy';
			$atAmount = (isset($row['at']['total_ttc']) && is_numeric($row['at']['total_ttc'])) ? $row['at']['total_ttc'] : '0';
			$row['bank'] = $projection;
			$row['bank_status'] = $bankStatus;

			if ($fiscalStatus === 'discrepancy') {
				$bankSummary['discrepancy']++;
			} elseif ($fiscalStatus === 'missing') {
				$bankSummary['missing']++;
				$bankSummary['missing_at_amount'] = kreataxmatchDecimalAdd($bankSummary['missing_at_amount'], $atAmount);
			}
			// Each invoice contributes once even when several AT documents point to it.
			if ($invoiceId > 0 && !isset($summarizedInvoices[$invoiceId])) {
				$summarizedInvoices[$invoiceId] = true;
				if ($bankStatus === 'no_payment') {
					$bankSummary['no_payment']++;
					$bankSummary['no_payment_invoice_amount'] = kreataxmatchDecimalAdd($bankSummary['no_payment_invoice_amount'], isset($row['dolibarr']['total_ttc']) ? $row['dolibarr']['total_ttc'] : '0');
				} elseif ($bankStatus !== 'unavailable') {
					$bankSummary['reconciled_amount'] = kreataxmatchDecimalAdd($bankSummary['reconciled_amount'], isset($projection['reconciled_amount']) ? $projection['reconciled_amount'] : '0');
					$bankSummary['pending_amount'] = kreataxmatchDecimalAdd($bankSummary['pending_amount'], isset($projection['pending_amount']) ? $projection['pending_amount'] : '0');
					foreach (isset($projection['payments']) ? $projection['payments'] : array() as $payment) {
						$bankSummary['payments']++;
						if (!empty($payment['reconciled'])) {
							$bankSummary['reconciled_payments']++;
						}
					}
					if ($bankStatus === 'pending' || $bankStatus === 'partial') {
						$bankSummary['awaiting_invoices']++;
					}
				}
			}

			$rowViews = array('all');
			if ($fiscalStatus === 'discrepancy' || $fiscalStatus === 'missing' || in_array($bankStatus, array('pending', 'partial', 'unavailable'), true)) {
				$rowViews[] = 'attention';
			}
			if ($bankStatus === 'pending' || $bankStatus === 'partial') {
				$rowViews[] = 'awaiting';
			}
			if ($bankStatus === 'reconciled') {
				$rowViews[] = 'reconciled';
			}
			foreach ($rowViews as $rowView) {
				$bankViewCounts[$rowView]++;
			}
			$rowAccountIds = array();
			if ($projection !== null && $bankStatus !== 'unavailable') {
				foreach (isset($projection['accounts']) ? $projection['accounts'] : array() as $account) {
					$rowAccountIds[] = (int) $account['id'];
					$bankAccountOptions[(int) $account['id']] = (string) $account['ref'];
				}
			}

			if (!in_array($searchView, $rowViews, true)) {
				continue;
			}
			if ($searchBankStatus === 'has_reconciled' && !in_array($bankStatus, array('partial', 'reconciled'), true)) {
				continue;
			}
			if (!in_array($searchBankStatus, array('all', 'has_reconciled'), true) && $bankStatus !== $searchBankStatus) {
				continue;
			}
			if ($searchBankAccount > 0 && !in_array((int) $searchBankAccount, $rowAccountIds, true)) {
				continue;
			}
			if ($showAccountingColumn && $searchSent !== 'all') {
				$rowSent = !empty($row['at']['sent_to_accountant']);
				if ($rowSent !== ($searchSent === 'yes')) {
					continue;
				}
			}
			$bankFilteredRows[] = $row;
		}
		$rows = $bankFilteredRows;
		asort($bankAccountOptions, SORT_NATURAL | SORT_FLAG_CASE);
	}

	// -----------------------------------------------------------------------
	// In-memory sort — mirrors the ORDER BY clause in a standard DB list page
	// -----------------------------------------------------------------------
	$sortKeyMap = array(
		'status'         => array('root' => 'status',            'sub' => null),
		'at_document_id' => array('root' => 'at',                'sub' => 'at_document_id'),
		'supplier_name'  => array('root' => 'at',                'sub' => 'supplier_name'),
		'supplier_vat'   => array('root' => 'at',                'sub' => 'supplier_vat'),
		'at_ref'         => array('root' => 'at',                'sub' => 'supplier_ref'),
		'at_date'        => array('root' => 'at',                'sub' => 'invoice_date'),
		'at_amount'      => array('root' => 'at',                'sub' => 'total_ttc'),
		'dol_ref'        => array('root' => 'dolibarr',          'sub' => 'ref'),
		'note'           => array('root' => 'manual_match_note', 'sub' => null),
	);
	if ($showBankReconciliationColumns) {
		$sortKeyMap['bank_status'] = array('root' => 'bank_status', 'sub' => null, 'rank' => true);
	}
	$activeSortEntry = isset($sortKeyMap[$sortfield]) ? $sortKeyMap[$sortfield] : $sortKeyMap['at_date'];
	$isDesc          = ($sortorder === 'DESC');
	$bankStatusRanks = kreataxmatchBankStatuses();

	usort($rows, static function ($a, $b) use ($activeSortEntry, $isDesc, $bankStatusRanks) {
		if (!empty($activeSortEntry['rank'])) {
			$rankA = isset($a['bank_status'], $bankStatusRanks[$a['bank_status']]) ? $bankStatusRanks[$a['bank_status']][2] : 99;
			$rankB = isset($b['bank_status'], $bankStatusRanks[$b['bank_status']]) ? $bankStatusRanks[$b['bank_status']][2] : 99;
			if ($rankA !== $rankB) {
				return $isDesc ? ($rankB <=> $rankA) : ($rankA <=> $rankB);
			}
			$dateA = isset($a['at']['invoice_date']) ? (string) $a['at']['invoice_date'] : '';
			$dateB = isset($b['at']['invoice_date']) ? (string) $b['at']['invoice_date'] : '';
			return strcmp($dateB, $dateA);
		}
		$get = static function ($row, $entry) {
			$root = $entry['root'];
			$sub  = $entry['sub'];
			if ($sub === null) {
				return isset($row[$root]) ? (string) $row[$root] : '';
			}
			$parent = (isset($row[$root]) && is_array($row[$root])) ? $row[$root] : array();
			return isset($parent[$sub]) ? (string) $parent[$sub] : '';
		};
		$cmp = strnatcasecmp($get($a, $activeSortEntry), $get($b, $activeSortEntry));
		return $isDesc ? -$cmp : $cmp;
	});

	// -----------------------------------------------------------------------
	// Post-filter stats
	// -----------------------------------------------------------------------
	$stats = array('total' => 0, 'matched' => 0, 'manual' => 0, 'missing' => 0, 'discrepancy' => 0);
	foreach ($rows as $fr) {
		$fs = isset($fr['status']) ? (string) $fr['status'] : 'discrepancy';
		if (!isset($stats[$fs])) {
			$fs = 'discrepancy';
		}
		$stats['total']++;
		$stats[$fs]++;
	}

	// -----------------------------------------------------------------------
	// Pagination
	// -----------------------------------------------------------------------
	$totalRows = count($rows);
	if ($totalRows > 0) {
		$maxPage = (int) floor(($totalRows - 1) / $limit);
		if ($page > $maxPage) {
			$page = $maxPage;
		}
	}
	$offset      = $page * $limit;
	$rowsVisible = array_slice($rows, $offset, $limit);
	// Dolibarr pager shows next arrow when $num > $limit
	$numRows = min($totalRows - $offset, $limit + 1);
	if ($numRows < 0) {
		$numRows = 0;
	}
	$listReady = true;
}

// ---------------------------------------------------------------------------
// CSV export of the complete filtered and sorted bank report (read-only)
// ---------------------------------------------------------------------------
if ($action === 'export_csv') {
	if (!kreataxmatchIsTokenValid()) {
		accessforbidden('Invalid CSRF token');
	}
	if (!$listReady || $bankProjectionFailed) {
		header('Location: ' . $buildRedirectUrl($page));
		exit;
	}
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="kreatax_bank_report_' . dol_print_date(dol_now(), '%Y%m%d%H%M') . '.csv"');
	header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
	$csvOutput = fopen('php://output', 'w');
	fwrite($csvOutput, "\xEF\xBB\xBF");
	foreach (kreataxmatchBankReportCsvLines($rows, $statusLabels, $showAccountingColumn, $conf->currency, $langs->transnoentitiesnoconv('SeparatorDecimal')) as $csvLine) {
		fputcsv($csvOutput, array_map('kreataxmatchCsvValue', $csvLine), ';', '"', '');
	}
	fclose($csvOutput);
	$db->close();
	exit;
}

// ---------------------------------------------------------------------------
// View
// ---------------------------------------------------------------------------
$title = $langs->trans($reportTitleKey);
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-kreatax page-dashboard bodyforlist' . ($isBankReconciliationReport ? ' classforhorizontalscrolloftabs krea-bank-report' : ''));

print '<style>
.mod-kreatax.page-dashboard tr.liste_titre th,
.mod-kreatax.page-dashboard tr.liste_titre td,
.mod-kreatax.page-dashboard tr.liste_titre_filter td {
	background-color: #F1F1F1 !important;
}
.mod-kreatax.page-dashboard .krea-inline-icon-btn {
	border: 0;
	background: transparent;
	box-shadow: none;
	padding: 2px 4px;
	margin: 0;
	min-width: 0;
	color: #555;
	cursor: pointer;
}
.mod-kreatax.page-dashboard .krea-inline-icon-btn:hover,
.mod-kreatax.page-dashboard .krea-inline-icon-btn:focus {
	color: #1f3c88;
	outline: none;
}
.mod-kreatax.page-dashboard .krea-inline-icon-btn.krea-danger:hover,
.mod-kreatax.page-dashboard .krea-inline-icon-btn.krea-danger:focus {
	color: #c92a2a;
}
.mod-kreatax.page-dashboard .krea-note-cell {
	min-width: 0;
}
.mod-kreatax.page-dashboard .krea-note-view {
	display: flex;
	align-items: center;
	gap: 6px;
}
.mod-kreatax.page-dashboard .krea-note-text {
	flex: 1 1 auto;
	min-width: 0;
}
.mod-kreatax.page-dashboard .krea-note-edit-form {
	display: none;
	align-items: center;
	gap: 4px;
	margin: 0;
}
.mod-kreatax.page-dashboard .krea-note-edit-form .flat {
	flex: 1 1 auto;
	min-width: 120px;
}
.mod-kreatax.page-dashboard .krea-action-cell {
	white-space: nowrap;
	width: auto;
	min-width: 0;
	max-width: none;
	overflow: hidden;
}
.mod-kreatax.page-dashboard .krea-action-row {
	display: flex;
	flex-direction: row;
	align-items: center;
	gap: 4px;
	width: 100%;
	max-width: 100%;
	min-width: 0;
}
.mod-kreatax.page-dashboard .krea-action-form,
.mod-kreatax.page-dashboard .krea-action-delete-form {
	margin: 0;
}
.mod-kreatax.page-dashboard .krea-action-form {
	display: flex;
	flex-direction: row;
	align-items: center;
	gap: 4px;
	flex: 1 1 0;
	min-width: 0;
	max-width: 100%;
}
.mod-kreatax.page-dashboard .krea-action-delete-form {
	flex: 0 0 auto;
	display: flex;
	align-items: center;
}
.mod-kreatax.page-dashboard .krea-action-form .krea-manual-match-select,
.mod-kreatax.page-dashboard .krea-action-form .select2-container.krea-manual-match-select2 {
	flex: 1 1 0;
	min-width: 0;
	max-width: none;
}
.mod-kreatax.page-dashboard .krea-manual-match-select {
	width: 100%;
	min-width: 0;
	max-width: none;
}
.mod-kreatax.page-dashboard .select2-container.krea-manual-match-select2 {
	width: auto !important;
	min-width: 0;
	max-width: none;
}
.mod-kreatax.page-dashboard .krea-note-filter-tools {
	display: flex;
	justify-content: flex-end;
	align-items: center;
	gap: 4px;
	flex: 0 0 auto;
	width: auto;
}
.mod-kreatax.page-dashboard .krea-note-filter-cell {
	padding-right: 8px;
}
.mod-kreatax.page-dashboard .krea-note-filter-wrap {
	display: flex;
	align-items: center;
	gap: 4px;
	width: 100%;
}
.mod-kreatax.page-dashboard .krea-note-filter-wrap .flat {
	flex: 1 1 auto;
	min-width: 0;
}
.mod-kreatax.page-dashboard td.krea-note-cell .opacitymedium {
	display: inline-block;
	min-height: 1.2em;
}
.mod-kreatax.page-dashboard .krea-sent-cell {
	width: auto;
	min-width: 0;
	text-align: center;
	white-space: nowrap;
}
.mod-kreatax.page-dashboard .krea-match-table {
	width: 100%;
	min-width: 1550px;
	table-layout: fixed;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-status {
	width: 7%;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-at-id {
	width: 9%;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-supplier {
	width: 12%;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-vat {
	width: 7%;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-supplier-ref {
	width: 11%;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-date {
	width: 9%;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-amount {
	width: 7%;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-invoice {
	width: 8%;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-action {
	width: 14%;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-sent {
	width: 6%;
}
.mod-kreatax.page-dashboard .krea-match-table col.krea-col-note {
	width: 10%;
}
.mod-kreatax.page-dashboard .krea-match-table.krea-with-bank-reconciliation {
	min-width: 1500px;
}
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-toggle {
	width: 2.5%;
}
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-status,
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-date,
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-amount,
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-note {
	width: 7%;
}
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-at-doc,
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-bank-evidence,
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-action {
	width: 11%;
}
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-supplier,
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-bank-status {
	width: 12%;
}
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-invoice {
	width: 8%;
}
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation col.krea-col-sent {
	width: 4.5%;
}
.mod-kreatax.page-dashboard .krea-with-bank-reconciliation td {
	vertical-align: top;
}
.mod-kreatax.page-dashboard .krea-bank-cell {
	overflow-wrap: anywhere;
	background-color: rgba(31, 78, 140, .03);
}
.mod-kreatax.page-dashboard .krea-bank-cell .badge {
	white-space: normal;
}
.mod-kreatax.page-dashboard table.krea-match-table th.krea-bank-heading {
	white-space: normal;
	overflow: visible;
	max-width: none;
	text-overflow: clip;
}
.mod-kreatax.page-dashboard .krea-bank-progress {
	display: flex;
	height: 6px;
	margin: 6px 0 4px;
	border-radius: 3px;
	background: #fde3cf;
	overflow: hidden;
}
.mod-kreatax.page-dashboard .krea-bank-progress span {
	display: block;
	background: #2b8a3e;
}
.mod-kreatax.page-dashboard .krea-bank-overview .krea-bank-progress {
	flex: 1 1 260px;
	height: 10px;
	margin: 0;
	border-radius: 5px;
}
.mod-kreatax.page-dashboard .krea-bank-amounts {
	display: flex;
	flex-wrap: wrap;
	column-gap: 8px;
	font-size: .92em;
}
.mod-kreatax.page-dashboard .krea-bank-pending {
	color: #9c3608;
	font-weight: 600;
}
.mod-kreatax.page-dashboard .krea-summary-cards {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
	gap: 10px;
	margin: 10px 0;
}
.mod-kreatax.page-dashboard a.krea-summary-card {
	display: flex;
	flex-direction: column;
	gap: 4px;
	padding: 12px 14px;
	border: 1px solid #dee2e6;
	border-radius: 6px;
	background: #fff;
	color: inherit;
	text-decoration: none;
}
.mod-kreatax.page-dashboard a.krea-summary-card:hover,
.mod-kreatax.page-dashboard a.krea-summary-card:focus {
	border-color: #1f4e8c;
}
.mod-kreatax.page-dashboard a.krea-summary-card.krea-active {
	border: 2px solid #1f4e8c;
	padding: 11px 13px;
}
.mod-kreatax.page-dashboard .krea-summary-value {
	font-size: 1.6em;
	font-weight: 600;
	font-variant-numeric: tabular-nums;
}
.mod-kreatax.page-dashboard .krea-summary-dot {
	display: inline-block;
	width: 8px;
	height: 8px;
	margin-right: 6px;
	border-radius: 50%;
}
.mod-kreatax.page-dashboard .krea-bank-overview {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px 16px;
	padding: 10px 14px;
	margin-bottom: 10px;
	border: 1px solid #dee2e6;
	border-radius: 6px;
	background: #fff;
}
.mod-kreatax.page-dashboard .krea-view-tabs {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
	margin-bottom: 8px;
	border-bottom: 1px solid #dee2e6;
}
.mod-kreatax.page-dashboard a.krea-view-tab {
	padding: 10px 14px;
	margin-bottom: -1px;
	border-bottom: 2px solid transparent;
	color: #555;
	text-decoration: none;
}
.mod-kreatax.page-dashboard a.krea-view-tab.krea-active {
	border-bottom-color: #1f4e8c;
	color: #1f4e8c;
	font-weight: 600;
}
.mod-kreatax.page-dashboard .krea-bank-filter-stack {
	display: flex;
	flex-direction: column;
	gap: 4px;
}
.mod-kreatax.page-dashboard tr.krea-bank-detail-row > td {
	padding: 4px 12px 12px 40px;
	background: #f7f9fc;
}
.mod-kreatax.page-dashboard table.krea-bank-payments {
	margin-bottom: 4px;
}
.mod-kreatax.page-dashboard .krea-bank-toggle .fas {
	width: 12px;
}
.mod-kreatax.page-dashboard .krea-at-id-cell {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}
.mod-kreatax.page-dashboard .krea-supplier-ref-cell {
	overflow-wrap: anywhere;
	word-break: break-word;
}
.mod-kreatax.page-dashboard .krea-match-table tr.liste_titre_filter > td > input.flat,
.mod-kreatax.page-dashboard .krea-match-table tr.liste_titre_filter > td > select.flat,
.mod-kreatax.page-dashboard .krea-date-filter input.flat {
	box-sizing: border-box;
	width: 100%;
	min-width: 0;
	max-width: none;
}
.mod-kreatax.page-dashboard .krea-date-filter {
	display: flex;
	flex-direction: column;
	gap: 4px;
	width: 100%;
}
.mod-kreatax.page-dashboard .krea-sent-form {
	margin: 0;
	display: flex;
	align-items: center;
	justify-content: center;
}
.mod-kreatax.page-dashboard .krea-sent-form.krea-is-saving {
	opacity: .55;
}
.mod-kreatax.page-dashboard .krea-sent-form.krea-save-ok {
	animation: krea-sent-save-flash .7s ease-out;
}
.mod-kreatax.page-dashboard .krea-sent-checkbox {
	cursor: pointer;
}
@keyframes krea-sent-save-flash {
	0% {
		background-color: rgba(47, 158, 68, .22);
	}
	100% {
		background-color: transparent;
	}
}
</style>' . "\n";

if ($showBankReconciliationColumns) {
	print '<style>
.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-list { width: 0; min-width: 100%; overflow-x: auto; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-summary { margin: 8px 0 12px; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-summary > summary { cursor: pointer; width: fit-content; padding: 5px 0; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-summary > summary:focus-visible,
.mod-kreatax.page-dashboard.krea-bank-report .krea-fiscal-tabs a:focus-visible { outline: 2px solid #28613e; outline-offset: 2px; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-summary .krea-source-counts { margin: 8px 0; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-controls { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 20px; margin: 10px 0; min-width: 0; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-fiscal-tabs { display: flex; gap: 0; width: fit-content; border: 1px solid #ccd7df; border-radius: 6px; overflow-x: auto; max-width: 100%; min-width: 0; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-fiscal-tabs a { font-size: 12px; padding: 7px 12px; color: #536779; flex: none; text-decoration: none; white-space: nowrap; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-fiscal-tabs a:hover { background: #f1f6f2; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-fiscal-tabs a[aria-current="page"] { background: #eaf2ed; color: #244c38; font-weight: bold; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-view-filter { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; min-width: 0; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-view-filter select { max-width: 100%; margin: 0; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-fiscal-badge { margin-top: 5px; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-match-table.krea-with-bank-reconciliation { min-width: 1120px; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-with-bank-reconciliation col.krea-col-toggle { width: 2%; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-with-bank-reconciliation col.krea-col-at-doc,
.mod-kreatax.page-dashboard.krea-bank-report .krea-with-bank-reconciliation col.krea-col-invoice { width: 12%; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-with-bank-reconciliation col.krea-col-supplier,
.mod-kreatax.page-dashboard.krea-bank-report .krea-with-bank-reconciliation col.krea-col-bank-evidence { width: 15%; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-with-bank-reconciliation col.krea-col-bank-status { width: 16%; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-with-bank-reconciliation col.krea-col-date,
.mod-kreatax.page-dashboard.krea-bank-report .krea-with-bank-reconciliation col.krea-col-amount,
.mod-kreatax.page-dashboard.krea-bank-report .krea-with-bank-reconciliation col.krea-col-note { width: 8%; }
.mod-kreatax.page-dashboard.krea-bank-report .krea-with-bank-reconciliation col.krea-col-sent { width: 4%; }
@media (max-width: 700px) {
	.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-controls { align-items: flex-start; flex-direction: column; }
}
@media print {
	.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-summary > * { display: block; }
	.mod-kreatax.page-dashboard.krea-bank-report .krea-bank-controls { display: none; }
}
</style>' . "\n";
}

print load_fiche_titre($title, '', 'generic');

$showModuleTabs = !$isBankReconciliationReport || $mainmenu !== 'bank';
if ($showModuleTabs) {
	$head = kreataxmatchPrepareHead($mainmenu);
	print dol_get_fiche_head($head, $isBankReconciliationReport ? 'bankreport' : 'dashboard', $title, 0, 'generic');
}

if ($listReady) {
	// -----------------------------------------------------------------------
	// Summary badges
	// -----------------------------------------------------------------------
	if (!$showBankReconciliationColumns) {
		print '<div class="marginbottomonly">';
		print '<span class="badge marginrightonly" style="background:#2f9e44;color:#fff;">'
			. dol_escape_htmltag($statusLabels['matched']) . ': ' . (int) $stats['matched'] . '</span>';
		print '<span class="badge marginrightonly" style="background:#1971c2;color:#fff;">'
			. dol_escape_htmltag($statusLabels['manual']) . ': ' . (int) $stats['manual'] . '</span>';
		print '<span class="badge marginrightonly" style="background:#e03131;color:#fff;">'
			. dol_escape_htmltag($statusLabels['missing']) . ': ' . (int) $stats['missing'] . '</span>';
		print '<span class="badge marginrightonly" style="background:#f08c00;color:#fff;">'
			. dol_escape_htmltag($statusLabels['discrepancy']) . ': ' . (int) $stats['discrepancy'] . '</span>';
		print '<span class="opacitymedium marginrightonly">'
			. $langs->trans('KreaTaxMatchSupplierInvoicesLoaded', (int) $invoiceCount) . '</span>';
		print '<span class="opacitymedium">'
			. $langs->trans('KreaTaxMatchDocumentsStored', (int) $documentsCount) . '</span>';
		print '</div>';
	}

	if ($documentsCount === 0) {
		print '<div class="warning">' . $langs->trans('KreaTaxMatchNoAtDataDownloaded') . '</div>';
	}

	// -----------------------------------------------------------------------
	// Bank report summary: totals over every searched document, each card
	// and view links to the matching filtered list.
	// -----------------------------------------------------------------------
	$listMoreHtmlRight = '';
	if ($showBankReconciliationColumns) {
		print '<details class="krea-bank-summary" open><summary>' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankSummary')) . '</summary>';
		print '<div class="krea-source-counts opacitymedium">'
			. $langs->trans('KreaTaxMatchSupplierInvoicesLoaded', (int) $invoiceCount) . ' &middot; '
			. $langs->trans('KreaTaxMatchDocumentsStored', (int) $documentsCount) . '</div>';
		// Bank-derived figures are never shown as zero when the lookup failed.
		$unavailableText = dol_escape_htmltag($langs->trans('KreaTaxMatchBankUnavailable'));
		$bankFigure = static function ($html) use ($bankProjectionFailed, $unavailableText) {
			return $bankProjectionFailed ? $unavailableText : $html;
		};
		$formatAmount = static function ($amount) use ($langs, $conf) {
			return price($amount, 0, $langs, 1, 2, 2, $conf->currency);
		};
		$summaryCards = array(
			array('KreaTaxMatchBankReconciledAmount', $bankFigure($formatAmount($bankSummary['reconciled_amount'])), $bankFigure(dol_escape_htmltag($langs->trans('KreaTaxMatchBankSummaryPartialIncluded'))), array('search_bank_status' => 'has_reconciled', 'search_view' => 'all'), '#2b8a3e'),
			array('KreaTaxMatchBankPendingAmount', $bankFigure($formatAmount($bankSummary['pending_amount'])), $bankFigure(dol_escape_htmltag($langs->trans('KreaTaxMatchBankSummaryInvoices', (int) $bankSummary['awaiting_invoices']))), array('search_view' => 'awaiting', 'search_bank_status' => 'all'), '#d9480f'),
			array('KreaTaxMatchBankNoPayment', $bankFigure((string) ((int) $bankSummary['no_payment'])), $bankFigure(dol_escape_htmltag($langs->trans('KreaTaxMatchBankSummaryInvoiceTotal', price($bankSummary['no_payment_invoice_amount'], 0, $langs, 1, 2, 2, $conf->currency)))), array('search_bank_status' => 'no_payment', 'search_view' => 'all'), '#6c757d'),
			array('KreaTaxMatchStatusDiscrepancy', (string) ((int) $bankSummary['discrepancy']), dol_escape_htmltag($langs->trans('KreaTaxMatchBankSummaryFiscal')), array('search_status' => 'discrepancy', 'search_view' => 'all'), '#b07a00'),
			array('KreaTaxMatchStatusMissingInDolibarr', (string) ((int) $bankSummary['missing']), $formatAmount($bankSummary['missing_at_amount']) . ' (AT)', array('search_status' => 'missing', 'search_view' => 'all', 'search_bank_status' => 'all'), '#c92a2a'),
		);
		$listState = array('search_status' => $searchStatus, 'search_bank_status' => $searchBankStatus, 'search_view' => $searchView);
		print '<div class="krea-summary-cards" title="' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankSummaryScope')) . '">';
		foreach ($summaryCards as $card) {
			// The first target key identifies the card; the others clear filters that would empty its list.
			$cardKey = key($card[3]);
			$isActiveCard = ($listState[$cardKey] === $card[3][$cardKey]);
			$cardTarget = $isActiveCard ? array($cardKey => 'all') : $card[3];
			$cardTarget = array_merge(array('search_bank_account' => 0, 'search_sent' => 'all'), $cardTarget);
			print '<a class="krea-summary-card' . ($isActiveCard ? ' krea-active' : '') . '" href="' . dol_escape_htmltag($buildRedirectUrl(0, $cardTarget)) . '"' . ($isActiveCard ? ' aria-current="true"' : '') . '>';
			print '<span class="opacitymedium"><span class="krea-summary-dot" style="background:' . $card[4] . '"></span>' . dol_escape_htmltag($langs->trans($card[0])) . '</span>';
			print '<span class="krea-summary-value">' . $card[1] . '</span>';
			print '<span class="opacitymedium small">' . $card[2] . '</span>';
			print '</a>';
		}
		print '</div>';

		$overviewLabel = $langs->trans('KreaTaxMatchBankPaymentsProgress', (int) $bankSummary['reconciled_payments'], (int) $bankSummary['payments']);
		$overviewPercent = $bankSummary['payments'] > 0 ? (int) floor(100 * $bankSummary['reconciled_payments'] / $bankSummary['payments']) : 0;
		print '<div class="krea-bank-overview">';
		print '<strong>' . $bankFigure(dol_escape_htmltag($overviewLabel)) . '</strong>';
		print '<div class="krea-bank-progress" role="img" aria-label="' . dol_escape_htmltag($overviewLabel) . '"><span style="width:' . $overviewPercent . '%"></span></div>';
		print '<span class="opacitymedium small">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankScopeHelp')) . '</span>';
		print '</div>';
		print '</details>';

		print '<div class="krea-bank-controls"><nav class="krea-fiscal-tabs" aria-label="' . dol_escape_htmltag($langs->trans('KreaTaxMatchFiscalStatus')) . '">';
		foreach (array('all' => $langs->trans('KreaTaxMatchBankViewAll'), 'matched' => $statusLabels['matched'], 'manual' => $statusLabels['manual'], 'missing' => $statusLabels['missing'], 'discrepancy' => $statusLabels['discrepancy']) as $statusValue => $statusText) {
			print '<a href="' . dol_escape_htmltag($buildRedirectUrl(0, array('search_status' => $statusValue))) . '"' . ($searchStatus === $statusValue ? ' aria-current="page"' : '') . '>' . dol_escape_htmltag(html_entity_decode($statusText, ENT_QUOTES, 'UTF-8')) . '</a>';
		}
		print '</nav><div class="krea-bank-view-filter"><label for="krea-bank-view">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankView')) . '</label>';
		print '<select id="krea-bank-view" name="search_view" class="flat" form="searchFormList">';
		foreach (array('attention' => 'KreaTaxMatchBankViewAttention', 'awaiting' => 'KreaTaxMatchBankViewAwaiting', 'reconciled' => 'KreaTaxMatchBankViewReconciled', 'all' => 'KreaTaxMatchBankViewAll') as $viewKey => $viewLabelKey) {
			$viewCount = $viewKey !== 'all' && $bankProjectionFailed ? $langs->trans('KreaTaxMatchBankUnavailable') : (string) ((int) $bankViewCounts[$viewKey]);
			print '<option value="' . $viewKey . '"' . ($searchView === $viewKey ? ' selected' : '') . '>' . dol_escape_htmltag(html_entity_decode($langs->trans($viewLabelKey), ENT_QUOTES, 'UTF-8')) . ' (' . dol_escape_htmltag(html_entity_decode($viewCount, ENT_QUOTES, 'UTF-8')) . ')</option>';
		}
		print '</select><button id="krea-bank-view-submit" type="submit" name="button_search" value="1" class="bordertransp" form="searchFormList" title="' . dol_escape_htmltag($langs->trans('Search')) . '" aria-label="' . dol_escape_htmltag($langs->trans('Search')) . '"><span class="fa fa-search" aria-hidden="true"></span></button></div></div>';

		$listMoreHtmlRight = dolGetButtonTitle($langs->trans('KreaTaxMatchBankExportCsv'), $bankProjectionFailed ? $langs->trans('KreaTaxMatchBankReconciliationUnavailable') : '', 'fa fa-file-csv', $buildRedirectUrl($page, array(), 'export_csv') . '&token=' . newToken(), '', $bankProjectionFailed ? -2 : 1);
	}

	// -----------------------------------------------------------------------
	// List form. The native pagination widget must be inside the form it
	// submits. The table remains outside so its row-level POST forms are not
	// nested; filter controls use the HTML5 form="" association instead.
	// -----------------------------------------------------------------------
	print '<form method="GET" id="searchFormList" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '">';
	print '<input type="hidden" name="mainmenu"  value="' . dol_escape_htmltag($mainmenu !== '' ? $mainmenu : 'billing') . '">';
	print '<input type="hidden" name="leftmenu"  value="' . dol_escape_htmltag($leftmenu !== '' ? $leftmenu : 'kreataxmatch') . '">';
	print '<input type="hidden" name="action"    value="view">';
	print '<input type="hidden" name="page"      value="0">';
	print '<input type="hidden" name="sortfield" value="' . dol_escape_htmltag($sortfield) . '">';
	print '<input type="hidden" name="sortorder" value="' . dol_escape_htmltag($sortorder) . '">';
	if ($showBankReconciliationColumns) {
		print '<input type="hidden" name="search_status" value="' . dol_escape_htmltag($searchStatus) . '">';
	}
	print_barre_liste(
		$isBankReconciliationReport ? $title : $langs->trans('KreaTaxMatchInvoiceTab'),
		$page,
		$_SERVER['PHP_SELF'],
		$param,
		$sortfield,
		$sortorder,
		'',
		$numRows,
		$totalRows,
		'title_setup',
		0, $listMoreHtmlRight, '', $limit, 0, 0, 1
	);
	print '</form>';

	// -----------------------------------------------------------------------
	// List table.
	// The table is NOT wrapped by any form so the per-row POST forms (save /
	// delete manual match) inside <td> cells are valid standalone forms with
	// no nested-form violation.
	// -----------------------------------------------------------------------
	print '<div class="div-table-responsive' . ($showBankReconciliationColumns ? ' krea-bank-list' : '') . '">';
	print '<table id="kreatax-match-table" class="tagtable nobottomiftotal liste krea-match-table' . ($showBankReconciliationColumns ? ' krea-with-bank-reconciliation' : '') . '">';
	print '<colgroup>';
	if ($showBankReconciliationColumns) {
		foreach (array('toggle', 'at-doc', 'supplier', 'date', 'amount', 'invoice', 'bank-status', 'bank-evidence') as $bankLayoutColumn) {
			print '<col class="krea-col-' . $bankLayoutColumn . '">';
		}
	} else {
	print '<col class="krea-col-status">';
	print '<col class="krea-col-at-id">';
	print '<col class="krea-col-supplier">';
	print '<col class="krea-col-vat">';
	print '<col class="krea-col-supplier-ref">';
	print '<col class="krea-col-date">';
	print '<col class="krea-col-amount">';
	print '<col class="krea-col-invoice">';
	}
	if (!$isBankReconciliationReport) {
		print '<col class="krea-col-action">';
	}
	if ($showAccountingColumn) {
		print '<col class="krea-col-sent">';
	}
	print '<col class="krea-col-note">';
	print '</colgroup>';

	// -- Filter row ----------------------------------------------------------
	// Each input carries form="searchFormList" to associate it with the GET
	// form declared above even though the input sits outside that form tag.
	print '<tr class="liste_titre_filter">';
	if ($showBankReconciliationColumns) {
		print '<td class="liste_titre">&nbsp;</td>';
		print '<td class="liste_titre"><input class="flat" type="text" name="search_ref" value="' . dol_escape_htmltag($searchRef) . '" placeholder="' . dol_escape_htmltag($langs->trans('KreaTaxMatchFilterRefPlaceholder')) . '" form="searchFormList"></td>';
		print '<td class="liste_titre"><div class="krea-bank-filter-stack">';
		print '<input class="flat" type="text" name="search_supplier" value="' . dol_escape_htmltag($searchSupplier) . '" placeholder="' . dol_escape_htmltag($langs->trans('KreaTaxMatchFilterSupplierPlaceholder')) . '" form="searchFormList">';
		print '<input class="flat" type="text" name="search_vat" value="' . dol_escape_htmltag($searchVat) . '" placeholder="' . dol_escape_htmltag($langs->trans('KreaTaxMatchFilterVatPlaceholder')) . '" form="searchFormList">';
		print '</div></td>';
		print '<td class="liste_titre"><div class="krea-date-filter">';
		print '<input class="flat" type="date" name="date_start" value="' . dol_escape_htmltag($dateStart) . '" title="' . dol_escape_htmltag($langs->trans('From')) . '" form="searchFormList">';
		print '<input class="flat" type="date" name="date_end"   value="' . dol_escape_htmltag($dateEnd)   . '" title="' . dol_escape_htmltag($langs->trans('To'))   . '" form="searchFormList">';
		print '</div></td>';
		print '<td class="liste_titre"><input class="flat right" type="text" name="search_amount" value="' . dol_escape_htmltag($searchAmount) . '" placeholder="' . dol_escape_htmltag($langs->trans('AmountTTC')) . '" form="searchFormList"></td>';
		print '<td class="liste_titre"><input class="flat" type="text" name="search_dol_ref" value="' . dol_escape_htmltag($searchDolRef) . '" placeholder="' . dol_escape_htmltag($langs->trans('SupplierInvoice')) . '" form="searchFormList"></td>';
		print '<td class="liste_titre"><select name="search_bank_status" class="flat" form="searchFormList" aria-label="' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankStatus')) . '">';
		print '<option value="all">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankFilterStatusAll')) . '</option>';
		print '<option value="has_reconciled"' . ($searchBankStatus === 'has_reconciled' ? ' selected' : '') . '>' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankWithReconciledPayments')) . '</option>';
		foreach (kreataxmatchBankStatuses() as $bankStatusValue => $bankStatusDefinition) {
			print '<option value="' . $bankStatusValue . '"' . ($searchBankStatus === $bankStatusValue ? ' selected' : '') . '>' . dol_escape_htmltag($langs->trans($bankStatusDefinition[0])) . '</option>';
		}
		print '</select></td>';
		print '<td class="liste_titre"><select name="search_bank_account" class="flat" form="searchFormList" aria-label="' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankAccount')) . '">';
		print '<option value="0">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankFilterAccountAll')) . '</option>';
		if ($searchBankAccount > 0 && !isset($bankAccountOptions[$searchBankAccount])) {
			print '<option value="' . ((int) $searchBankAccount) . '" selected>#' . ((int) $searchBankAccount) . '</option>';
		}
		foreach ($bankAccountOptions as $bankAccountId => $bankAccountRef) {
			print '<option value="' . ((int) $bankAccountId) . '"' . ((int) $searchBankAccount === (int) $bankAccountId ? ' selected' : '') . '>' . dol_escape_htmltag($bankAccountRef) . '</option>';
		}
		print '</select></td>';
	} else {
	// Col 1 – Status
	print '<td class="liste_titre">';
	print '<select name="search_status" class="flat maxwidth150" form="searchFormList">';
	print '<option value="all"'         . ($searchStatus === 'all'         ? ' selected' : '') . '>' . dol_escape_htmltag($langs->trans('KreaTaxMatchFilterStatusAll'))         . '</option>';
	print '<option value="matched"'     . ($searchStatus === 'matched'     ? ' selected' : '') . '>' . dol_escape_htmltag($statusLabels['matched'])     . '</option>';
	print '<option value="manual"'      . ($searchStatus === 'manual'      ? ' selected' : '') . '>' . dol_escape_htmltag($statusLabels['manual'])      . '</option>';
	print '<option value="missing"'     . ($searchStatus === 'missing'     ? ' selected' : '') . '>' . dol_escape_htmltag($statusLabels['missing'])     . '</option>';
	print '<option value="discrepancy"' . ($searchStatus === 'discrepancy' ? ' selected' : '') . '>' . dol_escape_htmltag($statusLabels['discrepancy']) . '</option>';
	print '</select>';
	print '</td>';
		// Col 2 – AT document id: no filter
		print '<td class="liste_titre">&nbsp;</td>';
	// Col 3 – ThirdParty
	print '<td class="liste_titre">';
	print '<input class="flat minwidth150" type="text" name="search_supplier" value="' . dol_escape_htmltag($searchSupplier) . '" placeholder="' . dol_escape_htmltag($langs->trans('KreaTaxMatchFilterSupplierPlaceholder')) . '" form="searchFormList">';
	print '</td>';
	// Col 4 – VATIntra
	print '<td class="liste_titre">';
	print '<input class="flat width100" type="text" name="search_vat" value="' . dol_escape_htmltag($searchVat) . '" placeholder="' . dol_escape_htmltag($langs->trans('KreaTaxMatchFilterVatPlaceholder')) . '" form="searchFormList">';
	print '</td>';
		// Col 5 – RefSupplier (AT)
		print '<td class="liste_titre">';
		print '<input class="flat minwidth100" type="text" name="search_ref" value="' . dol_escape_htmltag($searchRef) . '" placeholder="' . dol_escape_htmltag($langs->trans('KreaTaxMatchFilterRefPlaceholder')) . '" form="searchFormList">';
		print '</td>';
		// Col 6 – Date (AT): stacked date-range picker
		print '<td class="liste_titre">';
	print '<div class="krea-date-filter">';
	print '<input class="flat" type="date" name="date_start" value="' . dol_escape_htmltag($dateStart) . '" title="' . dol_escape_htmltag($langs->trans('From')) . '" form="searchFormList">';
	print '<input class="flat" type="date" name="date_end"   value="' . dol_escape_htmltag($dateEnd)   . '" title="' . dol_escape_htmltag($langs->trans('To'))   . '" form="searchFormList">';
	print '</div>';
	print '</td>';
		// Col 7 – AmountTTC (AT)
		print '<td class="liste_titre">';
		print '<input class="flat width75 right" type="text" name="search_amount" value="' . dol_escape_htmltag($searchAmount) . '" placeholder="' . dol_escape_htmltag($langs->trans('AmountTTC')) . '" form="searchFormList">';
		print '</td>';
		// Col 8 – Supplier invoice
		print '<td class="liste_titre">';
		print '<input class="flat minwidth100" type="text" name="search_dol_ref" value="' . dol_escape_htmltag($searchDolRef) . '" placeholder="' . dol_escape_htmltag($langs->trans('SupplierInvoice')) . '" form="searchFormList">';
		print '</td>';
	}
		// Editing actions belong only to the original fiscal workspace.
		if (!$isBankReconciliationReport) {
			print '<td class="liste_titre">&nbsp;</td>';
		}
		if ($showAccountingColumn) {
			// Col 10 – Accountant checkbox: filterable only in the bank report
			if ($showBankReconciliationColumns) {
				print '<td class="liste_titre krea-sent-cell"><select name="search_sent" class="flat maxwidth75" form="searchFormList" aria-label="' . dol_escape_htmltag($langs->trans('KreaTaxMatchSentToAccountant')) . '">';
				foreach (array('all' => 'KreaTaxMatchFilterSentAll', 'yes' => 'KreaTaxMatchFilterSentYes', 'no' => 'KreaTaxMatchFilterSentNo') as $sentValue => $sentLabelKey) {
					print '<option value="' . $sentValue . '"' . ($searchSent === $sentValue ? ' selected' : '') . '>' . dol_escape_htmltag($langs->trans($sentLabelKey)) . '</option>';
				}
				print '</select></td>';
			} else {
				print '<td class="liste_titre krea-sent-cell">&nbsp;</td>';
			}
		}
		// Last col – Note + search/reset buttons aligned to the extreme right
		print '<td class="liste_titre krea-note-filter-cell">';
		print '<div class="krea-note-filter-wrap">';
		print '<input class="flat" type="text" name="search_note" value="' . dol_escape_htmltag($searchNote) . '" placeholder="' . dol_escape_htmltag($langs->trans('KreaTaxMatchFilterNotePlaceholder')) . '" form="searchFormList">';
		print '<div class="krea-note-filter-tools">';
		print '<button type="submit" class="liste_titre button_search reposition"       name="button_search_x"       value="x" form="searchFormList"><span class="fas fa-search"></span></button>';
		print '<button type="submit" class="liste_titre button_removefilter reposition" name="button_removefilter_x" value="x" form="searchFormList"><span class="fas fa-times"></span></button>';
		print '</div>';
		print '</div>';
		print '</td>';
	print '</tr>';

	// -- Column-header row (sortable) ----------------------------------------
	// Passing $sortfield / $sortorder turns each header into a clickable sort
	// link.  $param carries all active filter state so it survives the click.
	print '<tr class="liste_titre">';
		if ($showBankReconciliationColumns) {
			print_liste_field_titre('', '', '', '', '', '');
			print_liste_field_titre($langs->trans('KreaTaxMatchAtDocument'),    $_SERVER['PHP_SELF'], 'at_ref',         '', $param, '',              $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('ThirdParty'),                $_SERVER['PHP_SELF'], 'supplier_name',  '', $param, '',              $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('Date') . ' (AT)',            $_SERVER['PHP_SELF'], 'at_date',        '', $param, '',              $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('AmountTTC') . ' (AT)',       $_SERVER['PHP_SELF'], 'at_amount',      '', $param, 'class="right"', $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('SupplierInvoice'),           $_SERVER['PHP_SELF'], 'dol_ref',        '', $param, '',              $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('KreaTaxMatchBankStatus') . ' (' . dol_escape_htmltag($conf->currency) . ')', $_SERVER['PHP_SELF'], 'bank_status', '', $param, '', $sortfield, $sortorder, 'krea-bank-heading ');
			print_liste_field_titre($langs->trans('KreaTaxMatchBankEvidence'),  '', '', '', '', '', '', '', 'krea-bank-heading ');
		} else {
			print_liste_field_titre($langs->trans('Status'),                    $_SERVER['PHP_SELF'], 'status',         '', $param, '',              $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('KreaTaxMatchAtDocumentId'),  $_SERVER['PHP_SELF'], 'at_document_id', '', $param, 'class="right"', $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('ThirdParty'),                $_SERVER['PHP_SELF'], 'supplier_name',  '', $param, '',              $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('VATIntra'),                  $_SERVER['PHP_SELF'], 'supplier_vat',   '', $param, '',              $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('RefSupplier'),               $_SERVER['PHP_SELF'], 'at_ref',         '', $param, '',              $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('Date') . ' (AT)',            $_SERVER['PHP_SELF'], 'at_date',        '', $param, '',              $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('AmountTTC') . ' (AT)',       $_SERVER['PHP_SELF'], 'at_amount',      '', $param, 'class="right"', $sortfield, $sortorder);
			print_liste_field_titre($langs->trans('SupplierInvoice'),           $_SERVER['PHP_SELF'], 'dol_ref',        '', $param, '',              $sortfield, $sortorder);
		}
		if (!$isBankReconciliationReport) {
			print_liste_field_titre($langs->trans('Action'), '', '', '', '', 'class="center"');
		}
		if ($showAccountingColumn) {
			print_liste_field_titre($langs->trans('KreaTaxMatchSentToAccountant'), '',             '',               '', '',     'class="center"');
		}
		print_liste_field_titre($langs->trans('Note'),                      $_SERVER['PHP_SELF'], 'note',           '', $param, '',              $sortfield, $sortorder);
		print '</tr>';

	// -- Data rows -----------------------------------------------------------
	foreach ($rowsVisible as $rowIndex => $row) {
		$status      = isset($row['status'])            ? (string) $row['status']            : 'discrepancy';
		$reason      = isset($row['reason'])             ? (string) $row['reason']             : '';
		$at          = (isset($row['at'])      && is_array($row['at']))      ? $row['at']      : null;
		$dol         = (isset($row['dolibarr']) && is_array($row['dolibarr'])) ? $row['dolibarr'] : array();
		$manualMatch = !empty($row['manual_match']);
		$manualNote  = isset($row['manual_match_note']) ? (string) $row['manual_match_note'] : '';
		$sentToAccountant = ($at !== null && !empty($at['sent_to_accountant'])) ? 1 : 0;

		$statusLabel = isset($statusLabels[$status]) ? $statusLabels[$status] : $status;
		$statusColor = '#f08c00';
		if ($status === 'matched') {
			$statusColor = '#2f9e44';
		} elseif ($status === 'manual') {
			$statusColor = '#1971c2';
		} elseif ($status === 'missing') {
			$statusColor = '#e03131';
		}

			$documentRowId = ($at !== null && !empty($at['stored_rowid'])) ? (int) $at['stored_rowid'] : 0;
			$atDocumentId = ($at !== null && !empty($at['at_document_id'])) ? (int) $at['at_document_id'] : 0;
			$invoiceRowId = isset($dol['rowid']) ? (int) $dol['rowid'] : 0;
			$atVat        = $matcher->normalizeVat($at !== null && isset($at['supplier_vat']) ? $at['supplier_vat'] : '');
			$atRef        = $matcher->normalizeReference($at !== null && isset($at['supplier_ref']) ? $at['supplier_ref'] : '');
			$primaryKey   = ($atVat !== '' && $atRef !== '') ? ($atVat . '|' . $atRef) : '';

			$manualOptions = array();
			if ($primaryKey !== '' && isset($invoiceOptionsByPrimaryKey[$primaryKey])) {
				$manualOptions = $invoiceOptionsByPrimaryKey[$primaryKey];
			} elseif ($atVat !== '' && isset($invoiceOptionsByVat[$atVat])) {
				$manualOptions = $invoiceOptionsByVat[$atVat];
			}
			if ($invoiceRowId > 0 && isset($invoiceOptionByInvoiceId[$invoiceRowId])) {
				$manualOptions[$invoiceRowId] = $invoiceOptionByInvoiceId[$invoiceRowId];
			}

			$supplierNameDisplay = '';
			if ($at !== null && !empty($at['supplier_name'])) {
				$supplierNameDisplay = (string) $at['supplier_name'];
			} elseif (!empty($dol['supplier_name'])) {
				$supplierNameDisplay = (string) $dol['supplier_name'];
			}
			$supplierVatDisplay = '';
			if ($at !== null && !empty($at['supplier_vat'])) {
				$supplierVatDisplay = (string) $at['supplier_vat'];
			} elseif (!empty($dol['supplier_vat'])) {
				$supplierVatDisplay = (string) $dol['supplier_vat'];
			}
				$atRefDisplay = ($at !== null && !empty($at['supplier_ref'])) ? (string) $at['supplier_ref'] : '';
				$atDateDisplay = ($at !== null && !empty($at['invoice_date'])) ? (string) $at['invoice_date'] : '';
				$atAmountDisplay = ($at !== null && isset($at['total_ttc'])) ? $at['total_ttc'] : null;
				$selectedInvoiceRowId = $invoiceRowId;
				$selectedInvoiceRowIdForAction = ((in_array($status, array('matched', 'manual', 'discrepancy'), true) || $manualMatch) && $invoiceRowId > 0) ? $invoiceRowId : 0;

			print '<tr class="oddeven">';
			$bankProjection = null;
			$bankDetailId = '';
			if ($showBankReconciliationColumns) {
				$bankProjection = isset($row['bank']) ? $row['bank'] : null;
				$hasBankPayments = $bankProjection !== null && kreataxmatchBankStatusKey($bankProjection) !== 'unavailable' && !empty($bankProjection['payments']);
				$bankDetailId = $hasBankPayments ? 'krea-bank-detail-' . ((int) $rowIndex) : '';
				print '<td class="center">';
				if ($bankDetailId !== '') {
					print '<button type="button" class="krea-inline-icon-btn krea-bank-toggle" aria-expanded="false" aria-controls="' . $bankDetailId . '" title="' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankShowPayments')) . '" aria-label="' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankShowPayments')) . '"><span class="fas fa-chevron-right"></span></button>';
				}
				print '</td>';
				print '<td><div class="krea-supplier-ref-cell"' . ($atRefDisplay !== '' ? ' title="' . dol_escape_htmltag($atRefDisplay) . '"' : '') . '>' . ($atRefDisplay !== '' ? dol_escape_htmltag($atRefDisplay) : '-') . '</div>';
				print '<div class="opacitymedium small krea-at-id-cell"' . ($atDocumentId > 0 ? ' title="' . ((int) $atDocumentId) . '"' : '') . '>AT ' . ($atDocumentId > 0 ? ((int) $atDocumentId) : '-') . '</div>';
				print '<span class="badge krea-fiscal-badge" style="background:' . $statusColor . ';color:#fff;white-space:normal;display:inline-block;text-align:center;line-height:1.3;" title="' . dol_escape_htmltag($langs->trans('KreaTaxMatchFiscalStatus')) . '">' . dol_escape_htmltag(html_entity_decode($statusLabel, ENT_QUOTES, 'UTF-8')) . '</span></td>';
				print '<td><div>' . ($supplierNameDisplay !== '' ? dol_escape_htmltag($supplierNameDisplay) : '-') . '</div>';
				print '<div class="opacitymedium small">' . dol_escape_htmltag($langs->trans('VATIntra')) . ' ' . ($supplierVatDisplay !== '' ? dol_escape_htmltag($supplierVatDisplay) : '-') . '</div></td>';
				print '<td>' . ($atDateDisplay !== '' ? dol_escape_htmltag($atDateDisplay) : '-') . '</td>';
				print '<td class="right nowraponall">' . ($atAmountDisplay !== null && $atAmountDisplay !== '' ? price((float) $atAmountDisplay) : '-') . '</td>';
				if ($invoiceRowId > 0) {
					print '<td><a class="krea-supplier-invoice-link" target="_blank" rel="noopener noreferrer" href="' . DOL_URL_ROOT . '/fourn/facture/card.php?facid=' . $invoiceRowId . '">'
						. dol_escape_htmltag((string) (isset($dol['ref']) ? $dol['ref'] : ('#' . $invoiceRowId)))
						. '</a></td>';
				} else {
					print '<td>-</td>';
				}
				print kreataxmatchBankStatusCell($bankProjection);
				print kreataxmatchBankEvidenceCell($bankProjection);
			} else {

			// Col 1 – Status badge
			print '<td>';
			print '<span class="badge" style="background:' . $statusColor . ';color:#fff;white-space:normal;display:inline-block;text-align:center;line-height:1.3;">' . dol_escape_htmltag($statusLabel) . '</span>';
			print '</td>';

			// Col 2 – AT document id
			print '<td class="right krea-at-id-cell"' . ($atDocumentId > 0 ? ' title="' . ((int) $atDocumentId) . '"' : '') . '>' . ($atDocumentId > 0 ? ((int) $atDocumentId) : '-') . '</td>';

			// Col 3 – Supplier name (AT first)
			print '<td>' . ($supplierNameDisplay !== '' ? dol_escape_htmltag($supplierNameDisplay) : '-') . '</td>';
			// Col 4 – VAT (AT first)
			print '<td>' . ($supplierVatDisplay !== '' ? dol_escape_htmltag($supplierVatDisplay) : '-') . '</td>';
			// Col 5 – Ref supplier (AT)
			print '<td class="krea-supplier-ref-cell"' . ($atRefDisplay !== '' ? ' title="' . dol_escape_htmltag($atRefDisplay) . '"' : '') . '>' . ($atRefDisplay !== '' ? dol_escape_htmltag($atRefDisplay) : '-') . '</td>';
			// Col 6 – Date (AT)
			print '<td>' . ($atDateDisplay !== '' ? dol_escape_htmltag($atDateDisplay) : '-') . '</td>';
			// Col 7 – Amount TTC (AT)
			print '<td class="right">' . ($atAmountDisplay !== null && $atAmountDisplay !== '' ? price((float) $atAmountDisplay) : '-') . '</td>';

			// Col 8 – Invoice ref (link to supplier invoice card)
			if ($invoiceRowId > 0) {
				print '<td><a class="krea-supplier-invoice-link" target="_blank" rel="noopener noreferrer" href="' . DOL_URL_ROOT . '/fourn/facture/card.php?facid=' . $invoiceRowId . '">'
					. dol_escape_htmltag((string) (isset($dol['ref']) ? $dol['ref'] : ('#' . $invoiceRowId)))
					. '</a></td>';
			} else {
				print '<td>-</td>';
			}

			}

				$canEditInlineNote = $canWrite && $documentRowId > 0;
			$noteEditorId = 'krea-note-editor-' . $documentRowId;
			$noteViewerId = 'krea-note-view-' . $documentRowId;

			if (!$isBankReconciliationReport) {
				// Col 9 – Action: per-row POST forms.
				print '<td class="krea-action-cell">';
				print '<div class="krea-action-row">';

				if ($canWrite && $documentRowId > 0 && !empty($manualOptions)) {
					print '<form method="POST" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '" class="krea-action-form">';
					print '<input type="hidden" name="token"           value="' . newToken() . '">';
					print '<input type="hidden" name="action"          value="save_manual_match">';
					print '<input type="hidden" name="mainmenu"        value="' . dol_escape_htmltag($mainmenu !== '' ? $mainmenu : 'billing') . '">';
					print '<input type="hidden" name="leftmenu"        value="' . dol_escape_htmltag($leftmenu !== '' ? $leftmenu : 'kreataxmatch') . '">';
					print '<input type="hidden" name="date_start"      value="' . dol_escape_htmltag($dateStart) . '">';
					print '<input type="hidden" name="date_end"        value="' . dol_escape_htmltag($dateEnd) . '">';
					print '<input type="hidden" name="page"            value="' . ((int) $page) . '">';
					print '<input type="hidden" name="limit"           value="' . ((int) $limit) . '">';
					print '<input type="hidden" name="sortfield"       value="' . dol_escape_htmltag($sortfield) . '">';
					print '<input type="hidden" name="sortorder"       value="' . dol_escape_htmltag($sortorder) . '">';
					print '<input type="hidden" name="search_status"   value="' . dol_escape_htmltag($searchStatus) . '">';
					print '<input type="hidden" name="search_supplier" value="' . dol_escape_htmltag($searchSupplier) . '">';
					print '<input type="hidden" name="search_vat"      value="' . dol_escape_htmltag($searchVat) . '">';
					print '<input type="hidden" name="search_ref"      value="' . dol_escape_htmltag($searchRef) . '">';
					print '<input type="hidden" name="search_amount"   value="' . dol_escape_htmltag($searchAmount) . '">';
					print '<input type="hidden" name="search_dol_ref"  value="' . dol_escape_htmltag($searchDolRef) . '">';
					print '<input type="hidden" name="search_note"     value="' . dol_escape_htmltag($searchNote) . '">';
					print $bankStateInputs;
					print '<input type="hidden" name="document_rowid"  value="' . $documentRowId . '">';
					print '<input type="hidden" name="manual_note"     value="' . dol_escape_htmltag($manualNote) . '">';
					print '<select class="flat krea-manual-match-select" name="invoice_rowid">';
					if ($selectedInvoiceRowIdForAction <= 0) {
						print '<option value="" selected></option>';
					}
					foreach ($manualOptions as $optionInvoiceId => $optionLabel) {
						$selected = ((int) $optionInvoiceId === $selectedInvoiceRowIdForAction) ? ' selected' : '';
						print '<option value="' . ((int) $optionInvoiceId) . '"' . $selected . '>' . dol_escape_htmltag((string) $optionLabel) . '</option>';
					}
					print '</select>';
					print '<button type="submit" class="krea-inline-icon-btn" title="' . dol_escape_htmltag($langs->trans('Save')) . '"><span class="fas fa-save"></span></button>';
					print '</form>';
				}

				if ($canWrite && $manualMatch && $documentRowId > 0) {
					print '<form method="POST" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '" class="krea-action-delete-form">';
					print '<input type="hidden" name="token"           value="' . newToken() . '">';
					print '<input type="hidden" name="action"          value="delete_manual_match">';
					print '<input type="hidden" name="mainmenu"        value="' . dol_escape_htmltag($mainmenu !== '' ? $mainmenu : 'billing') . '">';
					print '<input type="hidden" name="leftmenu"        value="' . dol_escape_htmltag($leftmenu !== '' ? $leftmenu : 'kreataxmatch') . '">';
					print '<input type="hidden" name="date_start"      value="' . dol_escape_htmltag($dateStart) . '">';
					print '<input type="hidden" name="date_end"        value="' . dol_escape_htmltag($dateEnd) . '">';
					print '<input type="hidden" name="page"            value="' . ((int) $page) . '">';
					print '<input type="hidden" name="limit"           value="' . ((int) $limit) . '">';
					print '<input type="hidden" name="sortfield"       value="' . dol_escape_htmltag($sortfield) . '">';
					print '<input type="hidden" name="sortorder"       value="' . dol_escape_htmltag($sortorder) . '">';
					print '<input type="hidden" name="search_status"   value="' . dol_escape_htmltag($searchStatus) . '">';
					print '<input type="hidden" name="search_supplier" value="' . dol_escape_htmltag($searchSupplier) . '">';
					print '<input type="hidden" name="search_vat"      value="' . dol_escape_htmltag($searchVat) . '">';
					print '<input type="hidden" name="search_ref"      value="' . dol_escape_htmltag($searchRef) . '">';
					print '<input type="hidden" name="search_amount"   value="' . dol_escape_htmltag($searchAmount) . '">';
					print '<input type="hidden" name="search_dol_ref"  value="' . dol_escape_htmltag($searchDolRef) . '">';
					print '<input type="hidden" name="search_note"     value="' . dol_escape_htmltag($searchNote) . '">';
					print $bankStateInputs;
					print '<input type="hidden" name="document_rowid"  value="' . $documentRowId . '">';
					print '<button type="submit" class="krea-inline-icon-btn krea-danger" title="' . dol_escape_htmltag($langs->trans('Delete')) . '"><span class="fas fa-trash-alt"></span></button>';
					print '</form>';
				}

				if ((!$canWrite || empty($manualOptions)) && !$manualMatch) {
					print '<span class="opacitymedium">-</span>';
				}

				print '</div>';
				print '</td>';
			}

			if ($showAccountingColumn) {
				// Col 10 – Sent to accountant
				print '<td class="krea-sent-cell">';
				if ($documentRowId > 0 && $canWrite) {
					print '<form method="POST" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '" class="krea-sent-form">';
					print '<input type="hidden" name="token"           value="' . newToken() . '">';
					print '<input type="hidden" name="action"          value="save_document_sent_to_accountant">';
					print '<input type="hidden" name="mainmenu"        value="' . dol_escape_htmltag($mainmenu !== '' ? $mainmenu : 'billing') . '">';
					print '<input type="hidden" name="leftmenu"        value="' . dol_escape_htmltag($leftmenu !== '' ? $leftmenu : 'kreataxmatch') . '">';
					print '<input type="hidden" name="date_start"      value="' . dol_escape_htmltag($dateStart) . '">';
					print '<input type="hidden" name="date_end"        value="' . dol_escape_htmltag($dateEnd) . '">';
					print '<input type="hidden" name="page"            value="' . ((int) $page) . '">';
					print '<input type="hidden" name="limit"           value="' . ((int) $limit) . '">';
					print '<input type="hidden" name="sortfield"       value="' . dol_escape_htmltag($sortfield) . '">';
					print '<input type="hidden" name="sortorder"       value="' . dol_escape_htmltag($sortorder) . '">';
					print '<input type="hidden" name="search_status"   value="' . dol_escape_htmltag($searchStatus) . '">';
					print '<input type="hidden" name="search_supplier" value="' . dol_escape_htmltag($searchSupplier) . '">';
					print '<input type="hidden" name="search_vat"      value="' . dol_escape_htmltag($searchVat) . '">';
					print '<input type="hidden" name="search_ref"      value="' . dol_escape_htmltag($searchRef) . '">';
					print '<input type="hidden" name="search_amount"   value="' . dol_escape_htmltag($searchAmount) . '">';
					print '<input type="hidden" name="search_dol_ref"  value="' . dol_escape_htmltag($searchDolRef) . '">';
					print '<input type="hidden" name="search_note"     value="' . dol_escape_htmltag($searchNote) . '">';
					print $bankStateInputs;
					print '<input type="hidden" name="document_rowid"  value="' . $documentRowId . '">';
					print '<input type="hidden" name="sent_to_accountant" value="' . $sentToAccountant . '">';
					print '<input type="checkbox" class="flat krea-sent-checkbox" value="1"' . ($sentToAccountant ? ' checked' : '') . ' title="' . dol_escape_htmltag($langs->trans('KreaTaxMatchSentToAccountant')) . '" aria-label="' . dol_escape_htmltag($langs->trans('KreaTaxMatchSentToAccountant')) . '">';
					print '<noscript><button type="submit" class="krea-inline-icon-btn" title="' . dol_escape_htmltag($langs->trans('Save')) . '"><span class="fas fa-save"></span></button></noscript>';
					print '</form>';
				} elseif ($documentRowId > 0) {
					print '<input type="checkbox" class="flat" value="1"' . ($sentToAccountant ? ' checked' : '') . ' disabled title="' . dol_escape_htmltag($langs->trans('KreaTaxMatchSentToAccountant')) . '" aria-label="' . dol_escape_htmltag($langs->trans('KreaTaxMatchSentToAccountant')) . '">';
				} else {
					print '<span class="opacitymedium">-</span>';
				}
				print '</td>';
			}

			// Last col – Note / reason
			if ($reason !== '') {
				$t      = $langs->trans($reason);
				$reason = ($t !== $reason) ? $t : $reason;
			}
			$noteToShow = $manualNote;
			print '<td class="krea-note-cell">';
			if ($canEditInlineNote) {
				print '<div id="' . dol_escape_htmltag($noteViewerId) . '" class="krea-note-view">';
				if ($noteToShow !== '') {
					print '<span class="krea-note-text" title="' . dol_escape_htmltag($noteToShow) . '">' . dol_escape_htmltag(dol_trunc($noteToShow, 90)) . '</span>';
				} else {
					print '<span class="krea-note-text opacitymedium">-</span>';
				}
				print '<button type="button" class="krea-inline-icon-btn krea-note-edit-toggle" title="' . dol_escape_htmltag($langs->trans('Edit')) . '" data-editor="' . dol_escape_htmltag($noteEditorId) . '" data-view="' . dol_escape_htmltag($noteViewerId) . '"><span class="fas fa-edit"></span></button>';
				print '</div>';
				print '<form method="POST" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '" id="' . dol_escape_htmltag($noteEditorId) . '" class="krea-note-edit-form">';
				print '<input type="hidden" name="token"           value="' . newToken() . '">';
				print '<input type="hidden" name="action"          value="save_manual_note">';
				print '<input type="hidden" name="mainmenu"        value="' . dol_escape_htmltag($mainmenu !== '' ? $mainmenu : 'billing') . '">';
				print '<input type="hidden" name="leftmenu"        value="' . dol_escape_htmltag($leftmenu !== '' ? $leftmenu : 'kreataxmatch') . '">';
				print '<input type="hidden" name="date_start"      value="' . dol_escape_htmltag($dateStart) . '">';
				print '<input type="hidden" name="date_end"        value="' . dol_escape_htmltag($dateEnd) . '">';
				print '<input type="hidden" name="page"            value="' . ((int) $page) . '">';
				print '<input type="hidden" name="limit"           value="' . ((int) $limit) . '">';
				print '<input type="hidden" name="sortfield"       value="' . dol_escape_htmltag($sortfield) . '">';
				print '<input type="hidden" name="sortorder"       value="' . dol_escape_htmltag($sortorder) . '">';
				print '<input type="hidden" name="search_status"   value="' . dol_escape_htmltag($searchStatus) . '">';
				print '<input type="hidden" name="search_supplier" value="' . dol_escape_htmltag($searchSupplier) . '">';
				print '<input type="hidden" name="search_vat"      value="' . dol_escape_htmltag($searchVat) . '">';
				print '<input type="hidden" name="search_ref"      value="' . dol_escape_htmltag($searchRef) . '">';
				print '<input type="hidden" name="search_amount"   value="' . dol_escape_htmltag($searchAmount) . '">';
				print '<input type="hidden" name="search_dol_ref"  value="' . dol_escape_htmltag($searchDolRef) . '">';
				print '<input type="hidden" name="search_note"     value="' . dol_escape_htmltag($searchNote) . '">';
				print $bankStateInputs;
				print '<input type="hidden" name="document_rowid"  value="' . $documentRowId . '">';
				print '<input type="text" class="flat" name="manual_note" maxlength="90" value="' . dol_escape_htmltag($manualNote) . '" placeholder="' . dol_escape_htmltag($langs->trans('KreaTaxMatchManualMatchNote')) . '">';
				print '<button type="submit" class="krea-inline-icon-btn" title="' . dol_escape_htmltag($langs->trans('Save')) . '"><span class="fas fa-save"></span></button>';
				print '<button type="button" class="krea-inline-icon-btn krea-note-edit-cancel" title="' . dol_escape_htmltag($langs->trans('Cancel')) . '" data-editor="' . dol_escape_htmltag($noteEditorId) . '" data-view="' . dol_escape_htmltag($noteViewerId) . '"><span class="fas fa-times"></span></button>';
				print '</form>';
			} else {
				if ($noteToShow !== '') {
					print '<span title="' . dol_escape_htmltag($noteToShow) . '">' . dol_escape_htmltag(dol_trunc($noteToShow, 90)) . '</span>';
				} else {
					print '<span class="opacitymedium">-</span>';
				}
			}
			print '</td>';
			print '</tr>';
			if ($bankDetailId !== '') {
				print '<tr id="' . $bankDetailId . '" class="krea-bank-detail-row nooddeven" hidden>';
				print '<td colspan="' . (9 + ($showAccountingColumn ? 1 : 0)) . '">' . kreataxmatchBankPaymentsTable($bankProjection) . '</td>';
				print '</tr>';
			}
	}

	if ($showBankReconciliationColumns && !empty($rowsVisible)) {
		// Page totals: every visible invoice contributes its allocations once.
		$pageAtTotal = '0';
		$pageReconciled = '0';
		$pagePending = '0';
		$pageInvoices = array();
		foreach ($rowsVisible as $visibleRow) {
			if (isset($visibleRow['at']['total_ttc']) && is_numeric($visibleRow['at']['total_ttc'])) {
				$pageAtTotal = kreataxmatchDecimalAdd($pageAtTotal, $visibleRow['at']['total_ttc']);
			}
			$visibleInvoiceId = !empty($visibleRow['dolibarr']['rowid']) ? (int) $visibleRow['dolibarr']['rowid'] : 0;
			if ($visibleInvoiceId > 0 && !isset($pageInvoices[$visibleInvoiceId]) && isset($visibleRow['bank_status']) && !in_array($visibleRow['bank_status'], array('unavailable', 'no_invoice'), true)) {
				$pageInvoices[$visibleInvoiceId] = true;
				$pageReconciled = kreataxmatchDecimalAdd($pageReconciled, isset($visibleRow['bank']['reconciled_amount']) ? $visibleRow['bank']['reconciled_amount'] : '0');
				$pagePending = kreataxmatchDecimalAdd($pagePending, isset($visibleRow['bank']['pending_amount']) ? $visibleRow['bank']['pending_amount'] : '0');
			}
		}
		print '<tr class="liste_total">';
		print '<td colspan="4">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankPageTotal', count($rowsVisible))) . '</td>';
		print '<td class="right nowraponall">' . price($pageAtTotal, 0, $langs, 1, 2, 2) . '</td>';
		print '<td></td>';
		if ($bankProjectionFailed) {
			print '<td class="krea-bank-cell">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankUnavailable')) . '</td>';
		} else {
			print '<td class="krea-bank-cell"><div class="krea-bank-amounts">'
				. '<span class="nowraponall">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankReconciledShort')) . ' ' . price($pageReconciled, 0, $langs, 1, 2, 2) . '</span>'
				. '<span class="nowraponall">' . dol_escape_htmltag($langs->trans('KreaTaxMatchBankPendingShort')) . ' ' . price($pagePending, 0, $langs, 1, 2, 2) . '</span>'
				. '</div></td>';
		}
		print '<td colspan="' . (2 + ($showAccountingColumn ? 1 : 0)) . '"></td>';
		print '</tr>';
	}

	print '</table>';
	print '</div>';
}

if ($showBankReconciliationColumns) {
	print '<script>
var kreaBankView = document.getElementById("krea-bank-view");
if (kreaBankView) { kreaBankView.addEventListener("change", function () {
	var form = this.form;
	var submitter = document.getElementById("krea-bank-view-submit");
	if (form && submitter) {
		if (typeof form.requestSubmit === "function") { form.requestSubmit(submitter); }
		else { submitter.click(); }
	}
}); }
</script>';
}

print '<script>
jQuery(function ($) {
	function initManualMatchSelects(context) {
		$(context).find(".krea-manual-match-select").each(function () {
			var $select = $(this);
			if ($select.hasClass("select2-hidden-accessible") || typeof $select.select2 !== "function") {
				return;
			}

			$select.select2({
				width: "style",
				dropdownAutoWidth: true,
				minimumResultsForSearch: 0,
				dropdownCssClass: "ui-dialog"
			});
			$select.next(".select2-container").addClass("krea-manual-match-select2");
		});
	}

	initManualMatchSelects(document);

	$(document).off("click.kreaBankToggle", ".krea-bank-toggle").on("click.kreaBankToggle", ".krea-bank-toggle", function () {
		var $button = $(this);
		var $detail = $("#" + $button.attr("aria-controls"));
		var open = $button.attr("aria-expanded") !== "true";
		$button.attr("aria-expanded", open ? "true" : "false");
		$button.find(".fas").toggleClass("fa-chevron-right", !open).toggleClass("fa-chevron-down", open);
		$detail.prop("hidden", !open);
	});
	$("a.reposition[href*=\"sortfield=dol_ref\"]").attr({
		target: "_blank",
		rel: "noopener noreferrer"
	});

	$(document).off("click.kreaNoteEdit", ".krea-note-edit-toggle").on("click.kreaNoteEdit", ".krea-note-edit-toggle", function () {
		var editorId = $(this).data("editor");
		var viewId = $(this).data("view");
		if (!editorId || !viewId) return;

		$("#" + viewId).hide();
		$("#" + editorId).css("display", "flex");
		$("#" + editorId).find(\'input[name="manual_note"]\').trigger("focus");
	});

	$(document).off("click.kreaNoteCancel", ".krea-note-edit-cancel").on("click.kreaNoteCancel", ".krea-note-edit-cancel", function () {
		var editorId = $(this).data("editor");
		var viewId = $(this).data("view");
		if (!editorId || !viewId) return;

		$("#" + editorId).hide();
		$("#" + viewId).css("display", "flex");
	});

	$(document).off("change.kreaSentCheckbox", ".krea-sent-checkbox").on("change.kreaSentCheckbox", ".krea-sent-checkbox", function () {
		var $checkbox = $(this);
		var $form = $checkbox.closest(".krea-sent-form");
		var newValue = $checkbox.is(":checked") ? 1 : 0;
		var previousValue = newValue ? 0 : 1;

		if (!$form.length || $checkbox.data("busy")) {
			return;
		}

		$form.find("input[name=\'sent_to_accountant\']").val(newValue);
		$checkbox.data("busy", true).prop("disabled", true);
		$form.addClass("krea-is-saving").removeClass("krea-save-ok");

		$.ajax({
			url: $form.attr("action"),
			type: "POST",
			dataType: "json",
			data: $form.serialize() + "&ajax=1"
		}).done(function (response) {
			if (!response || !response.success) {
				$checkbox.prop("checked", previousValue === 1);
				window.alert(response && response.error ? response.error : "' . dol_escape_js($langs->trans('KreaTaxMatchSentToAccountantAjaxError')) . '");
				return;
			}

			$form.addClass("krea-save-ok");
			window.setTimeout(function () {
				$form.removeClass("krea-save-ok");
			}, 900);
		}).fail(function (xhr) {
			var response = xhr && xhr.responseJSON ? xhr.responseJSON : null;
			$checkbox.prop("checked", previousValue === 1);
			window.alert(response && response.error ? response.error : "' . dol_escape_js($langs->trans('KreaTaxMatchSentToAccountantAjaxError')) . '");
		}).always(function () {
			$checkbox.data("busy", false).prop("disabled", false);
			$form.removeClass("krea-is-saving");
		});
	});
});
</script>';

if ($showModuleTabs) {
	print dol_get_fiche_end();
}
llxFooter();
$db->close();
