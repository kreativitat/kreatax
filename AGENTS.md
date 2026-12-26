# AGENTS.md

**GitHub privacy** — Never publish private or sensitive information in public GitHub repositories, issues, pull requests or releases. Verify the destination and visibility. Review every outgoing commit, including metadata and files deleted later, plus logs, screenshots and artifacts. Keep secrets out of Git. Use synthetic or sanitized examples. If in doubt, stop publication and report privately without quoting the data. Privacy takes priority over synchronization.

Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License,
or (at your option) any later version.

## Scope

This file applies to the entire KreaTax Dolibarr custom module repository.
It is a living maintainer file. Update it whenever project rules, module
architecture, release process, or production invariants change.

KreaTax is a production Dolibarr ERP tax module. Treat every change as if it
may affect live accounting, supplier payments, fiscal reporting, bank flows,
stock valuation, or Portuguese tax compliance.

## Mandatory Language

Always write in English:

- Code comments
- Commit messages
- ChangeLog entries
- Migration notes
- Architecture decisions
- Review findings
- Final responses

Do not switch language because the user writes in Portuguese or because
Portuguese labels exist in translation files. User-facing translations belong
only in `langs/*/*.lang` files or explicitly requested translated content.

## Mandatory Signature

All source headers, generated files, metadata authorship, and maintainer
references must use:

`Kreativität Works <mail@kreativitat.com>`

If any file contains `Marcelo Marinho de Araujo
<mail@kreativitat.com>`, `Marcelo Marinho`, `Marcelo Araujo`,
`mail@kreativitat.com`, or a close variation, replace it with the
Kreativität Works signature while reviewing the surrounding code for production
quality.

Do not leave mixed author identities in production code.

## License Policy

Default license for this Dolibarr module is `GPL-3.0-or-later`.

New PHP, SQL, JS, CLI, and generated source files must use GPL-compatible
headers with:

`Copyright (C) 2026 Kreativität Works <mail@kreativitat.com>`

Do not add proprietary restrictions, commercial-use prohibitions, or any
extra legal restriction incompatible with GPL. Commercial support,
implementation, and maintenance offers are allowed when they do not restrict
GPL rights.

The repository already contains `LICENSE` and `COPYING`; keep license metadata
consistent with them.

## Repository Facts

- Module descriptor: `core/modules/modKreaTax.class.php`
- Module class: `modKreaTax`
- Dolibarr module key: `kreatax`
- Rights class: `kreatax`
- Maintainer/editor: `Kreativität Works`
- Version single source of truth: `$this->version` in `modKreaTax.class.php`
- Minimum Dolibarr version is declared in the descriptor; do not duplicate it
  elsewhere unless the duplicated value is kept in sync.
- Main features currently include withholding, retention settlement, EcoFee,
  Taxa Volta, IEC visible fiscal lines, and KreaTaxMatch AT e-Fatura
  reconciliation.
- Existing KreaEcoFee product extrafield keys are intentionally preserved for
  backward compatibility.

Do not infer missing schema, hooks, triggers, constants, or business behavior.
Read the current code before changing it.

## Framework-First Dolibarr Rules

Prefer Dolibarr-native APIs and lifecycle methods over custom shortcuts.

Use:

- `GETPOST()`, `GETPOSTINT()`, `GETPOSTISARRAY()`
- `$langs->trans()` and module language files
- `$user->hasRight()`
- `$conf->entity`
- `MAIN_DB_PREFIX`
- `dol_include_once()` for module classes
- `require_once DOL_DOCUMENT_ROOT . '/core/...'` for core classes
- `CommonObject`, `CommonObjectLine`, and object `fetch()`, `create()`,
  `update()`, `delete()` methods where applicable
- `ExtraFields` APIs for extrafields
- `HookManager` and triggers for integration points
- `Form`, `FormCompany`, `FormFile`, and native selectors before custom HTML
- `dol_syslog()` for relevant diagnostics

Never:

- Hardcode `entity = 1` for runtime logic
- Bypass permissions
- Duplicate Dolibarr invoice, payment, accounting, or stock logic
- Create a parallel framework inside the module
- Inject uncontrolled raw SQL
- Persist invalid setup constants
- Mutate Dolibarr request data in hooks unless the mutation is isolated,
  deliberate, and cannot break native page flows

