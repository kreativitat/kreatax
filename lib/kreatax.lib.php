<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License,
 * or (at your option) any later version.
 */

/**
 * \file    htdocs/custom/kreatax/lib/kreatax.lib.php
 * \ingroup kreatax
 * \brief   KreaTax helper functions.
 */

/**
 * Prepare admin pages header.
 *
 * @return array<int,array<int,string>>
 */
function kreataxAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load('kreatax@kreatax');
	$langs->load('kreataxmatch@kreatax');

	$head = array();
	$h = 0;
	$head[$h][0] = dol_buildpath('/custom/kreatax/admin/setup.php', 1);
	$head[$h][1] = $langs->trans('KreaTaxRetentionSetup');
	$head[$h][2] = 'settings';
	$h++;
	$head[$h][0] = dol_buildpath('/custom/kreatax/admin/ecofee.php', 1);
	$head[$h][1] = $langs->trans('KreaTaxEcoFee');
	$head[$h][2] = 'ecofee';
	$h++;
	$head[$h][0] = dol_buildpath('/custom/kreatax/admin/volta.php', 1);
	$head[$h][1] = $langs->trans('KreaTaxVolta');
	$head[$h][2] = 'volta';
	$h++;
	$head[$h][0] = dol_buildpath('/custom/kreatax/admin/iaba.php', 1);
	$head[$h][1] = $langs->trans('KreaTaxIec');
	$head[$h][2] = 'iaba';
	$h++;
	$head[$h][0] = dol_buildpath('/custom/kreatax/admin/match.php', 1);
	$head[$h][1] = $langs->trans('KreaTaxMatchMenu');
	$head[$h][2] = 'taxmatch';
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
 * Return a setup label with a Dolibarr-native clickable help pictogram.
 *
 * @param Form      $form        Form helper
 * @param Translate $langs       Language handler
 * @param string    $labelKey    Translation key for the visible label
 * @param string    $helpKey     Translation key for the help text
 * @param string    $triggerKey  Stable tooltip trigger key
 * @return string
 */
function kreataxAdminHelpLabel($form, $langs, $labelKey, $helpKey = '', $triggerKey = '')
{
	$helpKey = $helpKey ?: $labelKey.'Help';
	$triggerKey = $triggerKey ?: $labelKey;
	$helpText = $langs->trans($helpKey);

	if ($helpText === $helpKey) {
		return $langs->trans($labelKey);
	}

	return $form->textwithpicto(
		$langs->trans($labelKey),
		dol_escape_htmltag($helpText, 1),
		1,
		'info',
		'valignmiddle',
		1,
		3,
		'tootips'.$triggerKey
	);
}
