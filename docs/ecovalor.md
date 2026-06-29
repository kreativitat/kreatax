# EcoValor Implementation Notes

Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License,
or (at your option) any later version.

## Scope

EcoValor is implemented as a visible producer-responsibility contribution, not
as a universal statutory tax table.

Portuguese extended producer responsibility covers several waste streams and
management entities. The company must configure the amount from its applicable
contracted entity, tariff table, material category, packaging/product stream,
and reporting period.

KreaTax stores:

- Management scheme, such as SPV, Novo Verde, Electrao, ERP Portugal, or another entity.
- Waste stream, such as packaging, WEEE, batteries, tyres, oils, vehicles, or other.
- Material/category, such as glass, paper/cardboard, plastic, metal, wood, ECAL, or custom categories.
- Packaging type where applicable.
- Ecomodulation status where the tariff table applies it.
- Tariff source reference, such as table name, contract, period, or internal approval.
- Manual rate amount and calculation basis.

KreaTax does not hardcode SPV, Novo Verde, Electrao, ERP Portugal, or other
entity tariffs because those values are contractual/table-driven and may change
outside Dolibarr release cycles.

## Calculation

The product configuration remains backward compatible:

- `kreaecofee_calc` enables generated EcoValor lines.
- `kreaecofee_rate` is the amount per selected basis unit.
- `kreaecofee_basis` is the selected unit or weight basis.
- `kreaecofee_kg_per_unit` is the declared material weight per sold unit when using a weight basis.

Generated document lines include the classification and rate-source context so
the fiscal document is auditable without changing the core calculation model.

## Sources

- APA, specific waste streams and extended producer responsibility: https://apambiente.pt/residuos/fluxos-especificos-de-residuos
- Decree-Law 152-D/2017, specific waste streams under extended producer responsibility: https://diariodarepublica.pt/dr/detalhe/decreto-lei/152-d-2017-114337042
- Sociedade Ponto Verde VPV 2025 tariff table example: https://www.pontoverde.pt/wp-content/uploads/2025/08/Tabela-VPV-2025.pdf