## Multicompany Rules

Every query and persisted record must be safe in multicompany.

Before finalizing SQL, answer: is this safe across entities?

Rules:

- Use `MAIN_DB_PREFIX` for every table.
- Filter entity-scoped KreaTax tables by `$conf->entity`.
- Use `__ENTITY__` only in Dolibarr activation or upgrade SQL where Dolibarr
  expands it per entity.
- Shared/reference tables must be treated as shared intentionally, not by
  accident.
- Parent-linked data must inherit entity safety from the parent object and
  still avoid cross-entity leakage.
- Unique keys involving business objects should include `entity` when the
  table is entity-scoped.

Default `entity integer DEFAULT 1 NOT NULL` in SQL install files is acceptable
as a schema default. Runtime queries must still scope by the active entity.

## Financial Integrity

Use transactions and rollback-safe code for critical writes touching:

- Supplier or customer invoices
- Payments and supplier settlements
- Accounting/bookkeeping records
- Bank reconciliation flows
- Withholding calculations
- Retention settlements
- EcoFee, Taxa Volta, IEC generated fiscal lines
- Product cost or stock valuation side effects
- Salary, tax, or legally reportable data

Data integrity is more important than convenience or speed.

Critical writes must avoid partial persistence, verify trigger side effects,
keep referential integrity, and report errors through Dolibarr-compatible
patterns.

## KreaTax Business Invariants

Withholding:

- Respect supplier and product profile requirements.
- Preserve manual withholding overrides unless the user explicitly recalculates.
- Keep calculation statuses meaningful; do not hide review-required states.
- Below-25 EUR dispensation behavior must remain explicit and configurable.
- Customer and supplier invoice withholding records share logic but must not
  collapse document-specific fields or lifecycle rules.

Retention settlement:

- `KREATAX_RETENTION` is an internal KreaTax settlement marker, not a normal
  active Dolibarr payment dictionary entry.
- Do not create fake bank payments for withholding just to close invoices.
- Real supplier net payment and withholding settlement accounting must remain
  distinguishable.
- Closing or settling invoices requires complete integrity checks.

Social contribution audit:

- 2026-07-16: KreaTax API social-charge creation defaults `fk_user` to the
  authenticated Dolibarr recording user when the request omits an explicit
  positive employee id. An explicit `fk_user` remains authoritative.
- 2026-07-16: Dolibarr still records the technical creator independently in
  `chargesociales.fk_user_author`. Module activation performs an idempotent,
  entity-scoped backfill into empty `fk_user` values so historical rows use the
  native Employee column without custom list presentation.

Visible fiscal lines:

- EcoFee, Taxa Volta, and IEC use generated child fiscal lines and may coexist
  on the same source document.
- Synchronization must not delete valid sibling generated lines.
- Generated lines must remain fiscally separate even when UI presentation is
  grouped.
- Taxa Volta SDR deposit lines must keep the non-taxable VAT 0 / M99 treatment
  unless a deliberate legal change is implemented with migration notes.
- IEC lines must preserve taxable-base and VAT/local-tax behavior required by
  the configured feature logic.

KreaTaxMatch:

- KreaTaxMatch is integrated into KreaTax while preserving `KREATAXMATCH_*`
  constants and `llx_kreataxmatch_*` storage for backward compatibility.
- All reconciliation storage is entity-scoped.
- Feature gating must respect `KREATAXMATCH_ENABLED` for direct page access,
  cron execution, and setup behavior while preserving intentional menu access
  rules.
- Do not store AT credentials or downloaded fiscal payloads outside the
  existing KreaTaxMatch storage model without an explicit security review.

## Database And Migration Discipline

Schema changes require:

- Idempotent SQL install or activation upgrade logic
- A MINOR version bump unless the change is breaking, then MAJOR
- A migration note in the final response
- Backward-compatible handling for existing production databases

Use Dolibarr module installation mechanisms:

- SQL files under `sql/`
- `_load_tables('/kreatax/sql/')`
- Descriptor activation upgrade SQL for installed databases when appropriate

