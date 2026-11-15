# Separate fiscal and bank reconciliation report

The original `match.php` fiscal matching report retains its columns and title.
Since version 1.28.1, invoice matching, AT documents, data download and the bank
report use the same four operational tabs, with the current page selected. The
bank report tab respects its feature, module and internal read-permission checks.
The separate `bankreconciliation.php` page is available
from KreaTax's “Fiscal and bank reconciliation report” entry under Billing /
Supplier invoices (pt_PT: “Relatório fiscal e bancário”), and since version
1.28.2 from the Bank left menu. Both entries use the same report and read
permissions; opening it from Bank preserves that menu through filtering,
paging, sorting, export and redirects. Since version 1.28.5, the Bank entry
omits the module navigation tabs; Billing retains the shared four-tab header.
The fiscal status tabs and list controls remain available in both contexts.
Since version 1.28.0
it is a read-only work-queue report over the fiscal data. Version 1.28.3 keeps
the list immediately accessible:

- One fiscal status navigation row: All, Matched, Manual, Missing and
  Discrepancy (`search_status`). Changing a status restarts page zero and
  preserves the other filters, dates, sort order, page size and menu context.
  Removing header filters retains the active fiscal status and bank view.
- A native Summary disclosure starts open since version 1.28.6 and can be
  collapsed manually. It contains all existing
  summary cards, source counts, recorded-payment progress and scope help.
  Lookup errors and missing-source warnings remain visible outside it.

- Summary cards inside the disclosure: reconciled payments, payments to reconcile, no recorded
  payments, fiscal discrepancies and missing in Dolibarr. They cover every
  document matching the search filters; bank status, bank account, accountant
  and view selections do not narrow them. Bank figures count each supplier
  invoice once (the no-payment card sums supplier invoice totals); fiscal
  counts are per AT document. The reconciled amount includes the reconciled
  allocations of partially reconciled invoices. Each card links to its list and
  clears selections that would empty it. A recorded-payment progress line
  accompanies them. When the bank lookup fails, every bank-derived figure and
  view count shows Unavailable, never zero.
- A compact, labelled native View selector beside fiscal navigation retains
  all four bank views and their counts: Needs attention (fiscal discrepancy or missing, or bank pending,
  partial or unavailable), Awaiting bank (pending or partial), Fully reconciled
  and All.
- Filters for bank status, bank account (options come from accounts present in
  the current results) and sent to accountant, plus sorting by bank status.
- A 10-column layout (9 when the accounting column is disabled). AT
  reference, AT id and a compact fiscal badge are stacked; supplier and NIF
  are stacked separately. The redundant fiscal status column/filter is removed
  only from this report. One bank status cell shows the badge, a recorded-payment-count
  progress bar and reconciled and pending amounts. One evidence cell lists all
  accounts, operation dates and statements.
- An expandable row per invoice lists each recorded payment allocation
  separately, with links to the native payment card and bank line.
- A footer with totals for the visible page, and a read-only semicolon CSV
  export (UTF-8 BOM, formula-injection guard, amounts with the user's language
  decimal separator, CSRF token) of the full filtered and sorted set, built by
  `kreataxmatchBankReportCsvLines()`. The export is disabled when the bank
  lookup fails. Shared-company invoice rows retain unavailable bank
  values and contribute no bank amounts.

Summary-card links clear account and accountant selections, which do not narrow
their totals. The reconciled-amount card includes partially reconciled invoices;
the Fully reconciled view keeps its stricter scope. CSV retains every AT row but
emits bank amounts only on the first occurrence of each supplier invoice, so
those columns can be summed without duplicating allocations.

Nonbank retention settlements are never listed as payments. Bank line, account
and statement appear only for accounts owned by the current company. A foreign
payment exposes only the allocation amount owned by the current company.

Both entry points share the existing fiscal controller and matcher. Since
version 1.28.7, the separate report is strictly consultation-only in both Bank
and Billing: only the empty/default, `view` and `export_csv` actions are allowed.
All other actions, including forged save/delete GET, POST and AJAX requests,
are denied before service initialization. The Actions column and manual-match
selectors are absent; existing notes and accountant flags remain visible without
edit controls. `KreaTaxMatchService($db, true)` prevents lazy schema changes and
rejects all mutation methods. Missing or outdated storage produces a normal
read error; report access never initializes or repairs it. The original
`match.php` editor retains its existing permissions and write behavior. Only the
separate server entry point defines
`KREATAX_BANK_RECONCILIATION_REPORT`; no GET/POST parameter can enable bank
columns on `match.php`. The separate report requires bank and supplier read
permissions before any action. Its filters, paging, sorting and authorized
consultation controls retain the separate route.

