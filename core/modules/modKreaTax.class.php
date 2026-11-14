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
 * \file       htdocs/custom/kreatax/core/modules/modKreaTax.class.php
 * \ingroup    kreatax
 * \brief      Module descriptor for KreaTax.
 */

include_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

/**
 * KreaTax module descriptor.
 */
class modKreaTax extends DolibarrModules
{
	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf;

		$this->db = $db;

		// Id for module (must be unique).
		// Use here a free id (See in Home -> System information -> Dolibarr for list of used modules id).
		// ID 156550 - 156599: Kreativität Works (http://kreativitat.com)
		// ID 156550 kreaproducts
		// ID 156551 degema
		// ID 156554 kreareports
		// ID 156555 kreatools
		// ID 156556 kreaml
		// ID 156558 dolizsynch
		// ID 156559 kreawoo
		// ID 156560 kreabank
		// ID 156561 kreataxmatch
		// ID 156562 kreatax

		$this->numero = 156562;
		$this->rights_class = 'kreatax';
		$this->family = 'Kreativität Works';
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'KreaTaxDescription';
		$this->descriptionlong = 'KreaTaxDescriptionLong';
		$this->editor_name = 'Kreativität Works';
		$this->editor_url = 'https://kreativitat.com';
		$this->version = '1.28.5';
		$this->const_name = 'MAIN_MODULE_' . strtoupper($this->name);
		$this->picto = 'kreatax@kreatax';

		$this->module_parts = array(
			'triggers' => 1,
			'js' => array(
				'data' => array(
					'/kreatax/js/kreatax_payment.js.php',
				),
				'entity' => '0',
			),
			'hooks' => array(
				'data' => array(
					'invoicesuppliercard',
					'invoicecard',
					'propalcard',
					'ordercard',
					'paymentsupplierlist',
					'payment_supplierdao',
					'supplierpaymentcard',
					'thirdpartycard',
					'productcard',
					'globalcard',
				),
				'entity' => '0',
			),
			'moduleforexternal' => 0,
		);

