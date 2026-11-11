<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Render the actual report view with synthetic data and no ERP bootstrap. */
define('DOL_URL_ROOT', '');
require_once __DIR__ . '/../lib/kreataxmatch.lib.php';
require_once __DIR__ . '/../class/KreaTaxMatchMatcher.class.php';

function dol_escape_htmltag($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function dol_escape_js($value) { return addslashes((string) $value); }
function dol_trunc($value, $length) { return substr($value, 0, $length); }
function price($value, $form = 0, $langs = '', $trunc = 1, $round = 2, $force = 2) { return number_format((float) $value, 2, '.', ''); }
function price2num($value, $mode = '') { return str_replace(',', '.', $value); }
function dol_buildpath($value, $type = 0) { return $value; }
function complete_head_from_modules(...$args) {}
function llxHeader(...$args) { print '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body class="mod-kreatax page-dashboard">'; }
function llxFooter() { print '</body></html>'; }
function load_fiche_titre($title, ...$args) { return '<h1>' . dol_escape_htmltag($title) . '</h1>'; }
function dol_get_fiche_head(...$args) { return ''; }
function dol_get_fiche_end() { return ''; }
function newToken() { return 'synthetic-token'; }
function setEventMessages($message, ...$args) { print '<div class="error">' . dol_escape_htmltag($message) . '</div>'; }
function dol_syslog(...$args) {}
function print_barre_liste($title, ...$args) { print '<div>' . dol_escape_htmltag($title) . '</div><input name="limit" value="25"><input name="pageplusone" value="1">'; }
function print_liste_field_titre($label, $file = '', $field = '', $begin = '', $param = '', $attributes = '', $sortfield = '', $sortorder = '', $prefix = '') { print '<th class="' . $prefix . '" ' . $attributes . '>' . $label . '</th>'; }

class MatchBankViewLangs
{
	private $strings;
	public function __construct()
	{
		$this->strings = array();
		foreach (file(__DIR__ . '/../langs/en_US/kreataxmatch.lang', FILE_IGNORE_NEW_LINES) as $line) {
			if (preg_match('/^([A-Za-z0-9_]+)=(.*)$/', $line, $match)) {
				$this->strings[$match[1]] = $match[2];
			}
		}
	}
	public function load($name) {}
	public function trans($key, ...$args) { return $this->strings[$key] ?? $key; }
}

class MatchBankViewService
{
	public $requested = array();
	public $fail = false;
	public function fetchSupplierInvoiceBankReconciliation($ids)
	{
		$this->requested = $ids;
		if ($this->fail) { throw new RuntimeException('Synthetic lookup failure'); }
		$result = array();
		foreach ($ids as $id) {
			$result[$id] = array('status' => 'partial', 'reconciled_amount' => '30.00', 'pending_amount' => '20.00',
				'accounts' => array(array('id' => 7, 'ref' => '<img src=x onerror=alert(1)>')),
				'operation_dates' => array('2026-11-10'), 'statements' => array('ST<&"1'));
		}
		return $result;
	}
}

function renderMatchBankView($showBank = true, $showAccounting = true, $fail = false, $pageNumber = 0)
{
	global $langs;
	$conf = (object) array('currency' => 'EUR', 'liste_limit' => 25);
	$db = new class { public function close() {} };
	$langs = new MatchBankViewLangs();
	$service = new MatchBankViewService();
	$service->fail = $fail;
	$matcher = new KreaTaxMatchMatcher();
	$showBankReconciliationColumns = $showBank;
	$showAccountingColumn = $showAccounting;
	$canWrite = true;
	$mainmenu = 'billing'; $leftmenu = 'kreataxmatch'; $dateStart = ''; $dateEnd = '';
	$searchStatus = 'all'; $searchSupplier = ''; $searchVat = ''; $searchRef = ''; $searchAmount = ''; $searchDolRef = ''; $searchNote = '';
	$sortfield = 'at_date'; $sortorder = 'DESC'; $limit = 2; $page = $pageNumber;
	$param = 'mainmenu=billing&leftmenu=kreataxmatch&action=view';
	$documentsCount = 3; $invoiceCount = 2;
	$invoiceOptionsByPrimaryKey = array(); $invoiceOptionsByVat = array('123456789' => array(11 => 'Invoice 11'));
	$invoiceOptionByInvoiceId = array(11 => 'Invoice 11', 12 => 'Invoice 12');
	$matchResult = array('rows' => array());
	foreach (array(11, 0, 12) as $index => $invoiceId) {
		$matchResult['rows'][] = array('status' => $invoiceId ? 'matched' : 'missing', 'at' => array(
			'stored_rowid' => $index + 1, 'at_document_id' => '123456789012', 'supplier_name' => 'Synthetic supplier',
			'supplier_vat' => '123456789', 'supplier_ref' => str_repeat('LONGREF', 12),
			'invoice_date' => '2026-11-' . (10 - $index), 'total_ttc' => '100.00'),
			'dolibarr' => $invoiceId ? array('rowid' => $invoiceId, 'ref' => 'SYNTHETIC-' . $invoiceId) : array());
	}
	$_SERVER['PHP_SELF'] = '/custom/kreatax/match.php';
	$source = file_get_contents(__DIR__ . '/../match.php');
	$viewStart = strpos($source, '$title = $langs->trans(\'KreaTaxMatchDashboardTitle\')');
	if ($viewStart === false) { throw new RuntimeException('Report view entry point missing'); }
	ob_start();
	eval(substr($source, $viewStart));
	return array(ob_get_clean(), $service->requested);
}

function checkMatchBankView($condition, $message)
{
	if (!$condition) { throw new RuntimeException($message); }
}

$checks = 0;
foreach (array(true, false) as $bank) {
	foreach (array(true, false) as $accounting) {
		list($html, $ids) = renderMatchBankView($bank, $accounting);
		$document = new DOMDocument();
		@$document->loadHTML($html);
		$xpath = new DOMXPath($document);
		$expected = 10 + ($accounting ? 1 : 0) + ($bank ? 6 : 0);
		checkMatchBankView($xpath->query('//table[@id="kreatax-match-table"]/colgroup/col')->length === $expected, 'Column definitions must follow permissions/accounting toggle');
		foreach ($xpath->query('//table[@id="kreatax-match-table"]/tr') as $row) {
			checkMatchBankView($xpath->query('./td|./th', $row)->length === $expected, 'Filters, headers and rows must have matching column counts');
		}
		checkMatchBankView($ids === ($bank ? array(11) : array()), 'Load evidence for visible matched invoices only');
		checkMatchBankView($xpath->query('//form//form')->length === 0, 'Inline POST forms must stay outside the GET list form');
		checkMatchBankView($xpath->query('//input[@name="search_supplier" and @form="searchFormList"]')->length === 1, 'External filters must retain GET form association');
		checkMatchBankView(strpos($html, '<img src=x') === false, 'Bank account references must be escaped');
		checkMatchBankView(strpos($html, 'Reconciled payments (EUR)') !== false || !$bank, 'Allocation currency must be explicit');
		checkMatchBankView($xpath->query('//th[contains(@class,"krea-bank-heading")]')->length === ($bank ? 6 : 0), 'New bank headings must retain the scoped readable layout');
		$checks += 8;
	}
}
list($failedHtml) = renderMatchBankView(true, true, true);
checkMatchBankView(strpos($failedHtml, '>Unavailable</span>') !== false && strpos($failedHtml, '>0.00</td>') === false, 'Query failures must not display successful zero amounts');
list($secondPage, $secondIds) = renderMatchBankView(true, true, false, 1);
checkMatchBankView($secondIds === array(12), 'Pagination must load only the new visible page');
checkMatchBankView(strpos($secondPage, 'ST&lt;&amp;&quot;1') !== false, 'Statement references must be escaped');
checkMatchBankView(substr_count(kreataxmatchBankReconciliationCells(null), '<td') === 6, 'Unmatched AT documents must retain six empty cells');
foreach (array('no_payment', 'nonbank', 'pending', 'partial', 'reconciled', 'unavailable') as $status) {
	checkMatchBankView(strpos(kreataxmatchBankReconciliationCells(array('status' => $status)), 'badge ') !== false, 'Every evidence state must render a labelled badge');
}
print 'PASS: ' . ($checks + 10) . " report rendering, escaping, pagination and state checks.\n";
