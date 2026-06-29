-- Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License,
-- or (at your option) any later version.

CREATE TABLE llx_kreatax_rule
(
  rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity integer DEFAULT 1 NOT NULL,
  code varchar(64) NOT NULL,
  label varchar(255) NOT NULL,
  tax_type varchar(16) NOT NULL,
  income_category varchar(64),
  applies_to_taxpayer_type varchar(32),
  applies_to_product_category varchar(64),
  rate double(8,4) NOT NULL,
  base_percent double(8,4) DEFAULT 100 NOT NULL,
  legal_reference varchar(255),
  is_final_withholding tinyint DEFAULT 0 NOT NULL,
  allow_below_threshold_dispense tinyint DEFAULT 1 NOT NULL,
  active tinyint DEFAULT 1 NOT NULL,
  auto_apply tinyint DEFAULT 0 NOT NULL,
  priority integer DEFAULT 100 NOT NULL,
  datec datetime NOT NULL,
  tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer,
  fk_user_modif integer,
  UNIQUE INDEX uk_kreatax_rule_entity_code (entity, code),
  INDEX idx_kreatax_rule_entity_active (entity, active),
  INDEX idx_kreatax_rule_auto_apply (entity, auto_apply),
  INDEX idx_kreatax_rule_category (entity, applies_to_product_category, active)
) ENGINE=innodb;