		$this->dirs = array('/kreatax/temp');
		$this->config_page_url = array('setup.php@kreatax');
		$this->hidden = getDolGlobalInt('MODULE_KREATAX_DISABLED');
		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array('modKreaEcoFee');
		$this->langfiles = array('kreatax@kreatax', 'kreataxmatch@kreatax');
		$this->phpmin = array(7, 1);
		$this->need_dolibarr_version = array(19, -3);
		$this->need_javascript_ajax = 1;
		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		$this->const = array(
			array('KREATAX_SIMPLE_SUPPLIER_RATE_MODE', 'yesno', '0', 'Use simplified supplier retention rate instead of product/service profile rules', 1, 'current', 0),
			array('KREATAX_SIMPLE_APPLY_SERVICES_ONLY', 'yesno', '1', 'Apply simplified withholding only to service and free-text invoice lines', 1, 'current', 0),
			array('KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE', 'yesno', '1', 'Create withholding record on supplier invoice creation', 1, 'current', 0),
			array('KREATAX_AUTO_INSERT_DEFAULT_ENABLED', 'yesno', '1', 'Enable default automatic withholding matching', 1, 'current', 0),
			array('KREATAX_AUTO_INSERT_RECALCULATE_ON_VALIDATE', 'yesno', '1', 'Recalculate withholding on supplier invoice validation', 1, 'current', 0),
			array('KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT', 'yesno', '1', 'Create KreaTax retention settlement when the real supplier net payment is complete', 1, 'current', 0),
			array('KREATAX_RETENTION_PAYMENT_MODE_CODE', 'chaine', 'KREATAX_RETENTION', 'Internal KreaTax retention settlement mode code', 1, 'current', 0),
			array('KREATAX_AUTO_CREATE_ACCOUNTING_ON_PAYMENT', 'yesno', '0', 'Legacy complementary withholding bookkeeping on supplier payment', 1, 'current', 0),
			array('KREATAX_AUTO_CLOSE_NET_SETTLED_SUPPLIER_INVOICE', 'yesno', '1', 'Legacy close supplier invoices settled by bank payment plus withholding settlement', 1, 'current', 0),
			array('KREATAX_ALLOW_NET_SETTLEMENT_WITHOUT_ACCOUNTING', 'yesno', '0', 'Allow KreaTax commercial settlement without generated withholding accounting entries', 1, 'current', 0),
			array('KREATAX_DEBUG_PAYMENT_REWRITE', 'yesno', '0', 'Log detailed supplier payment rewrite decisions', 1, 'current', 0),
			array('KREATAX_DEBUG_RETENTION_SETTLEMENT', 'yesno', '0', 'Log detailed retention settlement diagnostics', 1, 'current', 0),
			array('KREATAX_ALLOW_MANUAL_AMOUNT_OVERRIDE', 'yesno', '1', 'Allow manual withholding amount override', 1, 'current', 0),
			array('KREATAX_REQUIRE_SUPPLIER_PROFILE', 'yesno', '1', 'Require supplier withholding profile before applying KreaTax withholding', 1, 'current', 0),
			array('KREATAX_REQUIRE_PRODUCT_PROFILE', 'yesno', '1', 'Require product/service withholding profile before applying KreaTax withholding', 1, 'current', 0),
			array('KREATAX_PRODUCT_PROFILE_MISSING_BEHAVIOR', 'chaine', 'EXCLUDE', 'Behavior when product/service profile is missing', 1, 'current', 0),
			array('KREATAX_APPLY_BELOW_THRESHOLD_DISPENSE', 'yesno', '1', 'Apply configurable below-threshold withholding dispensation when eligible', 1, 'current', 0),
			array('KREATAX_BELOW_DISPENSE_THRESHOLD', 'chaine', '25.00', 'Withholding dispensation threshold amount', 1, 'current', 0),
			array('KREATAX_BLOCK_VALIDATION_IF_REVIEW', 'yesno', '1', 'Block supplier invoice validation when KreaTax requires review', 1, 'current', 0),
			array('KREATAX_DEFAULT_EMPTY_INVOICE_STATUS', 'chaine', 'PENDING_LINES', 'Default KreaTax status for invoices created before lines exist', 1, 'current', 0),
			array('KREATAX_DEFAULT_BASE_PERCENT', 'chaine', '100', 'Default withholding taxable base percent', 1, 'current', 0),
			array('KREATAX_JOURNAL_CODE', 'chaine', '', 'Accounting journal code for withholding settlement', 1, 'current', 0),
			array('KREATAX_ACCOUNT_IRS_SUPPLIER', 'chaine', '', 'Supplier IRS withholding liability account', 1, 'current', 0),
			array('KREATAX_ACCOUNT_IRC_SUPPLIER', 'chaine', '', 'Supplier IRC withholding liability account', 1, 'current', 0),
			array('KREATAX_DEFAULT_RULE_IRS', 'chaine', 'IRS_23_ART151_PROFESSIONAL', 'Default IRS withholding rule code', 1, 'current', 0),
			array('KREATAX_DEFAULT_RULE_IRC', 'chaine', 'IRC_25_ART94_GENERIC', 'Default IRC withholding rule code', 1, 'current', 0),
			array('KREATAX_ECOFEE_ENABLED', 'yesno', '0', 'Enable KreaTax EcoValor visible-fee automation', 1, 'current', 0),
			array('KREATAX_VOLTA_ENABLED', 'yesno', '0', 'Enable Taxa Volta deposit automation through the KreaTax child-line engine', 1, 'current', 0),
			array('KREATAX_VOLTA_DEPOSIT_AMOUNT', 'chaine', '0.10', 'Taxa Volta refundable deposit amount per container', 1, 'current', 0),
			array('KREATAX_VOLTA_PRODUCT_REF', 'chaine', 'VOLTA_DEP', 'Taxa Volta deposit product reference', 1, 'current', 0),
			array('KREATAX_VOLTA_TOTAL_MODE', 'chaine', 'grouped', 'Taxa Volta deposit presentation mode', 1, 'current', 0),
			array('KREATAX_VOLTA_USE_ON_PROPOSAL', 'yesno', '0', 'Automatically add Taxa Volta deposit lines to commercial proposals', 1, 'current', 0),
			array('KREATAX_VOLTA_USE_ON_CUSTOMER_ORDER', 'yesno', '0', 'Automatically add Taxa Volta deposit lines to customer orders', 1, 'current', 0),
			array('KREATAX_VOLTA_USE_ON_CUSTOMER_INVOICE', 'yesno', '0', 'Automatically add Taxa Volta deposit lines to customer invoices', 1, 'current', 0),
			array('KREATAX_VOLTA_USE_ON_SUPPLIER_INVOICE', 'yesno', '0', 'Record Taxa Volta deposit lines on supplier invoices', 1, 'current', 0),
			array('KREATAX_IEC_ENABLED', 'yesno', '0', 'Enable Portuguese IABA visible-line automation', 1, 'current', 0),
			array('KREATAX_IEC_PRODUCT_REF', 'chaine', 'IABA', 'IABA line product reference', 1, 'current', 0),
			array('KREATAX_IEC_USE_ON_PROPOSAL', 'yesno', '0', 'Automatically add IABA lines to commercial proposals', 1, 'current', 0),
			array('KREATAX_IEC_USE_ON_CUSTOMER_ORDER', 'yesno', '0', 'Automatically add IABA lines to customer orders', 1, 'current', 0),
			array('KREATAX_IEC_USE_ON_CUSTOMER_INVOICE', 'yesno', '0', 'Automatically add IABA lines to customer invoices', 1, 'current', 0),
			array('KREATAX_IEC_USE_ON_SUPPLIER_INVOICE', 'yesno', '0', 'Record IABA lines on supplier invoices', 1, 'current', 0),
			array('KREATAX_IABA_RATE_BEER_LOW_ABV', 'chaine', '9.64', 'IABA beer rate for >0.5% and <=3.5% ABV per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_BEER_PLATO_7', 'chaine', '12.06', 'IABA beer rate for >3.5% ABV and <=7 Plato per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_BEER_PLATO_11', 'chaine', '19.29', 'IABA beer rate for >7 and <=11 Plato per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_BEER_PLATO_13', 'chaine', '24.13', 'IABA beer rate for >11 and <=13 Plato per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_BEER_PLATO_15', 'chaine', '28.95', 'IABA beer rate for >13 and <=15 Plato per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_BEER_PLATO_OVER_15', 'chaine', '33.85', 'IABA beer rate for >15 Plato per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_WINE', 'chaine', '0.00', 'IABA wine rate per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_OTHER_FERMENTED', 'chaine', '12.06', 'IABA other fermented drinks rate per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_INTERMEDIATE', 'chaine', '87.92', 'IABA intermediate products rate per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_SPIRIT_CONTINENT', 'chaine', '1602.51', 'IABA spirits and ethyl alcohol continental rate per hectolitre of pure alcohol', 1, 'current', 0),
			array('KREATAX_IABA_RATE_SPIRIT_MADEIRA', 'chaine', '1253.70', 'IABA Madeira spirits and ethyl alcohol rate per hectolitre of pure alcohol', 1, 'current', 0),
			array('KREATAX_IABA_RATE_SWEETENED_LT25', 'chaine', '1.16', 'IABA sweetened drink rate below 25 g/L sugar per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_SWEETENED_25_50', 'chaine', '6.95', 'IABA sweetened drink rate from 25 to below 50 g/L sugar per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_SWEETENED_50_80', 'chaine', '9.26', 'IABA sweetened drink rate from 50 to below 80 g/L sugar per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_SWEETENED_GE80', 'chaine', '23.18', 'IABA sweetened drink rate from 80 g/L sugar per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_LIQUID_CONCENTRATE_LT25', 'chaine', '6.95', 'IABA liquid concentrate rate below 25 g/L sugar per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_LIQUID_CONCENTRATE_25_50', 'chaine', '41.72', 'IABA liquid concentrate rate from 25 to below 50 g/L sugar per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_LIQUID_CONCENTRATE_50_80', 'chaine', '55.62', 'IABA liquid concentrate rate from 50 to below 80 g/L sugar per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_LIQUID_CONCENTRATE_GE80', 'chaine', '139.06', 'IABA liquid concentrate rate from 80 g/L sugar per hectolitre', 1, 'current', 0),
			array('KREATAX_IABA_RATE_SOLID_CONCENTRATE_LT25', 'chaine', '11.59', 'IABA solid concentrate rate below 25 g/L sugar per 100 kg', 1, 'current', 0),
			array('KREATAX_IABA_RATE_SOLID_CONCENTRATE_25_50', 'chaine', '69.53', 'IABA solid concentrate rate from 25 to below 50 g/L sugar per 100 kg', 1, 'current', 0),
			array('KREATAX_IABA_RATE_SOLID_CONCENTRATE_50_80', 'chaine', '92.71', 'IABA solid concentrate rate from 50 to below 80 g/L sugar per 100 kg', 1, 'current', 0),
			array('KREATAX_IABA_RATE_SOLID_CONCENTRATE_GE80', 'chaine', '231.78', 'IABA solid concentrate rate from 80 g/L sugar per 100 kg', 1, 'current', 0),
			array('KREAECOFEE_USE_ON_PROPOSAL', 'yesno', '0', 'Automatically add EcoFee lines to commercial proposals', 1, 'current', 0),
			array('KREAECOFEE_USE_ON_CUSTOMER_ORDER', 'yesno', '0', 'Automatically add EcoFee lines to customer orders', 1, 'current', 0),
			array('KREAECOFEE_USE_ON_CUSTOMER_INVOICE', 'yesno', '0', 'Automatically add EcoFee lines to customer invoices', 1, 'current', 0),
			array('KREAECOFEE_USE_ON_SUPPLIER_INVOICE', 'yesno', '0', 'Record EcoFee lines on supplier invoices', 1, 'current', 0),
			array('KREAECOFEE_USE_LINE_PRODUCT_TAX', 'yesno', '0', 'Use configured EcoFee line product VAT/local-tax settings instead of inheriting parent line taxes', 1, 'current', 0),
			array('KREAECOFEE_UPDATE_PRODUCT_COST_PRICE', 'yesno', '0', 'Update product cost price including EcoFee', 1, 'current', 0),
			array('KREAECOFEE_ADD_ECOTAX_TO_SUPPLIER_COST', 'yesno', '0', 'Add EcoFee to supplier line cost before product cost update', 1, 'current', 0),
			array('KREAECOFEE_COST_DEBUG', 'yesno', '0', 'Log KreaTax EcoFee cost synchronization diagnostics', 1, 'current', 0),
			array('KREATAXMATCH_ENABLED', 'yesno', '1', 'Enable KreaTax AT fiscal reconciliation workspace', 1, 'current', 0),
			array('KREATAXMATCH_AT_NIF', 'chaine', '', 'Portuguese Tax Authority NIF used for e-Fatura login', 1, 'current', 0),
			array('KREATAXMATCH_AT_PASSWORD', 'chaine', '', 'Encrypted Portuguese Tax Authority password used for e-Fatura login', 0, 'current', 0),
			array('KREATAXMATCH_CRON_LOOKBACK_DAYS', 'integer', '2', 'Number of days rechecked by daily cron synchronization', 1, 'current', 0),
			array('KREATAXMATCH_ENABLE_ACCOUNTING_COLUMN', 'yesno', '1', 'Enable the accounting checkbox column in the reconciliation workspace', 1, 'current', 0),
		);

