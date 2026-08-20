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
 * \file       htdocs/custom/kreatax/tests/activation_cron_registration_test.php
 * \ingroup    kreatax
 * \brief      Focused activation cron-registration regression test.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	$documentRoot = dirname(__DIR__, 3);
	chdir($documentRoot);
	require $documentRoot . '/master.inc.php';
}

require_once DOL_DOCUMENT_ROOT . '/custom/kreatax/core/modules/modKreaTax.class.php';

/**
 * Fail the test with a precise message.
 *
 * @param bool   $condition Condition to assert
 * @param string $message   Failure message
 * @return void
 */
function assertActivationCron($condition, $message)
{
	if (!$condition) {
		fwrite(STDERR, "FAIL: " . $message . PHP_EOL);
		exit(1);
	}
}

$module = new modKreaTax($db);
assertActivationCron($module->version === '1.26.16', 'descriptor version must be 1.26.16');
assertActivationCron(count($module->cronjobs) === 1, 'descriptor must declare exactly one cron job');

$cronJob = $module->cronjobs[0];
assertActivationCron($cronJob['label'] === 'KreaTaxMatchDailySyncJob', 'cron label changed unexpectedly');
assertActivationCron($cronJob['class'] === 'custom/kreatax/class/KreaTaxMatchCron.class.php', 'cron class path is not current');
assertActivationCron($cronJob['objectname'] === 'KreaTaxMatchCron', 'cron object name is not current');
assertActivationCron($cronJob['method'] === 'downloadDailyLists', 'cron method is not current');
assertActivationCron($cronJob['parameters'] === '0', 'cron parameters must use entity configuration');
assertActivationCron((int) $cronJob['frequency'] === 1 && (int) $cronJob['unitfrequency'] === 86400, 'cron must remain daily');

$repairMethod = new ReflectionMethod(modKreaTax::class, 'getCronJobActivationRepairSql');
$repairMethod->setAccessible(true);
$repairSql = $repairMethod->invoke($module);

assertActivationCron(strpos($repairSql, 'UPDATE ' . MAIN_DB_PREFIX . 'cronjob SET') === 0, 'activation repair must update the cron table');
assertActivationCron(strpos($repairSql, 'entity = __ENTITY__') !== false, 'activation repair must be entity-scoped');
assertActivationCron(strpos($repairSql, "label = 'KreaTaxMatchDailySyncJob'") !== false, 'activation repair must target the descriptor label');
assertActivationCron(strpos($repairSql, "classesname = 'custom/kreatax/class/KreaTaxMatchCron.class.php'") !== false, 'activation repair must restore the current class path');
assertActivationCron(strpos($repairSql, "module_name = 'kreatax'") !== false, 'activation repair must restore current module ownership');
assertActivationCron(strpos($repairSql, "methodename = 'downloadDailyLists'") !== false, 'activation repair must restore the current method');
assertActivationCron(strpos($repairSql, "unitfrequency = '86400'") !== false, 'activation repair must restore daily frequency');
assertActivationCron(strpos($repairSql, ' status = ') === false, 'activation repair must preserve explicit scheduler status');
assertActivationCron(strpos($repairSql, ' nbrun = ') === false, 'activation repair must preserve execution count');
assertActivationCron(strpos($repairSql, ' datelastrun = ') === false, 'activation repair must preserve last-run history');
assertActivationCron(strpos($repairSql, ' datenextrun = ') === false, 'activation repair must preserve next-run scheduling');

$upgradeMethod = new ReflectionMethod(modKreaTax::class, 'getActivationUpgradeSql');
$upgradeMethod->setAccessible(true);
$upgradeSql = $upgradeMethod->invoke($module);
assertActivationCron(in_array($repairSql, $upgradeSql, true), 'activation upgrade SQL must include cron normalization');

print "PASS: KreaTaxMatch activation cron registration is descriptor-driven and entity-scoped." . PHP_EOL;
