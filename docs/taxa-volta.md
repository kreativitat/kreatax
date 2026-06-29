# Taxa Volta Deposit Integration

Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License,
or (at your option) any later version.

## Architectural Position

Taxa Volta is not modelled as a percentage tax rule in KreaTax withholding. It is a fixed deposit/reimbursement amount per physical container unit and must not alter the VAT taxable base of the parent product line.

KreaTax therefore handles Taxa Volta through the integrated EcoFee child-line engine:

- A normal commercial line remains the parent line and keeps its own price, VAT, accounting classification, discounts, and lifecycle.
- A generated child line carries the deposit amount as an independent visible line.
- The generated line is linked through Dolibarr's native `fk_parent_line` and tagged with the KreaTax EcoFee `special_code`.
- Line create, update, and delete triggers keep the child-line quantity synchronized with the parent line while the document is still draft.
- Validated documents are not rewritten automatically. Corrections must follow Dolibarr's normal validated-document lifecycle.

This keeps the deposit additive and auditable without corrupting Dolibarr's native VAT calculation or invoice/order/proposal lifecycle.

## Required Dolibarr Configuration

Create a dedicated Dolibarr product or service for the deposit line:

- Reference: `VOLTA_DEP`
- Unit price: `0.10`
- VAT: `0%` with source/exemption code `M99` for the non-taxable deposit
- Type: service is usually preferable unless the deployment requires stock/accounting classification as a product
- Accounting fields: configure according to the company's chart of accounts and legal validation

Enable the KreaTax Taxa Volta feature in the module setup for the target entity:

- `KREATAX_VOLTA_ENABLED = 1`
- `KREATAX_VOLTA_DEPOSIT_AMOUNT = 0.10`
- `KREATAX_VOLTA_PRODUCT_REF = VOLTA_DEP`
- `KREATAX_VOLTA_TOTAL_MODE = grouped` to group the generated non-taxable deposit line under the source product line, or `independent` to keep it as a standalone deposit line while retaining the internal KreaTax parent-line reference.
- Enable only the required document families:
  - `KREATAX_VOLTA_USE_ON_PROPOSAL`
  - `KREATAX_VOLTA_USE_ON_CUSTOMER_ORDER`
  - `KREATAX_VOLTA_USE_ON_CUSTOMER_INVOICE`
  - `KREATAX_VOLTA_USE_ON_SUPPLIER_INVOICE`

On every product subject to Taxa Volta, set the KreaTax Taxa Volta product extrafields:

- `KreaTaxVoltaCalculate`: yes
- `KreaTaxVoltaContainersPerUnit`: number of refundable containers in one sold product unit, for example `24` for a 24-bottle pack
- `KreaTaxVoltaLineLabel`: optional visible label override

When no product-specific label override is set, generated Volta lines use:

`: Depósito SDR - Valor não sujeito a IVA - Dec. Lei n.º 152-D/2017, de 11/12`

## Lifecycle Guarantees

When a draft commercial line is inserted or modified, KreaTax recalculates the generated deposit child line from the parent quantity. If the product is no longer eligible, the child line is removed. If a parent line is deleted, the child line is deleted through the same line lifecycle.

The implementation deliberately does not use raw SQL against `product_extrafields` to decide eligibility. Product metadata is loaded through Dolibarr's `Product` object and `fetch_optionals()`, and document mutations are routed through Dolibarr document/line APIs with total recomputation after changes.

## Multicompany Notes

EcoFee setup constants are entity-scoped. Product extrafields are product metadata and follow the product visibility rules of the Dolibarr installation. The generated document lines are linked to the entity-scoped parent documents and never searched without the parent document identifier.

## Accounting and VAT Notes

The parent product line keeps its own taxable base. The generated Volta line carries its own unit price as a separate deposit line and is always forced to VAT `0`, VAT source code `M99`, and zero local taxes. It never inherits VAT from the beverage product or from the configured `VOLTA_DEP` product.

The setup line mode changes card presentation and lifecycle linking only:

- `grouped`: the generated deposit line uses Dolibarr's `fk_parent_line` relationship when possible. On document cards, KreaTax keeps Dolibarr's native line rendering and applies a non-blocking presentation script so the displayed parent product line total includes the linked SDR deposit amount, while the generated child row is hidden from the visible card table.
- `independent`: the generated deposit line is not a Dolibarr child line, but KreaTax stores the source line id in line `extraparams` so recalculation and deletion still follow the source product line.

Neither mode adds the SDR deposit to the beverage line's taxable base in stored accounting data.

For display clarity, KreaTax removes the visible `(M99)` suffix from the document-card VAT cell for generated Taxa Volta rows. The line still stores `vat_src_code = M99` for tax export integrity.

When grouped mode is enabled, the parent product line note displays the generated deposit amount immediately after the SDR label, for example:

`Depósito SDR 0,20€ - Valor não sujeito a IVA - Dec. Lei n.º 152-D/2017, de 11/12`

The `VOLTA_DEP` product remains useful for line reference, label, accounting classification, and reporting. KreaTax adds the `M99` Portuguese VAT dictionary entry during module activation if it is missing.

The generated Volta quantity is calculated as:

`commercial line quantity * KreaTaxVoltaContainersPerUnit`

For example, one product line with quantity `1` for a pack containing `24` bottles generates a Taxa Volta child line with quantity `24` and unit price `0.10`, for a total deposit of `2.40`.
