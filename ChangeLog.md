# KreaTax ChangeLog

## [1.28.7] - 2026-11-15

### Changed
- Make the fiscal and bank report consultation-only: remove matching controls and the Actions column, show notes and accountant flags without editors, reject write actions and prevent schema initialization on report reads. Preserve filters, pagination, export and the original fiscal editor. No schema or data migration is required.

## [1.28.6] - 2026-11-14

### Changed
- Open the fiscal and bank report summary by default, retaining its native collapse control and all existing totals. No schema or data migration is required.

## [1.28.5] - 2026-11-14

### Changed
- Remove module navigation tabs from the fiscal and bank report in the Bank menu, retaining fiscal status tabs, native list controls and the existing Billing navigation. No schema or data migration is required.

## [1.28.4] - 2026-11-14

### Fixed
- Label fiscal/bank report row controls as Actions (pt_PT: Ações), avoiding the native calendar Events translation.

## [1.28.3] - 2026-11-14

### Changed
- Simplified the separate fiscal and bank report with fiscal status tabs, a compact bank-view selector and a collapsed summary containing the existing metrics and links. Fiscal badges now sit with their AT documents, preserving all bank evidence, inline actions, native filters, pagination and export. The original fiscal report is unchanged.

- No schema, data, permission, menu or scheduler change. Deploy the report, its two language files and module descriptor together; no module reactivation is required.

## [1.28.2] - 2026-11-11

### Added
- Added the fiscal and bank report to the native Bank left menu with its existing read permissions. Its tab, filters, paging, export and redirects retain the Bank menu context.

## [1.28.1] - 2026-11-11

### Fixed
- Show the fiscal and bank report tab consistently across invoice matching, AT documents, data download and the bank report, while retaining its existing read permissions and each page's selected tab.

## [1.28.0] - 2026-11-11

### Added
- Added summary cards to the fiscal and bank report for reconciled payments, payments to reconcile, no recorded payments, fiscal discrepancies and documents missing in Dolibarr. Each card counts every matching document once and links to the filtered list. A recorded-payment progress line accompanies them.
- Added work-queue views (Needs attention, Awaiting bank, Fully reconciled, All), bank status, bank account and sent-to-accountant filters, and sorting by bank status.
- Added an expandable row per supplier invoice that lists each recorded payment allocation separately, with links to the native payment card and bank line.
- Added a page-total footer and a read-only semicolon-separated CSV export of the full filtered and sorted set, with a UTF-8 BOM, language decimal separator, CSRF token and formula-injection protection. The export is disabled while bank evidence is unavailable.

### Changed
- Redesigned the fiscal and bank report as a compact 12-column layout with one bank status cell (badge, payment-count progress bar, reconciled and pending amounts) and one evidence cell listing all accounts, operation dates and statements.
- Loaded bank evidence for all searched invoices instead of only the visible page, so filters, views, totals and sorting are correct across pages. The original fiscal matching report is unchanged.

### Fixed
- Preserved Portuguese negative CSV amounts as numbers and neutralized formula prefixes behind leading whitespace. Bank amounts appear once per invoice in the export.
- Kept summary-card links aligned with their totals, including partially reconciled invoices, and normalized scientific-notation monetary inputs before decimal addition.

## [1.27.1] - 2026-11-11

### Fixed
- Restored the original fiscal matching report and moved bank reconciliation columns to a separate fiscal and bank report with its own KreaTax menu entry.

## [1.27.0] - 2026-11-11

### Added
- Added read-only bank reconciliation status, reconciled and pending recorded-payment amounts, accounts, operation dates and statement references to the fiscal matching report, restricted to authorized current-company records.

## [1.26.19] - 2026-08-23

### Fixed
- Rendered supplier-invoice withholding inside the native supplier invoice card tabs, with the invoice banner and KreaTax tab selected instead of displaying a standalone module page.

## [1.26.18] - 2026-08-23

### Fixed
- Prevented long AT document identifiers and supplier references from overlapping adjacent columns by widening both columns and constraining their content inside their own cells.

## [1.26.17] - 2026-08-23

### Changed
- Rebalanced KreaTaxMatch reconciliation columns with responsive proportional widths so identifiers, supplier data, matching controls, accountant status, and notes use the available table space more effectively.

### Fixed
- Restored native page navigation, direct page entry, and page-size selection by placing the Dolibarr pagination widget inside the list search form and removing duplicate pagination parameters.

## [1.26.16] - 2026-08-20

### Fixed
- Guaranteed entity-scoped KreaTaxMatch cron registration during module activation by normalizing legacy same-label scheduler rows to the current KreaTax class, module, method, frequency, and visibility condition without discarding execution history.

## [1.26.15] - 2026-08-10

### Added
- Added a self-contained KreaTax application icon using the same visual asset as KreaProducts.

## [1.26.14] - 2026-08-10

