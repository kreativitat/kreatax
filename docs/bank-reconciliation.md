# Separate fiscal and bank reconciliation report

The original `match.php` fiscal matching report retains its columns, title and
three-tab navigation. The separate `bankreconciliation.php` page is available
from KreaTax's “Fiscal and bank reconciliation report” entry under Billing /
Supplier invoices (pt_PT: “Relatório fiscal e bancário”). It adds six read-only
columns to the fiscal report for matched supplier invoices: bank reconciliation status,
reconciled recorded payments, recorded payments awaiting reconciliation, bank
accounts, bank operation dates and statement references.

Both entry points share the existing fiscal controller, matcher and action
handlers. Only the separate server entry point defines
`KREATAX_BANK_RECONCILIATION_REPORT`; no GET/POST parameter can enable bank
columns on `match.php`. The separate report requires bank and supplier read
permissions before any action. Its filters, paging, sorting and authorized
inline fiscal updates retain the separate route on every redirect.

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
filters, list classes and badges. The native `classforhorizontalscrolloftabs`
page layout and scoped column widths preserve readable identifiers and manual
actions inside the horizontally scrollable table while retaining the left menu.
Bank evidence loads after pagination and does not alter fiscal matching,
manual approvals, filtering or sorting.

## Validation and deployment

`php tests/match_bank_reconciliation_test.php` uses only the dedicated disposable
MariaDB fixture on `127.0.0.1:33318`, database `kreatax_bank_test`, with installed
Dolibarr source and no application bootstrap. Never point it at an installation
database. `php tests/match_bank_reconciliation_view_test.php` renders the actual
view with synthetic evidence and no database.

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

Deploy `bankreconciliation.php`, `match.php`, `class/KreaTaxMatchService.class.php`,
`lib/kreataxmatch.lib.php`, both `langs/*/kreataxmatch.lang` files and
`core/modules/modKreaTax.class.php`, plus `scripts/refresh_bank_report_menu.php`,
together after saving their existing copies
outside the webroot. Register the new descriptor menu through the focused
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
The disposable MariaDB suite passes 65 checks; version 1.27.1's synthetic
report view passes 116 checks, including separate routes, both accounting-column
settings, English/Portuguese labels and lookup failure.
`php tests/match_bank_report_navigation_test.php` passes 46 no-bootstrap native
menu and route checks. `php tests/match_bank_report_menu_test.php` passes 43
checks against native `Menubase` and a dedicated disposable menu fixture,
including idempotence, rollback, original-menu preservation and global scope.
The installed Portuguese report was checked in Chrome at desktop and narrow
sizes, including pagination, complete headings and contained horizontal scroll.
