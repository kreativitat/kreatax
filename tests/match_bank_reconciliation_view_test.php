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
function price2num($value, $mode = '') { return str_replace(',', '.', (string) $value); }
function dol_buildpath($value, $type = 0) { return $value; }
function complete_head_from_modules(...$args) {}
function llxHeader(...$args) { print '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . dol_escape_htmltag($args[1]) . '</title></head><body class="' . dol_escape_htmltag($args[9]) . '">'; }
function llxFooter() { print '</body></html>'; }
function load_fiche_titre($title, ...$args) { return '<h1>' . dol_escape_htmltag($title) . '</h1>'; }
function dol_get_fiche_head($head, $selected, ...$args) {
	$GLOBALS['matchBankFicheCalls']['head']++;
	$html = '<nav data-selected="' . dol_escape_htmltag($selected) . '">';
	foreach ($head as $tab) { $html .= '<a href="' . dol_escape_htmltag($tab[0]) . '">' . dol_escape_htmltag($tab[1]) . '</a>'; }
	return $html . '</nav>';
}
function dol_get_fiche_end() { $GLOBALS['matchBankFicheCalls']['end']++; return ''; }
function newToken() { return 'synthetic-token'; }
function setEventMessages($message, ...$args) { print '<div class="error">' . dol_escape_htmltag($message) . '</div>'; }
function dol_syslog(...$args) {}
function print_barre_liste($title, ...$args) { print '<div>' . dol_escape_htmltag($title) . (isset($args[10]) ? $args[10] : '') . '</div><input name="limit" value="25"><input name="pageplusone" value="1">'; }
function print_liste_field_titre($label, $file = '', $field = '', $begin = '', $param = '', $attributes = '', $sortfield = '', $sortorder = '', $prefix = '') { print '<th class="' . $prefix . '" ' . $attributes . '>' . $label . '</th>'; }
function getDolGlobalString($name, $default = '') { return $default; }
function getDolGlobalInt($name, $default = 0) { return $default; }
function isModEnabled($module) { return true; }
function accessforbidden(...$args) { throw new RuntimeException('Access denied'); }
function dolGetButtonTitle($label, $help = '', $icon = '', $url = '', $id = '', $status = 1) { return '<a class="btnTitle' . ($status === 1 ? '' : ' refused') . '" href="' . dol_escape_htmltag($url) . '">' . dol_escape_htmltag($label) . '</a>'; }
function GETPOST($name, $type = '') { return isset($GLOBALS['matchBankRequest'][$name]) ? $GLOBALS['matchBankRequest'][$name] : ''; }

class MatchBankViewUser
{
	public $id = 31;
	public $socid = 0;
	public $canReadBank = true;
	public function hasRight(...$path) { return implode('.', $path) !== 'banque.lire' || $this->canReadBank; }
}

class MatchBankViewLangs
{
	private $strings;
	public function __construct($locale = 'en_US')
	{
		$this->strings = array();
		foreach (file(__DIR__ . '/../langs/' . $locale . '/kreataxmatch.lang', FILE_IGNORE_NEW_LINES) as $line) {
			if (preg_match('/^([A-Za-z0-9_]+)=(.*)$/', $line, $match)) {
				$this->strings[$match[1]] = $match[2];
			}
		}
	}
	public function load($name) {}
	public function transnoentitiesnoconv($key) { return $key === 'SeparatorDecimal' ? '.' : $key; }
	public function trans($key, ...$args) { $text = $this->strings[$key] ?? $key; return $args ? vsprintf($text, $args) : $text; }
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
			$account = array('id' => 7, 'ref' => '<img src=x onerror=alert(1)>');
			$status = $id === 12 ? 'reconciled' : 'partial';
			$result[$id] = array('status' => $status, 'reconciled_amount' => '30.00', 'pending_amount' => $status === 'partial' ? '20.00' : '0.00',
				'accounts' => array($account), 'operation_dates' => array('2026-11-10'), 'statements' => array('ST<&"1'),
				'payments' => array(
					array('payment_id' => 201, 'payment_ref' => 'PAY<b>201', 'payment_date' => '2026-11-09', 'amount' => '30.00', 'reconciled' => true,
						'bank_line_id' => 501, 'account' => $account, 'operation_date' => '2026-11-10', 'statement' => 'ST<&"1'),
				));
			if ($status === 'partial') {
				$result[$id]['payments'][] = array('payment_id' => 0, 'payment_ref' => '', 'payment_date' => '', 'amount' => '20.00', 'reconciled' => false,
					'bank_line_id' => 0, 'account' => null, 'operation_date' => '', 'statement' => '');
			}
		}
		return $result;
	}
}