### Removed
- Removed the dedicated KreaTax top-menu hierarchy and added entity-scoped cleanup during module reload and removal so obsolete menu rows are deleted from existing installations while the Billing reconciliation entry remains available.

## [1.26.13] - 2026-07-16

### Fixed
- Restored the proven version 1.26.9 runtime behavior after confirming that versions 1.26.8 and 1.26.9 work in production and the HTTP 500 regression begins in version 1.26.10.
- Removed the version 1.26.10 compatibility endpoint, restored the previous dynamic JavaScript cache-header behavior, and removed the later compatibility shim and versioned module-part URL.

## [1.26.12] - 2026-07-16

### Fixed
- Versioned the globally registered KreaTax JavaScript URL with the module release so browsers cannot continue executing the cached version 1.26.8 social-charge list code after an upgrade.
- Preserved no-cache response headers and the backend compatibility shim as secondary protection during mixed-version deployment windows.

## [1.26.11] - 2026-07-16

### Fixed
- Restored the retired version 1.26.8 social-charge creator lookup method as a backend-only compatibility shim so stale overlay files or persistent PHP opcode caches cannot trigger an undefined-method HTTP 500.
- Kept the incorrect creator note removed from the current social-charge list; current JavaScript does not use the compatibility method.

## [1.26.10] - 2026-07-16

### Fixed
- Prevented production HTTP 500 responses during the 1.26.8 to 1.26.9 transition when an overlay installation retained the removed social-charge creator endpoint while browsers still held its cached JavaScript.
- Kept a fail-closed HTTP 410 compatibility endpoint and disabled caching for the dynamic KreaTax JavaScript so mixed-version assets cannot call removed PHP methods.

## [1.26.9] - 2026-07-16

### Fixed
- Populated the native social-contribution Employee field with the authenticated recording user when KreaTax API payloads do not provide an explicit employee.
- Added an entity-scoped, idempotent backfill from the recorded creator for existing social contributions whose native Employee field is empty.
- Removed the custom creator note and supporting list-injection code from beneath the social-contribution reference.

## [1.26.8] - 2026-07-16

### Fixed
- Exposed each social contribution's entity-scoped Dolibarr creator on the native list without misusing the separate Employee field.

## [1.26.7] - 2026-06-29

### Fixed
- Applied immediate product-card visibility refresh to every KreaTax product field so all tax-section filters react to unsaved form changes before the final product save.

## [1.26.6] - 2026-06-29

### Fixed
- Made product-card IABA subtype filtering react immediately to unsaved form changes, including Dolibarr checkbox fallbacks and enhanced select controls, while preserving final persistence through the normal product card save.

## [1.26.5] - 2026-06-29

### Changed
- Removed the bold styling from product-card KreaTax subsection titles while preserving the section separators.

## [1.26.4] - 2026-06-29

### Changed
- Adjusted product-card KreaTax section separators so each feature title is visually attached to its own on/off field instead of appearing before the separator for the following section.

## [1.26.3] - 2026-06-29

### Changed
- Grouped KreaTax product-card tax settings by feature and made IABA subtype fields mutually exclusive in the UI so only the selected alcohol, sweetened drink, liquid concentrate, solid concentrate, or legacy manual settings are shown.

## [1.26.2] - 2026-06-29

### Removed
- Removed obsolete local build helper files so release packaging remains handled by Dolibarr's native module build process.

## [1.26.1] - 2026-06-29

### Security
- Restricted KreaTax REST social-charge creation and defaults endpoints to authenticated internal API users with the required Dolibarr tax charge permissions.
- Prevented private maintainer files and generated release artifacts from being included by the default module package build script.

## [1.26.0] - 2026-06-29

### Added
- Added Dolibarr-native clickable help tooltips to all KreaTax admin setup tabs and the about page module information sections.

## [1.25.3] - 2026-06-29

### Changed
- Removed the secondary shared-asset logo strip from the KreaTax about page bottom branding block.

## [1.25.2] - 2026-06-29

### Changed
- Reworked the KreaTax about page composition to match the DoliZSynch long-form module overview style with a bottom branding and module facts block.

## [1.25.1] - 2026-06-29

### Changed
- Reworked the KreaTax about page with shared Kreativität Works visual assets and removed the setup action buttons.

## [1.25.0] - 2026-06-29

### Added
- Added EcoValor product classification metadata for management scheme, waste stream, material/category, packaging type, ecomodulation status, and tariff source reference.
- Extended generated EcoValor visible lines with auditable classification and rate-source details.
- Extended the EcoValor API update endpoint to accept and validate classification metadata.

### Changed
- Clarified EcoValor setup and product labels so rates are treated as company-managed producer-responsibility tariff values instead of universal statutory rates.
- Documented EcoValor implementation boundaries, calculation inputs, and source references for maintainers.

