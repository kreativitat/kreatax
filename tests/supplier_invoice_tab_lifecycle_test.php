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
 * Regression checks for the supplier-invoice KreaTax tab lifecycle.
 */

function assertSupplierInvoiceTab($condition, $message)
{
	if (!$condition) {
		fwrite(STDERR, 'FAIL: '.$message."\n");
		exit(1);
	}
}

$moduleRoot = dirname(__DIR__);
$cardSource = file_get_contents($moduleRoot.'/card.php');
$descriptorSource = file_get_contents($moduleRoot.'/core/modules/modKreaTax.class.php');

assertSupplierInvoiceTab($cardSource !== false, 'card.php must be readable');
assertSupplierInvoiceTab($descriptorSource !== false, 'module descriptor must be readable');
assertSupplierInvoiceTab(strpos($descriptorSource, 'supplier_invoice:+kreatax:') !== false, 'descriptor must register the supplier invoice tab with code kreatax');
assertSupplierInvoiceTab(strpos($cardSource, "require_once DOL_DOCUMENT_ROOT.'/core/lib/fourn.lib.php';") !== false, 'card must load the supplier invoice tab helpers');
assertSupplierInvoiceTab(strpos($cardSource, "restrictedArea(\$user, 'fournisseur', \$fkFactureFourn, 'facture_fourn', 'facture')") !== false, 'supplier invoice access must use the native restriction check');
assertSupplierInvoiceTab(strpos($cardSource, 'facturefourn_prepare_head($supplierInvoice)') !== false, 'card must rebuild the supplier invoice head');
assertSupplierInvoiceTab(strpos($cardSource, "dol_get_fiche_head(\$head, 'kreatax'") !== false, 'card must select the kreatax tab');
assertSupplierInvoiceTab(strpos($cardSource, 'dol_banner_tab($supplierInvoice') !== false, 'card must render the supplier invoice banner');
assertSupplierInvoiceTab(strpos($cardSource, 'dol_get_fiche_end()') !== false, 'card must close the native fiche wrapper');

print "supplier_invoice_tab_lifecycle_test: PASS\n";
