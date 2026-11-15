<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * Bank report regression checks against synthetic data only.
 * Requires a disposable MariaDB at 127.0.0.1:33318/kreatax_bank_test.
 * Never load main.inc.php, master.inc.php or installation credentials here.
 */

define('DOL_DOCUMENT_ROOT', getenv('KREATAX_DOLIBARR_ROOT') ?: dirname(__DIR__, 3));
define('DOL_URL_ROOT', '');
define('MAIN_DB_PREFIX', 'ktbank_');

if (!extension_loaded('mysqli') || !extension_loaded('bcmath')) {
	fwrite(STDERR, "The mysqli and bcmath PHP extensions are required.\n");
	exit(2);
}
if (!is_file(DOL_DOCUMENT_ROOT . '/fourn/class/fournisseur.facture.class.php')) {
	fwrite(STDERR, "Set KREATAX_DOLIBARR_ROOT to installed Dolibarr source.\n");
	exit(2);
}

function getDolGlobalInt($name, $default = 0)
{
	return (int) ($GLOBALS['conf']->global->$name ?? $default);
}

function getDolGlobalString($name, $default = '')
{
	return (string) ($GLOBALS['conf']->global->$name ?? $default);
}

function dol_syslog($message, $level = 0)
{
}

function isModEnabled($module)
{
	return false;
}

function getEntity($element)
{
	// Shared visibility must never broaden financial-record ownership.
	return $element === 'c_paiement' ? '0,7' : '7,8';
}

class MatchBankTestUser
{
	public $id = 31;
	public $socid = 0;
	public $rights = array('kreatax.match.read', 'fournisseur.facture.lire', 'banque.lire');

	public function hasRight(...$path)
	{
		return in_array(implode('.', $path), $this->rights, true);
	}
}

/** Query-only service adapter; fixture setup uses the separate connection. */
class MatchBankTestDb
{
	public $connection;
	public $queries = array();
	public $fail = false;

	public function __construct()
	{
		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
		$this->connection = new mysqli('127.0.0.1', 'root', '', 'kreatax_bank_test', 33318);
		$this->connection->set_charset('utf8mb4');
		$database = $this->connection->query('SELECT DATABASE() AS name')->fetch_object();
		if ($database->name !== 'kreatax_bank_test') {
			throw new RuntimeException('Only the dedicated disposable database is allowed.');
		}
	}

	public function prefix()
	{
		return MAIN_DB_PREFIX;
	}

	public function escape($value)
	{
		return $this->connection->real_escape_string((string) $value);
	}

	public function query($sql)
	{
		$this->queries[] = $sql;
		if (!preg_match('/^\s*SELECT\b/i', $sql)) {
			throw new RuntimeException('The report attempted a database write or schema change.');
		}
		return $this->fail ? false : $this->connection->query($sql);
	}

	public function fetch_object($result)
	{
		return $result->fetch_object();
	}

	public function free($result)
	{
		$result->free();
	}

	public function lasterror()
	{
		return 'Synthetic query failure';
	}
}

$checks = 0;
function checkMatchBank($condition, $message)
{
	global $checks;
	$checks++;
	if (!$condition) {
		throw new RuntimeException('FAIL: ' . $message);
	}
}

function checkMatchBankAmount($actual, $expected, $message)
{
	checkMatchBank(is_string($actual) && is_numeric($actual) && bccomp($actual, $expected, 8) === 0, $message);
}

function checkMatchBankDenied($service, $db, $message)
{
	$before = count($db->queries);
	$denied = false;
	try {
		$service->fetchSupplierInvoiceBankReconciliation(array(11));
	} catch (RuntimeException $e) {
		$denied = true;
	}
	checkMatchBank($denied && count($db->queries) === $before, $message);
}

$conf = (object) array('entity' => 7, 'currency' => 'EUR', 'global' => new stdClass());
$user = new MatchBankTestUser();
$db = new MatchBankTestDb();

// Install only native table definitions in the explicitly disposable database.
foreach (array('facture_fourn', 'paiementfourn', 'paiementfourn_facturefourn', 'bank', 'bank_account', 'c_paiement') as $table) {
	$db->connection->query('DROP TABLE IF EXISTS ' . MAIN_DB_PREFIX . $table);
	$sql = file_get_contents(DOL_DOCUMENT_ROOT . '/install/mysql/tables/llx_' . $table . '.sql');
	$sql = preg_replace('/--[^\n]*/', '', $sql);
	foreach (explode(';', str_replace('llx_', MAIN_DB_PREFIX, $sql)) as $statement) {
		if (trim($statement) !== '') {
			$db->connection->query($statement);
		}
	}
}

