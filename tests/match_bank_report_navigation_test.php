<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Native menu evaluation and report routes; no application or DB bootstrap. */
define('DOL_DOCUMENT_ROOT', getenv('KREATAX_DOLIBARR_ROOT') ?: dirname(__DIR__, 3));
define('DOL_URL_ROOT', '');
define('MAIN_DB_PREFIX', 'navigation_test_');
require_once DOL_DOCUMENT_ROOT . '/core/lib/functions.lib.php';
require_once __DIR__ . '/../core/modules/modKreaTax.class.php';
require_once __DIR__ . '/../lib/kreataxmatch.lib.php';

class MatchBankNavigationUser
{
	public $id = 31;
	public $socid = 0;
	public $rights = array('kreatax.match.read', 'banque.lire', 'fournisseur.facture.lire');
	public function hasRight(...$path) { return in_array(implode('.', $path), $this->rights, true); }
}

class MatchBankNavigationLangs
{
	public function load($name) {}
	public function trans($key) { return $key; }
}

$conf = (object) array(
	'entity' => 7, 'global' => new stdClass(), 'tzuserinputkey' => 'gmt', 'liste_limit' => 25,
	'modules' => array('kreatax' => 1, 'bank' => 1, 'fournisseur' => 1),
	'file' => (object) array('dol_document_root' => array('main' => DOL_DOCUMENT_ROOT)),
);
$user = new MatchBankNavigationUser();
$module = new modKreaTax(null);
$checks = 0;
function checkMatchBankNavigation($condition, $message)
{
	global $checks;
	$checks++;
	if (!$condition) { throw new RuntimeException($message); }
}

$originalMenus = array_values(array_filter($module->menu, static function ($menu) { return $menu['leftmenu'] === 'kreataxmatch'; }));
$bankMenus = array_values(array_filter($module->menu, static function ($menu) { return $menu['leftmenu'] === 'kreataxbankreport'; }));
$bankSectionMenus = array_values(array_filter($module->menu, static function ($menu) { return $menu['leftmenu'] === 'kreataxbankreport_bank'; }));
checkMatchBankNavigation(count($originalMenus) === 1 && count($bankMenus) === 1, 'Original and separate bank reports each require exactly one menu entry');
checkMatchBankNavigation(count($bankSectionMenus) === 1, 'The Bank section contains exactly one additional link to the same report');
$original = $originalMenus[0];
$bank = $bankMenus[0];
$bankSection = $bankSectionMenus[0];
checkMatchBankNavigation($original['url'] === '/custom/kreatax/match.php?mainmenu=billing&leftmenu=kreataxmatch&action=view', 'The existing fiscal report menu must retain its original route');
checkMatchBankNavigation($bank['url'] === '/custom/kreatax/bankreconciliation.php?mainmenu=billing&leftmenu=kreataxbankreport&action=view', 'The new report requires its own fixed menu route');
checkMatchBankNavigation($bank['titre'] === 'KreaTaxMatchBankReportTitle' && $bank['mainmenu'] === 'billing' && $bank['position'] === 1996, 'The separate report belongs beside fiscal matching in Billing');
checkMatchBankNavigation($bank['user'] === 0, 'The bank report menu is internal-only');
checkMatchBankNavigation($bankSection['url'] === '/custom/kreatax/bankreconciliation.php?mainmenu=bank&leftmenu=kreataxbankreport_bank&action=view', 'The Bank menu uses its distinct main and left-menu context');
checkMatchBankNavigation($bankSection['fk_menu'] === 'fk_mainmenu=bank,fk_leftmenu=bank' && $bankSection['mainmenu'] === 'bank' && $bankSection['position'] === 180, 'The report link sits under the native Bank left-menu parent');
foreach (array('titre', 'langs', 'enabled', 'perms', 'user', 'target') as $field) {
	checkMatchBankNavigation($bankSection[$field] === $bank[$field], 'The Bank and Billing links share the same report policy: ' . $field);
}
checkMatchBankNavigation(verifCond($bank['perms']) === true, 'Native evaluator accepts all required bank report read permissions');
checkMatchBankNavigation(verifCond($bankSection['perms']) === true, 'Native evaluator accepts the same read permissions in the Bank menu');
foreach (array('kreatax.match.read', 'banque.lire', 'fournisseur.facture.lire') as $right) {
	$user->rights = array_values(array_diff((new MatchBankNavigationUser())->rights, array($right)));
	checkMatchBankNavigation(verifCond($bank['perms']) === false && verifCond($bankSection['perms']) === false, 'Both report menu entries deny missing permission: ' . $right);
}
$user = new MatchBankNavigationUser();
$user->rights = array('kreatax.match.read');
checkMatchBankNavigation(verifCond($original['perms']) === true && verifCond($bank['perms']) === false, 'Fiscal readers retain the existing report without gaining bank access');
$user = new MatchBankNavigationUser();
$user->socid = 4;
checkMatchBankNavigation(verifCond($bank['perms']) === false, 'External users cannot see the bank report menu');
$user->socid = 0;
$user->id = 0;
checkMatchBankNavigation(verifCond($bank['perms']) === false, 'Anonymous context cannot see the bank report menu');
$user = new MatchBankNavigationUser();
$conf->global->MAIN_USE_NEW_SUPPLIERMOD = '1';
checkMatchBankNavigation(verifCond($bank['perms']) === false, 'The new supplier module requires its own invoice read right');
$user->rights[] = 'supplier_invoice.lire';
checkMatchBankNavigation(verifCond($bank['perms']) === true, 'The new native supplier invoice read permission is accepted');
$user->rights = array_values(array_diff($user->rights, array('fournisseur.facture.lire')));
checkMatchBankNavigation(verifCond($bank['perms']) === true, 'The new supplier permission does not require the retired permission as well');
$conf->global->MAIN_USE_NEW_SUPPLIERMOD = '';
$user = new MatchBankNavigationUser();

