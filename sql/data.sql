-- Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>
--
-- Seed data is also inserted idempotently by the module descriptor for
-- installations where Dolibarr does not execute data.sql automatically.

INSERT INTO llx_kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec)
SELECT __ENTITY__, 'IRS_23_ART151_PROFESSIONAL', 'IRS 23% article 151 professional services', 'IRS', 'IRS_CAT_B_ART151_PROFESSIONAL', 'IRS_CAT_B_ART151_PROFESSIONAL', 23.0000, 100.0000, 'art. 101.º, n.º 1, al. b), CIRS', 1, 1, 10, '2026-06-15 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM llx_kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_23_ART151_PROFESSIONAL');

INSERT INTO llx_kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec)
SELECT __ENTITY__, 'IRS_115_CATB_OTHER', 'IRS 11.5% category B other', 'IRS', 'IRS_CAT_B_OTHER', 'IRS_CAT_B_OTHER', 11.5000, 100.0000, 'art. 101.º, n.º 1, al. c), CIRS', 1, 0, 20, '2026-06-15 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM llx_kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_115_CATB_OTHER');

INSERT INTO llx_kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec)
SELECT __ENTITY__, 'IRS_20_EBF58A_HIGH_VALUE', 'IRS 20% EBF article 58-A high value-added activities', 'IRS', 'IRS_CAT_B_EBF58A_HIGH_VALUE', 'IRS_CAT_B_EBF58A_HIGH_VALUE', 20.0000, 100.0000, 'art. 101.º, n.º 1, al. d), CIRS', 1, 0, 25, '2026-06-15 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM llx_kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_20_EBF58A_HIGH_VALUE');

INSERT INTO llx_kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec)
SELECT __ENTITY__, 'IRS_165_IP', 'IRS 16.5% IP or artistic income', 'IRS', 'IRS_CAT_B_IP_OR_ARTISTIC', 'IRS_CAT_B_IP_OR_ARTISTIC', 16.5000, 100.0000, 'art. 101.º, n.º 1, al. a), CIRS', 1, 0, 30, '2026-06-15 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM llx_kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_165_IP');

INSERT INTO llx_kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec)
SELECT __ENTITY__, 'IRS_25_RENT', 'IRS 25% rents', 'IRS', 'IRS_CAT_F_RENT', 'IRS_CAT_F_RENT', 25.0000, 100.0000, 'art. 101.º, n.º 1, al. e), CIRS', 1, 0, 40, '2026-06-15 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM llx_kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_25_RENT');

INSERT INTO llx_kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec)
SELECT __ENTITY__, 'IRS_10_EBF45C_RENT', 'IRS 10% EBF article 45-C rents', 'IRS', 'IRS_CAT_F_EBF45C_RENT', 'IRS_CAT_F_EBF45C_RENT', 10.0000, 100.0000, 'art. 101.º, n.º 1, al. f), CIRS', 1, 0, 45, '2026-06-15 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM llx_kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRS_10_EBF45C_RENT');

INSERT INTO llx_kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec)
SELECT __ENTITY__, 'IRC_25_ART94_GENERIC', 'IRC 25% article 94 generic services', 'IRC', 'IRC_ART94_SERVICE', 'IRC_ART94_SERVICE', 25.0000, 100.0000, 'art. 94.º, n.º 4, CIRC', 1, 1, 50, '2026-06-15 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM llx_kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRC_25_ART94_GENERIC');

INSERT INTO llx_kreatax_rule (entity, code, label, tax_type, income_category, applies_to_product_category, rate, base_percent, legal_reference, active, auto_apply, priority, datec)
SELECT __ENTITY__, 'IRC_215_STATUTORY_BODY', 'IRC 21.5% statutory body remuneration', 'IRC', 'IRC_ART94_STATUTORY_BODY', 'IRC_ART94_STATUTORY_BODY', 21.5000, 100.0000, 'art. 94.º, n.º 4, CIRC', 1, 0, 60, '2026-06-15 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM llx_kreatax_rule WHERE entity = __ENTITY__ AND code = 'IRC_215_STATUTORY_BODY');
