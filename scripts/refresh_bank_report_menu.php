<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit;
}

/**
 * Register only the separate report menu where KreaTax menus already exist.
 * Includes do not bootstrap Dolibarr, so disposable tests can call this helper.
 *
 * @param DoliDB $db Database connection
 * @param modKreaTax $module Current module descriptor
 * @param bool $apply False previews without writes or locks
 * @return array<int,array<string,mixed>> Planned or completed menu registrations
 * @throws RuntimeException
 */
function kreataxRefreshBankReportMenu($db, $module, $apply = false)
{
	global $conf, $user;

	$definition = null;
	foreach ($module->menu as $entry) {
		if ($entry['leftmenu'] === 'kreataxbankreport') {
			if ($definition !== null) {
				throw new RuntimeException('The report menu is declared more than once.');
			}
			$definition = $entry;
		}
	}
	if ($definition === null || $definition['fk_menu'] !== 'fk_mainmenu=billing,fk_leftmenu=suppliers_bills'
		|| $definition['url'] !== '/custom/kreatax/bankreconciliation.php?mainmenu=billing&leftmenu=kreataxbankreport&action=view'
		|| $module->rights_class !== 'kreatax') {
		throw new RuntimeException('The expected KreaTax report menu definition is unavailable.');
	}
	$expected = array(
		'menu_handler' => 'all', 'module' => 'kreatax', 'type' => $definition['type'],
		'mainmenu' => $definition['mainmenu'], 'leftmenu' => $definition['leftmenu'],
		'fk_menu' => -1, 'fk_mainmenu' => 'billing', 'fk_leftmenu' => 'suppliers_bills',
		'position' => $definition['position'], 'url' => $definition['url'],
		'titre' => $definition['titre'], 'prefix' => isset($definition['prefix']) ? $definition['prefix'] : '',
		'langs' => $definition['langs'], 'perms' => $definition['perms'], 'enabled' => $definition['enabled'],
		'usertype' => $definition['user'], 'target' => $definition['target'], 'showtopmenuinframe' => 0,
	);
	$query = static function ($sql) use ($db) {
		$resql = $db->query($sql);
		if (!$resql) {
			throw new RuntimeException('KreaTax report menu query failed: ' . $db->lasterror());
		}
		$rows = array();
		while ($row = $db->fetch_object($resql)) {
			$rows[] = $row;
		}
		$db->free($resql);
		return $rows;
	};
	$lockName = null;
	$transactionStarted = false;
	$originalEntity = $conf->entity;
	$result = array();
	try {
		if ($apply) {
			if (!in_array($db->type, array('mysql', 'mysqli'), true) || !empty($db->transaction_opened)) {
				throw new RuntimeException('Menu apply requires a MySQL/MariaDB connection with no open transaction.');
			}
			$database = $query('SELECT DATABASE() AS database_name');
			$lockName = 'kreatax_bank_report_' . substr(hash('sha256', $database[0]->database_name . MAIN_DB_PREFIX), 0, 30);
			$lock = $query("SELECT GET_LOCK('" . $db->escape($lockName) . "', 10) AS acquired");
			if ((int) $lock[0]->acquired !== 1) {
				$lockName = null;
				throw new RuntimeException('Another KreaTax report menu refresh is running.');
			}
			if ($db->begin() <= 0) {
				throw new RuntimeException('Unable to start the menu registration transaction.');
			}
			$transactionStarted = true;
			require_once DOL_DOCUMENT_ROOT . '/core/class/menubase.class.php';
		}
		$sql = 'SELECT rowid, entity FROM ' . MAIN_DB_PREFIX . 'menu';
		$sql .= " WHERE menu_handler = 'all' AND module = 'kreatax' AND type = 'left'";
		$sql .= " AND mainmenu = 'billing' AND leftmenu = 'kreataxmatch' ORDER BY entity, rowid";
		$sourceRows = $query($sql . ($apply ? ' FOR UPDATE' : ''));
		$entities = array();
		foreach ($sourceRows as $sourceRow) {
			$entity = (int) $sourceRow->entity;
			if ($entity < 0) {
				throw new RuntimeException('A registered KreaTax menu has an invalid company scope.');
			}
			$entities[$entity] = $entity;
		}
		$globalRegistrationPlanned = false;
		foreach ($entities as $entity) {
			$sql = 'SELECT * FROM ' . MAIN_DB_PREFIX . 'menu';
			$sql .= " WHERE menu_handler = 'all' AND module = 'kreatax' AND entity IN (0, " . $entity . ')';
			$sql .= " AND (leftmenu = 'kreataxbankreport' OR url = '" . $db->escape($definition['url']) . "') ORDER BY entity, rowid";
			$existing = $query($sql . ($apply ? ' FOR UPDATE' : ''));
			if (!$apply && $entity !== 0 && $globalRegistrationPlanned) {
				if ($existing) {
					throw new RuntimeException('A global registration would duplicate an existing report menu for company ' . $entity . '.');
				}
				$result[] = array('entity' => $entity, 'action' => 'covered_by_global_menu');
				continue;
			}
			if (count($existing) > 1) {
				throw new RuntimeException('Duplicate report menus require review for company ' . $entity . '.');
			}
			if ($existing) {
				foreach ($expected as $field => $value) {
					if ((string) $existing[0]->$field !== (string) $value) {
						throw new RuntimeException('An existing report menu differs from the descriptor for company ' . $entity . '.');
					}
				}
				$result[] = array('entity' => $entity, 'action' => 'unchanged', 'rowid' => (int) $existing[0]->rowid);
				continue;
			}
			$registration = array('entity' => $entity, 'action' => $apply ? 'created' : 'would_create');
			if ($entity === 0) {
				$globalRegistrationPlanned = true;
			}
			if ($apply) {
				$conf->entity = $entity;
				$menu = new Menubase($db);
				foreach ($expected as $field => $value) {
					$property = $field === 'titre' ? 'title' : ($field === 'usertype' ? 'user' : $field);
					$menu->$property = $value;
				}
				$menu->entity = $entity;
				$created = $menu->create($user);
				if ($created <= 0) {
					throw new RuntimeException('Native menu registration failed for company ' . $entity . ': ' . $menu->error);
				}
				$registration['rowid'] = (int) $created;
			}
			$result[] = $registration;
		}
		if ($transactionStarted && $db->commit() <= 0) {
			throw new RuntimeException('Unable to commit the report menu registration.');
		}
		$transactionStarted = false;
		return $result;
	} catch (Throwable $e) {
		if ($transactionStarted) {
			$db->rollback();
		}
		throw $e;
	} finally {
		$conf->entity = $originalEntity;
		if ($lockName !== null) {
			$db->query("SELECT RELEASE_LOCK('" . $db->escape($lockName) . "')");
		}
	}
}

