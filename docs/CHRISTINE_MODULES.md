# Christine - Modules 4 and 5

## Starting point and attribution
Built on the team's downloaded retail-inventory-main archive containing Lauryn Holloway's authentication, catalog and stock modules. Those modules are retained. This branch adds Sales & Checkout and Dashboard & Reports; it does not claim the original modules as Christine's contribution.

## Run and migrate
Use the original README instructions for configuring passwords and creating an administrator. New Docker databases load schema.sql followed by 02-sales.sql automatically. For a previously initialized database, import database/02-sales.sql with a migration-capable database identity before opening checkout or reports. Do not delete the existing database volume to migrate. LAMP installs must import both SQL files in order. The original README's single-schema import is insufficient for these new modules.

PHP 8.3+ and MySQL 8 are required. No remote chart scripts, package manager or card gateway is needed. Open Checkout, Sales and (as administrator) Reports using the navigation.

## Files contributed
- database/02-sales.sql: new sales and item tables; no changes to existing table definitions.
- src/sales.php: validation, integer-cent arithmetic, transactional checkout and report queries.
- src/sales_views.php: checkout, receipts/history and dashboard.
- public/checkout.js: estimated total; server independently recalculates all prices.
- public/index.php: small integration hooks, navigation and report authorization.
- compose.yaml: loads the new schema on new database initialization.
- public/style.css: additional module styling.
- tests/sales_unit.php, tests/SALES_REPORTS_TEST_PLAN.md: validation and integration checks.

## Requirements and design
Staff record a sale and view their own latest sales and receipts. Administrators additionally view all sales and reports. Checkout requires at least one product, a positive whole-number quantity and sufficient active stock. Each sale stores the historical SKU, name and price so later catalog edits cannot rewrite receipts. Sales revenue is the sum of completed sale totals, before tax. No tax, discounts, refunds or payment processing is implemented.

Checkout pseudocode:
1. Authenticate user, verify CSRF and session-issued request key.
2. Validate selected product identifiers and quantities; sort by identifier.
3. Begin transaction; insert unique request key and sale header.
4. Lock each active product, check stock, calculate line total from stored price.
5. Insert sale item, reduce stock, record negative stock movement.
6. Save total and commit; any error rolls back every change.
7. On repeated successful request, return existing receipt without reducing stock again.

Dashboard pseudocode: authorize administrator; validate inclusive date range; query summary, daily revenue, top products and current low stock in one consistent transaction; fill missing days with zero; render chart, meters and accessible data tables.

Database: sales.user_id references users.id. sale_items.sale_id references sales.id and sale_items.product_id references products.id. Sale IDs are BIGINT; quantities are integers and prices/totals are DECIMAL. The sales timestamp index supports date filtering. Both sales and inventory use the same database transaction. The original transaction-owning adjust_stock() is deliberately not called inside checkout.

## Alternatives and decisions
Manual spreadsheet reports require repeated reconciliation. A custom SQL dashboard integrates with the existing application but requires testing and maintenance. A separate reporting platform would add setup and access configuration. This implementation uses SQL aggregation with server-rendered SVG and HTML meters, providing charts without an external dependency or CSP change. The group should supply actual hosting costs; none have been measured here.

## Security
Existing session authentication and CSRF checks protect checkout. Reports require admin access; staff receipts are restricted by user_id in SQL. Prepared statements protect database queries and escaped output protects HTML. Client totals are advisory only. A unique request key prevents accidental duplicate processing. Product locks prevent overselling. No credentials or payment details are added. Cloud configuration remains Andrew's responsibility and has not been changed or verified by this work.

## Demo sequence and evidence
Create two products and stock them using the existing catalog. Complete a multi-product sale, show the receipt, reduced product stock and linked stock movements. Open Reports as administrator and show updated totals, daily chart, top products and low stock. Demonstrate an invalid quantity and a date range without sales. Save actual results in the test plan and capture screenshots according to the instructor's Canvas-profile requirement; do not fabricate profile screenshots or test results.

## Evaluation and limitations
Implementation is prepared locally; runtime/database and browser verification must be recorded separately. Daily reporting uses the MySQL session time zone. Revenue includes all recorded sales; no void/refund statuses exist. Current low stock is not a historical stock report. Checkout currently lists all in-stock products and is intended for a small catalog. PHP's input-variable limit may require pagination for a large catalog. Stored data and screenshots must remain synthetic for class demos.

Future work: pagination/search in checkout, refunds with compensating stock movements, tax rules, CSV export, category filters and performance measurements. These are proposals, not implemented features.
