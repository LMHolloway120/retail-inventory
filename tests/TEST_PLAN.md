# Acceptance test worksheet
Record actual outcome, pass/fail and screenshot reference after running locally or on EC2. Status below is pending, not a claimed result.

| ID | Steps | Expected outcome | Status |
|---|---|---|---|
| A01 | Visit catalog signed out | Login page | Pending |
| A02 | Valid admin login | Catalog opens | Pending |
| A03 | Wrong password | Generic error | Pending |
| A04 | Staff opens /?page=users | HTTP 403 | Pending |
| A05 | Staff attempts product POST with valid CSRF | HTTP 403 | Pending |
| A06 | Submit without CSRF | HTTP 403 | Pending |
| A07 | Logout then visit catalog | Login required | Pending |
| P01 | Admin adds SKU DEMO-01 | Product appears at zero stock | Pending |
| P02 | Add same SKU again | Duplicate rejected | Pending |
| P03 | Edit price, name, category | Changes persist | Pending |
| P04 | Search SKU | Matching product displayed | Pending |
| P05 | Add 20 units, reason delivery | Stock 20, movement +20 | Pending |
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
