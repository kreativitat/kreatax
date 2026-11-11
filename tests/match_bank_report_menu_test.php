<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Native menu registration against disposable data; never bootstrap an ERP. */
define('DOL_DOCUMENT_ROOT', getenv('KREATAX_DOLIBARR_ROOT') ?: dirname(__DIR__, 3));
define('MAIN_DB_PREFIX', 'ktbankmenu_');

if (!extension_loaded('mysqli') || !is_file(DOL_DOCUMENT_ROOT . '/core/class/menubase.class.php')) {
	fwrite(STDERR, "mysqli and installed Dolibarr source are required.\n");
	exit(2);
}

function getDolGlobalInt($key, $default = 0) { return $default; }
function isModEnabled($module) { return true; }
function dol_syslog(...$arguments) {}
function dol_now() { return 1794420000; }
function dol_getdate($timestamp) { return getdate($timestamp); }
function dol_mktime($hour, $minute, $second, $month, $day, $year) { return gmmktime($hour, $minute, $second, $month, $day, $year); }

require_once __DIR__ . '/../core/modules/modKreaTax.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/menubase.class.php';
require_once __DIR__ . '/../scripts/refresh_bank_report_menu.php';

/** Runtime writes can target only the disposable menu table through Menubase. */
class MatchBankMenuDb
{
	public $type = 'mysqli';
	public $transaction_opened = 0;
	public $connection;
	public $queries = array();
	public $failOnInsert = 0;
	public $insertCount = 0;

	public function __construct()
	{
		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
		$this->connection = new mysqli('127.0.0.1', 'root', '', 'kreatax_bank_test', 33318);
		$this->connection->set_charset('utf8mb4');
		$database = $this->connection->query('SELECT DATABASE() AS name')->fetch_object();
		if ($database->name !== 'kreatax_bank_test' || MAIN_DB_PREFIX !== 'ktbankmenu_') {
			throw new RuntimeException('Only the dedicated disposable menu fixture is allowed.');
		}
	}
	public function prefix() { return MAIN_DB_PREFIX; }
	public function escape($value) { return $this->connection->real_escape_string((string) $value); }
	public function fetch_object($result) { return $result->fetch_object(); }
	public function fetch_row($result) { return $result->fetch_row(); }
	public function free($result) { $result->free(); }
	public function last_insert_id($table) { return $this->connection->insert_id; }
	public function lasterror() { return 'Injected native menu insertion failure'; }
	public function query($sql)
	{
		$this->queries[] = $sql;
		if (!preg_match('/^SELECT\b/i', $sql) && !preg_match('/^INSERT INTO ktbankmenu_menu\(/i', $sql)) {
			throw new RuntimeException('Unexpected runtime write: only native menu insertion is permitted.');
		}
		if (preg_match('/^INSERT\b/i', $sql)) {
			$this->insertCount++;
			if ($this->failOnInsert === $this->insertCount) {
				return false;
			}
		}
		return $this->connection->query($sql);
	}
	public function begin()
	{
		if ($this->transaction_opened || !$this->connection->begin_transaction()) { return 0; }
		$this->transaction_opened = 1;
		return 1;
	}
	public function commit()
	{
		if (!$this->connection->commit()) { return 0; }
		$this->transaction_opened = 0;
		return 1;
	}
	public function rollback()
	{
		$success = $this->connection->rollback();
		$this->transaction_opened = 0;
		return $success ? 1 : 0;
	}
}

$checks = 0;
function checkBankMenu($condition, $message)
{
	global $checks;
	$checks++;
	if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
}

function bankMenuSnapshot($connection, $originalOnly = false, $reportLeftmenu = 'kreataxbankreport')
{
	$sql = 'SELECT * FROM ' . MAIN_DB_PREFIX . 'menu';
	if ($originalOnly) { $sql .= " WHERE leftmenu <> '" . $connection->real_escape_string($reportLeftmenu) . "'"; }
	return $connection->query($sql . ' ORDER BY rowid')->fetch_all(MYSQLI_ASSOC);
}

