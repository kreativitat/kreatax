-- Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License,
-- or (at your option) any later version.

CREATE TABLE llx_kreatax_supplier_invoice_line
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
  fk_user_modif integer,
  INDEX idx_kreatax_supplier_invoice_line_header (fk_kreatax_supplier_invoice),
  INDEX idx_kreatax_supplier_invoice_line_invoice (fk_facture_fourn),
  INDEX idx_kreatax_supplier_invoice_line_invoiceline (fk_facture_fourn_det),
  INDEX idx_kreatax_supplier_invoice_line_customer_invoice (fk_facture),
  INDEX idx_kreatax_supplier_invoice_line_customer_line (fk_facture_det),
  INDEX idx_kreatax_supplier_invoice_line_product (fk_product)
) ENGINE=innodb;
