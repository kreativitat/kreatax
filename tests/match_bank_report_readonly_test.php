<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/** Actual report action gate and service read-only contract, without ERP bootstrap or database. */
define('DOL_DOCUMENT_ROOT', getenv('KREATAX_DOLIBARR_ROOT') ?: dirname(__DIR__, 3));
define('MAIN_DB_PREFIX', 'readonly_');
require_once __DIR__ . '/../class/KreaTaxMatchMatcher.class.php';
require_once __DIR__ . '/../class/KreaTaxMatchService.class.php';

function getEntity($element) { return '7'; }
function getDolGlobalInt($key, $default = 0) { return $default; }
function getDolGlobalString($key, $default = '') { return $default; }
function isModEnabled($name) { return false; }
function accessforbidden() { throw new RuntimeException('Access denied'); }

$conf = (object) array('entity' => 7);
$checks = 0;
function checkReadOnly($condition, $message)
{
	global $checks;
	$checks++;
	if (!$condition) { throw new RuntimeException($message); }
}

class ReadOnlyReportDb
{
	public $queries = array();
	public $fail = false;
	public function query($sql)
	{
		$this->queries[] = $sql;
		if (!preg_match('/^SELECT\b/i', $sql)) { throw new RuntimeException('Unexpected schema or record write: ' . $sql); }
		return $this->fail ? false : (object) array();
	}
	public function plimit($limit, $offset = 0) { return ' LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset; }
	public function escape($text) { return addslashes($text); }
	public function fetch_object($result) { return false; }
	public function free($result) {}
	public function lasterror() { return 'Synthetic missing storage'; }
}

$source = file_get_contents(__DIR__ . '/../match.php');
$start = strpos($source, '// The separate report accepts consultation');
$end = strpos($source, '$showAccountingColumn =', $start);
checkReadOnly($start !== false && $end !== false && $start < strpos($source, "if (\$action === 'save_manual_match')"), 'Consultation guard precedes service initialization and every write handler');
$gate = substr($source, $start, $end - $start);
$user = new class { public function hasRight(...$path) { return true; } };
foreach (array('GET', 'POST') as $method) {
	$_SERVER['REQUEST_METHOD'] = $method;
	foreach (array(false, true) as $ajax) {
		$_POST = array('token' => 'valid-token', 'ajax' => $ajax ? '1' : '', 'document_rowid' => 99, 'invoice_rowid' => 11);
		foreach (array('save_manual_match', 'save_manual_note', 'save_document_sent_to_accountant', 'delete_manual_match', 'unexpected_action') as $action) {
			$db = new ReadOnlyReportDb();
			$isBankReconciliationReport = true;
			$service = null;
			try { eval($gate); throw new LogicException('Write action accepted'); }
			catch (RuntimeException $e) { checkReadOnly($e->getMessage() === 'Access denied', 'Report denies ' . $method . ' action ' . $action . ' before execution'); }
			checkReadOnly($service === null && $db->queries === array(), 'Denied actions do not initialize or call the service, including AJAX and valid writers');
		}
	}
}
foreach (array('', 'view', 'export_csv') as $action) {
	$isBankReconciliationReport = true;
	$db = new ReadOnlyReportDb();
	eval($gate);
	checkReadOnly($canWrite === false && $service instanceof KreaTaxMatchService && !$db->queries, 'Consultation/export retains a query-only service even for writers');
}
$isBankReconciliationReport = false;
$action = 'save_manual_match';
eval($gate);
checkReadOnly($canWrite === true, 'The original fiscal editor retains its native write permission');

$db = new ReadOnlyReportDb();
$service = new KreaTaxMatchService($db, true);
foreach (array(
	array('fetchStoredAtDocuments', array('', '')),
	array('getManualMatchesIndexed', array(array(1))),
	array('getManualMatchesByInvoiceIndexed', array(array(11))),
	array('countStoredAtDocuments', array('', '')),
	array('fetchStoredAtDocumentsList', array('', '')),
	array('fetchSyncBatches', array()),
	array('countSyncBatches', array()),
) as $call) {
	call_user_func_array(array($service, $call[0]), $call[1]);
	checkReadOnly(count($db->queries) > 0, 'Read-only storage queries execute without lazy DDL: ' . $call[0]);
}
foreach (array(
	array('syncAtDocuments', array(array(), '', '')),
	array('saveManualMatch', array(1, 11)),
	array('saveDocumentNote', array(1, 'note')),
	array('saveDocumentSentToAccountant', array(1, 1)),
	array('deleteManualMatch', array(1)),
	array('createDraftFromAtDocument', array($user, array())),
) as $call) {
	$before = count($db->queries);
	try { call_user_func_array(array($service, $call[0]), $call[1]); throw new RuntimeException('Mutation accepted'); }
	catch (LogicException $e) { checkReadOnly(strpos($e->getMessage(), 'read-only') !== false, 'Read-only service rejects ' . $call[0]); }
	checkReadOnly(count($db->queries) === $before, 'Mutation denied before SQL or lifecycle calls: ' . $call[0]);
}
$db->fail = true;
try { $service->fetchStoredAtDocuments('', ''); throw new RuntimeException('Missing storage silently accepted'); }
catch (Exception $e) { checkReadOnly(strpos($e->getMessage(), 'Synthetic missing storage') !== false, 'Missing storage reports an error instead of creating tables or fabricating results'); }
$schema = new ReflectionProperty(KreaTaxMatchService::class, 'schemaChecked');
$schema->setAccessible(true);
checkReadOnly($schema->getValue() === false, 'Read-only queries do not suppress later native schema initialization');
$schema->setValue(null, true);
$db = new ReadOnlyReportDb();
$service = new KreaTaxMatchService($db);
checkReadOnly($service->deleteManualMatch(0) === false, 'Default service retains the original writable path');
checkReadOnly($db->queries === array(), 'Invalid original-editor target retains native no-op behavior');
$schema->setValue(null, false);
print 'OK ' . $checks . " read-only report checks\n";