function seedBankMenu($db, $entity, $leftmenu = 'kreataxmatch', $module = 'kreatax')
{
	$db->connection->query('INSERT INTO ' . MAIN_DB_PREFIX . "menu (menu_handler,entity,module,type,mainmenu,leftmenu,fk_menu,fk_mainmenu,fk_leftmenu,position,url,titre,perms,enabled,usertype) VALUES ("
		. "'all'," . ((int) $entity) . ", '" . $db->escape($module) . "', 'left', 'billing', '" . $db->escape($leftmenu)
		. "', -1, 'billing', 'suppliers_bills', 1995, '/custom/kreatax/match.php?mainmenu=billing&leftmenu=kreataxmatch&action=view', 'KreaTaxMatchMenu', 'ORIGINAL-PERMS', 'ORIGINAL-ENABLED', 2)");
}

function checkBankMenuFailure($db, $module, $expectedMessage, $context = 'billing')
{
	global $conf;
	$before = bankMenuSnapshot($db->connection);
	$originalEntity = $conf->entity;
	$caught = false;
	try { kreataxRefreshBankReportMenu($db, $module, true, $context); }
	catch (RuntimeException $e) { $caught = strpos($e->getMessage(), $expectedMessage) !== false; }
	checkBankMenu($caught, 'expected failure is reported: ' . $expectedMessage);
	checkBankMenu(bankMenuSnapshot($db->connection) === $before, 'failed registration rolls back every insertion');
	checkBankMenu($conf->entity === $originalEntity && $db->transaction_opened === 0, 'failure restores company and transaction state');
	$lockName = 'kreatax_bank_report_' . substr(hash('sha256', 'kreatax_bank_test' . MAIN_DB_PREFIX), 0, 30);
	$owner = $db->connection->query("SELECT IS_USED_LOCK('" . $lockName . "') AS owner")->fetch_object();
	checkBankMenu($owner->owner === null, 'failure releases the advisory lock');
}

$db = new MatchBankMenuDb();
$conf = (object) array('entity' => 42, 'global' => new stdClass());
$user = new stdClass();
$module = new modKreaTax($db);

// The prefix and database are dedicated to this suite, not the payment suite.
$db->connection->query('DROP TABLE IF EXISTS ' . MAIN_DB_PREFIX . 'menu');
$nativeSchema = file_get_contents(DOL_DOCUMENT_ROOT . '/install/mysql/tables/llx_menu.sql');
$nativeSchema = preg_replace('/--[^\n]*/', '', $nativeSchema);
$db->connection->query(str_replace('llx_menu', MAIN_DB_PREFIX . 'menu', trim($nativeSchema)));