function renderMatchBankView($bankReport = true, $showAccounting = true, $fail = false, $pageNumber = 0, $locale = 'en_US', $canReadBank = true, array $bankFilters = array(), $menuContext = 'billing')
{
	global $langs, $user;
	$conf = (object) array('currency' => 'EUR', 'liste_limit' => 25);
	$db = new class { public function close() {} };
	$langs = new MatchBankViewLangs($locale);
	$service = new MatchBankViewService();
	$service->fail = $fail;
	$matcher = new KreaTaxMatchMatcher();
	$user = new MatchBankViewUser();
	$user->canReadBank = $canReadBank;
	$isBankReconciliationReport = $bankReport;
	$mainmenu = $menuContext === 'bank' ? 'bank' : 'billing';
	$reportPage = '/custom/kreatax/' . ($bankReport ? 'bankreconciliation.php' : 'match.php');
	$reportLeftmenu = $bankReport ? ($mainmenu === 'bank' ? 'kreataxbankreport_bank' : 'kreataxbankreport') : 'kreataxmatch';
	$reportTitleKey = $bankReport ? 'KreaTaxMatchBankReportTitle' : 'KreaTaxMatchDashboardTitle';
	$showAccountingColumn = $showAccounting;
	$canWrite = !$isBankReconciliationReport && $user->hasRight('kreatax', 'match', 'write');
	$leftmenu = $reportLeftmenu; $dateStart = ''; $dateEnd = '';
	$searchStatus = 'all'; $searchSupplier = ''; $searchVat = ''; $searchRef = ''; $searchAmount = ''; $searchDolRef = ''; $searchNote = '';
	$searchBankStatus = 'all'; $searchBankAccount = 0; $searchSent = 'all'; $searchView = 'all';
	$duplicateFirstDocument = !empty($bankFilters['duplicate']);
	unset($bankFilters['duplicate']);
	$firstFiscalStatus = 'matched';
	extract($bankFilters);
	$action = 'view';
	$sortfield = 'at_date'; $sortorder = 'DESC'; $limit = 2; $page = $pageNumber;
	$param = 'mainmenu=' . $mainmenu . '&leftmenu=' . $reportLeftmenu . '&action=view';
	$documentsCount = 3; $invoiceCount = 2;
	$invoiceOptionsByPrimaryKey = array(); $invoiceOptionsByVat = array('123456789' => array(11 => 'Invoice 11'));
	$invoiceOptionByInvoiceId = array(11 => 'Invoice 11', 12 => 'Invoice 12');
	$matchResult = array('rows' => array());
	foreach (array(11, 0, 12) as $index => $invoiceId) {
		$matchResult['rows'][] = array('status' => $index === 0 ? $firstFiscalStatus : ($invoiceId ? 'matched' : 'missing'), 'at' => array(
			'stored_rowid' => $index + 1, 'at_document_id' => '123456789012', 'supplier_name' => 'Synthetic supplier',
			'supplier_vat' => '123456789', 'supplier_ref' => str_repeat('LONGREF', 12),
			'invoice_date' => '2026-11-' . (10 - $index), 'total_ttc' => '100.00'),
			'dolibarr' => $invoiceId ? array('rowid' => $invoiceId, 'ref' => 'SYNTHETIC-' . $invoiceId) : array());
	}
	if (!empty($bankFilters['consultationEvidence'])) {
		$matchResult['rows'][0]['manual_match'] = true;
		$matchResult['rows'][0]['manual_match_note'] = '<b>Reviewed note</b>';
		$matchResult['rows'][0]['at']['sent_to_accountant'] = 1;
	}
	if ($duplicateFirstDocument) {
		$copy = $matchResult['rows'][0];
		$copy['at']['stored_rowid'] = 9;
		$copy['status'] = 'discrepancy';
		$matchResult['rows'][] = $copy;
	}
	$_SERVER['PHP_SELF'] = $reportPage;
	$source = file_get_contents(__DIR__ . '/../match.php');
	$permissionStart = strpos($source, '$canReadBankSupplierInvoices =');
	$permissionEnd = strpos($source, '$isAjaxRequest =', $permissionStart);
	if ($permissionStart === false || $permissionEnd === false) { throw new RuntimeException('Bank report permission gate missing'); }
	eval(substr($source, $permissionStart, $permissionEnd - $permissionStart));
	$urlStart = strpos($source, '$buildRedirectUrl = static function');
	$urlEnd = strpos($source, '$respondJson =', $urlStart);
	if ($urlStart === false || $urlEnd === false) { throw new RuntimeException('Report URL state builder missing'); }
	eval(substr($source, $urlStart, $urlEnd - $urlStart));
	$viewStart = strpos($source, "\n// List computation\n");
	if ($viewStart === false) { throw new RuntimeException('Report list entry point missing'); }
	$GLOBALS['matchBankFicheCalls'] = array('head' => 0, 'end' => 0);
	ob_start();
	eval(substr($source, $viewStart));
	return array(ob_get_clean(), $service->requested, $GLOBALS['matchBankFicheCalls']);
}

function checkMatchBankView($condition, $message)
{
	global $checks;
	$checks++;
	if (!$condition) { throw new RuntimeException($message); }
}

function matchBankViewXPath($html)
{
	$document = new DOMDocument();
	@$document->loadHTML('<?xml encoding="utf-8"?>' . $html);
	return new DOMXPath($document);
}

if (isset($argv[1]) && $argv[1] === '--html') {
	list($html) = renderMatchBankView(($argv[2] ?? 'bank') !== 'legacy', true, false, 0, $argv[3] ?? 'en_US');
	print $html;
	exit;
}