Do not silently change schemas. Do not assume a clean database.

Avoid DB-level triggers and cascading deletes unless Dolibarr core conventions
and the specific business object lifecycle justify them.

## Release Discipline

For production-relevant code changes:

- Add a new entry to `ChangeLog.md`.
- Use semantic versioning.
- Include release date as `YYYY-MM-DD`.
- Never edit previous releases silently.
- Never create empty categories.
- Never write placeholders such as `None` or `N/A`.
- Bump `$this->version` in `core/modules/modKreaTax.class.php`.
- Keep the ChangeLog version exactly equal to the descriptor version.

Allowed ChangeLog categories, only when used:

- `### Added`
- `### Changed`
- `### Fixed`
- `### Security`
- `### Deprecated`
- `### Removed`

`ChangeLog.md` is intended as a private maintainer file and is already listed
in `.gitignore`. In this repository it is also currently tracked. Do not
remove tracked history, untrack it, or change repository exposure policy unless
the maintainer explicitly asks for that.

Documentation-only changes that do not affect runtime behavior do not require
a module version bump. If a documentation change materially changes production
operation, treat it as production-relevant and document the rationale.

## Required Final Response For Production Code Changes

When production code changes, always include:

### Files Modified

- Exact file list

### What Was Done

- Exact bullet points

### ChangeLog Entry

Append-ready content

### Version Bump

`old -> new`

### Migration Notes

State applicable migrations. If there is no schema or data migration, explain
why the change has no upgrade impact instead of using placeholder text.

For review-only work, do not fabricate ChangeLog or version sections.

## Code Style

Write simple senior Dolibarr code:

- Class-based where the module architecture expects classes
- Clear controller/view separation in Dolibarr page files
- Small, readable methods around business rules
- Explicit permission checks before actions
- Consistent error propagation through `$this->error`, `$this->errors`, or
  Dolibarr page error helpers depending on context
- Minimal comments, only where they clarify non-obvious business logic
- No decorative abstractions
- No unrelated refactors

Respect existing naming and directory structure:

- `class/` for business objects, services, API, cron, and hook classes
- `core/modules/` for the descriptor
- `core/triggers/` for triggers
- `admin/` for setup pages
- `lib/` for page/tab/helper functions
- `sql/` for install schema
- `langs/` for translations
- `js/` for Dolibarr-served JavaScript
- `docs/` for maintainer documentation

## UI And Setup Rules

- Use native Dolibarr forms and selectors before custom inputs.
- Validate posted setup values before persistence.
- Use constrained option lists for constants with known values.
- Do not expose maintainer-only debug constants as normal user controls unless
  the request explicitly requires it.
- Keep labels translated through language files.
- Respect Dolibarr admin permissions and KreaTax setup rights.
- Setup pages must not silently write defaults on page load unless that is an
  explicit migration or activation operation.

## Hooks, Triggers, And Cron

- Declare hook contexts in the module descriptor and remember that Dolibarr may
  require module disable/re-enable for context changes to be loaded.
- Hook code must be narrowly scoped to the current context and object type.
- Triggers must be idempotent where repeated events are possible.
- Cron jobs must respect module enablement, feature enablement, permissions
  where relevant, and entity scoping.
- Avoid hidden side effects in display hooks.
- Do not break native Dolibarr rendering to improve grouped display.

## Architecture Decisions

- `bankreconciliation.php` is strictly consultation-only in Bank and Billing.
  Allow only default/view and CSV actions before constructing its service. Keep
  `$canWrite` false, omit the Actions column and show existing notes/accountant
  flags without mutation controls. Instantiate `KreaTaxMatchService($db, true)`:
  report reads never initialize/upgrade storage and all service mutations are
  denied. Missing storage reports an error. The original `match.php` editor
  retains its writable default and permissions. Validate with
  `tests/match_bank_report_readonly_test.php` and the actual-view suite.

- The Bank-menu fiscal and bank report omits module navigation tabs and their
  native fiche wrapper. Keep both wrapper calls paired. Billing retains the
  shared module tabs; fiscal status tabs and list controls remain in both views.