## [1.24.0] - 2026-06-29

### Added
- Added current CIRS reduced withholding rule coverage for EBF article 58-A high value-added category B activities and EBF article 45-C category F rents.

### Fixed
- Applied the configured empty-invoice withholding calculation status instead of storing it as the calculation message.
- Prevented simplified supplier-rate withholding from applying the below-threshold dispensation to final or non-dispensable rules.
- Rewrote supplier payment adjustment logic to subtract only outstanding retention not already settled.
- Scoped legacy activation and allversions status/profile updates with explicit entity criteria for multicompany-safe upgrade discipline.

## [1.23.1] - 2026-06-29

### Changed
- Renamed the IABA setup page entry point from `admin/iec.php` to `admin/iaba.php` and updated KreaTax admin/about navigation to use the new route.

## [1.23.0] - 2026-06-29

### Added
- Added a configurable IABA category-rate engine for visible excise lines covering beer, wine, other fermented drinks, intermediate products, spirits, ethyl alcohol, sweetened non-alcoholic drinks, and liquid or solid concentrates.
- Added IABA product classification fields for category, region, ABV, Plato degree, sugar content, solid concentrate net weight, added sugar/sweetener status, exemption status, and explicit legal reduction flags.

### Changed
- Renamed the user-facing IEC setup, product fields, generated line labels, and about-page references to IABA while preserving legacy internal constants and extrafield keys for upgrade compatibility.
- Changed generated IABA lines to calculate per sold product unit from configured category rates instead of assuming every product uses a flat rate per litre.

## [1.22.1] - 2026-06-29

### Changed
- Removed the read-only below-threshold calculation status row from retention setup so the page only shows actionable configuration values.

## [1.22.0] - 2026-06-29

### Changed
- Renamed active below-threshold dispensation constants, rule fields, setup inputs, SQL schema, and stored calculation statuses from `BELOW_25` naming to threshold-based naming while migrating existing configuration and rule data.

## [1.21.15] - 2026-06-29

### Changed
- Replaced the active below-threshold dispensation status shown in setup and written by new calculations with `DISPENSED_BELOW_THRESHOLD`, while keeping `DISPENSED_BELOW_25` valid for legacy records.

## [1.21.14] - 2026-06-29

### Changed
- Added an entity-scoped configurable withholding dispensation threshold so the former EUR 25 comparison can be changed from retention setup without code changes.

## [1.21.13] - 2026-06-28

### Changed
- Exposed the `DISPENSED_BELOW_25` calculation status on the retention setup page next to the below-25 EUR dispensation control.

## [1.21.12] - 2026-06-28

### Fixed
- Rendered line-level withholding notes server-side in Dolibarr's post-description line hook so invoice lines no longer depend on JavaScript timing to show KreaTax retention markers.

## [1.21.11] - 2026-06-28

### Fixed
- Moved line-level withholding note injection to the same object-line rendering hook used by the Taxa Volta presentation so supplier invoice cards render retention notes with the line table.

## [1.21.10] - 2026-06-28

### Changed
- Changed line-level withholding display on customer and supplier invoice cards from badges to Taxa Volta-style muted notes under the invoice line description.

## [1.21.9] - 2026-06-28

### Fixed
- Restored line-level withholding badges on customer and supplier invoice cards by rendering KreaTax retention markers directly from Dolibarr's object-line view hook.

## [1.21.8] - 2026-06-28

### Changed
- Removed the internal EcoFee product cost synchronization debug option from the EcoFee setup form and dropped its user-facing translations while keeping the maintainer diagnostic constant available internally.

## [1.21.7] - 2026-06-28

### Changed
- Reworked the module about page into a Portuguese-tax-specific explanatory and commercial positioning page covering withholding, visible fiscal lines, AT e-Fatura reconciliation, production assurances, and support options.

## [1.21.6] - 2026-06-28

### Changed
- Renamed the Portuguese KreaTaxMatch setup page title from `Configuração KreaTaxMatch` to `Conciliação Fiscal`.

## [1.21.5] - 2026-06-28

### Changed
- Prefilled empty retention setup accounting fields with common Portuguese defaults for IRS withholding, IRC withholding, and miscellaneous journal configuration while preserving explicit validation against active current-entity accounting data on save.

## [1.21.4] - 2026-06-28

### Changed
- Removed the diagnostic debug controls from the KreaTax setup page while keeping the internal debug constants available for maintainer-level runtime diagnostics.

## [1.21.3] - 2026-06-28

### Changed
- Prefilled the withholding IRS account, withholding IRC account, and withholding journal setup fields from active current-entity accounting accounts and miscellaneous journals, using native Dolibarr accountancy selectors without silently writing constants on page load.

## [1.21.2] - 2026-06-28