$db->connection->query("INSERT INTO ktbank_bank_account (rowid,entity,ref,label,currency_code,fk_pays) VALUES
	(71,7,'BANK A','Synthetic main account','EUR',1),
	(72,7,'BANK B','Synthetic second account','EUR',1),
	(73,7,'BANK USD','Synthetic currency account','USD',1),
	(81,8,'FOREIGN','Other company private account','EUR',1)");
$db->connection->query("INSERT INTO ktbank_c_paiement (id,entity,code,libelle,type,active) VALUES
	(1,0,'VIR','Transfer',2,1), (2,7,'KRET','Explicit retention marker',3,0),
	(3,8,'KRET','Foreign retention marker',3,0)");

$invoiceValues = array();
for ($id = 10; $id <= 30; $id++) {
	$entity = $id === 16 ? 8 : 7;
	$total = $id === 15 ? '-30.00' : '100.00';
	$invoiceValues[] = '(' . $id . ", 'SYN-" . $id . "', 'TEST-" . $id . "', " . $entity . ", 1, '2026-11-01', 1, " . $total . ')';
}
$db->connection->query('INSERT INTO ktbank_facture_fourn (rowid,ref,ref_supplier,entity,fk_soc,datef,fk_statut,total_ttc) VALUES ' . implode(',', $invoiceValues));
$db->connection->query("UPDATE ktbank_facture_fourn SET multicurrency_code='USD',multicurrency_total_ttc=125 WHERE rowid=24");

// One payment may fund several invoices; bank.amount is never the allocation.
$db->connection->query("INSERT INTO ktbank_bank (rowid,dateo,datev,amount,fk_account,rappro,num_releve) VALUES
	(101,'2026-11-02','2026-11-03',-40,71,1,'ST-001'),
	(102,'2026-11-03','2026-11-04',-40,71,1,'ST-002'),
	(103,'2026-11-04','2026-11-05',-60,72,0,'NOT-YET'),
	(104,'2026-11-05','2026-11-06',-100,71,1,'ST-003'),
	(105,'2026-11-06','2026-11-07',30,71,1,'REFUND'),
	(106,'2026-11-07','2026-11-08',-35,81,1,'FOREIGN-PRIVATE'),
	(107,'2026-11-08','2026-11-09',-125,73,1,'USD-ST'),
	(108,'2026-11-09','2026-11-10',60,71,0,''),
	(109,'2026-11-10','2026-11-11',-0.00000001,71,1,'SMALL'),
	(110,'2026-11-02','2026-11-03',-30,71,1,'OWN-ST'),
	(111,'2026-11-02','2026-11-03',-12,71,NULL,'NULL-STATUS')");
$db->connection->query("INSERT INTO ktbank_paiementfourn (rowid,entity,ref,datep,amount,fk_paiement,fk_bank) VALUES
	(201,7,'PAY-201','2026-11-02',40,1,101),
	(202,7,'PAY-202','2026-11-03',40,1,102),
	(203,7,'PAY-203','2026-11-04',60,1,103),
	(204,7,'PAY-204','2026-11-05',100,1,104),
	(205,7,'PAY-205','2026-11-06',-30,1,105),
	(206,8,'OTHER-PRIVATE','2026-11-02',30,1,110),
	(207,7,'PAY-207','2026-11-07',35,1,106),
	(208,7,'PAY-208','2026-11-02',25,1,0),
	(209,7,'PAY-209','2026-11-02',25,2,0),
	(210,7,'PAY-210','2026-11-08',100,1,107),
	(211,7,'PAY-211','2026-11-09',-60,1,108),
	(212,7,'PAY-212','2026-11-10',0.00000001,1,109),
	(213,7,'PAY-213','2026-11-02',30,1,999999),
	(214,7,'PAY-214','2026-11-02',12,1,111),
	(215,7,'PAY-215','2026-11-02',14,3,0),
	(216,7,'PAY-216','2026-11-02',40,2,101)");
$db->connection->query("INSERT INTO ktbank_paiementfourn_facturefourn (fk_facturefourn,fk_paiementfourn,amount,multicurrency_amount,multicurrency_code) VALUES
	(11,201,40,40,'EUR'),
	(12,202,40,40,'EUR'), (12,203,60,60,'EUR'),
	(13,204,20,20,'EUR'), (14,204,80,80,'EUR'),
	(15,205,-30,-30,'EUR'),
	(16,201,40,40,'EUR'),
	(17,206,30,30,'EUR'),
	(18,207,35,35,'EUR'),
	(19,208,25,25,'EUR'),
	(20,209,25,25,'EUR'),
	(21,203,60,60,'EUR'), (21,211,-60,-60,'EUR'),
	(22,202,40,40,'EUR'), (22,208,25,25,'EUR'),
	(23,213,30,30,'EUR'),
	(24,210,100,125,'USD'),
	(25,212,0.00000001,0.00000001,'EUR'),
	(26,209,25,25,'EUR'), (26,201,40,40,'EUR'),
	(27,214,12,12,'EUR'), (28,216,40,40,'EUR'),
	(29,201,40,40,'EUR'), (29,202,40,40,'EUR'),
	(30,215,14,14,'EUR')");

require_once __DIR__ . '/../class/KreaTaxMatchService.class.php';
$service = new KreaTaxMatchService($db, true);
$conf->global->KREATAX_RETENTION_PAYMENT_MODE_CODE = 'KRET';
$rows = $service->fetchSupplierInvoiceBankReconciliation(range(10, 30));

checkMatchBank(count($db->queries) === 1, 'The visible report uses one bounded SELECT, not one query per invoice.');
checkMatchBank($rows[10]['status'] === 'no_payment', 'No recorded payments must stay distinct from unreconciled payments.');
checkMatchBank($rows[11]['status'] === 'reconciled', 'All recorded payments may be reconciled while the invoice is only partly paid.');
checkMatchBankAmount($rows[11]['reconciled_amount'], '40', 'Use the recorded payment allocation, not invoice total.');
checkMatchBankAmount($rows[11]['pending_amount'], '0', 'Unpaid invoice balance is not a pending recorded bank payment.');
checkMatchBank($rows[12]['status'] === 'partial', 'Mixed reconciled and pending payments must be partial.');
checkMatchBankAmount($rows[12]['reconciled_amount'], '40', 'Mixed payments retain reconciled amount.');
checkMatchBankAmount($rows[12]['pending_amount'], '60', 'Mixed payments retain pending amount.');
checkMatchBankAmount($rows[13]['reconciled_amount'], '20', 'Shared payment must use this invoice allocation only.');
checkMatchBankAmount($rows[14]['reconciled_amount'], '80', 'Shared payment must not be counted in full on each invoice.');
checkMatchBank($rows[15]['status'] === 'reconciled', 'Recorded supplier refunds keep native reconciliation status.');
checkMatchBankAmount($rows[15]['reconciled_amount'], '-30', 'Refund allocations preserve their negative sign.');
checkMatchBank(!isset($rows[16]), 'A shared or foreign invoice cannot expose bank reconciliation data.');
foreach (array(17 => '30', 18 => '35', 19 => '25', 23 => '30') as $id => $pendingAmount) {
	checkMatchBank($rows[$id]['status'] === 'pending', 'Foreign, unbanked or orphan bank links must not appear reconciled: ' . $id);
	checkMatchBankAmount($rows[$id]['pending_amount'], $pendingAmount, 'Keep known owned invoice allocation pending: ' . $id);
	checkMatchBank($rows[$id]['accounts'] === array() && $rows[$id]['operation_dates'] === array() && $rows[$id]['statements'] === array(), 'Foreign or invalid bank metadata must not leak: ' . $id);
}
checkMatchBank($rows[20]['status'] === 'nonbank', 'Only the explicit configured retention marker is nonbank.');
checkMatchBankAmount($rows[20]['pending_amount'], '0', 'Withholding markers are not real pending bank payments.');
checkMatchBank($rows[21]['status'] === 'pending', 'Offsetting pending payments remain pending even when their signed total is zero.');
checkMatchBankAmount($rows[21]['pending_amount'], '0', 'Offsetting allocations retain their signed total.');
checkMatchBank($rows[22]['status'] === 'partial', 'A reconciled payment and an unbanked payment are partial.');
checkMatchBankAmount($rows[24]['reconciled_amount'], '100', 'Company-currency allocation must not be replaced by USD bank or invoice-currency amount.');
checkMatchBankAmount($rows[25]['reconciled_amount'], '0.00000001', 'DECIMAL projection preserves stored allocation precision.');
checkMatchBank($rows[26]['status'] === 'reconciled', 'A nonbank marker does not make actual reconciled payments pending.');
checkMatchBank($rows[27]['status'] === 'pending', 'A null native reconciliation flag must stay pending.');
checkMatchBankAmount($rows[27]['pending_amount'], '12', 'A null reconciliation flag must not drop its payment amount.');
checkMatchBank($rows[28]['status'] === 'reconciled', 'A bank-linked payment remains ordinary even with a technical retention mode.');
checkMatchBankAmount($rows[28]['reconciled_amount'], '40', 'A technical payment label cannot hide an actual linked bank payment.');
checkMatchBank($rows[11]['accounts'] === array(array('id' => 71, 'ref' => 'BANK A')), 'Bank references retain their exact owned account identity.');
checkMatchBank($rows[12]['accounts'] === array(array('id' => 71, 'ref' => 'BANK A'), array('id' => 72, 'ref' => 'BANK B')), 'Multiple bank accounts remain distinct and deterministic.');
checkMatchBank($rows[11]['operation_dates'] === array('2026-11-02'), 'Use the bank operation date, never value date or modification timestamp.');
checkMatchBank($rows[11]['statements'] === array('ST-001'), 'Statement reference comes from the linked native movement.');
checkMatchBank($rows[29]['accounts'] === array(array('id' => 71, 'ref' => 'BANK A')), 'Repeated payments in one account do not duplicate the account reference.');
checkMatchBank($rows[29]['operation_dates'] === array('2026-11-02', '2026-11-03') && $rows[29]['statements'] === array('ST-001', 'ST-002'), 'All linked dates and statements remain visible in deterministic order.');
checkMatchBank($rows[30]['status'] === 'pending', 'A foreign dictionary marker cannot classify a payment as nonbank.');
checkMatchBankAmount($rows[30]['pending_amount'], '14', 'Foreign payment-mode metadata cannot hide the owned allocation.');
checkMatchBank(count($rows[12]['payments']) === 2, 'Each ordinary allocation is listed separately.');
checkMatchBank($rows[12]['payments'][0]['payment_ref'] === 'PAY-202' && $rows[12]['payments'][0]['reconciled'] === true && $rows[12]['payments'][0]['bank_line_id'] === 102 && $rows[12]['payments'][0]['account'] === array('id' => 71, 'ref' => 'BANK A'), 'Reconciled allocations keep their owned bank line and account.');
checkMatchBank($rows[12]['payments'][1]['payment_ref'] === 'PAY-203' && $rows[12]['payments'][1]['reconciled'] === false && $rows[12]['payments'][1]['statement'] === 'NOT-YET', 'Pending allocations stay pending with their native statement field.');
checkMatchBankAmount($rows[13]['payments'][0]['amount'], '20', 'Payment detail uses this invoice allocation, never the whole payment.');
checkMatchBank($rows[12]['payments'][0]['payment_date'] === '2026-11-03' && $rows[12]['payments'][0]['operation_date'] === '2026-11-03', 'Payment and bank operation dates are exposed as dates only.');
checkMatchBank(count($rows[17]['payments']) === 1 && $rows[17]['payments'][0]['payment_id'] === 0 && $rows[17]['payments'][0]['payment_ref'] === '' && $rows[17]['payments'][0]['account'] === null, 'A foreign payment exposes only the owned allocation amount.');
checkMatchBank($rows[18]['payments'][0]['payment_id'] === 207 && $rows[18]['payments'][0]['bank_line_id'] === 0 && $rows[18]['payments'][0]['account'] === null && $rows[18]['payments'][0]['statement'] === '', 'A movement in a foreign account exposes no bank line metadata.');
checkMatchBank($rows[23]['payments'][0]['bank_line_id'] === 0 && $rows[23]['payments'][0]['reconciled'] === false, 'An orphan bank link is listed as pending without a bank line.');
checkMatchBank($rows[20]['payments'] === array() && count($rows[26]['payments']) === 1 && $rows[26]['payments'][0]['payment_ref'] === 'PAY-201', 'Nonbank retention settlements are never listed as payments.');
checkMatchBank($rows[10]['payments'] === array(), 'Invoices without recorded payments list no allocations.');
checkMatchBank(array_column($rows[29]['payments'], 'payment_ref') === array('PAY-201', 'PAY-202'), 'Payment detail is ordered by payment date and reference.');
checkMatchBank(strpos(json_encode($rows), 'FOREIGN-PRIVATE') === false && strpos(json_encode($rows), 'OTHER-PRIVATE') === false, 'Foreign metadata never enters the result.');
checkMatchBank(!array_key_exists('reconciled_at', $rows[11]) && !array_key_exists('reconciliation_date', $rows[11]), 'Native records must not invent an unavailable reconciliation timestamp.');

$conf->global->KREATAX_RETENTION_PAYMENT_MODE_CODE = 'VIR';
$activeModeRows = $service->fetchSupplierInvoiceBankReconciliation(array(11, 19));
checkMatchBank($activeModeRows[11]['status'] === 'reconciled', 'An active normal payment mode cannot be excluded through retention configuration.');
checkMatchBankAmount($activeModeRows[11]['reconciled_amount'], '40', 'Active configured normal bank payments retain their allocated amount.');
checkMatchBank($activeModeRows[19]['status'] === 'pending', 'An active configured normal mode stays pending when not banked.');
checkMatchBankAmount($activeModeRows[19]['pending_amount'], '25', 'An active normal mode cannot hide an unbanked payment allocation.');
$conf->global->KREATAX_RETENTION_PAYMENT_MODE_CODE = 'KRET';

foreach (array('kreatax.match.read', 'fournisseur.facture.lire', 'banque.lire') as $right) {
	$user->rights = array_values(array_diff((new MatchBankTestUser())->rights, array($right)));
	checkMatchBankDenied($service, $db, 'Missing read permission must reject before querying: ' . $right);
}
$user = new MatchBankTestUser();
$user->socid = 9;
checkMatchBankDenied($service, $db, 'External users cannot inspect the bank projection.');
$user->socid = 0;
$user->id = 0;
checkMatchBankDenied($service, $db, 'An authenticated internal user is required.');
$user = null;
checkMatchBankDenied($service, $db, 'A missing authentication context is denied before querying.');
$user = new MatchBankTestUser();
$conf->entity = 0;
checkMatchBankDenied($service, $db, 'A missing active owner company is denied before querying.');
$conf->entity = 7;
$conf->global->MAIN_USE_NEW_SUPPLIERMOD = 1;
checkMatchBankDenied($service, $db, 'New supplier module needs its own native invoice read right.');
$user->rights[] = 'supplier_invoice.lire';
checkMatchBank(isset($service->fetchSupplierInvoiceBankReconciliation(array(11))[11]), 'The version-appropriate supplier invoice permission is accepted.');
$conf->global->MAIN_USE_NEW_SUPPLIERMOD = 0;

$before = count($db->queries);
checkMatchBank($service->fetchSupplierInvoiceBankReconciliation(array(0, -1)) === array() && count($db->queries) === $before, 'Empty/invalid selections do not query the database.');
$before = count($db->queries);
$deduplicated = $service->fetchSupplierInvoiceBankReconciliation(array(11, 11, 14));
checkMatchBank(count($deduplicated) === 2 && count($db->queries) === $before + 1, 'Duplicate selected invoice identities do not duplicate totals or queries.');

// More than 500 requested identities must be bounded into independent reads.
$before = count($db->queries);
$service->fetchSupplierInvoiceBankReconciliation(range(1000, 1500));
checkMatchBank(count($db->queries) === $before + 2, 'Large selected invoice sets are chunked at 500 identities.');

$db->fail = true;
$failed = false;
$before = count($db->queries);
try {
	$service->fetchSupplierInvoiceBankReconciliation(array(11));
} catch (RuntimeException $e) {
	$failed = strpos($e->getMessage(), 'Synthetic query failure') !== false;
}
checkMatchBank($failed && count($db->queries) === $before + 1, 'Database failure must be visible, never a success-shaped no-payment result.');
$db->fail = false;
checkMatchBank(count(array_filter($db->queries, static function ($sql) { return !preg_match('/^\s*SELECT\b/i', $sql); })) === 0, 'Report execution never performs schema or business writes.');

print 'PASS: ' . $checks . " bank reconciliation report checks on disposable MariaDB.\n";