$checks = 0;
foreach (array(true, false) as $bank) {
	foreach (array(true, false) as $accounting) {
		list($html, $ids) = renderMatchBankView($bank, $accounting);
		$xpath = matchBankViewXPath($html);
		$expected = ($bank ? 9 : 10) + ($accounting ? 1 : 0);
		checkMatchBankView($xpath->query('//table[@id="kreatax-match-table"]/colgroup/col')->length === $expected, 'Column definitions must follow permissions/accounting toggle');
		foreach ($xpath->query('//table[@id="kreatax-match-table"]/tr') as $row) {
			$span = 0;
			foreach ($xpath->query('./td|./th', $row) as $cell) {
				$span += max(1, (int) $cell->getAttribute('colspan'));
			}
			checkMatchBankView($span === $expected, 'Filters, headers, rows, details and totals must span every column');
		}
		checkMatchBankView($ids === ($bank ? array(11, 12) : array()), 'Bank evidence covers every searched matched invoice, never unmatched documents');
		checkMatchBankView(($xpath->query('//form[translate(@method,"post","POST")="POST"]')->length === 0) === $bank, 'The report has no record mutation forms; the original fiscal editor retains them');
		checkMatchBankView($xpath->query('//table[@id="kreatax-match-table"]//input[@type="checkbox" and not(@disabled)]')->length === ($bank ? 0 : ($accounting ? 2 : 0)), 'Accountant flags cannot be changed in consultation');
		checkMatchBankView(($xpath->query('//col[@class="krea-col-action"]')->length === 0) === $bank, 'Only the consultation report removes the Actions column');
		checkMatchBankView(($xpath->query('//button[contains(@class,"krea-note-edit-toggle")]|//select[@name="invoice_rowid"]')->length === 0) === $bank, 'Notes and manual matches are editable only in the original fiscal workspace');
		checkMatchBankView($xpath->query('//form//form')->length === 0, 'Inline POST forms must stay outside the GET list form');
		checkMatchBankView($xpath->query('//input[@name="search_supplier" and @form="searchFormList"]')->length === 1, 'External filters must retain GET form association');
		checkMatchBankView(strpos($html, '<img src=x') === false && strpos($html, 'PAY<b>201') === false, 'Bank account and payment references must be escaped');
		checkMatchBankView(strpos($html, 'Bank reconciliation (EUR)') !== false || !$bank, 'Allocation currency must be explicit');
		checkMatchBankView($xpath->query('//th[contains(@class,"krea-bank-heading")]')->length === ($bank ? 2 : 0), 'Bank headings retain the scoped readable layout');
		$reportPath = '/custom/kreatax/' . ($bank ? 'bankreconciliation.php' : 'match.php');
		foreach ($xpath->query('//form[@action]') as $form) {
			checkMatchBankView($form->getAttribute('action') === $reportPath, 'Search and inline actions must submit to their originating report');
		}
		$expectedMenu = $bank ? 'kreataxbankreport' : 'kreataxmatch';
		foreach ($xpath->query('//input[@name="leftmenu"]') as $input) {
			checkMatchBankView($input->getAttribute('value') === $expectedMenu, 'Inline actions retain the correct report menu context');
		}
		checkMatchBankView($xpath->query('//nav[@data-selected]/a')->length === 4, 'Authorized fiscal and bank report readers share all four operational tabs');
		checkMatchBankView($xpath->query('//nav[@data-selected]/a[contains(@href,"bankreconciliation.php")]')->length === 1, 'The shared header includes the bank report tab exactly once');
		checkMatchBankView($xpath->query('//nav')->item(0)->getAttribute('data-selected') === ($bank ? 'bankreport' : 'dashboard'), 'Each report selects its own tab');
		checkMatchBankView(strpos($html, '<title>' . $langs->trans($bank ? 'KreaTaxMatchBankReportTitle' : 'KreaTaxMatchDashboardTitle') . '</title>') !== false, 'Each report uses its own translated page title');
		checkMatchBankView((strpos($xpath->query('//table[@id="kreatax-match-table"]')->item(0)->getAttribute('class'), 'krea-with-bank-reconciliation') !== false) === $bank, 'Only the separate report activates the bank table layout');
		checkMatchBankView((strpos($xpath->query('//body')->item(0)->getAttribute('class'), 'classforhorizontalscrolloftabs') !== false) === $bank, 'The original fiscal report retains its original page shell');
		foreach (array('search_bank_status', 'search_bank_account', 'search_view') as $bankParam) {
			checkMatchBankView(($xpath->query('//*[@name="' . $bankParam . '"]')->length > 0) === $bank, 'Bank list state exists only on the separate report: ' . $bankParam);
		}
		checkMatchBankView(($xpath->query('//select[@name="search_sent"]')->length === 1) === ($bank && $accounting), 'Accountant filter follows the report and accounting setting');
		checkMatchBankView($xpath->query('//a[contains(@class,"krea-summary-card")]')->length === ($bank ? 5 : 0), 'Summary cards render only on the separate report');
		checkMatchBankView($xpath->query('//select[@id="krea-bank-view"]/option')->length === ($bank ? 4 : 0), 'All work-queue views remain available in the separate report selector');
		checkMatchBankView($xpath->query('//a[contains(@class,"krea-view-tab")]')->length === 0, 'Composite bank views no longer add another navigation tab row');
		checkMatchBankView($xpath->query('//nav[contains(@class,"krea-fiscal-tabs")]/a')->length === ($bank ? 5 : 0), 'Only the separate report has five fiscal status tabs');
		checkMatchBankView($xpath->query('//select[@name="search_status"]')->length === ($bank ? 0 : 1), 'The original fiscal status filter remains unchanged while the separate report uses tabs');
		checkMatchBankView(($xpath->query('//a[contains(@href,"action=export_csv")]')->length === 1) === $bank, 'CSV export is offered only on the separate report');
		checkMatchBankView($xpath->query('//tr[contains(@class,"liste_total")]')->length === ($bank ? 1 : 0), 'Page totals render only on the separate report');
		if ($bank) {
			$toggles = $xpath->query('//button[contains(@class,"krea-bank-toggle")]');
			checkMatchBankView($toggles->length === 1, 'Only invoices with recorded payments are expandable');
			$detailId = $toggles->item(0)->getAttribute('aria-controls');
			$detail = $xpath->query('//tr[@id="' . $detailId . '"]');
			checkMatchBankView($detail->length === 1 && $detail->item(0)->hasAttribute('hidden'), 'Payment detail starts collapsed and matches its toggle');
			checkMatchBankView($xpath->query('//tr[@id="' . $detailId . '"]//table[contains(@class,"krea-bank-payments")]/tr[contains(@class,"oddeven")]')->length === 2, 'Every allocation remains listed separately');
			checkMatchBankView($xpath->query('//a[contains(@href,"/compta/bank/line.php?rowid=501")]')->length === 1, 'Owned bank movements link to the native bank line');
			checkMatchBankView(strpos($html, 'ST&lt;&amp;&quot;1') !== false, 'Statement references must be escaped');
			checkMatchBankView(strpos($html, '1 of 2 recorded payments reconciled') !== false, 'Progress uses recorded payment counts');
			checkMatchBankView($xpath->query('//select[@name="search_view" and @form="searchFormList"]')->length === 1, 'Searching, paging and page-size changes keep the selected native view');
			checkMatchBankView($xpath->query('//form[@id="searchFormList"]/input[@name="search_status" and @value="all"]')->length === 1, 'The selected fiscal tab belongs to the native GET paging form');
			checkMatchBankView($xpath->query('//details[contains(@class,"krea-bank-summary") and @open]')->length === 1, 'The summary starts open and retains its native disclosure control');
			checkMatchBankView($xpath->query('//details[contains(@class,"krea-bank-summary")]//a[contains(@class,"krea-summary-card")]')->length === 5, 'The summary retains every existing metric and card link');
			checkMatchBankView($xpath->query('//details[contains(@class,"krea-bank-summary")]//div[contains(@class,"krea-source-counts")]')->length === 1, 'Loaded-source counts are contained in the summary');
			checkMatchBankView($xpath->query('//table[@id="kreatax-match-table"]//span[contains(@class,"krea-fiscal-badge")]/parent::td/div[contains(@class,"krea-at-id-cell")]')->length === 2, 'Each fiscal state stays with its AT document after removing the dedicated column');
			checkMatchBankView($xpath->query('//table[@id="kreatax-match-table"]/tr[contains(@class,"liste_titre")]/th[text()="Status"]')->length === 0, 'The separate report has no redundant fiscal status header');
			$noPaymentHref = $xpath->query('//a[contains(@class,"krea-summary-card")]')->item(2)->getAttribute('href');
			checkMatchBankView(strpos($noPaymentHref, 'search_bank_status=no_payment') !== false && strpos($noPaymentHref, 'search_view=') === false, 'Card targets clear views that would empty their list');
			checkMatchBankView($xpath->query('//select[@name="search_bank_status" and @form="searchFormList"]')->length === 1, 'Consultation retains the bank-state GET filter');
		}
	}
}
foreach (array('bank', 'billing') as $context) {
	list($consultationHtml) = renderMatchBankView(true, true, false, 0, 'en_US', true, array('consultationEvidence' => true), $context);
	$consultationXpath = matchBankViewXPath($consultationHtml);
	checkMatchBankView($consultationXpath->query('//form[translate(@method,"post","POST")="POST"]')->length === 0, 'Bank and Billing reports cannot edit a stored manual match');
	checkMatchBankView($consultationXpath->query('//td[contains(@class,"krea-note-cell")]//button|//td[contains(@class,"krea-note-cell")]//input')->length === 0 && strpos($consultationHtml, '&lt;b&gt;Reviewed note&lt;/b&gt;') !== false, 'Stored notes remain visible and escaped without an editor');
	checkMatchBankView($consultationXpath->query('//td[contains(@class,"krea-sent-cell")]/input[@checked and @disabled]')->length === 1, 'Existing accountant delivery state remains visible and immutable');
}
list($failedHtml) = renderMatchBankView(true, true, true);
checkMatchBankView(strpos($failedHtml, '>Unavailable</span>') !== false && strpos($failedHtml, '>0.00</td>') === false, 'Query failures must not display successful zero amounts');
checkMatchBankView(strpos($failedHtml, 'btnTitle refused') !== false, 'Export is disabled while bank evidence is unavailable');
$failedXpath = matchBankViewXPath($failedHtml);
checkMatchBankView($failedXpath->query('//*[contains(@class,"error") and not(ancestor::details)]')->length === 1, 'A failed bank lookup stays visibly reported outside the summary');
foreach (array(0, 1, 2) as $cardIndex) {
	checkMatchBankView($failedXpath->query('//span[@class="krea-summary-value"]')->item($cardIndex)->textContent === 'Unavailable', 'Failed lookups never show bank card values as zero: ' . $cardIndex);
	checkMatchBankView(strpos($failedXpath->query('//a[contains(@class,"krea-summary-card")]')->item($cardIndex)->textContent, '0 of 0') === false, 'Failed lookups never show bank card subtitles as zero: ' . $cardIndex);
}
foreach ($failedXpath->query('//select[@id="krea-bank-view"]/option') as $tabIndex => $tab) {
	checkMatchBankView(($tabIndex === 3) === (strpos($tab->textContent, 'Unavailable') === false), 'Failed lookups mark bank-derived view counts unavailable');
}
list($duplicateHtml) = renderMatchBankView(true, true, false, 0, 'en_US', true, array('duplicate' => true));
$duplicateValues = matchBankViewXPath($duplicateHtml)->query('//span[@class="krea-summary-value"]');
checkMatchBankView($duplicateValues->item(0)->textContent === '60.00' && $duplicateValues->item(1)->textContent === '20.00', 'Two AT documents for one invoice count that invoice once in bank totals');
checkMatchBankView($duplicateValues->item(3)->textContent === '1', 'Fiscal discrepancy counts AT documents');
list($sentHtml) = renderMatchBankView(true, true, false, 0, 'en_US', true, array('searchSent' => 'yes'));
checkMatchBankView(strpos($sentHtml, '>SYNTHETIC-1') === false, 'Sent filter excludes documents not sent to the accountant');
list($sentOffHtml) = renderMatchBankView(true, false, false, 0, 'en_US', true, array('searchSent' => 'yes'));
checkMatchBankView(strpos($sentOffHtml, '>SYNTHETIC-11<') !== false, 'Sent filter is ignored when the accounting column is disabled');
list($secondPage, $secondIds) = renderMatchBankView(true, true, false, 1);
checkMatchBankView($secondIds === array(11, 12), 'Pagination keeps full-result bank totals');
checkMatchBankView(matchBankViewXPath($secondPage)->query('//button[contains(@class,"krea-bank-toggle")]')->length === 1 && strpos($secondPage, '>SYNTHETIC-12<') !== false, 'The second page renders its own invoice detail');
list($reconciledHtml) = renderMatchBankView(true, true, false, 0, 'en_US', true, array('searchBankStatus' => 'reconciled'));
checkMatchBankView(substr_count($reconciledHtml, 'SYNTHETIC-12') >= 1 && substr_count($reconciledHtml, '>SYNTHETIC-11<') === 0, 'Bank status filter applies before pagination');
list($awaitingHtml) = renderMatchBankView(true, true, false, 0, 'en_US', true, array('searchView' => 'awaiting'));
checkMatchBankView(substr_count($awaitingHtml, '>SYNTHETIC-11<') === 1 && substr_count($awaitingHtml, '>SYNTHETIC-12<') === 0, 'Awaiting view lists only invoices with pending recorded payments');
list($attentionHtml) = renderMatchBankView(true, true, false, 0, 'en_US', true, array('searchView' => 'attention'));
$attentionXpath = matchBankViewXPath($attentionHtml);
checkMatchBankView($attentionXpath->query('//select[@id="krea-bank-view"]/option[@selected]')->item(0)->textContent === 'Needs attention (2)', 'Needs attention counts discrepancies, missing documents and pending bank evidence');
list($accountHtml) = renderMatchBankView(true, true, false, 0, 'en_US', true, array('searchBankAccount' => 99));
checkMatchBankView(strpos($accountHtml, '>SYNTHETIC-1') === false, 'Bank account filter excludes invoices without that account');
list($selectedAccountHtml) = renderMatchBankView(true, true, false, 0, 'en_US', true, array('searchBankAccount' => 7, 'searchSent' => 'yes'));
$selectedAccountCards = matchBankViewXPath($selectedAccountHtml)->query('//a[contains(@class,"krea-summary-card")]');
foreach ($selectedAccountCards as $card) {
	$cardQuery = array();
	parse_str(parse_url($card->getAttribute('href'), PHP_URL_QUERY), $cardQuery);
	checkMatchBankView(!isset($cardQuery['search_bank_account']) || $cardQuery['search_bank_account'] === '0', 'Summary cards clear account selections excluded from their summary scope');
	checkMatchBankView(!isset($cardQuery['search_sent']) || $cardQuery['search_sent'] === 'all', 'Summary cards clear accountant selections excluded from their summary scope');
}
$noPaymentCardQuery = array();
parse_str(parse_url($selectedAccountCards->item(2)->getAttribute('href'), PHP_URL_QUERY), $noPaymentCardQuery);
checkMatchBankView($noPaymentCardQuery['search_bank_status'] === 'no_payment' && !isset($noPaymentCardQuery['search_bank_account']), 'The no-payment card removes an account selection that would exclude every unpaid invoice');
$reconciledCardQuery = array();
parse_str(parse_url($selectedAccountCards->item(0)->getAttribute('href'), PHP_URL_QUERY), $reconciledCardQuery);
checkMatchBankView(($reconciledCardQuery['search_bank_status'] ?? '') === 'has_reconciled' && !isset($reconciledCardQuery['search_view']), 'The reconciled amount card selects all contributing invoices including partial reconciliation');
list($hasReconciledHtml) = renderMatchBankView(true, true, false, 0, 'en_US', true, array('searchBankStatus' => 'has_reconciled'));
checkMatchBankView(strpos($hasReconciledHtml, '>SYNTHETIC-11<') !== false && strpos($hasReconciledHtml, '>SYNTHETIC-12<') !== false, 'The contributing-payment filter includes partial and fully reconciled invoices');
checkMatchBankView(matchBankViewXPath($hasReconciledHtml)->query('//select[@id="krea-bank-view"]/option')->length === 4, 'The contributing-payment filter does not add another work-queue view');

