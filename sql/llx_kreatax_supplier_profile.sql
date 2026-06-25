-- Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License,
-- or (at your option) any later version.

CREATE TABLE llx_kreatax_supplier_profile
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
  fk_user_modif integer,
  UNIQUE INDEX uk_kreatax_supplier_profile_entity_soc (entity, fk_soc),
  INDEX idx_kreatax_supplier_profile_soc (fk_soc),
  INDEX idx_kreatax_supplier_profile_active (entity, active)
) ENGINE=innodb;
