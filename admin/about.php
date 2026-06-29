<?php
/* Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    kreatax/admin/about.php
 * \ingroup kreatax
 * \brief   About page of module KreaTax.
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

// Libraries
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once '../lib/kreatax.lib.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

// Translations
$langs->loadLangs(array("errors", "admin", "kreatax@kreatax"));

// Access control
if (!$user->admin) {
	accessforbidden();
}

// Parameters
$action = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');
$form = new Form($db);


/*
 * Actions
 */

// None


/*
 * View
 */

$help_url = '';
$title = 'KreaTaxAbout';

dol_include_once('/kreatax/core/modules/modKreaTax.class.php');
$tmpmodule = new modKreaTax($db);

$moduleName = $tmpmodule->getName();
$moduleVersion = $tmpmodule->getVersion();
$editorName = $tmpmodule->editor_name;
$editorUrl = $tmpmodule->editor_url;
$supportEmail = 'mail@kreativitat.com';
$logoUrl = dol_buildpath('/custom/kreatax/img/logo.png', 1);

$aboutCapabilitySections = array(
	array(
		'title' => 'KreaTaxAboutCapabilityWithholdingTitle',
		'items' => array(
			'KreaTaxAboutCapabilityWithholdingSupplierCustomer',
			'KreaTaxAboutCapabilityWithholdingProfiles',
			'KreaTaxAboutCapabilityWithholdingManualOverride',
			'KreaTaxAboutCapabilityWithholdingReview',
		),
	),
	array(
		'title' => 'KreaTaxAboutCapabilitySettlementTitle',
		'items' => array(
			'KreaTaxAboutCapabilitySettlementNetPayment',
			'KreaTaxAboutCapabilitySettlementMarker',
			'KreaTaxAboutCapabilitySettlementAccounting',
		),
	),
	array(
		'title' => 'KreaTaxAboutCapabilityVisibleLinesTitle',
		'items' => array(
			'KreaTaxAboutCapabilityVisibleLinesEcoValor',
			'KreaTaxAboutCapabilityVisibleLinesVolta',
			'KreaTaxAboutCapabilityVisibleLinesIaba',
			'KreaTaxAboutCapabilityVisibleLinesSeparation',
		),
	),
	array(
		'title' => 'KreaTaxAboutCapabilityMatchTitle',
		'items' => array(
			'KreaTaxAboutCapabilityMatchWorkspace',
			'KreaTaxAboutCapabilityMatchCron',
			'KreaTaxAboutCapabilityMatchAccountingColumn',
		),
	),
	array(
		'title' => 'KreaTaxAboutCapabilitySafeguardsTitle',
		'items' => array(
			'KreaTaxAboutCapabilitySafeguardsNative',
			'KreaTaxAboutCapabilitySafeguardsEntity',
			'KreaTaxAboutCapabilitySafeguardsAudit',
		),
	),
);

$aboutAdminSurfaces = array(
	'KreaTaxAboutAdminSetup',
	'KreaTaxAboutAdminRulesProfiles',
	'KreaTaxAboutAdminEcoValor',
	'KreaTaxAboutAdminVolta',
	'KreaTaxAboutAdminIaba',
	'KreaTaxAboutAdminMatch',
);

$aboutRequirements = array(
	'KreaTaxAboutRequirementDolibarr',
	'KreaTaxAboutRequirementInvoices',
	'KreaTaxAboutRequirementProducts',
	'KreaTaxAboutRequirementAccounting',
	'KreaTaxAboutRequirementCron',
);

$aboutGoLiveSteps = array(
	'KreaTaxAboutGoLiveCopy',
	'KreaTaxAboutGoLiveEnable',
	'KreaTaxAboutGoLiveConfigureRetention',
	'KreaTaxAboutGoLiveConfigureProducts',
	'KreaTaxAboutGoLiveValidateDocs',
	'KreaTaxAboutGoLiveMatch',
);