### Changed
- Kept the Conciliação Fiscal Billing left-menu entry visible regardless of the KreaTaxMatch feature switch, while retaining disabled-state protection on cron and direct reconciliation pages.

## [1.21.1] - 2026-06-28

### Changed
- Removed the internal retention settlement payment mode code from the setup form because `KREATAX_RETENTION` is a KreaTax settlement marker, not an active Dolibarr payment dictionary entry.

## [1.21.0] - 2026-06-28

### Added
- Added a Dolibarr-style enable/disable switch for KreaTaxMatch fiscal reconciliation setup, including menu, cron, and direct page access gating.

### Changed
- Aligned the KreaTaxMatch admin setup layout with the other KreaTax setup tabs.

## [1.20.4] - 2026-06-28

### Changed
- Replaced raw setup text inputs for default retention statuses, missing product/service profile behavior, default IRS/IRC rules, and retention settlement payment mode with constrained selectable inputs.
- Added setup validation for selectable KreaTax configuration values so invalid posted constants are rejected before persistence.

## [1.20.3] - 2026-06-28

### Fixed
- Preserved KreaTax tax activation and setup constants across module reloads by keeping descriptor-managed configuration values during module deactivation.

## [1.20.2] - 2026-06-28

### Changed
- Formatted the Taxa Volta deposit amount setup value with exactly two decimal places when displayed and saved.

## [1.20.1] - 2026-06-28

### Changed
- Removed the Taxa Volta deposit product reference from the setup form, keeping `VOLTA_DEP` as the internal SDR deposit product/service convention through the existing `KREATAX_VOLTA_PRODUCT_REF` default.

## [1.20.0] - 2026-06-28

### Added
- Added IEC visible-line automation with setup controls, product extrafields for IEC eligibility, taxable liters, rate per liter, IEC type, and optional generated-line label.
- Added IEC child-line generation that uses taxable liters as quantity, IEC rate per liter as unit price, and inherits the parent product VAT/local-tax treatment so IEC is included in the VAT taxable base.

### Changed
- Extended the KreaTax visible-fee child-line engine to synchronize multiple generated fiscal lines per source product line, allowing IEC to coexist with Taxa Volta and EcoValor without deleting valid sibling lines.

## [1.19.2] - 2026-06-28

### Changed
- Reordered the grouped Taxa Volta parent-line note so the SDR deposit amount appears immediately after `Depósito SDR` with the euro symbol before the non-taxable legal notice.

## [1.19.1] - 2026-06-28

### Fixed
- Restored native Dolibarr document line rendering for Taxa Volta grouped mode by removing the hook-level line replacement that could break document cards.
- Moved Taxa Volta grouped-card presentation to a non-blocking object-line view script that hides grouped deposit rows, updates displayed parent totals, and removes only the visible M99 suffix.

## [1.19.0] - 2026-06-28

### Added
- Merged the KreaTaxMatch AT e-Fatura reconciliation workspace into KreaTax, including KreaTax-owned pages, permissions, setup tab, cron synchronization, translations, and preserved staging tables.

### Changed
- Rewired Tax Match activation, menu access, cron execution, and permission checks to use the KreaTax module while keeping existing `KREATAXMATCH_*` constants and `llx_kreataxmatch_*` storage for backward compatibility.

## [1.18.2] - 2026-06-27

### Fixed
- Replaced the Taxa Volta grouped card display with native Dolibarr line rendering hooks so the displayed parent product line total includes linked SDR deposit amounts server-side.
- Included previously independent Taxa Volta rows in grouped display when their parent line is stored in KreaTax line extraparams.

## [1.18.1] - 2026-06-27

### Fixed
- Applied the Taxa Volta grouped presentation mode on document cards by rolling the generated SDR deposit into the displayed parent product line total while keeping the underlying deposit line fiscally separate.
- Hid the M99 suffix from the visible VAT cell for generated Taxa Volta rows while preserving the stored VAT source code for tax export integrity.

## [1.18.0] - 2026-06-27

### Added
- Added a Taxa Volta setup option to group generated non-taxable SDR deposit lines under the source product line or keep them as independent deposit lines while preserving parent-line lifecycle synchronization.

### Changed
- Changed the default generated Taxa Volta line label to the SDR non-taxable legal notice.

## [1.17.2] - 2026-06-27

### Changed
- Updated the Taxa Volta integration notes to document the fixed non-taxable M99 deposit treatment.

### Fixed
- Forced generated Taxa Volta deposit lines to use VAT 0 with exemption code M99 and zero local taxes, regardless of the configured deposit product tax settings.

### Removed
- Removed the invalid Taxa Volta setup option that allowed deposit lines to inherit VAT/local taxes from the configured deposit product.

## [1.17.1] - 2026-06-27

### Changed
- Removed KreaTax product-card setup rows and KreaTax-managed product extrafields from product view mode while keeping them available in create/edit mode.

## [1.17.0] - 2026-06-27

