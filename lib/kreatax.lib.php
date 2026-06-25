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

	$head = array();
	$h = 0;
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