		if (!isModEnabled('kreatax')) {
			$conf->kreatax = new stdClass();
			$conf->kreatax->enabled = 0;
		}

		$this->tabs = array(
			'supplier_invoice:+kreatax:KreaTaxWithholding:kreatax@kreatax:!getDolGlobalInt("KREATAX_RETENTION_DISABLED", 0) && getDolGlobalInt("KREATAX_RETENTION_ENABLED", 0) && $user->hasRight("kreatax", "withholding", "read"):/custom/kreatax/card.php?fk_facture_fourn=__ID__',
			'invoice:+kreatax:KreaTaxWithholding:kreatax@kreatax:!getDolGlobalInt("KREATAX_RETENTION_DISABLED", 0) && getDolGlobalInt("KREATAX_RETENTION_ENABLED", 0) && $user->hasRight("kreatax", "withholding", "read"):/custom/kreatax/card.php?fk_facture=__ID__',
		);

		$this->dictionaries = array();
		$this->boxes = array();
		$arraydate = dol_getdate(dol_now());
		$datestart = dol_mktime(3, 0, 0, $arraydate['mon'], $arraydate['mday'], $arraydate['year']);
		$this->cronjobs = array(
			0 => array(
				'label' => 'KreaTaxMatchDailySyncJob',
				'jobtype' => 'method',
				'class' => 'custom/kreatax/class/KreaTaxMatchCron.class.php',
				'objectname' => 'KreaTaxMatchCron',
				'method' => 'downloadDailyLists',
				'parameters' => '0',
				'comment' => 'Download AT e-Fatura purchaser rows daily and store them without duplication.',
				'frequency' => 1,
				'unitfrequency' => 86400,
				'priority' => 60,
				'status' => 1,
				'test' => 'isModEnabled("kreatax") && getDolGlobalInt("KREATAXMATCH_ENABLED", 1) && isModEnabled("fournisseur") && isModEnabled("cron")',
				'datestart' => $datestart,
			),
		);

