-- Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License,
-- or (at your option) any later version.

CREATE TABLE llx_kreatax_supplier_invoice
(
  rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity integer DEFAULT 1 NOT NULL,
  document_type varchar(32) DEFAULT 'supplier_invoice' NOT NULL,
  fk_facture_fourn integer DEFAULT 0 NOT NULL,
  fk_facture integer DEFAULT 0 NOT NULL,
  fk_soc integer,
  fk_rule integer,
  supplier_withholding_enabled_snapshot tinyint DEFAULT 0 NOT NULL,
  supplier_taxpayer_type_snapshot varchar(32),
  supplier_dispensation_snapshot tinyint DEFAULT 0 NOT NULL,
  dispensation_reason_snapshot varchar(255),
  tax_type varchar(16) NOT NULL,
  rate double(8,4) NOT NULL,
  base_percent double(8,4) DEFAULT 100 NOT NULL,
  total_invoice_ht double(24,8) DEFAULT 0 NOT NULL,
  total_invoice_tva double(24,8) DEFAULT 0 NOT NULL,
  total_invoice_ttc double(24,8) DEFAULT 0 NOT NULL,
  total_eligible_ht double(24,8) DEFAULT 0 NOT NULL,
  total_taxable_base double(24,8) DEFAULT 0 NOT NULL,
  total_withholding double(24,8) DEFAULT 0 NOT NULL,
  net_payable double(24,8) DEFAULT 0 NOT NULL,
  taxable_base double(24,8) DEFAULT 0 NOT NULL,
  amount double(24,8) DEFAULT 0 NOT NULL,
  amount_manually_overridden tinyint DEFAULT 0 NOT NULL,
  legal_reference varchar(255),
  note text,
  calculation_status varchar(32) DEFAULT 'PENDING_LINES' NOT NULL,
  calculation_message varchar(255),
  source varchar(32) DEFAULT 'auto_create' NOT NULL,
  status tinyint DEFAULT 0 NOT NULL,
  datec datetime NOT NULL,
  tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer,
  fk_user_modif integer,
  UNIQUE INDEX uk_kreatax_invoice_document (entity, document_type, fk_facture_fourn, fk_facture),
  INDEX idx_kreatax_supplier_invoice_invoice (fk_facture_fourn),
  INDEX idx_kreatax_supplier_invoice_customer_invoice (fk_facture),
  INDEX idx_kreatax_supplier_invoice_soc (fk_soc),
  INDEX idx_kreatax_supplier_invoice_rule (fk_rule),
  INDEX idx_kreatax_supplier_invoice_status (entity, status),
  INDEX idx_kreatax_supplier_invoice_calc_status (entity, calculation_status)
) ENGINE=innodb;