### Changed
- Made product withholding applicability the single product-level control for whether a product participates in withholding calculation, preserving previously inactive product profiles by migrating them to not withholding-applicable before dropping the legacy column.

### Removed
- Removed the redundant product withholding profile active switch from the product card, standalone product profile page, DAO persistence, install SQL, and upgrade schema.

## [1.16.0] - 2026-06-27

### Added
- Added Dolibarr-style help tooltips to KreaTax product-card retention, EcoValor, and Taxa Volta fields.

## [1.15.4] - 2026-06-27

### Fixed
- Reverted the Taxa Volta product-card/extrafield POST normalization introduced in 1.15.2 because mutating Dolibarr request data in the hook could break product-card rendering and save flow.
- Escaped literal percent signs in translated withholding rule option labels so Dolibarr translation formatting does not break product-card rendering.

## [1.15.3] - 2026-06-27

### Fixed
- Hardened product-card KreaTax row grouping so repeated DOM passes cannot disturb page layout, and limited Taxa Volta container normalization to posted product-card data.

## [1.15.2] - 2026-06-27

### Fixed
- Removed internal rule codes from product default withholding rule option labels.
- Normalized Taxa Volta containers-per-product-unit values to positive integers before product-card and extrafield persistence.

## [1.15.1] - 2026-06-27

### Fixed
- Translated product withholding category and built-in default rule option labels on product profile inputs while preserving stable stored codes.

## [1.15.0] - 2026-06-27

### Removed
- Removed the product withholding profile notes field from the product card, standalone product profile page, DAO persistence, install SQL, and upgrade schema.

## [1.14.5] - 2026-06-27

### Fixed
- Grouped native product-card retention profile rows together with EcoValor and Taxa Volta rows under the KreaTax section instead of leaving them at the hook output position.

## [1.14.4] - 2026-06-27

### Fixed
- Restored inline product-card retention profile rows inside the KreaTax section by using product-profile permissions for product cards and allowing the separator script to locate native KreaTax profile fields.

## [1.14.3] - 2026-06-27

### Changed
- Changed the Taxa Volta containers-per-product-unit product extrafield from decimal to integer and normalized Volta child-line quantity calculation to whole container counts.

## [1.14.2] - 2026-06-27

### Fixed
- Loaded KreaTax translations before rendering the product-card separator so the section title shows `KreaTax` instead of the raw `ModuleKreaTaxName` key when retention is disabled.

## [1.14.1] - 2026-06-27

### Fixed
- Hid inactive KreaTax product-card sections so EcoValor, Taxa Volta, and product withholding profile fields appear only when their corresponding feature is enabled, with the KreaTax separator hidden when no product-card KreaTax feature is active.

## [1.14.0] - 2026-06-27

### Added
- Added a Taxa Volta product extrafield for the number of refundable containers per sold product unit.

### Changed
- Calculated Taxa Volta child-line quantity as commercial line quantity multiplied by the configured container count, so a 24-bottle pack generates 24 deposit units at the configured deposit amount.

## [1.13.5] - 2026-06-27

### Changed
- Displayed each inline KreaTax product profile setting on its own native product-card row under the KreaTax section separator.

## [1.13.4] - 2026-06-27

### Changed
- Rendered inline product-card KreaTax profile fields as native field rows instead of a nested table and renamed the product-card KreaTax section separator from EcoValor to KreaTax.

## [1.13.3] - 2026-06-27

### Changed
- Aligned the inline KreaTax product profile fields with the native product card edit/save flow, removing the separate KreaTax profile form, action, and save button.

## [1.13.2] - 2026-06-27

### Changed
- Moved KreaTax product withholding profile editing into the native product card hook so product profiles can be configured directly on the product card instead of opening the separate product profile page.

## [1.13.1] - 2026-06-27

### Fixed
- Restored the Dolibarr module list to a single valid KreaTax setup cog by keeping only the canonical setup page in `config_page_url`; EcoValor and Taxa Volta remain available through setup-page tabs.

## [1.13.0] - 2026-06-27

### Added
- Split Taxa Volta from EcoValor configuration with dedicated Volta document switches, product eligibility extrafields, deposit product reference, and configurable default deposit amount of 0.10 EUR.

### Changed
- Updated the visible-fee child-line engine to use a separate Taxa Volta special code and fixed per-unit Volta amount instead of EcoValor product rate/basis settings.

## [1.12.0] - 2026-06-27

### Added
- Added a dedicated Taxa Volta setup tab with an entity-scoped on/off switch and document-family automation controls.
- Allowed the KreaTax visible-fee child-line engine, product extrafields, hooks, and API synchronization to run when Taxa Volta is enabled independently of the generic EcoFee switch.

## [1.11.0] - 2026-06-27