list($tabStateHtml) = renderMatchBankView(true, true, false, 2, 'en_US', true, array(
	'searchStatus' => 'manual', 'firstFiscalStatus' => 'manual', 'searchView' => 'awaiting',
	'searchBankStatus' => 'partial', 'searchBankAccount' => 7, 'searchSent' => 'no',
	'searchSupplier' => 'Synthetic', 'searchVat' => '123', 'searchRef' => 'LONG',
	'searchAmount' => '100', 'searchDolRef' => 'SYNTHETIC', 'searchNote' => '',
	'dateStart' => '2026-01-01', 'dateEnd' => '2026-12-31',
), 'bank');
$tabStateXpath = matchBankViewXPath($tabStateHtml);
checkMatchBankView($tabStateXpath->query('//nav[contains(@class,"krea-fiscal-tabs")]/a[@aria-current="page"]')->item(0)->textContent === 'Manual', 'Exactly the active fiscal tab is marked for assistive technology');
checkMatchBankView($tabStateXpath->query('//form[@id="searchFormList"]/input[@name="search_status"]')->item(0)->getAttribute('value') === 'manual', 'Native paging carries the active fiscal tab');
checkMatchBankView($tabStateXpath->query('//select[@name="search_view"]/option[@selected]')->item(0)->getAttribute('value') === 'awaiting', 'The bank view is visibly selected beside fiscal tabs');
foreach ($tabStateXpath->query('//nav[contains(@class,"krea-fiscal-tabs")]/a') as $index => $tab) {
	$query = array();
	parse_str(parse_url($tab->getAttribute('href'), PHP_URL_QUERY), $query);
	checkMatchBankView(($query['search_status'] ?? 'all') === array('all', 'matched', 'manual', 'missing', 'discrepancy')[$index] && $query['page'] === '0', 'Fiscal tabs retain all five existing status contracts and reset pagination');
	foreach (array('mainmenu' => 'bank', 'leftmenu' => 'kreataxbankreport_bank', 'search_view' => 'awaiting', 'search_bank_status' => 'partial', 'search_bank_account' => '7', 'search_sent' => 'no', 'search_supplier' => 'Synthetic', 'search_vat' => '123', 'search_ref' => 'LONG', 'search_amount' => '100', 'search_dol_ref' => 'SYNTHETIC', 'date_start' => '2026-01-01', 'date_end' => '2026-12-31', 'sortfield' => 'at_date', 'sortorder' => 'DESC', 'limit' => '2') as $key => $value) {
		checkMatchBankView(($query[$key] ?? null) === $value, 'Changing the fiscal tab preserves list context: ' . $key);
	}
}