These columns require an internal user with KreaTaxMatch read, native supplier
invoice read and native bank read permissions. The service checks those rights
again before querying. Shared invoices from another company keep their existing
fiscal display but expose no bank evidence. Invoice, payment and account owners
must all be the current company.

Amounts use each invoice's signed `paiementfourn_facturefourn.amount` allocation
in company currency. A payment covering several invoices contributes only its
allocation to each invoice. Native `bank.rappro = 1` determines reconciliation;
unbanked technical retention records are excluded (the literal marker, or an
inactive configured marker). Active modes and bank-linked records remain
ordinary payments. Status uses payment
counts so offsetting allocations cannot hide a pending payment.

“Payments to reconcile” is the recorded payment allocation still awaiting bank
reconciliation. It is not the unpaid invoice balance: credits, deposits and
withholding can settle an invoice without a bank movement. An invoice with
partially paid but fully reconciled recorded payments therefore says “Recorded
payments reconciled.” “No recorded payments” and “Nonbank settlement” are
separate states. Unbanked or invalid bank links remain pending and cannot expose
foreign account information. A lookup failure displays unavailable values.

Bank dates are `bank.dateo`, not reconciliation timestamps. Dolibarr's native
bank table records no reliable reconciliation timestamp. Account links open the
native movement list. Multiple accounts, dates and references remain visible;
they are not collapsed into an arbitrary single payment.

## UI reference

The design reference is the existing KreaTaxMatch report and the installed
Dolibarr 24.0.2 UI documentation at `/admin/tools/ui/content/tables.php` and
`/admin/tools/ui/components/badges.php`. Native supplier invoice list patterns
come from `/fourn/facture/list.php`. Retain native title, tabs, pagination,
filters, list classes and badges. Consultation has no record-editing controls.
The native `classforhorizontalscrolloftabs`
page layout and scoped column widths preserve readable identifiers and bank
evidence inside the horizontally scrollable table while retaining the left menu.
Bank evidence loads for all searched invoices (chunks of 500 per query), not
only the visible page, so filters, views, totals and sorting are correct across
pages. The list is computed in the `// List computation` block of `match.php`
before page output, which lets the CSV export run before `llxHeader()`. Bank
parameters are read only when `KREATAX_BANK_RECONCILIATION_REPORT` is defined.
Bank evidence does not alter fiscal matching or manual approvals.

## Validation and deployment

`php tests/match_bank_reconciliation_test.php` uses only the dedicated disposable
MariaDB fixture on `127.0.0.1:33318`, database `kreatax_bank_test`, with installed
Dolibarr source and no application bootstrap. Never point it at an installation
database. `php tests/match_bank_reconciliation_view_test.php` renders the actual
view with synthetic evidence and no database.
`php tests/match_bank_report_readonly_test.php` exercises the real controller
action gate and service with a SELECT-only adapter, including forged requests,
all mutation methods, missing storage and the original writable default.
The view suite covers fiscal tabs and retained bank views, native form
association, reset behavior, original-mode presentation, all column spans,
summary scope, failures, evidence and export. `--html bank en_US` and
`--html bank pt_PT` render the actual synthetic templates for browser review;
`--html legacy` renders the original fiscal mode. Use only these synthetic
pages for UI interaction checks, never financial writes as tests.

For a dedicated local fixture, start a disposable container, wait for its native
health check, run the test, then remove that container:

```sh
docker run -d --rm --name kreatax-bank-report-test \
  -p 127.0.0.1:33318:3306 \
  -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=kreatax_bank_test \
  --health-cmd='healthcheck.sh --connect --innodb_initialized' \
  --health-interval=2s --health-retries=30 mariadb:11.4
docker inspect --format '{{.State.Health.Status}}' kreatax-bank-report-test
php tests/match_bank_reconciliation_test.php
docker stop kreatax-bank-report-test
```

The local PHP CLI needs `mysqli` and `bcmath`. Set `KREATAX_DOLIBARR_ROOT` when
the native source is not two levels above the module root. Never reuse an
installation database or change the fixed fixture endpoint.