### Added
- Documented the Taxa Volta deposit/reimbursement integration strategy using the existing EcoFee child-line engine with fixed per-unit deposit lines linked to their parent commercial lines.
- Added an EcoFee setup option to use the configured fee line product VAT and local-tax settings instead of inheriting the parent line taxes, allowing Volta deposit lines to use a dedicated `VOLTA_DEP` product tax treatment.

## [1.10.1] - 2026-06-27

### Changed
- Refactored the retention setup page into invoice automation, profiles and rules, supplier settlement/accounting, and diagnostics sections so customer and supplier invoice retention settings are separated clearly.
- Updated setup labels that previously implied supplier-only profile and simplified-rate behavior.

## [1.10.0] - 2026-06-27

### Added
- Added customer invoice retention records using the existing KreaTax withholding engine, entity-scoped document type separation, customer invoice lifecycle triggers, customer invoice tab access, card display, list display, and line-level retention badges.

### Changed
- Extended the withholding schema with customer invoice header and line references while preserving supplier invoice records and settlement behavior.
- Updated invoice-retention labels that previously implied supplier-only automatic insertion and validation.

## [1.9.1] - 2026-06-27

### Changed
- Completed the Portugal Portuguese module translations for retention, profile, rule, payment guidance, setup, EcoFee, permission, extrafield, and module-owned error labels.
- Routed KreaTax permission and EcoFee product extrafield labels through language keys so they can be translated by Dolibarr language files.

## [1.9.0] - 2026-06-27

### Added
- Integrated KreaEcoFee EcoValor visible-fee automation into KreaTax as an independently switchable EcoFee feature.
- Added KreaTax-managed EcoFee product extrafields, document-line synchronization triggers, product cost synchronization, and EcoValor API endpoints while preserving existing KreaEcoFee field keys for compatibility.
- Added a dedicated EcoFee setup tab for visible-fee configuration inside KreaTax.

### Changed
- Routed EcoFee setup through the KreaTax setup page with an entity-scoped `KREATAX_ECOFEE_ENABLED` switch and retained the legacy `KREAECOFEE_*` operational constants for existing installations.
- Kept the EcoFee setup tab visible while hiding EcoFee configuration options until the feature is enabled, leaving the feature switch accessible.
- Renamed the retention setup tab to `Retenções na Fonte` and the EcoFee tab to `EcoValor`.
- Refactored the retention setup page to match the EcoValor setup layout and removed EcoValor controls from the retention tab.
- Matched the `Retenções na Fonte` setup page to the EcoValor setup layout, with a single Save button below the configuration table.
- Added the KreaTax retention amount to the native supplier invoice totals table.
- Marked withholding-applicable supplier invoice lines in the native line table.
- Removed the percent icon from KreaTax setup headers and menu metadata.
- Declared the legacy KreaEcoFee module as a KreaTax conflict to prevent duplicate visible-fee automation when both codebases are present.

### Removed
- Removed the direct KreaTax record button from the native supplier invoice card summary block.
- Removed the KreaTax summary row from the native supplier invoice card now that the retention is displayed in the totals table.

### Fixed
- Removed unsafe raw percent signs from KreaTax translation labels so Dolibarr translation formatting does not stop the retention setup page before rendering the Save button.
- Stopped automatic KreaTax withholding from creating or blocking supplier invoices when no supplier profile is configured.
- Fixed the supplier invoice totals-table retention label so accented characters render as text instead of HTML entities.

## [1.8.4] - 2026-06-26

### Fixed
- Added an explicit retention-disabled guard and replaced the generic AJAX toggle with deterministic setup actions so supplier invoice validation cannot run the retention review workflow when retention is off.

## [1.8.3] - 2026-06-26

### Fixed
- Preserved the retention feature state across module reloads by removing it from activation-created constants and treating a missing retention constant as disabled instead of enabled.

## [1.8.2] - 2026-06-26

### Fixed
- Hid retention-dependent setup rows and their Save button when retention is disabled, while keeping the on/off switch visible and restoring the editable options when retention is re-enabled.

## [1.8.1] - 2026-06-26

### Fixed
- Replaced the retention setup yes/no field with Dolibarr's native on/off switch and stored disabled retention as `0` instead of deleting the constant, preventing the default enabled value from reactivating retention.

## [1.8.0] - 2026-06-26

### Added
- Added an entity-scoped KreaTax retention feature toggle that keeps the module and social-charge API available while disabling supplier withholding automation, retention menus, tabs, direct retention pages, and payment adjustments.

### Changed
- Disabled and greyed retention setup fields when retention is turned off, preserving existing configuration values for reactivation.

## [1.7.7] - 2026-06-25

### Changed
- Moved KreaTax social-charge API authorization to Dolibarr's native admin REST access gate and removed the duplicate create permission check that could not reliably see the Restler user.

## [1.7.6] - 2026-06-25