checkMatchBankNavigation(verifCond($bank['enabled']) === true, 'The report menu is enabled with its native module dependencies');
$conf->global->KREATAXMATCH_ENABLED = 0;
checkMatchBankNavigation(verifCond($bank['enabled']) === false, 'The bank report menu respects the existing fiscal feature switch');
$conf->global->KREATAXMATCH_ENABLED = 1;
unset($conf->modules['bank']);
checkMatchBankNavigation(verifCond($bank['enabled']) === false, 'The bank report menu requires the native bank module');
$conf->modules['bank'] = 1;
unset($conf->modules['fournisseur']);
checkMatchBankNavigation(verifCond($bank['enabled']) === false, 'The bank report menu requires supplier invoices');
$conf->global->MAIN_USE_NEW_SUPPLIERMOD = '1';
$conf->modules['supplier_invoice'] = 1;
checkMatchBankNavigation(verifCond($bank['enabled']) === true, 'The new supplier invoice module satisfies the module dependency');
$conf->global->MAIN_USE_NEW_SUPPLIERMOD = '';
$conf->modules['fournisseur'] = 1;

$langs = new MatchBankNavigationLangs();
$db = new class { public function query($sql) { throw new RuntimeException('Navigation must never query or change the database.'); } };
$sharedHead = null;
foreach (array('match.php' => 'dashboard', 'documents.php' => 'documents', 'download.php' => 'download', 'bankreconciliation.php' => 'bankreport') as $page => $tabId) {
	$_SERVER['PHP_SELF'] = '/custom/kreatax/' . $page;
	$head = kreataxmatchPrepareHead();
	checkMatchBankNavigation(array_column($head, 2) === array('dashboard', 'documents', 'download', 'bankreport'), 'Authorized readers see the same four tabs from ' . $page);
	checkMatchBankNavigation(count(array_filter($head, static function ($tab) { return $tab[2] === 'bankreport'; })) === 1, 'The bank report tab is not duplicated from ' . $page);
	checkMatchBankNavigation($head[array_search($tabId, array_column($head, 2), true)][2] === $tabId, 'The shared header retains the caller selection identity for ' . $page);
	checkMatchBankNavigation($sharedHead === null || $head === $sharedHead, 'Tab labels and routes do not vary with the current operational page');
	$sharedHead = $head;
}
checkMatchBankNavigation($sharedHead[3][0] === '/custom/kreatax/bankreconciliation.php?mainmenu=billing&leftmenu=kreataxbankreport&action=view', 'The shared bank tab points to the distinct authorized report route');
$bankContextHead = kreataxmatchPrepareHead('bank');
checkMatchBankNavigation($bankContextHead[3][0] === '/custom/kreatax/bankreconciliation.php?mainmenu=bank&leftmenu=kreataxbankreport_bank&action=view', 'The shared bank report tab retains Bank context when requested');
checkMatchBankNavigation(array_slice($bankContextHead, 0, 3) === array_slice($sharedHead, 0, 3), 'Bank context never changes the original three fiscal tab routes');
foreach (array('', 'billing', 'BANK', 'https://invalid.example/bank') as $context) {
	checkMatchBankNavigation(kreataxmatchPrepareHead($context) === $sharedHead, 'Unknown or non-Bank tab context falls back to the existing Billing routes');
}
foreach (array('kreatax.match.read', 'banque.lire', 'fournisseur.facture.lire') as $right) {
	$user->rights = array_values(array_diff((new MatchBankNavigationUser())->rights, array($right)));
	checkMatchBankNavigation(array_column(kreataxmatchPrepareHead(), 2) === array('dashboard', 'documents', 'download'), 'The shared bank tab requires permission: ' . $right);
}
$user = new MatchBankNavigationUser();
$user->socid = 4;
checkMatchBankNavigation(count(kreataxmatchPrepareHead()) === 3, 'External users cannot receive the shared bank report tab');
$user->socid = 0;
$user->id = 0;
checkMatchBankNavigation(count(kreataxmatchPrepareHead()) === 3, 'Anonymous contexts cannot receive the shared bank report tab');
$user = null;
checkMatchBankNavigation(count(kreataxmatchPrepareHead()) === 3, 'Missing user context retains only the existing fiscal navigation');
$user = new MatchBankNavigationUser();
$conf->global->KREATAXMATCH_ENABLED = 0;
checkMatchBankNavigation(count(kreataxmatchPrepareHead()) === 3, 'The shared bank report tab respects the fiscal feature switch');
$conf->global->KREATAXMATCH_ENABLED = 1;
unset($conf->modules['bank']);
checkMatchBankNavigation(count(kreataxmatchPrepareHead()) === 3, 'The shared bank report tab requires the native bank module');
$conf->modules['bank'] = 1;
$conf->global->MAIN_USE_NEW_SUPPLIERMOD = '1';
checkMatchBankNavigation(count(kreataxmatchPrepareHead()) === 3, 'The shared tab uses the active supplier permission model');
$user->rights = array('kreatax.match.read', 'banque.lire', 'supplier_invoice.lire');
checkMatchBankNavigation(count(kreataxmatchPrepareHead()) === 4, 'The shared tab accepts the new supplier invoice permission without its legacy counterpart');
$conf->global->MAIN_USE_NEW_SUPPLIERMOD = '';
$user = new MatchBankNavigationUser();