if (realpath(isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : '') === __FILE__) {
	$arguments = array_slice($argv, 1);
	if (array_diff($arguments, array('--apply', '--help')) || count(array_unique($arguments)) !== count($arguments)) {
		fwrite(STDERR, "Usage: php refresh_bank_report_menu.php [--apply]\n");
		exit(1);
	}
	if (in_array('--help', $arguments, true)) {
		print "Preview: php refresh_bank_report_menu.php\nApply: php refresh_bank_report_menu.php --apply\n";
		exit;
	}
	$documentRoot = getenv('KREATAX_DOLIBARR_ROOT') ?: dirname(__DIR__, 3);
	if (!is_file($documentRoot . '/master.inc.php')) {
		fwrite(STDERR, "Installed Dolibarr source was not found. Set KREATAX_DOLIBARR_ROOT.\n");
		exit(1);
	}
	chdir($documentRoot);
	require $documentRoot . '/master.inc.php';
	require_once dirname(__DIR__) . '/core/modules/modKreaTax.class.php';
	try {
		$apply = in_array('--apply', $arguments, true);
		print json_encode(array('mode' => $apply ? 'apply' : 'preview', 'menus' => kreataxRefreshBankReportMenu($db, new modKreaTax($db), $apply)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
	} catch (Throwable $e) {
		fwrite(STDERR, $e->getMessage() . "\n");
		exit(1);
	}
}
