--
-- Script run when an upgrade of Dolibarr is done. Whatever is the Dolibarr version.
--

CREATE TABLE IF NOT EXISTS llx_kreatax_supplier_profile
(
  rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity integer DEFAULT 1 NOT NULL,
  fk_soc integer NOT NULL,
  withholding_enabled tinyint DEFAULT 0 NOT NULL,
  taxpayer_type varchar(32) DEFAULT 'IRS_INDIVIDUAL' NOT NULL,
  default_tax_type varchar(16),
  fk_default_rule integer,
  has_dispensation tinyint DEFAULT 0 NOT NULL,
  dispensation_reason varchar(64),
  dispensation_legal_reference varchar(255),
  dispensation_valid_from date,
  dispensation_valid_to date,
  article_101b_small_taxpayer tinyint DEFAULT 0 NOT NULL,
  article_53_civa_declaration tinyint DEFAULT 0 NOT NULL,
  force_withholding tinyint DEFAULT 0 NOT NULL,
  notes text,
  active tinyint DEFAULT 1 NOT NULL,
  datec datetime NOT NULL,
  tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer,
  fk_user_modif integer
) ENGINE=innodb;

CREATE TABLE IF NOT EXISTS llx_kreatax_product_profile
(
  rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity integer DEFAULT 1 NOT NULL,
  fk_product integer NOT NULL,
  withholding_applicable tinyint DEFAULT 0 NOT NULL,
  withholding_category varchar(64) DEFAULT 'NONE' NOT NULL,
  fk_default_rule integer,
  taxable_base_percent double(8,4) DEFAULT 100 NOT NULL,
  datec datetime NOT NULL,
  tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer,
  fk_user_modif integer
) ENGINE=innodb;

CREATE TABLE IF NOT EXISTS llx_kreatax_supplier_invoice_line
(
  rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity integer DEFAULT 1 NOT NULL,
  fk_kreatax_supplier_invoice integer NOT NULL,
  fk_facture_fourn integer DEFAULT 0 NOT NULL,
  fk_facture_fourn_det integer DEFAULT 0 NOT NULL,
  fk_facture integer DEFAULT 0 NOT NULL,
  fk_facture_det integer DEFAULT 0 NOT NULL,
  fk_product integer,
  line_description text,
  withholding_applicable tinyint DEFAULT 0 NOT NULL,
  withholding_category varchar(64) DEFAULT 'NONE' NOT NULL,
  fk_rule integer,
  tax_type varchar(16),
  rate double(8,4) DEFAULT 0 NOT NULL,
  base_percent double(8,4) DEFAULT 100 NOT NULL,
  line_total_ht double(24,8) DEFAULT 0 NOT NULL,
  taxable_base double(24,8) DEFAULT 0 NOT NULL,
  amount double(24,8) DEFAULT 0 NOT NULL,
  exclusion_reason varchar(255),
  manually_overridden tinyint DEFAULT 0 NOT NULL,
  datec datetime NOT NULL,
  tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer,
  fk_user_modif integer
) ENGINE=innodb;

CREATE TABLE IF NOT EXISTS llx_kreatax_retention_settlement
(
  rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity integer DEFAULT 1 NOT NULL,
  fk_facture_fourn integer NOT NULL,
  fk_soc integer,
  fk_kreatax_supplier_invoice integer NOT NULL,
  fk_real_paiementfourn integer,
  fk_retention_paiementfourn integer,
  payment_mode_code varchar(64) DEFAULT 'KREATAX_RETENTION' NOT NULL,
  tax_type varchar(16) NOT NULL,
  amount double(24,8) DEFAULT 0 NOT NULL,
  account_supplier varchar(32),
  account_withholding varchar(32),
  amount_invoice_ttc double(24,8) DEFAULT 0 NOT NULL,
  amount_real_bank_payment double(24,8) DEFAULT 0 NOT NULL,
  amount_total_settled double(24,8) DEFAULT 0 NOT NULL,
  bookkeeping_generated tinyint DEFAULT 0 NOT NULL,
  fk_accounting_bookkeeping_debit integer,
  fk_accounting_bookkeeping_credit integer,
  date_accounting date,
  date_settlement datetime,
  status varchar(32) DEFAULT 'pending' NOT NULL,
  error_message varchar(255),
  datec datetime NOT NULL,
  tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer,
  fk_user_modif integer
) ENGINE=innodb;

ALTER TABLE llx_kreatax_supplier_profile ADD UNIQUE INDEX IF NOT EXISTS uk_kreatax_supplier_profile_entity_soc (entity, fk_soc);
ALTER TABLE llx_kreatax_supplier_profile ADD INDEX IF NOT EXISTS idx_kreatax_supplier_profile_soc (fk_soc);
ALTER TABLE llx_kreatax_supplier_profile ADD INDEX IF NOT EXISTS idx_kreatax_supplier_profile_active (entity, active);

