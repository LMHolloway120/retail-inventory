# Modules 4 and 5 - test evidence

Observed in the local Docker application: Receipt #1 recorded two Ceramic Mugs at $8.50 each. Stock history showed 5 opening units and a deduction of 2 for that receipt. The December 5 dashboard showed $17.00, one sale and three mugs remaining at the reorder level. The browser blocked a request for four mugs and sales history still showed only receipt #1. The December 4 empty report initially failed when ranking an empty product list. After the fix it showed zero revenue, zero sales and one current low-stock product. Automated and concurrency checks remain unverified.

Run validation tests using `php tests/sales_unit.php`. For Docker, the image excludes the tests directory. From the project root run `docker compose exec app mkdir -p /var/www/html/tests`, `docker compose cp ./tests/sales_unit.php app:/var/www/html/tests/sales_unit.php`, then `docker compose exec app php tests/sales_unit.php`.
Run lint: `find public src scripts tests -name '*.php' -exec php -l {} \;` inside the Linux container.

Use a disposable test database with synthetic accounts/products. Tests that change stock should not run against a shared demo database without coordination.

| Case | Steps | Expected | Actual |
|---|---|---|---|
| Exact totals | Sell 3 units at $0.10 and 1 at $0.20 | Receipt and dashboard increase by $0.50; stock decreases 3 and 1 | Pending |
| Atomic rollback | Submit two products, second with insufficient stock | No new sale/items/movements; neither stock changes | Pending |
| Input validation | Submit empty, negative, fractional and oversized quantities | Rejected; database unchanged | Pending |
| Price tampering | Modify data-price or browser estimate | Saved price always equals current database price | Pending |
| Duplicate submission | Replay a successful POST with same request key | Same receipt; no second stock deduction | Pending |
| Concurrent last unit | Two sessions buy the final unit simultaneously | Exactly one succeeds; stock never negative | Pending |
| CSRF | Submit without a valid CSRF token | 403; no sale | Pending |
| Anonymous user | Open checkout, reports and receipts signed out | Login; no report disclosure | Pending |
| Staff restriction | As staff open reports or another cashier's receipt | Reports forbidden; other receipt unavailable | Pending |
| Historical snapshot | Sell product then edit its price/name and archive after stock reaches zero | Old receipt retains original price/name; revenue unchanged | Pending |
| Inclusive date | Filter a day containing sales at beginning/end of day | Both included; next day's sales excluded | Pending |
| Empty range | Select date range without sales | Zero revenue/count, flat chart, no top products | Pending |
| Low stock | Reduce quantity to exactly reorder level | Listed as low stock | Pending |
| Date errors | Reverse dates, impossible date, more than 367 inclusive days | Validation message; no query with invalid range | Pending |
| Chart reconciliation | Compare daily totals, receipt sum, summary and SQL | All agree for same date range | Pending |
| Fresh / existing setup | New DB initialization; existing DB migration | Tables created without removing users/products | Pending |
| Browser | Change quantities; disable JS; narrow viewport | Estimate updates with JS; server checkout still works without JS; tables scroll | Pending |