- The separate bank report keeps fiscal `search_status` navigation (`all`,
  `matched`, `manual`, `missing`, `discrepancy`) distinct from its bank-view
  selector and bank-state filters. Resetting header filters retains both active
  navigation choices and restarts paging. Its summary is an initially open native
  disclosure; preserve the complete metrics/card links and keep errors visible.
  Fiscal badges belong with AT documents, without a duplicate status column.
  Keep this presentation isolated behind the server-defined report flag so the
  original fiscal report remains unchanged.
- 2026-11-11: Version 1.28.2 also exposes the same read-only fiscal and bank
  report under the native Bank left menu (`kreataxbankreport_bank`). Keep its
  permissions identical to Billing, preserve Bank context through the report's
  tab, filters and redirects, and register only this new menu with
  `scripts/refresh_bank_report_menu.php --bank --apply`. Do not reactivate the
  module or change KreaBank to register it.
- 2026-11-11: Version 1.28.1 shares all four operational tabs through
  `kreataxmatchPrepareHead()`: invoice matching, AT documents, data download and
  the fiscal and bank report. The bank tab requires the same feature, module,
  internal-user and read-permission checks as its menu. Each page selects its
  own tab; never append the bank tab only on the bank report page.
- 2026-11-11: Version 1.28.0 turns `bankreconciliation.php` into a work-queue
  report. Summary cards, the progress line, views (Needs attention, Awaiting
  bank, Fully reconciled, All), bank status, bank account and sent-to-accountant
  filters and bank-status sorting derive from the full searched set; cards and
  view counts are computed before bank status, account, accountant and view
  selections, count each supplier invoice once for bank figures, and show
  Unavailable rather than zero when the lookup fails. The footer totals only
  the visible page. Bank evidence
  therefore loads for all searched invoices, not the visible page. The list
  computation sits in the `// List computation` block of `match.php`, before
  page output, so the read-only semicolon CSV export (UTF-8 BOM,
  formula-injection guard, CSRF token, language decimal separator, full
  filtered and sorted set, disabled while
  evidence is unavailable) can run before `llxHeader()`. Bank request
  parameters are read only when `KREATAX_BANK_RECONCILIATION_REPORT` is
  defined; the original `match.php` output and behaviour are unchanged. The
  service projection adds a per-invoice `payments` list: nonbank retention
  settlements are never listed, bank line, account and statement appear only
  for accounts owned by the active company, and foreign payments expose only
  the owned allocation amount. No schema, cron, permission or menu change.
- 2026-11-11: The original `match.php` report retains its fiscal columns.
  `bankreconciliation.php` is the separate fiscal and bank
  report, with its own KreaTax Billing menu entry. Its server-defined
  `KREATAX_BANK_RECONCILIATION_REPORT` flag selects the shared controller mode;
  request parameters must never enable the enhanced mode on the original page.
  The separate report loads native bank reconciliation evidence for every
  searched invoice (chunks of 500) through
  `KreaTaxMatchService::fetchSupplierInvoiceBankReconciliation()`.
  Require internal KreaTax, native supplier invoice and bank readers; scope
  invoices, payments and accounts directly to the active company. Amounts use
  signed per-invoice allocations in company currency, never whole bank movements
  or invoice unpaid balances. Bank dates are operation dates; native Dolibarr
  has no reconciliation timestamp. No KreaBank runtime dependency or writes.
  See [bank reporting and UI reference](docs/bank-reconciliation.md).
- 2026-08-23: The supplier-invoice withholding route remains module-owned at
  `/custom/kreatax/card.php`, but it must rebuild the native supplier invoice
  head with `facturefourn_prepare_head()`, select tab code `kreatax`, render the
  supplier invoice banner, and close the fiche wrapper. Direct supplier-invoice
  access must also pass Dolibarr's native `restrictedArea()` check before any
  retention action is handled.
- 2026-08-23: AT document identifiers displayed by `match.php` may contain at
  least 12 digits, and supplier references may be long uninterrupted values.
  Keep both columns wide enough and constrain their content inside the owning
  cells, with complete values available through titles, so neither can overlap
  adjacent data.
- 2026-08-23: The `match.php` reconciliation list uses one GET form for both
  native Dolibarr pagination and externally associated filter controls. Keep
  `print_barre_liste()` inside `searchFormList`, let the native widget own the
  `limit` and `pageplusone` controls, and keep the result table outside the GET
  form so row-level write forms remain valid standalone POST forms.