$reportSource = file_get_contents(__DIR__ . '/../match.php');
$resetStart = strpos($reportSource, '// Remove-filter / new-search resets to page 0');
$resetEnd = strpos($reportSource, '// $param', $resetStart);
foreach (array(true, false) as $isBankReconciliationReport) {
	$GLOBALS['matchBankRequest'] = array('button_removefilter' => '1');
	$searchStatus = 'manual'; $searchView = 'awaiting'; $page = 9;
	$searchSupplier = $searchVat = $searchRef = $searchAmount = $searchDolRef = $searchNote = 'clear me';
	$searchBankStatus = 'partial'; $searchBankAccount = 7; $searchSent = 'yes';
	eval(substr($reportSource, $resetStart, $resetEnd - $resetStart));
	checkMatchBankView($searchStatus === ($isBankReconciliationReport ? 'manual' : 'all') && $searchView === ($isBankReconciliationReport ? 'awaiting' : 'all'), 'Removing filters preserves separate-report navigation and retains original fiscal reset behavior');
	checkMatchBankView($page === 0 && $searchSupplier === '' && $searchVat === '' && $searchRef === '' && $searchAmount === '' && $searchDolRef === '' && $searchNote === '' && $searchBankStatus === 'all' && $searchBankAccount === 0 && $searchSent === 'all', 'Removing filters clears header filters and restarts native paging');
}
$GLOBALS['matchBankRequest'] = array();

