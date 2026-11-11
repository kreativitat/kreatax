# Bank reconciliation in the fiscal matching report

The fiscal matching report retains its AT-to-invoice status and adds six
read-only columns for matched supplier invoices: bank reconciliation status,
reconciled recorded payments, recorded payments awaiting reconciliation, bank
accounts, bank operation dates and statement references.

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

Deploy `match.php`, `class/KreaTaxMatchService.class.php`,
`lib/kreataxmatch.lib.php`, both `langs/*/kreataxmatch.lang` files and
`core/modules/modKreaTax.class.php` together after saving their existing copies
outside the webroot. No schema or data migration, module reactivation, cron
change or KreaBank deployment is needed. Roll back the same file set together.
Verify report rendering, pagination and the new columns with GET requests;
never reconcile or create a live financial record to test this report.

Version 1.27.0 was checked on PHP 8.4 locally and PHP 8.1.34 in production.
The disposable MariaDB suite passes 65 checks; the synthetic report view passes
42 checks, including both accounting-column settings and lookup failure.
The installed Portuguese report was checked in Chrome at desktop and narrow
sizes, including pagination, complete headings and contained horizontal scroll.
