# FCC ERP (web)

Laravel 13 + MySQL rewrite of the FCC desktop ERP. Built module by module, following
`FCC_ERP_Laravel_Plan_Masters_and_Sales.pdf`: foundation, then **Masters**, then **App Engg & Contracts** (S1-S8).

## What is in place

| Area | Contents |
|---|---|
| Foundation | Login (username + password, hashed), unit chosen at login, login throttling, roles and permissions (spatie/laravel-permission), permission-filtered sidebar menu, activity log of changes (spatie/laravel-activitylog), document numbering with row locking |
| Core module (Masters) | Customer master with contacts, one screen for all simple lookup lists (currency, payment terms, contract-review lookups ...), users, roles |
| Sales module (App Engg & Contracts) | Built to **CR Rev 4.4** chapter 2. **Pre-order:** Quote Customer (code L1-0001, contacts), Quote Register (General / Product / Revision tabs, save as draft, number Q+YY+5 digits, payment terms, series qty), Order Acknowledgement (creates the work order YY+4 digits+WO type, LOI/PO with PO history, OA issue, print). **Project management:** Work Orders status, Contract Review (New / View / Modify lists; tabs General, Revision control, Technical req-1, Legal, CDD, Commercial & shipping; serial numbers by grid or Excel sheet BOM/SPARE from row 8; section ticks; draft -> CR complete -> approval / rework -> amend), CR Approval. Settings: `Modules/Sales/config/sales.php` |
| Import | `fcc:import-customers`, `fcc:import-lookup` for data exported from the old SQL Server ERP |

## First-time setup

1. **MySQL 8.4** (installed under `C:\Program Files\MySQL\MySQL Server 8.4`): run *MySQL Configurator* once to create the service and root password. Then in the MySQL client:
   ```sql
   CREATE DATABASE fcc_erp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'fcc_erp'@'localhost' IDENTIFIED BY '<choose a password>';
   GRANT ALL ON fcc_erp.* TO 'fcc_erp'@'localhost';
   ```
2. Put that password in `.env` (`DB_PASSWORD=`), and set the real unit names (`FCC_UNIT_1_NAME`, `FCC_UNIT_2_NAME`).
3. Create the tables and the first administrator:
   ```
   php artisan migrate
   php artisan db:seed
   php artisan fcc:create-admin <username> --name="<full name>"
   ```
4. Start: `php artisan serve`, open http://localhost:8000.

## Demo data (development PC only)

`php artisan db:seed --class=DemoSalesSeeder` loads sample lookups, three `DEMO` customers (codes 9001-9003), quotes, work orders, a released contract review and an OA so every screen can be tried. Remove it with `php artisan migrate:fresh --seed` (this empties the whole database) before importing real data.

## Loading data from the old ERP

Export each table from SQL Server **with column names in the first row** (SSMS: *Save Results As* CSV with headers, or `sqlcmd ... -s"," -W`). Then:

```
php artisan fcc:import-customers customermaster.csv --dry-run   # check first
php artisan fcc:import-customers customermaster.csv
php artisan fcc:import-lookup croe_design_std CROEDesignStdMaster.csv --id=Sno --name=Description
php artisan fcc:import-lookup currency CurrencyMaster.csv --id=Sno --name=CurrencyType --meta=code:Code --meta=sales_rate:sales
```

Column names in the examples are illustrative; use the real names from the export. Imports can be run again: existing rows are updated, not duplicated. Lookup values keep their old numeric ids because old work orders and contract reviews store those numbers.

## Project layout

```
app/Support/            NumberingService, UnitContext, Menu, CsvReader, ModuleServiceProvider
Modules/<Name>/         one folder per ERP module
    Providers/          module service provider (registered in bootstrap/providers.php)
    config/menu.php     sidebar items + required permission
    config/permissions.php
    database/migrations
    Livewire/  Models/  Services/  Console/  Http/
    resources/views     view namespace = module key (core::, sales::)
    routes/web.php      loaded inside web + auth middleware
```

Adding a permission: add it to the module's `config/permissions.php`, then `php artisan db:seed --class=PermissionSeeder`. Give it to roles on the **Roles** screen.

## Rules for new code

- No SQL built by joining text with values: use Eloquent / query builder bindings.
- Money and quantities: `decimal` columns, never `float`.
- Document numbers only through `NumberingService`, inside the save transaction.
- Validate lengths against the column size and show an error; never cut text silently.
- Every screen checks its permission in the route **and** in the Livewire component.

## Tests

`php artisan test` (runs on in-memory SQLite; no MySQL needed).
