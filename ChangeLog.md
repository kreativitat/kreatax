# KreaTax ChangeLog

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