$aboutConfigConstants = array(
	array('KREATAX_RETENTION_ENABLED', 'KreaTaxAboutConfigRetentionEnabled'),
	array('KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE', 'KreaTaxAboutConfigAutoInsert'),
	array('KREATAX_AUTO_INSERT_RECALCULATE_ON_VALIDATE', 'KreaTaxAboutConfigRecalculate'),
	array('KREATAX_REQUIRE_SUPPLIER_PROFILE', 'KreaTaxAboutConfigSupplierProfile'),
	array('KREATAX_REQUIRE_PRODUCT_PROFILE', 'KreaTaxAboutConfigProductProfile'),
	array('KREATAX_APPLY_BELOW_THRESHOLD_DISPENSE', 'KreaTaxAboutConfigThresholdDispense'),
	array('KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT', 'KreaTaxAboutConfigSettlement'),
	array('KREATAX_ECOFEE_ENABLED', 'KreaTaxAboutConfigEcoFee'),
	array('KREATAX_VOLTA_ENABLED', 'KreaTaxAboutConfigVolta'),
	array('KREATAX_IEC_ENABLED', 'KreaTaxAboutConfigIec'),
	array('KREATAXMATCH_ENABLED', 'KreaTaxAboutConfigMatch'),
	array('KREATAXMATCH_CRON_LOOKBACK_DAYS', 'KreaTaxAboutConfigMatchLookback'),
);

$aboutPermissions = array(
	'KreaTaxAboutPermissionWithholding',
	'KreaTaxAboutPermissionSetup',
	'KreaTaxAboutPermissionProfiles',
	'KreaTaxAboutPermissionAccounting',
	'KreaTaxAboutPermissionSettlement',
	'KreaTaxAboutPermissionMatch',
);

llxHeader('', $langs->trans($title), $help_url, '', 0, 0, '', '', '', 'mod-kreatax page-admin_about');