foreach (array(array(), array('searchStatus' => 'missing'), array('searchStatus' => 'manual', 'firstFiscalStatus' => 'manual'), array('searchStatus' => 'discrepancy', 'duplicate' => true), array('searchBankAccount' => 99), array('duplicate' => true), array('searchView' => 'reconciled')) as $case) {
	foreach (array(true, false) as $accounting) {
		list($caseHtml) = renderMatchBankView(true, $accounting, false, 0, 'en_US', true, $case);
		$caseXpath = matchBankViewXPath($caseHtml);
		foreach ($caseXpath->query('//table[@id="kreatax-match-table"]/tr') as $row) {
			$span = 0;
			foreach ($caseXpath->query('./td|./th', $row) as $cell) { $span += max(1, (int) $cell->getAttribute('colspan')); }
			checkMatchBankView($span === 9 + ($accounting ? 1 : 0), 'Header filters, data, expanded payment details and page totals align across seven result variants');
		}
	}
}
foreach (kreataxmatchBankStatuses() as $status => $definition) {
	checkMatchBankView(strpos(kreataxmatchBankStatusCell($status === 'no_invoice' ? null : array('status' => $status)), 'badge ') !== false, 'Every evidence state must render a labelled badge: ' . $status);
}
checkMatchBankView(kreataxmatchBankEvidenceCell(null) === '<td class="krea-bank-cell opacitymedium">-</td>', 'Unmatched AT documents keep one empty evidence cell');
checkMatchBankView(kreataxmatchBankStatusKey(array('status' => 'no_invoice')) === 'unavailable' && kreataxmatchBankStatusKey(array()) === 'unavailable', 'Unknown projections are never shown as a known state');
checkMatchBankView(kreataxmatchCsvValue(' =1+1') === "' =1+1" && kreataxmatchCsvValue("\t1") === "'\t1", 'CSV guard covers formulas behind leading whitespace');
$langs = new MatchBankViewLangs('en_US');
$csvRows = array(
	array('status' => 'matched', 'at' => array('at_document_id' => '1', 'supplier_name' => '=cmd()', 'supplier_vat' => '1', 'supplier_ref' => 'R;1', 'invoice_date' => '2026-11-01', 'total_ttc' => '-10.50', 'sent_to_accountant' => 1),
		'dolibarr' => array('rowid' => 11, 'ref' => 'SI-1'), 'bank_status' => 'partial',
		'bank' => array('status' => 'partial', 'reconciled_amount' => '30.00000000', 'pending_amount' => '20.00000000', 'accounts' => array(array('id' => 1, 'ref' => 'BANK A'), array('id' => 2, 'ref' => 'BANK B')), 'operation_dates' => array('2026-11-02', '2026-11-03'), 'statements' => array('S1', 'S2'))),
	array('status' => 'matched', 'at' => array('total_ttc' => '5'), 'dolibarr' => array('rowid' => 12), 'bank_status' => 'unavailable', 'bank' => array('status' => 'unavailable', 'reconciled_amount' => '9')),
	array('status' => 'missing', 'at' => array('total_ttc' => '7'), 'dolibarr' => array(), 'bank_status' => 'no_invoice', 'bank' => null),
);
foreach (array(true => 16, false => 15) as $withAccounting => $width) {
	$csvLines = kreataxmatchBankReportCsvLines($csvRows, array('matched' => 'Matched', 'missing' => 'Missing'), (bool) $withAccounting, 'EUR');
	checkMatchBankView(count($csvLines) === 4 && count(array_unique(array_map('count', $csvLines))) === 1 && count($csvLines[0]) === $width, 'CSV header and lines keep one width with and without the accounting column');
}
$csvLines = kreataxmatchBankReportCsvLines($csvRows, array('matched' => 'Matched', 'missing' => 'Missing'), true, 'EUR');
$commaLines = kreataxmatchBankReportCsvLines($csvRows, array('matched' => 'Matched'), true, 'EUR', ',');
checkMatchBankView($commaLines[1][6] === '-10,50' && $commaLines[1][9] === '30,00000000' && kreataxmatchBankReportCsvLines($csvRows, array(), true, 'EUR', 'x')[1][6] === '-10.50', 'CSV amounts follow the language decimal separator and reject invalid separators');
$negativeCsvRows = $csvRows;
$negativeCsvRows[0]['bank']['reconciled_amount'] = '-30.00000000';
$negativeCsvRows[0]['manual_match_note'] = " \t=1+1";
$negativeCsvLines = kreataxmatchBankReportCsvLines($negativeCsvRows, array('matched' => 'Matched'), true, 'EUR', ',');
$csvStream = fopen('php://temp', 'w+');
foreach ($negativeCsvLines as $line) {
	fputcsv($csvStream, array_map('kreataxmatchCsvValue', $line), ';', '"', '');
}
rewind($csvStream);
fgetcsv($csvStream, 0, ';', '"', '');
$negativeCsvLine = fgetcsv($csvStream, 0, ';', '"', '');
fclose($csvStream);
checkMatchBankView($negativeCsvLine[6] === '-10,50' && $negativeCsvLine[9] === '-30,00000000', 'Localized negative amounts remain numeric through the full guarded CSV pipeline');
checkMatchBankView($negativeCsvLine[2] === "'=cmd()" && $negativeCsvLine[15] === "' \t=1+1", 'The guarded CSV pipeline neutralizes text formulas behind whitespace');
checkMatchBankView(kreataxmatchCsvValue(" \t=1+1") === "' \t=1+1" && kreataxmatchCsvValue(" \r=1+1") === "' \r=1+1", 'CSV formula detection removes leading spaces and control whitespace before checking prefixes');
foreach (array('-10,50+1', '-1,2*3', '-SUM(1,2)', '-10,50;=1+1') as $formula) {
	checkMatchBankView(kreataxmatchCsvValue($formula) === "'" . $formula, 'Comma-decimal numeric recognition must not allow a formula: ' . $formula);
}
checkMatchBankView($csvLines[1][6] === '-10.50' && $csvLines[1][9] === '30.00000000' && $csvLines[1][11] === 'BANK A, BANK B' && $csvLines[1][12] === '2026-11-02, 2026-11-03', 'CSV keeps signed amounts and every account and date');
checkMatchBankView(kreataxmatchCsvValue($csvLines[1][2]) === "'=cmd()" && $csvLines[1][14] === 'Yes', 'CSV text cells pass through the formula guard');
checkMatchBankView($csvLines[2][8] === 'Unavailable' && $csvLines[2][9] === '' && $csvLines[3][8] === 'No supplier invoice' && $csvLines[3][9] === '', 'CSV never exports amounts for unavailable or unmatched rows');
$duplicateCsvRows = $csvRows;
$duplicateCsvDocument = $csvRows[0];
$duplicateCsvDocument['at']['at_document_id'] = '2';
$duplicateCsvDocument['at']['supplier_ref'] = 'DUPLICATE-AT-ROW';
$duplicateCsvRows[] = $duplicateCsvDocument;
$duplicateCsvLines = kreataxmatchBankReportCsvLines($duplicateCsvRows, array('matched' => 'Matched', 'missing' => 'Missing'), true, 'EUR');
checkMatchBankView(count($duplicateCsvLines) === 5 && $duplicateCsvLines[4][1] === '2' && $duplicateCsvLines[4][4] === 'DUPLICATE-AT-ROW' && $duplicateCsvLines[4][6] === '-10.50', 'CSV retains every AT document even when several point to one supplier invoice');
checkMatchBankView($duplicateCsvLines[1][9] === '30.00000000' && $duplicateCsvLines[1][10] === '20.00000000' && $duplicateCsvLines[4][9] === '' && $duplicateCsvLines[4][10] === '', 'CSV exports bank allocations only for the first occurrence of each supplier invoice');
$exportedReconciled = '0';
$exportedPending = '0';
foreach (array_slice($duplicateCsvLines, 1) as $line) {
	$exportedReconciled = kreataxmatchDecimalAdd($exportedReconciled, $line[9]);
	$exportedPending = kreataxmatchDecimalAdd($exportedPending, $line[10]);
}
checkMatchBankView($exportedReconciled === '30.00000000' && $exportedPending === '20.00000000', 'CSV bank column sums agree with totals counted once per invoice');
checkMatchBankView(kreataxmatchCsvValue('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")" && kreataxmatchCsvValue('-12.50') === '-12.50' && kreataxmatchCsvValue('@x') === "'@x", 'CSV text is protected from formula injection without altering amounts');
checkMatchBankView(kreataxmatchDecimalAdd('0.1', '0.2') === '0.30000000' && kreataxmatchDecimalAdd('-30', '10.5') === '-19.50000000', 'Totals use decimal arithmetic');
checkMatchBankView(kreataxmatchDecimalAdd(0.00000001, '1') === '1.00000001' && kreataxmatchDecimalAdd('1e-8', '-1E-8') === '0.00000000', 'Totals accept tiny float and scientific-notation numeric inputs');
checkMatchBankView(kreataxmatchDecimalAdd('0.12345678', '1e-8') === '0.12345679' && kreataxmatchDecimalAdd('999999999999999.12345678', '0.00000001') === '999999999999999.12345679', 'Scientific normalization preserves eight decimal places in existing decimal source strings');
list($portugueseHtml) = renderMatchBankView(true, true, false, 0, 'pt_PT');
checkMatchBankView(strpos($portugueseHtml, '>Ações</th>') === false, 'The consultation report has no Actions column');
checkMatchBankView(strpos($portugueseHtml, 'Reconciliação bancária (EUR)') !== false && strpos($portugueseHtml, 'Pagamentos por reconciliar') !== false && strpos($portugueseHtml, 'Requer atenção') !== false, 'Portuguese bank report labels are translated');
checkMatchBankView(strpos($portugueseHtml, '<title>' . $langs->trans('KreaTaxMatchBankReportTitle') . '</title>') !== false, 'Separate report title is translated in European Portuguese');
list($fiscalOnlyHtml, $fiscalOnlyIds) = renderMatchBankView(false, true, false, 0, 'en_US', false);
checkMatchBankView($fiscalOnlyIds === array() && matchBankViewXPath($fiscalOnlyHtml)->query('//th[contains(@class,"krea-bank-heading")]')->length === 0, 'Fiscal readers retain the original report without bank permissions');
checkMatchBankView(matchBankViewXPath($fiscalOnlyHtml)->query('//nav[@data-selected]/a')->length === 3, 'Fiscal-only readers retain their original three operational tabs');
list($bankMenuHtml, , $bankMenuFicheCalls) = renderMatchBankView(true, true, false, 0, 'en_US', true, array(), 'bank');
$bankMenuXpath = matchBankViewXPath($bankMenuHtml);
checkMatchBankView($bankMenuXpath->query('//nav[@data-selected]')->length === 0, 'The Bank entry omits module navigation tabs');
checkMatchBankView($bankMenuFicheCalls === array('head' => 0, 'end' => 0), 'The Bank entry omits both native fiche wrappers together');
checkMatchBankView($bankMenuXpath->query('//nav[contains(@class,"krea-fiscal-tabs")]/a')->length === 5, 'The Bank entry retains all five fiscal status tabs');
foreach ($bankMenuXpath->query('//input[@name="mainmenu"]') as $input) {
	checkMatchBankView($input->getAttribute('value') === 'bank', 'Bank report search and inline actions preserve the Bank main menu');
}
foreach ($bankMenuXpath->query('//input[@name="leftmenu"]') as $input) {
	checkMatchBankView($input->getAttribute('value') === 'kreataxbankreport_bank', 'Bank report search and inline actions preserve the distinct Bank left-menu entry');
}
foreach ($bankMenuXpath->query('//nav[@data-selected]/a[contains(@href,"bankreconciliation.php")]|//a[contains(@class,"krea-summary-card")]|//a[contains(@class,"krea-view-tab")]|//a[contains(@href,"action=export_csv")]') as $link) {
	$linkQuery = array();
	parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $linkQuery);
	checkMatchBankView(($linkQuery['mainmenu'] ?? '') === 'bank' && ($linkQuery['leftmenu'] ?? '') === 'kreataxbankreport_bank', 'Bank report tab, filters, summary cards and CSV links stay in the Bank menu');
}
foreach (array(true, false) as $bankMode) {
	list($billingHtml, , $billingFicheCalls) = renderMatchBankView($bankMode);
	checkMatchBankView(matchBankViewXPath($billingHtml)->query('//nav[@data-selected]/a')->length === 4 && $billingFicheCalls === array('head' => 1, 'end' => 1), 'Both Billing reports retain their module tabs and balanced native fiche wrapper');
}
list($originalBankContextHtml, , $originalBankFicheCalls) = renderMatchBankView(false, true, false, 0, 'en_US', true, array(), 'bank');
checkMatchBankView(matchBankViewXPath($originalBankContextHtml)->query('//nav[@data-selected]/a')->length === 4 && $originalBankFicheCalls === array('head' => 1, 'end' => 1), 'A Bank query parameter alone cannot remove the original fiscal report tabs');
$bankDenied = false;
try { renderMatchBankView(true, true, false, 0, 'en_US', false); } catch (RuntimeException $e) { $bankDenied = $e->getMessage() === 'Access denied'; }
checkMatchBankView($bankDenied, 'Direct access to the separate bank report requires native bank read permission');
print 'PASS: ' . $checks . " report rendering, escaping, route, filter, pagination and state checks.\n";
