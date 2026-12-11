# Stockroom — Cloud Retail Inventory
CS506 group final project 
| Modules 1 & 2 | Lauryn Holloway
| Modules 3 |Tanvir Ahmed
| Modules 4 & 5 |Christine Stefanski 
|Modules 6 |Andrew Adamchyk



A PHP/MySQL application for a small retailer. This repository implements authentication, user roles, product catalog and stock tracking. Supplier orders, checkout, reports and S3 image upload are integration points for teammates, not completed features.

## Quick start (Docker Desktop or Docker Engine with Compose)
1. Copy .env.example to .env and replace both passwords with different strong secrets.
2. Run `docker compose up -d --build`.
3. Create the first admin interactively:
   ```sh
   docker compose exec app bash
   read -rs -p "Admin password: " NEW_USER_PASSWORD; echo
   export NEW_USER_PASSWORD
   php scripts/create_user.php admin@example.com admin
   unset NEW_USER_PASSWORD
   exit
   ```
4. Open http://localhost:8080 and log in. Create a staff account from Users.
5. Add a product, then apply a positive stock adjustment with a reason.

For Windows, use the exact commands above inside the container's Bash shell.
No default login or production secrets are included.

## Without Docker (LAMP)
Create a MySQL database named inventory and a least-privileged runtime user. Import database/schema.sql as a migration account. Supply DB_DSN, DB_USER, DB_PASSWORD through the PHP runtime environment. Use PHP 8.3+ with PDO MySQL. Set Apache DocumentRoot to public/ (never expose the repo root). Run the CLI account setup script with the same environment.

## Role matrix
| Operation | Admin | Staff |
|---|---|---|
| Login/logout, search catalog, view stock history | Yes | Yes |
| Receive or remove stock with reason | Yes | Yes |
| Create/edit/archive products | Yes | No |
| Create and view users | Yes | No |

## Team integration
- User identity: users.id, role: admin/staff; use require_user() and require_admin() from src/bootstrap.php.
- Product identity: products.id; SKU is unique. Do not delete products referenced by sales or orders.
- Stock adjustments: adjust_stock(PDO, product ID, user ID, signed delta, reason). It locks the row and atomically updates stock and inserts an audit record.
- Checkout and purchase orders need their own transaction covering order records and inventory changes; refactor stock logic to share the same transaction rather than calling the current transaction-owning function inside another transaction.
- S3: products.image_key is reserved for an object key. Teammate should use a private bucket and scoped instance role; never store AWS credentials in this repo.
- Dashboard: read products and stock_movements; sales charts depend on teammate's sales tables.

See docs/DESIGN.md, docs/DEPLOYMENT.md, tests/TEST_PLAN.md for presentation evidence and validation steps.

## GitHub
This archive contains an initialized local Git repository. Extract it, open a terminal in retail-inventory, create an empty private repository on GitHub, then:
```sh
git remote add origin https://github.com/YOUR-USERNAME/retail-inventory.git
git push -u origin main
```
Invite teammates through repository settings. Keep .env untracked.