try {
	seedBankMenu($db, 7);
	seedBankMenu($db, 8);
	seedBankMenu($db, 9, 'kreataxmatch', 'another-module');
	seedBankMenu($db, 10, 'different-menu');
	$original = bankMenuSnapshot($db->connection);
	$db->queries = array();
	$preview = kreataxRefreshBankReportMenu($db, $module);
	checkBankMenu(array_column($preview, 'entity') === array(7, 8), 'preview targets only registered original KreaTax matching menus');
	checkBankMenu(array_column($preview, 'action') === array('would_create', 'would_create'), 'default mode previews insertions');
	checkBankMenu(bankMenuSnapshot($db->connection) === $original, 'preview preserves every original row');
	checkBankMenu(count(array_filter($db->queries, static function ($sql) { return !preg_match('/^SELECT\b/i', $sql) || stripos($sql, 'GET_LOCK') !== false || stripos($sql, 'FOR UPDATE') !== false; })) === 0, 'preview performs SELECT-only reads without locks');
	checkBankMenu($conf->entity === 42 && $db->transaction_opened === 0, 'preview restores company without a transaction');

	$applied = kreataxRefreshBankReportMenu($db, $module, true);
	checkBankMenu(array_column($applied, 'action') === array('created', 'created'), 'apply registers both menus through native create');
	checkBankMenu($db->insertCount === 2, 'one native insertion per registered owner company');
	checkBankMenu(bankMenuSnapshot($db->connection, true) === $original, 'apply leaves original and unrelated menus byte-for-byte unchanged');
	checkBankMenu($conf->entity === 42 && $db->transaction_opened === 0, 'successful apply restores company and closes its transaction');
	$afterApply = bankMenuSnapshot($db->connection);
	$repeated = kreataxRefreshBankReportMenu($db, $module, true);
	checkBankMenu(array_column($repeated, 'action') === array('unchanged', 'unchanged'), 'repeat apply is a no-op');
	checkBankMenu(bankMenuSnapshot($db->connection) === $afterApply && $db->insertCount === 2, 'repeat creates no duplicates and changes no timestamps');
	$secondPreview = kreataxRefreshBankReportMenu($db, $module);
	checkBankMenu(array_column($secondPreview, 'action') === array('unchanged', 'unchanged'), 'post-apply preview verifies persisted native definitions');
	$newRows = $db->connection->query("SELECT * FROM ktbankmenu_menu WHERE leftmenu='kreataxbankreport' ORDER BY entity")->fetch_all(MYSQLI_ASSOC);
	checkBankMenu(count($newRows) === 2 && $newRows[0]['titre'] === 'KreaTaxMatchBankReportTitle' && (int) $newRows[0]['position'] === 1996, 'persisted menu identity/title/position follow descriptor');
	checkBankMenu($newRows[0]['fk_mainmenu'] === 'billing' && $newRows[0]['fk_leftmenu'] === 'suppliers_bills', 'native symbolic parent remains the supplier billing menu');
	checkBankMenu($newRows[0]['perms'] === $module->menu[1]['perms'] && $newRows[0]['enabled'] === $module->menu[1]['enabled'], 'native records preserve descriptor authorization and feature conditions');

	// A conflict in the second entity must also roll back the first insertion.
	$db->connection->query("DELETE FROM ktbankmenu_menu WHERE leftmenu='kreataxbankreport' AND entity=7");
	$db->connection->query("UPDATE ktbankmenu_menu SET perms='CONFLICT' WHERE leftmenu='kreataxbankreport' AND entity=8");
	checkBankMenuFailure($db, $module, 'differs from the descriptor');
	$db->connection->query("DELETE FROM ktbankmenu_menu WHERE leftmenu='kreataxbankreport'");
	$db->insertCount = 0;
	$db->failOnInsert = 2;
	checkBankMenuFailure($db, $module, 'Native menu registration failed');
	$db->failOnInsert = 0;

	// A native global registration covers the same per-company originals.
	seedBankMenu($db, 0);
	$originalWithGlobal = bankMenuSnapshot($db->connection);
	$globalPreview = kreataxRefreshBankReportMenu($db, $module);
	checkBankMenu(array_column($globalPreview, 'entity') === array(0, 7, 8), 'global preview retains source entity order');
	checkBankMenu(array_column($globalPreview, 'action') === array('would_create', 'covered_by_global_menu', 'covered_by_global_menu'), 'preview predicts one global registration and inherited coverage');
	checkBankMenu(bankMenuSnapshot($db->connection) === $originalWithGlobal, 'global preview is read-only');
	$globalApply = kreataxRefreshBankReportMenu($db, $module, true);
	checkBankMenu(array_column($globalApply, 'action') === array('created', 'unchanged', 'unchanged'), 'apply creates the global menu and reuses it for source companies');
	$globalRows = $db->connection->query("SELECT * FROM ktbankmenu_menu WHERE leftmenu='kreataxbankreport'")->fetch_all(MYSQLI_ASSOC);
	checkBankMenu(count($globalRows) === 1 && (int) $globalRows[0]['entity'] === 0, 'global coverage creates no redundant per-company rows');
	checkBankMenu(bankMenuSnapshot($db->connection, true) === $originalWithGlobal, 'global apply preserves all existing source and unrelated records');
	$globalAfter = bankMenuSnapshot($db->connection);
	checkBankMenu(array_column(kreataxRefreshBankReportMenu($db, $module, true), 'action') === array('unchanged', 'unchanged', 'unchanged'), 'global repeat apply is idempotent');
	checkBankMenu(bankMenuSnapshot($db->connection) === $globalAfter && $conf->entity === 42, 'global repeat preserves native rows and company');

	// A planned global insertion must not hide an existing local registration.
	$db->connection->query("UPDATE ktbankmenu_menu SET entity=7 WHERE leftmenu='kreataxbankreport'");
	$localBeforeGlobal = bankMenuSnapshot($db->connection);
	$previewConflict = false;
	try { kreataxRefreshBankReportMenu($db, $module); }
	catch (RuntimeException $e) { $previewConflict = strpos($e->getMessage(), 'would duplicate') !== false; }
	checkBankMenu($previewConflict && bankMenuSnapshot($db->connection) === $localBeforeGlobal, 'global preview detects existing local registration without changes');
	checkBankMenuFailure($db, $module, 'Duplicate report menus');
	$db->connection->query("UPDATE ktbankmenu_menu SET entity=0 WHERE leftmenu='kreataxbankreport'");

	// Reject duplicate report definitions instead of hiding configuration drift.
	$db->connection->query("INSERT INTO ktbankmenu_menu (menu_handler,entity,module,type,mainmenu,leftmenu,fk_menu,position,url,titre,usertype) VALUES ('all',7,'kreatax','left','billing','kreataxbankreport',-1,1996,'/conflicting','Conflict',0)");
	checkBankMenuFailure($db, $module, 'Duplicate report menus');
	$db->connection->query("DELETE FROM ktbankmenu_menu WHERE module='kreatax'");
	$withoutSources = bankMenuSnapshot($db->connection);
	checkBankMenu(kreataxRefreshBankReportMenu($db, $module) === array(), 'preview does not infer companies from unrelated menus');
	checkBankMenu(kreataxRefreshBankReportMenu($db, $module, true) === array(), 'apply does not register KreaTax into unregistered companies');
	checkBankMenu(bankMenuSnapshot($db->connection) === $withoutSources, 'no-source apply preserves unrelated records');

	// Bank registration is an explicit separate context. Existing Billing
	// entries are neither conflicts nor candidates for an update.
	seedBankMenu($db, 7);
	seedBankMenu($db, 8);
	kreataxRefreshBankReportMenu($db, $module, true);
	$beforeBank = bankMenuSnapshot($db->connection);
	$db->queries = array();
	$bankPreview = kreataxRefreshBankReportMenu($db, $module, false, 'bank');
	checkBankMenu(array_column($bankPreview, 'entity') === array(7, 8) && array_column($bankPreview, 'action') === array('would_create', 'would_create'), 'Bank preview targets only existing fiscal registration owners');
	checkBankMenu(bankMenuSnapshot($db->connection) === $beforeBank, 'Bank preview preserves Billing and unrelated rows');
	checkBankMenu(count(array_filter($db->queries, static function ($sql) { return !preg_match('/^SELECT\b/i', $sql) || stripos($sql, 'GET_LOCK') !== false || stripos($sql, 'FOR UPDATE') !== false; })) === 0, 'Bank preview remains SELECT-only without locks');
	checkBankMenu(array_column(kreataxRefreshBankReportMenu($db, $module), 'action') === array('unchanged', 'unchanged'), 'Omitting context still targets Billing only');
	$insertsBeforeBank = $db->insertCount;
	$bankApplied = kreataxRefreshBankReportMenu($db, $module, true, 'bank');
	checkBankMenu(array_column($bankApplied, 'action') === array('created', 'created') && $db->insertCount === $insertsBeforeBank + 2, 'Bank apply creates only the two explicitly targeted native menus');
	checkBankMenu(bankMenuSnapshot($db->connection, true, 'kreataxbankreport_bank') === $beforeBank, 'Bank apply leaves every existing Billing and unrelated row unchanged');
	$bankRows = $db->connection->query("SELECT * FROM ktbankmenu_menu WHERE leftmenu='kreataxbankreport_bank' ORDER BY entity")->fetch_all(MYSQLI_ASSOC);
	checkBankMenu(count($bankRows) === 2 && $bankRows[0]['mainmenu'] === 'bank' && $bankRows[0]['fk_mainmenu'] === 'bank' && $bankRows[0]['fk_leftmenu'] === 'bank' && (int) $bankRows[0]['position'] === 180, 'Bank menus use the allowlisted native Bank parent and position');
	checkBankMenu($bankRows[0]['url'] === '/custom/kreatax/bankreconciliation.php?mainmenu=bank&leftmenu=kreataxbankreport_bank&action=view', 'Bank menu persists its separate report navigation context');
	checkBankMenu($bankRows[0]['perms'] === $module->menu[1]['perms'] && $bankRows[0]['enabled'] === $module->menu[1]['enabled'] && $bankRows[0]['usertype'] === '0', 'Bank entry preserves exactly the established report authorization and feature conditions');
	$afterBank = bankMenuSnapshot($db->connection);
	checkBankMenu(array_column(kreataxRefreshBankReportMenu($db, $module, true, 'bank'), 'action') === array('unchanged', 'unchanged'), 'Bank repeat apply is idempotent');
	checkBankMenu(bankMenuSnapshot($db->connection) === $afterBank && $db->insertCount === $insertsBeforeBank + 2 && $conf->entity === 42, 'Bank repeat preserves all rows, timestamps and company state');
	checkBankMenu(array_column(kreataxRefreshBankReportMenu($db, $module), 'action') === array('unchanged', 'unchanged'), 'Bank registration never changes subsequent Billing refresh behavior');
	$queriesBeforeBadContext = count($db->queries);
	$badContextDenied = false;
	try { kreataxRefreshBankReportMenu($db, $module, true, 'untrusted'); }
	catch (RuntimeException $e) { $badContextDenied = strpos($e->getMessage(), 'Unsupported') !== false; }
	checkBankMenu($badContextDenied && count($db->queries) === $queriesBeforeBadContext, 'Non-allowlisted menu contexts fail before querying');

	$db->connection->query("DELETE FROM ktbankmenu_menu WHERE leftmenu='kreataxbankreport_bank' AND entity=7");
	$db->connection->query("UPDATE ktbankmenu_menu SET perms='BANK-CONFLICT' WHERE leftmenu='kreataxbankreport_bank' AND entity=8");
	checkBankMenuFailure($db, $module, 'differs from the descriptor', 'bank');
	$db->connection->query("DELETE FROM ktbankmenu_menu WHERE leftmenu='kreataxbankreport_bank'");
	$db->insertCount = 0;
	$db->failOnInsert = 2;
	checkBankMenuFailure($db, $module, 'Native menu registration failed', 'bank');
	$db->failOnInsert = 0;

	seedBankMenu($db, 0);
	$beforeGlobalBank = bankMenuSnapshot($db->connection);
	checkBankMenu(array_column(kreataxRefreshBankReportMenu($db, $module, false, 'bank'), 'action') === array('would_create', 'covered_by_global_menu', 'covered_by_global_menu'), 'Bank preview predicts global coverage despite preserved per-company Billing entries');
	$globalBank = kreataxRefreshBankReportMenu($db, $module, true, 'bank');
	checkBankMenu(array_column($globalBank, 'action') === array('created', 'unchanged', 'unchanged'), 'Bank apply creates one global entry without treating Billing as duplicate');
	$globalBankRows = $db->connection->query("SELECT * FROM ktbankmenu_menu WHERE leftmenu='kreataxbankreport_bank'")->fetch_all(MYSQLI_ASSOC);
	checkBankMenu(count($globalBankRows) === 1 && (int) $globalBankRows[0]['entity'] === 0, 'Bank global coverage creates no local duplicates');
	checkBankMenu(bankMenuSnapshot($db->connection, true, 'kreataxbankreport_bank') === $beforeGlobalBank, 'Global Bank apply preserves every existing Billing/fiscal registration');
	checkBankMenu(array_column(kreataxRefreshBankReportMenu($db, $module, true, 'bank'), 'action') === array('unchanged', 'unchanged', 'unchanged'), 'Global Bank repeat remains idempotent');
	$db->connection->query("UPDATE ktbankmenu_menu SET entity=7 WHERE leftmenu='kreataxbankreport_bank'");
	$beforeBankGlobalConflict = bankMenuSnapshot($db->connection);
	$bankGlobalConflict = false;
	try { kreataxRefreshBankReportMenu($db, $module, false, 'bank'); }
	catch (RuntimeException $e) { $bankGlobalConflict = strpos($e->getMessage(), 'would duplicate') !== false; }
	checkBankMenu($bankGlobalConflict && bankMenuSnapshot($db->connection) === $beforeBankGlobalConflict, 'Bank global preview detects an existing local Bank entry without writes');
	checkBankMenuFailure($db, $module, 'Duplicate report menus', 'bank');
	$db->connection->query("DELETE FROM ktbankmenu_menu WHERE leftmenu='kreataxmatch' AND module='kreatax'");
	$withoutBankSources = bankMenuSnapshot($db->connection);
	checkBankMenu(kreataxRefreshBankReportMenu($db, $module, true, 'bank') === array(), 'Bank apply never infers registration scope from report entries alone');
	checkBankMenu(bankMenuSnapshot($db->connection) === $withoutBankSources, 'Bank apply with no fiscal registration source preserves all menus');

	print 'PASS: ' . $checks . " native bank report menu checks (disposable MariaDB only).\n";
} finally {
	if ($db->transaction_opened) { $db->rollback(); }
	$db->connection->query('DROP TABLE IF EXISTS ' . MAIN_DB_PREFIX . 'menu');
	$db->connection->close();
}