$source = file_get_contents(__DIR__ . '/../match.php');
$wrapper = file_get_contents(__DIR__ . '/../bankreconciliation.php');
checkMatchBankNavigation(preg_match('/define\(\s*\x27KREATAX_BANK_RECONCILIATION_REPORT\x27\s*,\s*true\s*\)/', $wrapper) === 1, 'Only the new report entry point defines the bank report mode');
checkMatchBankNavigation(preg_match('/require(?:_once)?\s+__DIR__\s*\.\s*\x27\/match\.php\x27/', $wrapper) === 1, 'The report entry point reuses the maintained fiscal controller');
checkMatchBankNavigation(preg_match('/\$isBankReconciliationReport\s*=\s*defined\(\x27KREATAX_BANK_RECONCILIATION_REPORT\x27\)\s*&&\s*KREATAX_BANK_RECONCILIATION_REPORT\s*===\s*true\s*;/', $source) === 1, 'Request parameters cannot turn the existing fiscal report into the bank report');

$routeStart = strpos($source, '$isBankReconciliationReport =');
$routeEnd = strpos($source, '// Request parameters', $routeStart);
$redirectStart = strpos($source, '$buildRedirectUrl = static function');
$redirectEnd = strpos($source, '$respondJson = static function', $redirectStart);
checkMatchBankNavigation($routeStart !== false && $routeEnd !== false && $redirectStart !== false && $redirectEnd !== false, 'The shared controller must expose its bounded route and redirect definitions');
$routeSource = substr($source, $routeStart, $routeEnd - $routeStart);
$redirectSource = substr($source, $redirectStart, $redirectEnd - $redirectStart);

