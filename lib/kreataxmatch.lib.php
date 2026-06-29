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
 * Prepare admin pages header.
 *
 * @return array<array{string,string,string}>
 */
function kreataxmatchAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load('kreataxmatch@kreatax');

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath('/custom/kreatax/admin/setup.php', 1);
	$head[$h][1] = $langs->trans('Settings');
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dol_buildpath('/custom/kreatax/admin/about.php', 1);
	$head[$h][1] = $langs->trans('About');
	$head[$h][2] = 'about';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'kreatax@kreatax');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'kreatax@kreatax', 'remove');

	return $head;
}

/**
 * Prepare operational pages header.
 *
 * @return array<array{string,string,string}>
 */
function kreataxmatchPrepareHead()
{
	global $langs;

	$langs->load('kreataxmatch@kreatax');

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath('/custom/kreatax/match.php', 1).'?mainmenu=billing&leftmenu=kreataxmatch&action=view';
	$head[$h][1] = $langs->trans('KreaTaxMatchInvoiceTab');
	$head[$h][2] = 'dashboard';
	$h++;

	$head[$h][0] = dol_buildpath('/custom/kreatax/documents.php', 1).'?mainmenu=billing&leftmenu=kreataxmatch';
	$head[$h][1] = $langs->trans('KreaTaxMatchDocumentsTab');
	$head[$h][2] = 'documents';
	$h++;

	$head[$h][0] = dol_buildpath('/custom/kreatax/download.php', 1).'?mainmenu=billing&leftmenu=kreataxmatch';
	$head[$h][2] = 'download';
	$head[$h][1] = $langs->trans('KreaTaxMatchDownloadTab');

	return $head;
}

/**
 * Validate anti-CSRF token with compatibility across Dolibarr versions.
 *
 * @param string|null $token CSRF token
 * @return bool
 */
function kreataxmatchIsTokenValid($token = null)
{
	$token = (string) ($token !== null ? $token : GETPOST('token', 'alphanohtml'));
	if ($token === '') {
		return false;
	}

	$currentToken = function_exists('currentToken') ? (string) currentToken() : '';
	$newToken = function_exists('newToken') ? (string) newToken() : '';

	if ($currentToken !== '' && hash_equals($currentToken, $token)) {
		return true;
	}
	if ($newToken !== '' && hash_equals($newToken, $token)) {
		return true;
	}

	return false;
}
