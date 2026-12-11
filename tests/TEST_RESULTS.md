# Local validation — Sales & Checkout and Dashboard & Reports

Tested in the local Docker application with the Ceramic Mug (MUG-001).

| Check | Observed result |
|---|---|
| Checkout and receipt | Receipt #1 recorded two mugs at $8.50 each, totaling $17.00. |
| Inventory integration | Stock history recorded five opening units and a deduction of two for Sale #1. Three units remained, matching the reorder threshold. |
| Reporting | December 5 showed one completed sale, $17.00 in revenue, two mugs sold and one low-stock product. |
| Quantity validation | The browser blocked four units when three were available. Sales history still showed only Sale #1. |
| Empty reporting period | The December 4 report initially failed on an empty product ranking. After the fix, it displayed zero sales, $0.00 revenue and one current low-stock product. |
| PHP unit checks | Running `php tests/sales_unit.php` inside the app container printed `15 checks passed.` |

These observations cover the local demo. Concurrent checkouts, server-side rollback under contention, and deployment to the group's cloud instance remain unverified.