// Evaluate the actual route initializer before and after the wrapper's constant.
// A hostile query value is present in both cases and must never choose the route.
$_GET = array('KREATAX_BANK_RECONCILIATION_REPORT' => 'true', 'reportPage' => 'https://invalid.example/report.php');
foreach (array(false, true) as $bankReport) {
	if ($bankReport) { define('KREATAX_BANK_RECONCILIATION_REPORT', true); }
	eval($routeSource);
	$expectedPath = '/custom/kreatax/' . ($bankReport ? 'bankreconciliation.php' : 'match.php');
	$expectedMenu = $bankReport ? 'kreataxbankreport' : 'kreataxmatch';
	checkMatchBankNavigation($isBankReconciliationReport === $bankReport && $reportPage === $expectedPath && $reportLeftmenu === $expectedMenu, 'Only the explicit entry point selects the allowlisted report route');
	$mainmenu = 'billing'; $leftmenu = $reportLeftmenu; $dateStart = '2026-11-01'; $dateEnd = '2026-11-11';
	$limit = 50; $sortfield = 'at_date'; $sortorder = 'ASC'; $searchStatus = 'matched';
	$searchSupplier = 'Synthetic & supplier'; $searchVat = '123456789'; $searchRef = 'REF / 1';
	$searchAmount = '12.34'; $searchDolRef = 'SYN-11'; $searchNote = 'Reviewed <note>';
	$searchBankStatus = $bankReport ? 'partial' : 'all'; $searchBankAccount = $bankReport ? 71 : 0;
	$searchSent = $bankReport ? 'no' : 'all'; $searchView = $bankReport ? 'awaiting' : 'all';
	eval($redirectSource);
	$url = $buildRedirectUrl(3);
	parse_str(parse_url($url, PHP_URL_QUERY), $parameters);
	checkMatchBankNavigation(parse_url($url, PHP_URL_PATH) === $expectedPath && !parse_url($url, PHP_URL_HOST), 'Inline POST completion remains on the originating allowlisted report');
	checkMatchBankNavigation($parameters['leftmenu'] === $expectedMenu && $parameters['action'] === 'view' && $parameters['page'] === '3', 'POST redirects preserve report menu context and current page');
	checkMatchBankNavigation($parameters['date_start'] === $dateStart && $parameters['date_end'] === $dateEnd && $parameters['limit'] === '50' && $parameters['sortfield'] === $sortfield && $parameters['sortorder'] === $sortorder, 'POST redirects preserve report date, size and sorting');
	foreach (array('status' => $searchStatus, 'supplier' => $searchSupplier, 'vat' => $searchVat, 'ref' => $searchRef, 'amount' => $searchAmount, 'dol_ref' => $searchDolRef, 'note' => $searchNote) as $name => $value) {
		checkMatchBankNavigation($parameters['search_' . $name] === $value, 'POST redirects preserve encoded filter: ' . $name);
	}
	foreach (array('bank_status' => 'partial', 'bank_account' => '71', 'sent' => 'no', 'view' => 'awaiting') as $name => $value) {
		checkMatchBankNavigation($bankReport ? ($parameters['search_' . $name] ?? null) === $value : !isset($parameters['search_' . $name]), 'Bank list state is preserved only on the bank report: ' . $name);
	}
	$exportQuery = array();
	parse_str(parse_url($buildRedirectUrl(0, array(), 'export_csv'), PHP_URL_QUERY), $exportQuery);
	checkMatchBankNavigation($exportQuery['action'] === 'export_csv' && substr_count($buildRedirectUrl(0, array(), 'export_csv'), 'action=') === 1, 'Export links carry exactly one action');
}

// Exercise the actual request context initializer for the separate Bank entry.
$requestStart = strpos($source, '$action   = GETPOST');
$requestEnd = strpos($source, '// Date range', $requestStart);
checkMatchBankNavigation($requestStart !== false && $requestEnd !== false, 'The report request context block is available for executable checks');
$requestSource = substr($source, $requestStart, $requestEnd - $requestStart);
$_POST = array();
$_GET = array('action' => 'view', 'mainmenu' => 'bank', 'leftmenu' => 'kreataxmatch');
eval($routeSource);
eval($requestSource);
checkMatchBankNavigation($mainmenu === 'bank' && $leftmenu === 'kreataxbankreport_bank' && $reportLeftmenu === 'kreataxbankreport_bank', 'The separate Bank entry overrides a stale Billing left-menu parameter');
eval($redirectSource);
foreach (array('view', 'export_csv') as $urlAction) {
	$contextQuery = array();
	$contextUrl = $buildRedirectUrl(3, array(), $urlAction);
	parse_str(parse_url($contextUrl, PHP_URL_QUERY), $contextQuery);
	checkMatchBankNavigation(parse_url($contextUrl, PHP_URL_PATH) === '/custom/kreatax/bankreconciliation.php' && $contextQuery['mainmenu'] === 'bank' && $contextQuery['leftmenu'] === 'kreataxbankreport_bank' && $contextQuery['action'] === $urlAction, 'Bank context survives inline redirects and export: ' . $urlAction);
	checkMatchBankNavigation($contextQuery['search_bank_status'] === 'partial' && $contextQuery['search_bank_account'] === '71' && $contextQuery['search_view'] === 'awaiting', 'Bank context changes preserve the existing filtered report state');
}

print 'PASS: ' . $checks . " native report menu permissions and route checks.\n";
