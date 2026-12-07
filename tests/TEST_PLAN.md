# Acceptance test worksheet
Record actual outcome, pass/fail and screenshot reference after running locally or on EC2. Results below were recorded after live runs on 2026-12-06 and 2026-12-07; unrun rows stay Pending, not a claimed result.

| ID | Steps | Expected outcome | Status |
|---|---|---|---|
| A01 | Visit catalog signed out | Login page | Pass — verified 2026-12-07: signed-out GET / returns the login page |
| A02 | Valid admin login | Catalog opens | Pass — verified live 2026-12-06: admin login works, catalog opens; re-confirmed 2026-12-07 in the user's Chrome: catalog shows 1 active product, 24 units in stock, 0 low stock |
| A03 | Wrong password | Generic error | Pass — verified 2026-12-07: wrong password returns generic "Invalid email or password." (no hint whether email or password was wrong) |
| A04 | Staff opens /?page=users | HTTP 403 | Pending |
| A05 | Staff attempts product POST with valid CSRF | HTTP 403 | Pending |
| A06 | Submit without CSRF | HTTP 403 | Pending |
| A07 | Logout then visit catalog | Login required | Pass — verified 2026-12-07: after Sign out, ?page=catalog shows the login form ("Welcome back.") |
| P01 | Admin adds SKU DEMO-01 | Product appears at zero stock | Pass with variant — added SKU "1" / "demo" 2026-12-06, product listed |
| P02 | Add same SKU again | Duplicate rejected | Pending — 2026-12-07 attempt added a NEW SKU (DEMO-01; the original product's SKU is "1"), so no duplicate was actually tested. The schema has sku UNIQUE and the code catches the duplicate error — likely fine. Re-run with SKU "1" to confirm. |
| P03 | Edit price, name, category | Changes persist | Pending |
| P04 | Search SKU | Matching product displayed | Pass — verified 2026-12-07: search "DEMO-01" returned the matching product row |
| P05 | Add 20 units, reason delivery | Stock 20, movement +20 | Pass with variant — added +24, reason "asd", stock 24, movement in history 2026-12-06 17:39:52 |
| P06 | Remove 18 units | Stock 2, low-stock badge | Pending |
| P07 | Remove 3 units | Rejected; stock still 2 | Pending |
| P08 | Two simultaneous withdrawals of 2 | Exactly one succeeds | Pending |
| P09 | Archive product with stock | Remains active | Pending |
| P10 | Remove remaining stock then archive | Hidden from catalog; history retained | Pending |
| S01 | Search with SQL injection-like text | No unauthorized data or SQL error | Pending |
| S02 | Create name containing script syntax | Text is escaped, no script runs | Pending |

Syntax check inside app container:
```sh
docker compose exec app sh -c 'find /var/www/html -name "*.php" -exec php -l {} \;'
```