Version 1.28.0 deploys `match.php`, `class/KreaTaxMatchService.class.php`,
`lib/kreataxmatch.lib.php`, both `langs/*/kreataxmatch.lang` files and
`core/modules/modKreaTax.class.php` together (`bankreconciliation.php` is
unchanged), after saving their existing copies outside the webroot. It needs no
menu refresh, schema or data migration, cron change or new permission. Roll
back the same file set together.

Version 1.28.1 updates only `lib/kreataxmatch.lib.php`, `match.php` and
`core/modules/modKreaTax.class.php`. Deploy them together after saving their
existing copies outside the webroot; no module activation or menu refresh is
required. Check the four tabs and correct selection on all four operational
pages. Roll back those three files together.

Version 1.28.2 deploys those same three files and
`scripts/refresh_bank_report_menu.php`. Preview and register only the new Bank
menu in the existing KreaTax company scopes, then repeat the preview to verify
unchanged registrations. Existing Billing menus remain untouched:

```sh
php custom/kreatax/scripts/refresh_bank_report_menu.php --bank
php custom/kreatax/scripts/refresh_bank_report_menu.php --bank --apply
php custom/kreatax/scripts/refresh_bank_report_menu.php --bank
```

No schema migration, module reactivation, scheduler change or KreaBank source
deployment is needed. The saved file archive restores runtime code; to remove
the new Bank entry, remove only the newly created `kreataxbankreport_bank`
menu row IDs recorded by the helper, retaining all existing menus.

Version 1.28.3 deploys `match.php`, both `langs/*/kreataxmatch.lang` files
and `core/modules/modKreaTax.class.php` together, after saving their existing
copies outside the webroot. No module activation, menu registration, schema,
data or scheduler change is required. Roll back the same four files together.
Version 1.28.4 uses the same file set to give row controls an explicit Actions
translation; native calendar-event wording is not appropriate for these controls.
Version 1.28.5 deploys only `match.php` and
`core/modules/modKreaTax.class.php` to remove module tabs from the Bank entry.
Back up and roll back those two files together; no menu refresh, module
activation, schema, data or scheduler change is required.
Version 1.28.6 uses the same two-file deployment to start the summary open;
the existing native disclosure remains available for collapsing it.
Version 1.28.7 deploys `match.php`, `class/KreaTaxMatchService.class.php` and
`core/modules/modKreaTax.class.php` together for consultation-only access.
Back up and roll back all three files together. No schema, data, permission,
menu or scheduler change is required; existing storage is read without upgrades.

For the initial 1.27.x install, deploy `bankreconciliation.php` and
`scripts/refresh_bank_report_menu.php` as well. Register the new descriptor menu through the focused
menu-only refresh helper; never disable/reactivate the module or run activation
upgrades for this report. No schema or financial data migration, cron change or
KreaBank deployment is needed. Roll back the same file set together.
Run the preview, inspect its scope, apply once, then verify every registration
is unchanged on a second preview:

```sh
php custom/kreatax/scripts/refresh_bank_report_menu.php
php custom/kreatax/scripts/refresh_bank_report_menu.php --apply
php custom/kreatax/scripts/refresh_bank_report_menu.php
```

The CLI-only helper registers just the new descriptor menu in companies with
an existing KreaTax fiscal menu. It uses native `Menubase::create()` under an
advisory lock and transaction, preserves old menus, and rejects conflicting
new entries. It never runs module activation, permissions, schema or cron setup.
Verify report rendering, pagination and the new columns with GET requests;
never reconcile or create a live financial record to test this report.

Version 1.27.0's payment projection was checked on PHP 8.4 locally and PHP 8.1.34 in production.
Version 1.28.0 validation: the disposable MariaDB service suite passes 76
checks; the synthetic report view test passes 236 checks, including separate
routes, English/Portuguese labels and lookup failure;
`php tests/match_bank_report_navigation_test.php` passes 56 no-bootstrap native
menu and route checks. `php tests/match_bank_report_menu_test.php` passes 43
checks against native `Menubase` and a dedicated disposable menu fixture,
including idempotence, rollback, original-menu preservation and global scope.
The installed Portuguese report was checked in Chrome at desktop and narrow
sizes, including pagination, complete headings and contained horizontal scroll.
