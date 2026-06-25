-- Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License,
-- or (at your option) any later version.

CREATE TABLE llx_kreatax_product_profile
(
  rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity integer DEFAULT 1 NOT NULL,
  fk_product integer NOT NULL,
  withholding_applicable tinyint DEFAULT 0 NOT NULL,
  withholding_category varchar(64) DEFAULT 'NONE' NOT NULL,
  fk_default_rule integer,
  taxable_base_percent double(8,4) DEFAULT 100 NOT NULL,
  notes text,
  active tinyint DEFAULT 1 NOT NULL,
  datec datetime NOT NULL,
  tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer,
  fk_user_modif integer,
  UNIQUE INDEX uk_kreatax_product_profile_entity_product (entity, fk_product),
  INDEX idx_kreatax_product_profile_product (fk_product),
  INDEX idx_kreatax_product_profile_category (entity, withholding_category)
) ENGINE=innodb;