- 2026-08-23: The `match.php` reconciliation table uses a fixed proportional
  `colgroup` over a horizontally scrollable minimum-width table. Preserve
  compact widths for identifiers and flags while reserving the largest shares
  for supplier data, manual-match actions, and notes.
- 2026-08-10: The module descriptor uses `kreatax@kreatax`, backed by local
  `img/kreatax.png` and `img/object_kreatax.png` assets that are visually
  identical to KreaProducts. Keep the assets local so KreaTax does not acquire
  a runtime dependency on the KreaProducts module.
- 2026-08-10: KreaTax does not register a dedicated `mainmenu=kreatax` top-menu
  hierarchy. Module reload and removal delete obsolete module-owned top and
  child menu rows for entity 0 and the active entity. The KreaTaxMatch entry
  under Billing remains registered and must not be removed by this cleanup.
- 2026-08-20: Dolibarr identifies descriptor-declared cron jobs by `label` and
  `entity` when a module is loaded. A legacy standalone KreaTaxMatch row with
  the same label is therefore not updated automatically after integration into
  KreaTax. If such a row becomes hidden or stops running, repair only the
  affected entity while preserving run history: use
  `custom/kreatax/class/KreaTaxMatchCron.class.php`, module name `kreatax`, and
  the current descriptor test condition, then set and verify a future next-run
  timestamp. Do not create a duplicate row with the same label and entity.
- 2026-08-20: KreaTax activation guarantees one current KreaTaxMatch cron row
  for the active entity. Dolibarr natively creates a missing descriptor row;
  activation SQL then idempotently normalizes same-label legacy metadata from
  the descriptor definition. The repair preserves execution history, next-run
  scheduling, and an administrator's explicit enabled or disabled status.

## Packaging

Do not regenerate or modify `bin/module_kreatax-*.zip` artifacts unless the
user explicitly asks for packaging.

If packaging is requested:

- Ensure descriptor version, package filename, and ChangeLog are coherent.
- Use the repository build scripts/configuration.
- Do not include private maintainer-only files unless the release policy
  explicitly allows them.

## Validation

For changed PHP files, run `php -l` on each changed PHP file when possible.

For SQL changes, review:

- Idempotency
- Entity scoping
- Index names and uniqueness
- Upgrade path for existing installations
- Dolibarr/MySQL compatibility

For financial or lifecycle changes, perform a senior review before finalizing:

- Framework coherence
- Hidden regressions
- Trigger impact
- Accounting side effects
- Multicompany safety
- Upgrade safety
- Backward compatibility

The target is production-safe behavior, not only syntactically valid code.

## Assumption Discipline

Never invent missing files, hooks, triggers, schema details, or business rules.

If repository context is incomplete:

- State verified facts separately from assumptions.
- Identify inferred integration points.
- Describe exact remaining risk.

Do not present partial work as complete.

## Deprecated Knowledge

- 2026-11-11: The version 1.27.x rule that the separate bank report loads bank
  evidence only for the visible page was superseded by version 1.28.0. Filters,
  views, summary cards, totals, sorting and export need evidence for the whole
  searched set, so it is now loaded for all searched invoices in chunks of 500.

- 2026-07-16: The version 1.26.8 rule that `fk_user` must never default to the
  authenticated API user was superseded after confirming the operational
  requirement that the native Employee column identifies the recording user
  for automated tax entries.
- 2026-07-16: The version 1.26.8 creator note rendered beneath the social-charge
  reference and its AJAX lookup were removed. Version 1.26.9 uses only the
  native Employee field and an entity-scoped data backfill.
- 2026-07-16: The version 1.26.10 through 1.26.12 mixed-version cache and
  retained-endpoint diagnosis was disproved by production testing: versions
  1.26.8 and 1.26.9 work, while the regression begins with the runtime changes
  introduced in 1.26.10. Version 1.26.13 restores the version 1.26.9 runtime
  files and removes the tombstone endpoint, forced no-cache headers, backend
  compatibility shim, and versioned module-part URL.
