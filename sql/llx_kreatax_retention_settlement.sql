-- Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License,
-- or (at your option) any later version.

CREATE TABLE llx_kreatax_retention_settlement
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
  fk_user_modif integer,
  UNIQUE INDEX uk_kreatax_retsettlement_entity_withholding (entity, fk_facture_fourn, fk_kreatax_supplier_invoice),
  INDEX idx_kreatax_retsettlement_invoice (fk_facture_fourn),
  INDEX idx_kreatax_retsettlement_withholding (fk_kreatax_supplier_invoice),
  INDEX idx_kreatax_retsettlement_real_payment (fk_real_paiementfourn),
  INDEX idx_kreatax_retsettlement_status (entity, status)
) ENGINE=innodb;
