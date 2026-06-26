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
		$this->version = '1.8.4';
		$this->const_name = 'MAIN_MODULE_' . strtoupper($this->name);
		$this->picto = 'fa-percent';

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
		$this->conflictwith = array();
		$this->langfiles = array('kreatax@kreatax');
		$this->phpmin = array(7, 1);
		$this->need_dolibarr_version = array(19, -3);
		$this->need_javascript_ajax = 0;
		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		$this->const = array(
			array('KREATAX_SIMPLE_SUPPLIER_RATE_MODE', 'yesno', '0', 'Use simplified supplier retention rate instead of product/service profile rules', 1, 'current', 1),
			array('KREATAX_SIMPLE_APPLY_SERVICES_ONLY', 'yesno', '1', 'Apply simplified withholding only to service and free-text invoice lines', 1, 'current', 1),
			array('KREATAX_AUTO_INSERT_ON_SUPPLIER_INVOICE_CREATE', 'yesno', '1', 'Create withholding record on supplier invoice creation', 1, 'current', 1),
			array('KREATAX_AUTO_INSERT_DEFAULT_ENABLED', 'yesno', '1', 'Enable default automatic withholding matching', 1, 'current', 1),
			array('KREATAX_AUTO_INSERT_RECALCULATE_ON_VALIDATE', 'yesno', '1', 'Recalculate withholding on supplier invoice validation', 1, 'current', 1),
			array('KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT', 'yesno', '1', 'Create KreaTax retention settlement when the real supplier net payment is complete', 1, 'current', 1),
			array('KREATAX_RETENTION_PAYMENT_MODE_CODE', 'chaine', 'KREATAX_RETENTION', 'Internal KreaTax retention settlement mode code', 1, 'current', 1),
			array('KREATAX_AUTO_CREATE_ACCOUNTING_ON_PAYMENT', 'yesno', '0', 'Legacy complementary withholding bookkeeping on supplier payment', 1, 'current', 1),
			array('KREATAX_AUTO_CLOSE_NET_SETTLED_SUPPLIER_INVOICE', 'yesno', '1', 'Legacy close supplier invoices settled by bank payment plus withholding settlement', 1, 'current', 1),
			array('KREATAX_ALLOW_NET_SETTLEMENT_WITHOUT_ACCOUNTING', 'yesno', '0', 'Allow KreaTax commercial settlement without generated withholding accounting entries', 1, 'current', 1),
			array('KREATAX_DEBUG_PAYMENT_REWRITE', 'yesno', '0', 'Log detailed supplier payment rewrite decisions', 1, 'current', 1),
			array('KREATAX_DEBUG_RETENTION_SETTLEMENT', 'yesno', '0', 'Log detailed retention settlement diagnostics', 1, 'current', 1),
			array('KREATAX_ALLOW_MANUAL_AMOUNT_OVERRIDE', 'yesno', '1', 'Allow manual withholding amount override', 1, 'current', 1),
			array('KREATAX_REQUIRE_SUPPLIER_PROFILE', 'yesno', '1', 'Require supplier withholding profile before applying KreaTax withholding', 1, 'current', 1),
			array('KREATAX_REQUIRE_PRODUCT_PROFILE', 'yesno', '1', 'Require product/service withholding profile before applying KreaTax withholding', 1, 'current', 1),
			array('KREATAX_PRODUCT_PROFILE_MISSING_BEHAVIOR', 'chaine', 'EXCLUDE', 'Behavior when product/service profile is missing', 1, 'current', 1),
			array('KREATAX_APPLY_BELOW_25_DISPENSE', 'yesno', '1', 'Apply configurable below-25 EUR withholding dispensation when eligible', 1, 'current', 1),
			array('KREATAX_BLOCK_VALIDATION_IF_REVIEW', 'yesno', '1', 'Block supplier invoice validation when KreaTax requires review', 1, 'current', 1),
			array('KREATAX_DEFAULT_EMPTY_INVOICE_STATUS', 'chaine', 'PENDING_LINES', 'Default KreaTax status for invoice created before lines exist', 1, 'current', 1),
			array('KREATAX_DEFAULT_BASE_PERCENT', 'chaine', '100', 'Default withholding taxable base percent', 1, 'current', 1),
			array('KREATAX_JOURNAL_CODE', 'chaine', '', 'Accounting journal code for withholding settlement', 1, 'current', 1),
			array('KREATAX_ACCOUNT_IRS_SUPPLIER', 'chaine', '', 'Supplier IRS withholding liability account', 1, 'current', 1),
			array('KREATAX_ACCOUNT_IRC_SUPPLIER', 'chaine', '', 'Supplier IRC withholding liability account', 1, 'current', 1),
			array('KREATAX_DEFAULT_RULE_IRS', 'chaine', 'IRS_23_ART151_PROFESSIONAL', 'Default IRS withholding rule code', 1, 'current', 1),
			array('KREATAX_DEFAULT_RULE_IRC', 'chaine', 'IRC_25_ART94_GENERIC', 'Default IRC withholding rule code', 1, 'current', 1),
		);

		if (!isModEnabled('kreatax')) {
			$conf->kreatax = new stdClass();
			$conf->kreatax->enabled = 0;
		}

		$this->tabs = array(
			'supplier_invoice:+kreatax:KreaTaxWithholding:kreatax@kreatax:!getDolGlobalInt("KREATAX_RETENTION_DISABLED", 0) && getDolGlobalInt("KREATAX_RETENTION_ENABLED", 0) && $user->hasRight("kreatax", "withholding", "read"):/custom/kreatax/card.php?fk_facture_fourn=__ID__',
		);

		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		$this->rights = array();
		$r = 0;
		$this->rights[$r++] = array($this->numero . '01', 'Read KreaTax withholding records', 0, 1, 'withholding', 'read');
		$this->rights[$r++] = array($this->numero . '02', 'Create/update KreaTax withholding records', 0, 0, 'withholding', 'write');
		$this->rights[$r++] = array($this->numero . '03', 'Delete KreaTax withholding records', 0, 0, 'withholding', 'delete');
		$this->rights[$r++] = array($this->numero . '04', 'Recalculate KreaTax withholding records', 0, 0, 'withholding', 'recalculate');
		$this->rights[$r++] = array($this->numero . '05', 'Generate KreaTax accounting entries', 0, 0, 'accounting', 'generate');
		$this->rights[$r++] = array($this->numero . '06', 'Configure KreaTax', 0, 0, 'setup', 'admin');
		$this->rights[$r++] = array($this->numero . '07', 'Manage KreaTax supplier profiles', 0, 0, 'supplierprofile', 'write');
		$this->rights[$r++] = array($this->numero . '08', 'Manage KreaTax product profiles', 0, 0, 'productprofile', 'write');
		$this->rights[$r++] = array($this->numero . '09', 'Manually override KreaTax withholding amounts', 0, 0, 'withholding', 'manualoverride');
		$this->rights[$r++] = array($this->numero . '10', 'Create KreaTax retention settlements', 0, 0, 'settlement', 'create');
		$this->rights[$r++] = array($this->numero . '11', 'Cancel KreaTax retention settlements', 0, 0, 'settlement', 'cancel');

		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => '',
			'type' => 'top',
			'titre' => 'ModuleKreaTaxName',
			'prefix' => img_picto('', $this->picto, 'class="pictofixedwidth valignmiddle"'),
			'mainmenu' => 'kreatax',
			'leftmenu' => '',
			'url' => '/custom/kreatax/list.php',
			'langs' => 'kreatax@kreatax',
			'position' => 1000,
			'enabled' => 'isModEnabled("kreatax") && !getDolGlobalInt("KREATAX_RETENTION_DISABLED", 0) && getDolGlobalInt("KREATAX_RETENTION_ENABLED", 0)',
			'perms' => '$user->hasRight("kreatax", "withholding", "read")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=kreatax',
			'type' => 'left',
			'titre' => 'KreaTaxWithholdings',
			'mainmenu' => 'kreatax',
			'leftmenu' => 'kreatax_list',
			'url' => '/custom/kreatax/list.php',
			'langs' => 'kreatax@kreatax',
			'position' => 1001,
			'enabled' => 'isModEnabled("kreatax") && !getDolGlobalInt("KREATAX_RETENTION_DISABLED", 0) && getDolGlobalInt("KREATAX_RETENTION_ENABLED", 0)',
			'perms' => '$user->hasRight("kreatax", "withholding", "read")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=kreatax',
			'type' => 'left',
			'titre' => 'KreaTaxRules',
			'mainmenu' => 'kreatax',
			'leftmenu' => 'kreatax_rules',
			'url' => '/custom/kreatax/rulelist.php',
			'langs' => 'kreatax@kreatax',
			'position' => 1002,
			'enabled' => 'isModEnabled("kreatax") && !getDolGlobalInt("KREATAX_RETENTION_DISABLED", 0) && getDolGlobalInt("KREATAX_RETENTION_ENABLED", 0)',
			'perms' => '$user->hasRight("kreatax", "setup", "admin") || $user->hasRight("kreatax", "withholding", "write")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=kreatax',
			'type' => 'left',
			'titre' => 'Setup',
			'mainmenu' => 'kreatax',
			'leftmenu' => 'kreatax_setup',
			'url' => '/custom/kreatax/admin/setup.php',
			'langs' => 'admin',
			'position' => 1090,
			'enabled' => 'isModEnabled("kreatax")',
			'perms' => '$user->admin || $user->hasRight("kreatax", "setup", "admin")',
			'target' => '',
			'user' => 0,
		);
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

		$sql = $this->getActivationUpgradeSql();
		$now = $this->db->idate(dol_now());
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRS_23_ART151_PROFESSIONAL', 'IRS 23% article 151 professional services', 'IRS', 'IRS_CAT_B_ART151_PROFESSIONAL', 'IRS_CAT_B_ART151_PROFESSIONAL', 23.0000, 100.0000, 'art. 101.º, n.º 1, al. b), CIRS', 1, 1, 10, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_23_ART151_PROFESSIONAL')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRS_115_CATB_OTHER', 'IRS 11.5% category B other', 'IRS', 'IRS_CAT_B_OTHER', 'IRS_CAT_B_OTHER', 11.5000, 100.0000, 'art. 101.º, n.º 1, al. c), CIRS', 1, 0, 20, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_115_CATB_OTHER')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRS_165_IP', 'IRS 16.5% IP or artistic income', 'IRS', 'IRS_CAT_B_IP_OR_ARTISTIC', 'IRS_CAT_B_IP_OR_ARTISTIC', 16.5000, 100.0000, 'art. 101.º, n.º 1, al. a), CIRS', 1, 0, 30, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_165_IP')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRS_25_RENT', 'IRS 25% rents', 'IRS', 'IRS_CAT_F_RENT', 'IRS_CAT_F_RENT', 25.0000, 100.0000, 'art. 101.º, n.º 1, al. e), CIRS', 1, 0, 40, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_25_RENT')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRC_25_ART94_GENERIC', 'IRC 25% article 94 generic services', 'IRC', 'IRC_ART94_SERVICE', 'IRC_ART94_SERVICE', 25.0000, 100.0000, 'art. 94.º, n.º 4, CIRC', 1, 1, 50, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRC_25_ART94_GENERIC')";
		$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec) SELECT __ENTITY__, 'IRC_215_STATUTORY_BODY', 'IRC 21.5% statutory body remuneration', 'IRC', 'IRC_ART94_STATUTORY_BODY', 'IRC_ART94_STATUTORY_BODY', 21.5000, 100.0000, 'art. 94.º, n.º 4, CIRC', 1, 0, 60, '" . $now . "' WHERE NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRC_215_STATUTORY_BODY')";

		return $this->_init($sql, $options);
	}

	/**
	 * Return idempotent activation upgrade SQL for installations with pre-1.3 tables.
	 *
	 * @return string[]
	 */
	private function getActivationUpgradeSql()
	{
		return array(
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
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule ADD COLUMN IF NOT EXISTS allow_below_25_dispense tinyint DEFAULT 1 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule ADD COLUMN IF NOT EXISTS priority integer DEFAULT 100 NOT NULL",
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_rule ADD INDEX IF NOT EXISTS idx_kreatax_rule_category (entity, applies_to_product_category, active)",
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
			"ALTER TABLE " . MAIN_DB_PREFIX . "kreatax_supplier_invoice ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_calc_status (entity, calculation_status)",
		);
	}

	/**
	 * Disable module.
	 *
	 * @param string $options Options
	 * @return int
	 */
	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
