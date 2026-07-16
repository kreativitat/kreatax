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
 * \file    htdocs/custom/kreatax/ajax/socialcharge_creators.php
 * \ingroup kreatax
 * \brief   Entity-scoped creator data for the Dolibarr social charge list.
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
if (!defined('NOBROWSERNOTIF')) {
	define('NOBROWSERNOTIF', '1');
}

require '../../../main.inc.php';

dol_include_once('/kreatax/class/actions_kreatax.class.php', 'ActionsKreatax');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

top_httphead('application/json');
$langs->load('kreatax@kreatax');

if (!isModEnabled('kreatax')) {
	http_response_code(403);
	print json_encode(array('error' => $langs->transnoentitiesnoconv('KreaTaxModuleNotEnabled')));
	exit;
}
if ($user->socid > 0 || !$user->hasRight('tax', 'charges', 'lire')) {
	http_response_code(403);
	print json_encode(array('error' => $langs->transnoentitiesnoconv('KreaTaxPermissionDenied')));
	exit;
}

$chargeIds = array();
if (GETPOSTISARRAY('charge_ids')) {
	$chargeIds = GETPOST('charge_ids', 'array:int');
} elseif (GETPOSTINT('charge_id') > 0) {
	$chargeIds[] = GETPOSTINT('charge_id');
}

$actions = new ActionsKreatax($db);
$rows = $actions->getSocialChargeCreatorRowsForCharges($chargeIds);
if ($actions->error !== '') {
	http_response_code(500);
	print json_encode(array('error' => $langs->transnoentitiesnoconv('ErrorSQL')));
	exit;
}

print json_encode(array(
	'rows' => $rows,
	'label' => $langs->transnoentitiesnoconv('KreaTaxCreatedBy'),
), JSON_PARTIAL_OUTPUT_ON_ERROR);
