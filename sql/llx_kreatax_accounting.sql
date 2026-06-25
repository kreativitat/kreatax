-- Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License,
-- or (at your option) any later version.

CREATE TABLE llx_kreatax_accounting
(
  rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity integer DEFAULT 1 NOT NULL,
  fk_facture_fourn integer NOT NULL,
  fk_paiementfourn integer,
  fk_withholding integer NOT NULL,
  journal_code varchar(32) NOT NULL,
  account_supplier varchar(32) NOT NULL,
  account_bank varchar(32),
  account_withholding varchar(32) NOT NULL,
  amount_invoice double(24,8) DEFAULT 0 NOT NULL,
  amount_paid double(24,8) DEFAULT 0 NOT NULL,
  amount_withheld double(24,8) DEFAULT 0 NOT NULL,
  bookkeeping_generated tinyint DEFAULT 0 NOT NULL,
  fk_accounting_bookkeeping_debit integer,
  fk_accounting_bookkeeping_credit integer,
  date_accounting date,
  datec datetime NOT NULL,
  tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer,
  fk_user_modif integer,
  UNIQUE INDEX uk_kreatax_accounting_entity_invoice_withholding (entity, fk_facture_fourn, fk_withholding),
  INDEX idx_kreatax_accounting_invoice (fk_facture_fourn),
  INDEX idx_kreatax_accounting_payment (fk_paiementfourn),
  INDEX idx_kreatax_accounting_withholding (fk_withholding)
) ENGINE=innodb;
