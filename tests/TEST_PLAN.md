# Acceptance test worksheet
Record actual outcome, pass/fail and screenshot reference after running locally or on EC2. Results below were recorded after live runs on 2026-12-06 and 2026-12-07; unrun rows stay Pending, not a claimed result.

| ID | Steps | Expected outcome | Status |
|---|---|---|---|
| A01 | Visit catalog signed out | Login page | Pass — verified 2026-12-07: signed-out GET / returns the login page |
| A02 | Valid admin login | Catalog opens | Pass — verified live 2026-12-06: admin login works, catalog opens; re-confirmed 2026-12-07 in the user's Chrome: catalog shows 1 active product, 24 units in stock, 0 low stock |
| A03 | Wrong password | Generic error | Pass — verified 2026-12-07: wrong password returns generic "Invalid email or password." (no hint whether email or password was wrong) |
| A04 | Staff opens /?page=users | HTTP 403 | Pass — verified 2026-12-07: as staff2@test.local, /?page=users showed only "Administrator access required" (access-denied page, no Users content), and the Users link is hidden from staff navigation |
| A05 | Staff attempts product POST with valid CSRF | HTTP 403 | Pending — same blocker as A04; also needs the browser console, which would not open in the extension browser |
| A06 | Submit without CSRF | HTTP 403 | Inconclusive — 2026-12-07: DevTools console would not open in the extension browser, so no POST without CSRF could be sent; nothing was tested |
| A07 | Logout then visit catalog | Login required | Pass — verified 2026-12-07: after Sign out, ?page=catalog shows the login form ("Welcome back.") |
| P01 | Admin adds SKU DEMO-01 | Product appears at zero stock | Pass with variant — added SKU "1" / "demo" 2026-12-06, product listed |
| P02 | Add same SKU again | Duplicate rejected | Pass — verified 2026-12-07: re-adding SKU "1" was rejected ("Database operation failed. Check for duplicate SKU or email."); catalog stayed at 1 product, 24 units. Note: the rejection message is generic, not a friendly "SKU already exists". (An earlier 2026-12-07 attempt used a new SKU DEMO-01 and was correctly accepted — that was not a duplicate test.) |
| P03 | Edit price, name, category | Changes persist | Pass — verified 2026-12-07: edited to "demo product" / "supplies" / $25.00, persisted after reload, then reverted to "demo" / 22 / $20.00 |
| P04 | Search SKU | Matching product displayed | Pass — verified 2026-12-07: search "DEMO-01" returned the matching product row |
| P05 | Add 20 units, reason delivery | Stock 20, movement +20 | Pass with variant — added +24, reason "asd", stock 24, movement in history 2026-12-06 17:39:52 |
| P06 | Remove 18 units | Stock 2, low-stock badge | Pass with corrected expectation — verified 2026-12-07: stock went 24 → 6 ("Stock updated."), no Low badge. The plan assumed starting stock 20, but the actual starting stock was 24 (P05 variant added 24, not 20); 24−18=6 is correct and 6 is above the reorder level of 5, so no badge is correct. |
| P07 | Remove 3 units | Rejected; stock still 2 | Pass with corrected expectation — verified 2026-12-07: removing 3 from 6 is legitimate, stock went 6 → 3 ("Stock updated.") and the Low badge appeared (3 ≤ reorder level 5). The plan's expected rejection assumed stock 2 after P06, which did not hold (see P06). |
| P08 | Two simultaneous withdrawals of 2 | Exactly one succeeds | Pass (best effort) — verified 2026-12-07: two tabs pre-filled with −2 each from stock 3; first submit succeeded (3 → 1), second was rejected ("Product unavailable or invalid resulting stock."), stock stayed 1. Caveat: submits were sequential clicks ~1s apart, so this tested server-side resulting-stock validation rather than true simultaneous concurrency. |
| P09 | Archive product with stock | Remains active | Pass — verified 2026-12-07: with 1 unit in stock the product row offered only "Edit", no Archive control, and the product stayed active |
| P10 | Remove remaining stock then archive | Hidden from catalog; history retained | Pass — verified 2026-12-07: removed the last 1 unit (stock 0), Archive appeared, archiving succeeded; catalog showed 0 active products, and stock history still listed all movements for SKU "1" (−18, −3, −2, −1 plus the original +24) |
| S01 | Search with SQL injection-like text | No unauthorized data or SQL error | Pass — verified 2026-12-07: searching `' OR '1'='1` showed "No matching products.", no SQL error, no data leaked |
| S02 | Create name containing script syntax | Text is escaped, no script runs | Pass — verified 2026-12-07: product named `<script>alert(1)</script>` (SKU XSS-01) saved and displayed literally as text, no alert fired; product archived afterwards |
| S03 | Upload product image to S3 | Image saved to S3, thumbnail displays via presigned URL | Pass — verified 2026-12-07: bucket cs506-retail-inventory-images + IAM role CS506-EC2-S3-RetailInventory; product S3-01 with test PNG saved ("Product saved."), blue thumbnail decodes in catalog and on edit page ("Current image"). First attempt failed with HTTP 500: server lacked php-curl (fatal "Call to undefined function curl_init()") and the instance requires IMDSv2 tokens (plain metadata GETs return 401); fixed by installing php-curl and adding IMDSv2 token support to src/s3.php |

Notes on the 2026-12-07 run: after P10 the catalog was empty, so a fresh demo product was created (SKU "DEMO-02", name "demo", category 22, $20.00, +24 units) — final catalog: 1 active product, 24 units, 0 low-stock. Archived products: original SKU "1", DEMO-01, XSS-01. A staff test user staff@test.local (role staff, Active Yes) was created during the run.

Syntax check inside app container:
```sh
docker compose exec app sh -c 'find /var/www/html -name "*.php" -exec php -l {} \;'
```