### Changed
- Removed the redundant in-method permission gate from the read-only social-charge defaults endpoint while keeping Dolibarr REST authentication and social-charge creation permissions enforced.

## [1.7.5] - 2026-06-25

### Fixed
- Added a Dolibarr API-key user resolver for KreaTax social-charge endpoints when Restler user globals are not available inside the custom API class.

## [1.7.4] - 2026-06-25

### Fixed
- Allowed the KreaTax metadata API to authorize through Dolibarr's authenticated REST role and authenticated read-only API context.

## [1.7.3] - 2026-06-25

### Fixed
- Resolved KreaTax social-charge API permissions against Dolibarr's authenticated REST user instead of relying only on the global page user.

## [1.7.2] - 2026-06-25

### Fixed
- Allowed Dolibarr admin API users to read and create KreaTax social-charge metadata when resolving tax voucher defaults.

## [1.7.1] - 2026-06-25

### Fixed
- Changed tax metadata permission checks to use Dolibarr's `User::hasRight()` API with create-permission fallback.

## [1.7.0] - 2026-06-25

### Added
- Added a KreaTax REST endpoint that returns entity-scoped social charge type, payment mode, and bank account metadata for tax voucher automation.

### Changed
- Extended social charge type resolution with voucher template aliases so API-created tax vouchers use the same dictionary rows available in Dolibarr's social charge UI.

## [1.6.0] - 2026-06-25

### Added
- Added a KreaTax REST endpoint for creating Dolibarr social/tax charges from tax payment voucher payloads through the native `ChargeSociales` object.
- Added import-key duplicate protection and voucher metadata storage for tax payment voucher automation.

## [1.5.3] - 2026-06-15

### Fixed
- Made `KREATAX_ALLOW_NET_SETTLEMENT_WITHOUT_ACCOUNTING` effective for automatic supplier payment retention settlement, creating an auditable commercial settlement without bookkeeping only when the setting is explicitly enabled.
- Preserved the accounting-configuration block when no-accounting settlement is not allowed, while allowing the setup page to save automatic settlement settings when the no-accounting policy is explicitly selected.

## [1.5.2] - 2026-06-15

### Fixed
- Added a descriptor-loaded supplier payment page adjustment script and authenticated KreaTax AJAX endpoint so payment amount fields and Autofill buttons use the real bank payment amount when Dolibarr does not print the `paymentsupplierinvoices` hook output.
- Exposed the existing supplier payment withholding-state calculation through a reusable read method to keep browser-side guidance aligned with the server-side payment POST rewrite.

## [1.5.1] - 2026-06-15

### Fixed
- Restored supplier invoice card action buttons after stale `confirm_edit=yes` URLs by clearing completed KreaTax invoice edit confirmation state during rendering when Dolibarr core has no further action to process.

## [1.5.0] - 2026-06-15

### Added
- Added the `llx_kreatax_retention_settlement` audit table and `KreaTaxRetentionSettlement` object for separate supplier withholding settlement tracking.
- Added automatic retention settlement creation on full real supplier net payment through the `PAYMENT_SUPPLIER_CREATE` flow.
- Added direct withholding settlement bookkeeping that debits the supplier account and credits the configured IRS/IRC withholding liability account without creating a fake bank movement.
- Added settlement status display, manual create/cancel actions, linked real-payment visibility, list filtering, and payment-page guidance for legal remainder, real bank payment, and retention settlement amount.
- Added `KREATAX_AUTO_CREATE_RETENTION_SETTLEMENT_ON_PAYMENT`, `KREATAX_RETENTION_PAYMENT_MODE_CODE`, and `KREATAX_DEBUG_RETENTION_SETTLEMENT` setup constants.

### Changed
- Restored the complete supplier profile, product/service profile, and rule-based withholding model as the default workflow, with simplified supplier-rate mode now explicitly opt-in.
- Changed supplier payment adjustment to treat the real bank payment as legal TTC remainder minus actual withholding, preserving partial manual payments.

### Fixed
- Prevented supplier invoices from being marked paid before both the real supplier payment and KreaTax retention settlement are present.
- Blocked accounted retention settlement creation when Dolibarr accountancy or required KreaTax accounts/journal configuration is unavailable.
- Made retention settlement and bookkeeping generation idempotent to avoid duplicate settlement or accounting rows.

## [1.4.1] - 2026-06-15

### Fixed
- Corrected supplier payment rewriting to use Dolibarr legal TTC remainder minus outstanding KreaTax withholding instead of any invoice-HT shortcut.
- Added safe handling for supplier multicurrency payment fields, with warnings when invoice-currency withholding cannot be converted safely.
- Preserved Dolibarr's legal remainder field on the supplier payment page while showing the KreaTax bank payment amount as additional guidance.
- Added KreaTax supplier payment settlement closing only when bank payment plus withholding settlement covers the legal supplier invoice total.
- Corrected KreaTax accounting metadata to store the invoice-specific supplier payment dispatch amount during payment creation.
- Added debug logging for supplier payment rewrite decisions through `KREATAX_DEBUG_PAYMENT_REWRITE`.

