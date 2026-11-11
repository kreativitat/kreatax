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

/**
 * Render read-only bank evidence for one invoice, without loading any records.
 *
 * @param array<string,mixed>|null $projection Null when no supplier invoice is matched
 * @return string Six table cells
 */
function kreataxmatchBankReconciliationCells($projection)
{
	global $langs;

	if ($projection === null) {
		return str_repeat('<td class="krea-bank-cell opacitymedium">-</td>', 6);
	}
	$statuses = array(
		'no_payment' => array('KreaTaxMatchBankNoPayment', 'badge-secondary'),
		'nonbank' => array('KreaTaxMatchBankNonbank', 'badge-secondary'),
		'pending' => array('KreaTaxMatchBankPending', 'badge-warning'),
		'partial' => array('KreaTaxMatchBankPartial', 'badge-info'),
		'reconciled' => array('KreaTaxMatchBankReconciled', 'badge-success'),
		'unavailable' => array('KreaTaxMatchBankUnavailable', 'badge-secondary'),
	);
	$status = isset($projection['status'], $statuses[$projection['status']]) ? $projection['status'] : 'unavailable';
	$state = $statuses[$status];
	$html = '<td class="krea-bank-cell"><span class="badge ' . $state[1] . '" title="'
		. dol_escape_htmltag($langs->trans('KreaTaxMatchBankScopeHelp')) . '">'
		. dol_escape_htmltag($langs->trans($state[0])) . '</span></td>';
	foreach (array('reconciled_amount', 'pending_amount') as $key) {
		$amount = isset($projection[$key]) && is_numeric($projection[$key]) && $status !== 'unavailable'
			? price($projection[$key], 0, $langs, 1, 2, 2) : '-';
		$html .= '<td class="right amount krea-bank-cell">' . $amount . '</td>';
	}
	$accounts = array();
	foreach (isset($projection['accounts']) ? $projection['accounts'] : array() as $account) {
		$accounts[] = '<a target="_blank" rel="noopener noreferrer" href="' . DOL_URL_ROOT
			. '/compta/bank/bankentries_list.php?id=' . ((int) $account['id']) . '">'
			. dol_escape_htmltag($account['ref']) . '</a>';
	}
	$html .= '<td class="krea-bank-cell">' . ($accounts ? implode('<br>', $accounts) : '-') . '</td>';
	foreach (array('operation_dates', 'statements') as $key) {
		$values = array();
		foreach (isset($projection[$key]) ? $projection[$key] : array() as $value) {
			$values[] = dol_escape_htmltag($value);
		}
		$html .= '<td class="krea-bank-cell">' . ($values ? implode('<br>', $values) : '-') . '</td>';
	}
	return $html;
}