		$this->rights = array();
		$r = 0;
		$this->rights[$r++] = array($this->numero . '01', 'KreaTaxRightReadWithholding', 0, 1, 'withholding', 'read');
		$this->rights[$r++] = array($this->numero . '02', 'KreaTaxRightWriteWithholding', 0, 0, 'withholding', 'write');
		$this->rights[$r++] = array($this->numero . '03', 'KreaTaxRightDeleteWithholding', 0, 0, 'withholding', 'delete');
		$this->rights[$r++] = array($this->numero . '04', 'KreaTaxRightRecalculateWithholding', 0, 0, 'withholding', 'recalculate');
		$this->rights[$r++] = array($this->numero . '05', 'KreaTaxRightGenerateAccounting', 0, 0, 'accounting', 'generate');
		$this->rights[$r++] = array($this->numero . '06', 'KreaTaxRightConfigure', 0, 0, 'setup', 'admin');
		$this->rights[$r++] = array($this->numero . '07', 'KreaTaxRightManageSupplierProfiles', 0, 0, 'supplierprofile', 'write');
		$this->rights[$r++] = array($this->numero . '08', 'KreaTaxRightManageProductProfiles', 0, 0, 'productprofile', 'write');
		$this->rights[$r++] = array($this->numero . '09', 'KreaTaxRightManualOverride', 0, 0, 'withholding', 'manualoverride');
		$this->rights[$r++] = array($this->numero . '10', 'KreaTaxRightCreateRetentionSettlements', 0, 0, 'settlement', 'create');
		$this->rights[$r++] = array($this->numero . '11', 'KreaTaxRightCancelRetentionSettlements', 0, 0, 'settlement', 'cancel');
		$this->rights[$r++] = array($this->numero . '12', 'KreaTaxRightReadTaxMatch', 0, 1, 'match', 'read');
		$this->rights[$r++] = array($this->numero . '13', 'KreaTaxRightWriteTaxMatch', 0, 0, 'match', 'write');

		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=billing,fk_leftmenu=suppliers_bills',
			'type' => 'left',
			'titre' => 'KreaTaxMatchMenu',
			'mainmenu' => 'billing',
			'leftmenu' => 'kreataxmatch',
			'url' => '/custom/kreatax/match.php?mainmenu=billing&leftmenu=kreataxmatch&action=view',
			'langs' => 'kreataxmatch@kreatax',
			'position' => 1995,
			'enabled' => 'isModEnabled("kreatax") && isModEnabled("fournisseur")',
			'perms' => '$user->hasRight("kreatax", "match", "read")',
			'target' => '',
			'user' => 2,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=billing,fk_leftmenu=suppliers_bills',
			'type' => 'left',
			'titre' => 'KreaTaxMatchBankReportTitle',
			'mainmenu' => 'billing',
			'leftmenu' => 'kreataxbankreport',
			'url' => '/custom/kreatax/bankreconciliation.php?mainmenu=billing&leftmenu=kreataxbankreport&action=view',
			'langs' => 'kreataxmatch@kreatax',
			'position' => 1996,
			'enabled' => 'isModEnabled("kreatax") && getDolGlobalInt("KREATAXMATCH_ENABLED", 1) && isModEnabled("bank") && (isModEnabled("fournisseur") || isModEnabled("supplier_invoice"))',
			'perms' => '$user->id > 0 && $user->socid == 0 && $user->hasRight("kreatax", "match", "read") && $user->hasRight("banque", "lire") && (getDolGlobalString("MAIN_USE_NEW_SUPPLIERMOD") ? $user->hasRight("supplier_invoice", "lire") : $user->hasRight("fournisseur", "facture", "lire"))',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r] = $this->menu[$r - 1];
		$this->menu[$r]['fk_menu'] = 'fk_mainmenu=bank,fk_leftmenu=bank';
		$this->menu[$r]['mainmenu'] = 'bank';
		$this->menu[$r]['leftmenu'] = 'kreataxbankreport_bank';
		$this->menu[$r]['url'] = '/custom/kreatax/bankreconciliation.php?mainmenu=bank&leftmenu=kreataxbankreport_bank&action=view';
		$this->menu[$r]['position'] = 180;
	}

	/**
	 * Enable module.
	 *
	 * @param string $options Options
	 * @return int
	 */
	public function init($options = '')
	{
		$result = $this->_load_tables('/kreatax/sql/');
		if ($result < 0) {
			return -1;
		}

		$result = $this->initEcoFeeExtraFields();
		if ($result < 0) {
			return -1;
		}

		$sql = $this->getActivationUpgradeSql();
		$now = $this->db->idate(dol_now());
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRS_23_ART151_PROFESSIONAL', 'IRS 23% article 151 professional services', 'IRS', 'IRS_CAT_B_ART151_PROFESSIONAL', 'IRS_CAT_B_ART151_PROFESSIONAL', 23.0000, 100.0000, 'art. 101.º, n.º 1, al. b), CIRS', 1, 1, 10, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_23_ART151_PROFESSIONAL')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRS_115_CATB_OTHER', 'IRS 11.5% category B other', 'IRS', 'IRS_CAT_B_OTHER', 'IRS_CAT_B_OTHER', 11.5000, 100.0000, 'art. 101.º, n.º 1, al. c), CIRS', 1, 0, 20, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_115_CATB_OTHER')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRS_20_EBF58A_HIGH_VALUE', 'IRS 20% EBF article 58-A high value-added activities', 'IRS', 'IRS_CAT_B_EBF58A_HIGH_VALUE', 'IRS_CAT_B_EBF58A_HIGH_VALUE', 20.0000, 100.0000, 'art. 101.º, n.º 1, al. d), CIRS', 1, 0, 25, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_20_EBF58A_HIGH_VALUE')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRS_165_IP', 'IRS 16.5% IP or artistic income', 'IRS', 'IRS_CAT_B_IP_OR_ARTISTIC', 'IRS_CAT_B_IP_OR_ARTISTIC', 16.5000, 100.0000, 'art. 101.º, n.º 1, al. a), CIRS', 1, 0, 30, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_165_IP')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRS_25_RENT', 'IRS 25% rents', 'IRS', 'IRS_CAT_F_RENT', 'IRS_CAT_F_RENT', 25.0000, 100.0000, 'art. 101.º, n.º 1, al. e), CIRS', 1, 0, 40, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_25_RENT')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRS_10_EBF45C_RENT', 'IRS 10% EBF article 45-C rents', 'IRS', 'IRS_CAT_F_EBF45C_RENT', 'IRS_CAT_F_EBF45C_RENT', 10.0000, 100.0000, 'art. 101.º, n.º 1, al. f), CIRS', 1, 0, 45, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_10_EBF45C_RENT')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRC_25_ART94_GENERIC', 'IRC 25% article 94 generic services', 'IRC', 'IRC_ART94_SERVICE', 'IRC_ART94_SERVICE', 25.0000, 100.0000, 'art. 94.º, n.º 4, CIRC', 1, 1, 50, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRC_25_ART94_GENERIC')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRC_215_STATUTORY_BODY', 'IRC 21.5% statutory body remuneration', 'IRC', 'IRC_ART94_STATUTORY_BODY', 'IRC_ART94_STATUTORY_BODY', 21.5000, 100.0000, 'art. 94.º, n.º 4, CIRC', 1, 0, 60, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRC_215_STATUTORY_BODY')";

		return $this->_init($sql, $options);
	}

	/**
	 * Create or update product extrafields used by the integrated visible-fee features.
	 *
	 * Existing KreaEcoFee field keys are intentionally preserved so production
	 * product metadata survives the module consolidation without data migration.
	 *
	 * @return int
	 */
	private function initEcoFeeExtraFields()
	{
		include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';

		$extrafields = new ExtraFields($this->db);
		$existing = $extrafields->fetch_name_optionals_label('product');
		$basisParam = array('options' => array('c_units:short_label:rowid' => null));
		$lineProductParam = array('options' => array('Product:product/class/product.class.php:1:((entity:in:0,$ENTITY$) AND (fk_product_type:in:0,1))' => null));
		$ecoFeeSchemeParam = array(
			'options' => array(
				'' => '',
				'SPV' => 'KreaTaxEcoFeeSchemeSpv',
				'NOVO_VERDE' => 'KreaTaxEcoFeeSchemeNovoVerde',
				'ELECTRAO' => 'KreaTaxEcoFeeSchemeElectrao',
				'ERP_PORTUGAL' => 'KreaTaxEcoFeeSchemeErpPortugal',
				'VALORPNEU' => 'KreaTaxEcoFeeSchemeValorpneu',
				'VALORCAR' => 'KreaTaxEcoFeeSchemeValorcar',
				'SOGILUB' => 'KreaTaxEcoFeeSchemeSogilub',
				'OTHER' => 'KreaTaxEcoFeeSchemeOther',
			),
		);
		$ecoFeeStreamParam = array(
			'options' => array(
				'' => '',
				'PACKAGING' => 'KreaTaxEcoFeeStreamPackaging',
				'WEEE' => 'KreaTaxEcoFeeStreamWeee',
				'BATTERIES' => 'KreaTaxEcoFeeStreamBatteries',
				'TYRES' => 'KreaTaxEcoFeeStreamTyres',
				'OILS' => 'KreaTaxEcoFeeStreamOils',
				'VEHICLES' => 'KreaTaxEcoFeeStreamVehicles',
				'OTHER' => 'KreaTaxEcoFeeStreamOther',
			),
		);
		$ecoFeeMaterialParam = array(
			'options' => array(
				'' => '',
				'GLASS' => 'KreaTaxEcoFeeMaterialGlass',
				'PAPER_CARD' => 'KreaTaxEcoFeeMaterialPaperCard',
				'PLASTIC' => 'KreaTaxEcoFeeMaterialPlastic',
				'STEEL' => 'KreaTaxEcoFeeMaterialSteel',
				'ALUMINIUM' => 'KreaTaxEcoFeeMaterialAluminium',
				'WOOD' => 'KreaTaxEcoFeeMaterialWood',
				'ECAL' => 'KreaTaxEcoFeeMaterialEcal',
				'MIXED' => 'KreaTaxEcoFeeMaterialMixed',
				'WEEE' => 'KreaTaxEcoFeeMaterialWeee',
				'BATTERY' => 'KreaTaxEcoFeeMaterialBattery',
				'TYRE' => 'KreaTaxEcoFeeMaterialTyre',
				'OIL' => 'KreaTaxEcoFeeMaterialOil',
				'CUSTOM' => 'KreaTaxEcoFeeMaterialCustom',
			),
		);
		$ecoFeePackagingTypeParam = array(
			'options' => array(
				'' => '',
				'PRIMARY' => 'KreaTaxEcoFeePackagingPrimary',
				'SERVICE' => 'KreaTaxEcoFeePackagingService',
				'SECONDARY' => 'KreaTaxEcoFeePackagingSecondary',
				'TERTIARY' => 'KreaTaxEcoFeePackagingTertiary',
				'INDUSTRIAL' => 'KreaTaxEcoFeePackagingIndustrial',
				'REUSABLE' => 'KreaTaxEcoFeePackagingReusable',
				'OTHER' => 'KreaTaxEcoFeePackagingOther',
			),
		);
		$ecoFeeEcomodulationParam = array(
			'options' => array(
				'' => '',
				'STANDARD' => 'KreaTaxEcoFeeEcomodulationStandard',
				'BONUS' => 'KreaTaxEcoFeeEcomodulationBonus',
				'PENALTY' => 'KreaTaxEcoFeeEcomodulationPenalty',
				'EXEMPT' => 'KreaTaxEcoFeeEcomodulationExempt',
				'CUSTOM' => 'KreaTaxEcoFeeEcomodulationCustom',
			),
		);
		$iabaCategoryParam = array(
			'options' => array(
				'' => '',
				'BEER' => 'KreaTaxIabaCategoryBeer',
				'WINE' => 'KreaTaxIabaCategoryWine',
				'OTHER_FERMENTED' => 'KreaTaxIabaCategoryOtherFermented',
				'INTERMEDIATE' => 'KreaTaxIabaCategoryIntermediate',
				'SPIRIT' => 'KreaTaxIabaCategorySpirit',
				'ETHYL_ALCOHOL' => 'KreaTaxIabaCategoryEthylAlcohol',
				'SWEETENED_DRINK' => 'KreaTaxIabaCategorySweetenedDrink',
				'LIQUID_CONCENTRATE' => 'KreaTaxIabaCategoryLiquidConcentrate',
				'SOLID_CONCENTRATE' => 'KreaTaxIabaCategorySolidConcentrate',
			),
		);
		$iabaRegionParam = array(
			'options' => array(
				'CONTINENT' => 'KreaTaxIabaRegionContinent',
				'MADEIRA' => 'KreaTaxIabaRegionMadeira',
				'ACORES' => 'KreaTaxIabaRegionAcores',
			),
		);
		$enabledCondition = "isModEnabled('kreatax') && (getDolGlobalInt('KREATAX_ECOFEE_ENABLED', 0) || getDolGlobalInt('KREATAX_VOLTA_ENABLED', 0) || getDolGlobalInt('KREATAX_IEC_ENABLED', 0))";

		$fields = array(
			array('kreaecofee_calc', 'KreaTaxEcoFeeCalculate', 'boolean', 41, '1', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxEcoFeeCalculateHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_scheme', 'KreaTaxEcoFeeScheme', 'select', 42, '64', 'product', 0, 0, '', $ecoFeeSchemeParam, 1, '', -1, 'KreaTaxEcoFeeSchemeHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_stream', 'KreaTaxEcoFeeStream', 'select', 43, '64', 'product', 0, 0, '', $ecoFeeStreamParam, 1, '', -1, 'KreaTaxEcoFeeStreamHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_material', 'KreaTaxEcoFeeMaterial', 'select', 44, '64', 'product', 0, 0, '', $ecoFeeMaterialParam, 1, '', -1, 'KreaTaxEcoFeeMaterialHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_packaging_type', 'KreaTaxEcoFeePackagingType', 'select', 45, '64', 'product', 0, 0, '', $ecoFeePackagingTypeParam, 1, '', -1, 'KreaTaxEcoFeePackagingTypeHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_ecomodulation', 'KreaTaxEcoFeeEcomodulation', 'select', 46, '64', 'product', 0, 0, '', $ecoFeeEcomodulationParam, 1, '', -1, 'KreaTaxEcoFeeEcomodulationHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_rate_source', 'KreaTaxEcoFeeRateSource', 'varchar', 47, '255', 'product', 0, 0, '', '', 1, '', -1, 'KreaTaxEcoFeeRateSourceHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_rate', 'KreaTaxEcoFeeRate', 'double', 48, '24,8', 'product', 0, 0, '', '', 1, '', -1, 'KreaTaxEcoFeeRateHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_basis', 'KreaTaxEcoFeeBasis', 'sellist', 49, '8', 'product', 0, 0, '1', $basisParam, 1, '', -1, 'KreaTaxEcoFeeBasisHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_kg_per_unit', 'KreaTaxEcoFeeKgPerUnit', 'double', 50, '24,8', 'product', 0, 0, '1', '', 1, '', -1, 'KreaTaxEcoFeeKgPerUnitHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_line_product', 'KreaTaxEcoFeeLineProduct', 'link', 51, '8', 'product', 0, 0, '', $lineProductParam, 1, '', -1, 'KreaTaxEcoFeeLineProductHelp', '', '', 'kreatax@kreatax'),
			array('kreaecofee_line_label', 'KreaTaxEcoFeeLineLabel', 'varchar', 52, '255', 'product', 0, 0, '', '', 1, '', -1, 'KreaTaxEcoFeeLineLabelHelp', '', '', 'kreatax@kreatax'),
			array('kreatavolta_calc', 'KreaTaxVoltaCalculate', 'boolean', 53, '1', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxVoltaCalculateHelp', '', '', 'kreatax@kreatax'),
			array('kreatavolta_containers_per_unit', 'KreaTaxVoltaContainersPerUnit', 'int', 54, '10', 'product', 0, 0, '1', '', 1, '', -1, 'KreaTaxVoltaContainersPerUnitHelp', '', '', 'kreatax@kreatax'),
			array('kreatavolta_line_label', 'KreaTaxVoltaLineLabel', 'varchar', 55, '255', 'product', 0, 0, '', '', 1, '', -1, 'KreaTaxVoltaLineLabelHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_calc', 'KreaTaxIecCalculate', 'boolean', 56, '1', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecCalculateHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_category', 'KreaTaxIecCategory', 'select', 57, '255', 'product', 0, 0, '', $iabaCategoryParam, 1, '', -1, 'KreaTaxIecCategoryHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_region', 'KreaTaxIecRegion', 'select', 58, '255', 'product', 0, 0, 'CONTINENT', $iabaRegionParam, 1, '', -1, 'KreaTaxIecRegionHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_volume_liters', 'KreaTaxIecVolumeLiters', 'double', 59, '24,8', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecVolumeLitersHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_abv_percent', 'KreaTaxIecAbvPercent', 'double', 60, '24,8', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecAbvPercentHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_plato', 'KreaTaxIecPlato', 'double', 61, '24,8', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecPlatoHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_sugar_g_per_l', 'KreaTaxIecSugarGPerL', 'double', 62, '24,8', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecSugarGPerLHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_net_kg', 'KreaTaxIecNetKg', 'double', 63, '24,8', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecNetKgHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_added_sugar_or_sweetener', 'KreaTaxIecAddedSugarOrSweetener', 'boolean', 64, '1', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecAddedSugarOrSweetenerHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_exempt_non_alcoholic', 'KreaTaxIecExemptNonAlcoholic', 'boolean', 65, '1', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecExemptNonAlcoholicHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_small_producer_reduction', 'KreaTaxIecSmallProducerReduction', 'boolean', 66, '1', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecSmallProducerReductionHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_madeira_spirit_rate', 'KreaTaxIecMadeiraSpiritRate', 'boolean', 67, '1', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecMadeiraSpiritRateHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_special_reduction_percent', 'KreaTaxIecSpecialReductionPercent', 'double', 68, '24,8', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecSpecialReductionPercentHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_rate_per_liter', 'KreaTaxIecRatePerLiter', 'double', 69, '24,8', 'product', 0, 0, '0', '', 1, '', -1, 'KreaTaxIecRatePerLiterHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_type', 'KreaTaxIecType', 'varchar', 70, '32', 'product', 0, 0, 'IABA', '', 1, '', -1, 'KreaTaxIecTypeHelp', '', '', 'kreatax@kreatax'),
			array('kreataxiec_line_label', 'KreaTaxIecLineLabel', 'varchar', 71, '255', 'product', 0, 0, '', '', 1, '', -1, 'KreaTaxIecLineLabelHelp', '', '', 'kreatax@kreatax'),
		);

		foreach ($fields as $field) {
			if (is_array($existing) && array_key_exists($field[0], $existing)) {
				$result = $extrafields->update($field[0], $field[1], $field[2], $field[4], $field[5], $field[6], $field[7], $field[3], $field[9], $field[10], $field[11], $field[12], $field[13], $field[8], $field[14], $field[15], $field[16], $enabledCondition);
			} else {
				$result = $extrafields->addExtraField($field[0], $field[1], $field[2], $field[3], $field[4], $field[5], $field[6], $field[7], $field[8], $field[9], $field[10], $field[11], $field[12], $field[13], $field[14], $field[15], $field[16], $enabledCondition);
			}
			if ($result <= 0) {
				$this->error = $extrafields->error;
				return -1;
			}
		}

		return 1;
	}

	/**
	 * Return idempotent activation upgrade SQL for installations with pre-1.3 tables.
	 *
	 * @return string[]
	 */
	private function getActivationUpgradeSql()
	{
		return array(
			$this->getObsoleteTopMenuCleanupSql(),
			$this->getCronJobActivationRepairSql(),
			"DELETE FROM " . MAIN_DB_PREFIX . "const WHERE entity = __ENTITY__ AND name IN ('MAIN_MODULE_KREATAXMATCH', 'MODULE_KREATAXMATCH_DISABLED')",
			"DELETE FROM " . MAIN_DB_PREFIX . "const WHERE entity = __ENTITY__ AND name = 'KREATAX_VOLTA_USE_LINE_PRODUCT_TAX'",
			"UPDATE " . MAIN_DB_PREFIX . "chargesociales AS cs INNER JOIN " . MAIN_DB_PREFIX . "user AS u ON u.rowid = cs.fk_user_author SET cs.fk_user = cs.fk_user_author WHERE cs.entity = __ENTITY__ AND cs.fk_user IS NULL",
			"INSERT INTO " . MAIN_DB_PREFIX . "c_tva (entity, fk_pays, code, type_vat, taux, localtax1, localtax1_type, localtax2, localtax2_type, use_default, recuperableonly, note, active) SELECT __ENTITY__, c.rowid, 'M99', 0, 0, '0', '0', '0', '0', 0, 0, 'Taxa Volta deposit - not subject to VAT', 1 FROM " . MAIN_DB_PREFIX . "c_country AS c WHERE c.code = 'PT' AND NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "c_tva AS t WHERE t.entity = __ENTITY__ AND t.fk_pays = c.rowid AND t.code = 'M99')",
			"CREATE TABLE IF NOT EXISTS " . MAIN_DB_PREFIX . "kreatax_retention_settlement (rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY, entity integer DEFAULT 1 NOT NULL, fk_facture_fourn integer NOT NULL, fk_soc integer, fk_kreatax_supplier_invoice integer NOT NULL, fk_real_paiementfourn integer, fk_retention_paiementfourn integer, payment_mode_code varchar(64) DEFAULT 'KREATAX_RETENTION' NOT NULL, tax_type varchar(16) NOT NULL, amount double(24,8) DEFAULT 0 NOT NULL, account_supplier varchar(32), account_withholding varchar(32), amount_invoice_ttc double(24,8) DEFAULT 0 NOT NULL, amount_real_bank_payment double(24,8) DEFAULT 0 NOT NULL, amount_total_settled double(24,8) DEFAULT 0 NOT NULL, bookkeeping_generated tinyint DEFAULT 0 NOT NULL, fk_accounting_bookkeeping_debit integer, fk_accounting_bookkeeping_credit integer, date_accounting date, date_settlement datetime, status varchar(32) DEFAULT 'pending' NOT NULL, error_message varchar(255), datec datetime NOT NULL, tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, fk_user_creat integer, fk_user_modif integer) ENGINE=innodb",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_retention_settlement ADD UNIQUE INDEX IF NOT EXISTS uk_kreatax_retsettlement_entity_withholding (entity, fk_facture_fourn, fk_kreatax_supplier_invoice)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_retention_settlement ADD INDEX IF NOT EXISTS idx_kreatax_retsettlement_invoice (fk_facture_fourn)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_retention_settlement ADD INDEX IF NOT EXISTS idx_kreatax_retsettlement_withholding (fk_kreatax_supplier_invoice)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_retention_settlement ADD INDEX IF NOT EXISTS idx_kreatax_retsettlement_real_payment (fk_real_paiementfourn)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_retention_settlement ADD INDEX IF NOT EXISTS idx_kreatax_retsettlement_status (entity, status)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule ADD COLUMN IF NOT EXISTS income_category varchar(64)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule ADD COLUMN IF NOT EXISTS applies_to_taxpayer_type varchar(32)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule ADD COLUMN IF NOT EXISTS applies_to_product_category varchar(64)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule ADD COLUMN IF NOT EXISTS is_final_withholding tinyint DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule CHANGE COLUMN IF EXISTS allow_below_25_dispense allow_below_threshold_dispense tinyint DEFAULT 1 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule ADD COLUMN IF NOT EXISTS allow_below_threshold_dispense tinyint DEFAULT 1 NOT NULL",
			"INSERT INTO " . MAIN_DB_PREFIX . "const (name, value, type, visible, note, entity) SELECT 'KREATAX_APPLY_BELOW_THRESHOLD_DISPENSE', oldc.value, 'chaine', 1, 'Apply configurable below-threshold withholding dispensation when eligible', oldc.entity FROM " . MAIN_DB_PREFIX . "const AS oldc WHERE oldc.entity = __ENTITY__ AND oldc.name = 'KREATAX_APPLY_BELOW_25_DISPENSE' AND NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "const AS newc WHERE newc.entity = oldc.entity AND newc.name = 'KREATAX_APPLY_BELOW_THRESHOLD_DISPENSE')",
			"UPDATE " . MAIN_DB_PREFIX . "const AS newc INNER JOIN " . MAIN_DB_PREFIX . "const AS oldc ON oldc.entity = newc.entity SET newc.value = oldc.value WHERE newc.entity = __ENTITY__ AND newc.name = 'KREATAX_APPLY_BELOW_THRESHOLD_DISPENSE' AND oldc.name = 'KREATAX_APPLY_BELOW_25_DISPENSE'",
			"DELETE FROM " . MAIN_DB_PREFIX . "const WHERE entity = __ENTITY__ AND name = 'KREATAX_APPLY_BELOW_25_DISPENSE'",
			"UPDATE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice SET calculation_status = 'DISPENSED_BELOW_THRESHOLD' WHERE entity = __ENTITY__ AND calculation_status = 'DISPENSED_BELOW_25'",
			"UPDATE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice_line SET exclusion_reason = 'DISPENSED_BELOW_THRESHOLD' WHERE entity = __ENTITY__ AND exclusion_reason = 'DISPENSED_BELOW_25'",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule ADD COLUMN IF NOT EXISTS priority integer DEFAULT 100 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule ADD INDEX IF NOT EXISTS idx_kreatax_rule_category (entity, applies_to_product_category, active)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_product_profile DROP COLUMN IF EXISTS notes",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_product_profile ADD COLUMN IF NOT EXISTS active tinyint DEFAULT 1 NOT NULL",
			"UPDATE " . MAIN_DB_PREFIX . "kreatax_product_profile SET withholding_applicable = 0 WHERE entity = __ENTITY__ AND active = 0",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_product_profile DROP COLUMN IF EXISTS active",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS document_type varchar(32) DEFAULT 'supplier_invoice' NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS fk_facture integer DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS supplier_withholding_enabled_snapshot tinyint DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS supplier_taxpayer_type_snapshot varchar(32)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS supplier_dispensation_snapshot tinyint DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS dispensation_reason_snapshot varchar(255)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_invoice_ht double(24,8) DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_invoice_tva double(24,8) DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_invoice_ttc double(24,8) DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_eligible_ht double(24,8) DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_taxable_base double(24,8) DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_withholding double(24,8) DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS net_payable double(24,8) DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS calculation_status varchar(32) DEFAULT 'PENDING_LINES' NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS calculation_message varchar(255)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD UNIQUE INDEX IF NOT EXISTS uk_kreatax_invoice_document (entity, document_type, fk_facture_fourn, fk_facture)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_customer_invoice (fk_facture)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_calc_status (entity, calculation_status)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice_line ADD COLUMN IF NOT EXISTS fk_facture integer DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice_line ADD COLUMN IF NOT EXISTS fk_facture_det integer DEFAULT 0 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice_line ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_line_customer_invoice (fk_facture)",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice_line ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_line_customer_line (fk_facture_det)",
		);
	}

	/**
	 * Return SQL that normalizes the current entity's KreaTaxMatch cron job.
	 *
	 * Dolibarr creates a missing descriptor job before executing activation SQL,
	 * but it preserves an existing same-label row. Normalizing that row here keeps
	 * activation idempotent and repairs legacy standalone-module metadata without
	 * deleting its execution history or overriding its enabled status.
	 *
	 * @return string
	 */
	private function getCronJobActivationRepairSql()
	{
		$cronJob = $this->cronjobs[0];
		$sql = "UPDATE " . MAIN_DB_PREFIX . "cronjob SET";
		$sql .= " jobtype = '" . $this->db->escape($cronJob['jobtype']) . "'";
		$sql .= ", classesname = '" . $this->db->escape($cronJob['class']) . "'";
		$sql .= ", objectname = '" . $this->db->escape($cronJob['objectname']) . "'";
		$sql .= ", methodename = '" . $this->db->escape($cronJob['method']) . "'";
		$sql .= ", params = '" . $this->db->escape($cronJob['parameters']) . "'";
		$sql .= ", module_name = '" . $this->db->escape($this->rights_class) . "'";
		$sql .= ", priority = " . ((int) $cronJob['priority']);
		$sql .= ", unitfrequency = '" . $this->db->escape($cronJob['unitfrequency']) . "'";
		$sql .= ", frequency = " . ((int) $cronJob['frequency']);
		$sql .= ", note = '" . $this->db->escape($cronJob['comment']) . "'";
		$sql .= ", test = '" . $this->db->escape($cronJob['test']) . "'";
		$sql .= " WHERE entity = __ENTITY__";
		$sql .= " AND label = '" . $this->db->escape($cronJob['label']) . "'";

		return $sql;
	}

	/**
	 * Return SQL that removes the obsolete KreaTax top-menu hierarchy.
	 *
	 * The Billing reconciliation entry is preserved because it uses mainmenu=billing.
	 *
	 * @return string
	 */
	private function getObsoleteTopMenuCleanupSql()
	{
		$sql = "DELETE FROM " . MAIN_DB_PREFIX . "menu";
		$sql .= " WHERE menu_handler = 'all'";
		$sql .= " AND entity IN (0, __ENTITY__)";
		$sql .= " AND module = '" . $this->db->escape($this->rights_class) . "'";
		$sql .= " AND (mainmenu = 'kreatax' OR fk_mainmenu = 'kreatax')";

		return $sql;
	}

	/**
	 * Disable module.
	 *
	 * @param string $options Options
	 * @return int
	 */
	public function remove($options = '')
	{
		global $conf;

		$cleanupSql = str_replace('__ENTITY__', (string) ((int) $conf->entity), $this->getObsoleteTopMenuCleanupSql());

		return $this->_remove(array($cleanupSql), $options);
	}
}