## [1.4.0] - 2026-06-15

### Changed
- Simplified the default withholding workflow to match direct invoicing apps: suppliers now use a simple retention yes/no flag, tax type, and retention rate.
- Changed default calculation to use the supplier retention rate on service and free-text supplier invoice lines instead of requiring product/service withholding profiles.
- Reduced the KreaTax setup page to operational defaults and accounting configuration, hiding advanced product-profile behavior from the normal setup flow.
- Hid product/service KreaTax profile output in simple supplier-rate mode while keeping advanced profile tables available for backward compatibility.

## [1.3.4] - 2026-06-15

### Fixed
- Enforced KreaTax net payable amounts during supplier payment submission so full legal remainders posted by Dolibarr are rewritten to legal remainder minus withholding before confirmation and payment creation.
- Removed the KreaTax read-permission dependency from supplier payment amount adjustment so payment integrity does not depend on access to the KreaTax management UI.

## [1.3.3] - 2026-06-15

### Fixed
- Reflected KreaTax supplier withholding on Dolibarr supplier payment creation by adjusting payment-form autofill, current net remainder, and visible net-payment guidance while preserving supplier invoice legal totals.

## [1.3.2] - 2026-06-15

### Fixed
- Fixed module activation on existing KreaTax installations by running idempotent rule and supplier-invoice table upgrades before inserting the new category-based seed rules.

## [1.3.1] - 2026-06-15

### Changed
- Replaced the supplier invoice card placeholder block with a compact retention summary row that mirrors document-summary behavior and keeps line-level audit detail on the KreaTax card.

### Fixed
- Hid the supplier invoice KreaTax hook output when no withholding record exists, avoiding an empty "open KreaTax record" block on ordinary invoices.

## [1.3.0] - 2026-06-15

### Added
- Added supplier withholding profile records for explicit applicability, taxpayer type, default rule, dispensation, article 101-B/article 53 declarations, force withholding, and notes.
- Added product/service withholding profile records for explicit line eligibility, withholding category, default rule override, taxable base percent, and notes.
- Added supplier invoice line withholding snapshots with inclusion/exclusion reason, rule, tax type, line HT base, taxable base, rate, and amount.
- Added supplier/product profile edit pages, rule list/card pages, supplier/product card hook summaries, and line-level supplier invoice audit display.
- Added supplier invoice line lifecycle trigger handling for create, modify, and delete events.
- Added setup options for profile requirements, missing product profile behavior, below-25 dispense, validation blocking, and empty-invoice default status.

### Changed
- Refactored supplier invoice withholding calculation to use supplier profiles, product/service profiles, configurable rules, and eligible HT line totals instead of invoice-level assumptions.
- Updated default seed rules to Portuguese IRS/IRC category-based rule codes for article 101 CIRS and article 94 CIRC workflows.
- Updated accounting generation to block ambiguous mixed IRS/IRC withholding postings until grouped liability entries are generated explicitly.

### Fixed
- Ensured supplier invoice withholding records are created even when invoice creation happens before lines exist, with recalculation on later line changes.

## [1.2.0] - 2026-06-15

### Added
- Added supplier extrafields to explicitly select suppliers where KreaTax withholding applies and optionally define their default rule code.
- Added product/service extrafields to explicitly select invoice services/products that contribute to the withholding taxable base.

### Changed
- Restricted automatic withholding creation to supplier invoices where both the supplier and at least one invoice service/product line are marked as KreaTax eligible.
- Changed withholding taxable base calculation from full invoice HT to the sum of selected eligible invoice lines.

## [1.1.1] - 2026-06-15

### Fixed
- Fixed PHP 8 fatal errors caused by KreaTax helper methods colliding with inherited `CommonObject` method names.
- Corrected menu and tab URLs for the installed `/custom/kreatax` module path.

## [1.1.0] - 2026-05-31

### Added
- Added production supplier invoice withholding schema for KreaTax rules, supplier invoice withholding records, and accounting metadata.
- Added automatic withholding creation on `BILL_SUPPLIER_CREATE` with validation and modification lifecycle handling.
- Added complementary withholding accounting generation using Dolibarr bookkeeping objects when configured.
- Added supplier invoice and supplier payment hook displays for withholding amount, legal invoice total, and net payable guidance.
- Added admin configuration, list page, card page, permissions, menus, seed rules, and English/Portuguese translations.
- Added GPL-3.0-or-later `LICENSE` file for distribution consistency.

### Changed
- Replaced modulebuilder placeholder metadata with KreaTax production module descriptor, GPL-3.0-or-later headers, and Kreativität Works author signature.