// Subheader
$linkback = '<a href="'.($backtopage ? $backtopage : DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.$langs->trans("BackToModuleList").'</a>';

print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

// Configuration header
$head = kreataxAdminPrepareHead();
print dol_get_fiche_head($head, 'about', $langs->trans($title), 0, 'kreatax@kreatax');

print '<div class="moduledesclong">';
print '<h1>'.dol_escape_htmltag($langs->trans('KreaTaxAboutModuleTitle')).'</h1>';
print '<p>'.dol_escape_htmltag($langs->trans('KreaTaxAboutIntro')).'</p>';
print '<p>'.dol_escape_htmltag($langs->trans('KreaTaxAboutPitch')).'</p>';
print '<p>'.dol_escape_htmltag($langs->trans('KreaTaxAboutForText')).'</p>';

print '<h2>'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutCoreCapabilitiesTitle').'</h2>';
foreach ($aboutCapabilitySections as $sectionIndex => $section) {
	print '<h3>'.($sectionIndex + 1).') '.dol_escape_htmltag($langs->trans($section['title'])).'</h3>';
	print '<ul>';
	foreach ($section['items'] as $translationKey) {
		print '<li>'.dol_escape_htmltag($langs->trans($translationKey)).'</li>';
	}
	print '</ul>';
}

print '<h2>'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutAdminSurfacesTitle').'</h2>';
print '<ul>';
foreach ($aboutAdminSurfaces as $translationKey) {
	print '<li>'.dol_escape_htmltag($langs->trans($translationKey)).'</li>';
}
print '</ul>';

print '<h2>'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutRequirementsTitle').'</h2>';
print '<ul>';
foreach ($aboutRequirements as $translationKey) {
	print '<li>'.dol_escape_htmltag($langs->trans($translationKey)).'</li>';
}
print '</ul>';

print '<h2>'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutGoLiveTitle').'</h2>';
print '<ol>';
foreach ($aboutGoLiveSteps as $translationKey) {
	print '<li>'.dol_escape_htmltag($langs->trans($translationKey)).'</li>';
}
print '</ol>';

print '<h2>'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutConfigurationTitle').'</h2>';
print '<table>';
print '<thead><tr><th>'.dol_escape_htmltag($langs->trans('KreaTaxAboutConstantHeader')).'</th><th>'.dol_escape_htmltag($langs->trans('KreaTaxAboutDescriptionHeader')).'</th></tr></thead>';
print '<tbody>';
foreach ($aboutConfigConstants as $constant) {
	print '<tr><td><code>'.dol_escape_htmltag($constant[0]).'</code></td><td>'.dol_escape_htmltag($langs->trans($constant[1])).'</td></tr>';
}
print '</tbody>';
print '</table>';

print '<h2>'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutPermissionsTitle').'</h2>';
print '<ul>';
foreach ($aboutPermissions as $translationKey) {
	print '<li>'.dol_escape_htmltag($langs->trans($translationKey)).'</li>';
}
print '</ul>';

print '<h2>'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutLicense').'</h2>';
print '<ul>';
print '<li>'.dol_escape_htmltag($langs->trans('KreaTaxAboutLicenseValue')).'</li>';
print '<li>'.dol_escape_htmltag($langs->trans('KreaTaxAboutCommercialSupportValue')).'</li>';
print '</ul>';

print '<h2>'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutSupportLinksTitle').'</h2>';
print '<ul>';
print '<li>'.dol_escape_htmltag($langs->trans('KreaTaxAboutWebsite')).': <a target="_blank" rel="noopener noreferrer" href="'.dol_escape_htmltag($editorUrl).'">'.dol_escape_htmltag($editorUrl).'</a></li>';
print '<li>'.dol_escape_htmltag($langs->trans('KreaTaxAboutSupport')).': <a href="mailto:'.dol_escape_htmltag($supportEmail).'">'.dol_escape_htmltag($supportEmail).'</a></li>';
print '</ul>';

print '<h2>'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutDisclaimerTitle').'</h2>';
print '<p>'.dol_escape_htmltag($langs->trans('KreaTaxAboutDisclaimerText')).'</p>';
print '</div>';

print '<div class="fichecenter" style="margin-top: 18px; display:flex; gap:24px; align-items:flex-start; flex-wrap:wrap;">';

print '<div style="flex:1 1 260px; max-width:320px; text-align:center;">';
print '<img src="'.$logoUrl.'" alt="'.dol_escape_htmltag($editorName).'" style="max-width: 260px; height: auto;">';
print '</div>';

print '<div style="flex:2 1 340px; min-width:320px;">';
print '<table class="border centpercent tableforfield">';
print '<tr><td class="titlefield">'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutModuleInfo').'</td><td>'.dol_escape_htmltag($moduleName).'</td></tr>';
print '<tr><td class="titlefield">'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutVersion').'</td><td>'.dol_escape_htmltag($moduleVersion).'</td></tr>';
print '<tr><td class="titlefield">'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutPublisher').'</td><td><a href="'.dol_escape_htmltag($editorUrl).'" target="_blank" rel="noopener noreferrer">'.dol_escape_htmltag($editorName).'</a></td></tr>';
print '<tr><td class="titlefield">'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutLicense').'</td><td>GPL-3.0-or-later</td></tr>';
print '<tr><td class="titlefield">'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutSupport').'</td><td><a href="mailto:'.dol_escape_htmltag($supportEmail).'">'.dol_escape_htmltag($supportEmail).'</a></td></tr>';
print '<tr><td class="titlefield">'.kreataxAdminHelpLabel($form, $langs, 'KreaTaxAboutWebsite').'</td><td><a href="'.dol_escape_htmltag($editorUrl).'" target="_blank" rel="noopener noreferrer">'.dol_escape_htmltag($editorUrl).'</a></td></tr>';
print '</table>';
print '</div>';
print '</div>';

// Page end
print dol_get_fiche_end();
llxFooter();
$db->close();