ALTER TABLE llx_kreatax_product_profile ADD UNIQUE INDEX IF NOT EXISTS uk_kreatax_product_profile_entity_product (entity, fk_product);
ALTER TABLE llx_kreatax_product_profile ADD INDEX IF NOT EXISTS idx_kreatax_product_profile_product (fk_product);
ALTER TABLE llx_kreatax_product_profile ADD INDEX IF NOT EXISTS idx_kreatax_product_profile_category (entity, withholding_category);
ALTER TABLE llx_kreatax_product_profile DROP COLUMN IF EXISTS notes;
ALTER TABLE llx_kreatax_product_profile ADD COLUMN IF NOT EXISTS active tinyint DEFAULT 1 NOT NULL;
UPDATE llx_kreatax_product_profile SET withholding_applicable = 0 WHERE entity > 0 AND active = 0;
ALTER TABLE llx_kreatax_product_profile DROP COLUMN IF EXISTS active;

ALTER TABLE llx_kreatax_supplier_invoice_line ADD COLUMN IF NOT EXISTS fk_facture integer DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice_line ADD COLUMN IF NOT EXISTS fk_facture_det integer DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice_line ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_line_header (fk_kreatax_supplier_invoice);
ALTER TABLE llx_kreatax_supplier_invoice_line ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_line_invoice (fk_facture_fourn);
ALTER TABLE llx_kreatax_supplier_invoice_line ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_line_invoiceline (fk_facture_fourn_det);
ALTER TABLE llx_kreatax_supplier_invoice_line ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_line_customer_invoice (fk_facture);
ALTER TABLE llx_kreatax_supplier_invoice_line ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_line_customer_line (fk_facture_det);
ALTER TABLE llx_kreatax_supplier_invoice_line ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_line_product (fk_product);

ALTER TABLE llx_kreatax_retention_settlement ADD UNIQUE INDEX IF NOT EXISTS uk_kreatax_retsettlement_entity_withholding (entity, fk_facture_fourn, fk_kreatax_supplier_invoice);
ALTER TABLE llx_kreatax_retention_settlement ADD INDEX IF NOT EXISTS idx_kreatax_retsettlement_invoice (fk_facture_fourn);
ALTER TABLE llx_kreatax_retention_settlement ADD INDEX IF NOT EXISTS idx_kreatax_retsettlement_withholding (fk_kreatax_supplier_invoice);
ALTER TABLE llx_kreatax_retention_settlement ADD INDEX IF NOT EXISTS idx_kreatax_retsettlement_real_payment (fk_real_paiementfourn);
ALTER TABLE llx_kreatax_retention_settlement ADD INDEX IF NOT EXISTS idx_kreatax_retsettlement_status (entity, status);

ALTER TABLE llx_kreatax_rule ADD COLUMN IF NOT EXISTS income_category varchar(64);
ALTER TABLE llx_kreatax_rule ADD COLUMN IF NOT EXISTS applies_to_taxpayer_type varchar(32);
ALTER TABLE llx_kreatax_rule ADD COLUMN IF NOT EXISTS applies_to_product_category varchar(64);
ALTER TABLE llx_kreatax_rule ADD COLUMN IF NOT EXISTS is_final_withholding tinyint DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_rule CHANGE COLUMN IF EXISTS allow_below_25_dispense allow_below_threshold_dispense tinyint DEFAULT 1 NOT NULL;
ALTER TABLE llx_kreatax_rule ADD COLUMN IF NOT EXISTS allow_below_threshold_dispense tinyint DEFAULT 1 NOT NULL;
ALTER TABLE llx_kreatax_rule ADD COLUMN IF NOT EXISTS priority integer DEFAULT 100 NOT NULL;
ALTER TABLE llx_kreatax_rule ADD INDEX IF NOT EXISTS idx_kreatax_rule_category (entity, applies_to_product_category, active);
UPDATE llx_kreatax_supplier_invoice SET calculation_status = 'DISPENSED_BELOW_THRESHOLD' WHERE entity > 0 AND calculation_status = 'DISPENSED_BELOW_25';
UPDATE llx_kreatax_supplier_invoice_line SET exclusion_reason = 'DISPENSED_BELOW_THRESHOLD' WHERE entity > 0 AND exclusion_reason = 'DISPENSED_BELOW_25';

ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS document_type varchar(32) DEFAULT 'supplier_invoice' NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS fk_facture integer DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS supplier_withholding_enabled_snapshot tinyint DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS supplier_taxpayer_type_snapshot varchar(32);
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS supplier_dispensation_snapshot tinyint DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS dispensation_reason_snapshot varchar(255);
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_invoice_ht double(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_invoice_tva double(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_invoice_ttc double(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_eligible_ht double(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_taxable_base double(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS total_withholding double(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS net_payable double(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS calculation_status varchar(32) DEFAULT 'PENDING_LINES' NOT NULL;
ALTER TABLE llx_kreatax_supplier_invoice ADD COLUMN IF NOT EXISTS calculation_message varchar(255);
ALTER TABLE llx_kreatax_supplier_invoice ADD UNIQUE INDEX IF NOT EXISTS uk_kreatax_invoice_document (entity, document_type, fk_facture_fourn, fk_facture);
ALTER TABLE llx_kreatax_supplier_invoice ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_customer_invoice (fk_facture);
ALTER TABLE llx_kreatax_supplier_invoice ADD INDEX IF NOT EXISTS idx_kreatax_supplier_invoice_calc_status (entity, calculation_status);
