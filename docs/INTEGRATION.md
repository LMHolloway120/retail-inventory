# Integration contracts — Modules 3, 4, 5 plug into Modules 1 & 2

Purpose: so teammates can build Suppliers & purchase orders (Module 3),
Sales & checkout (Module 4) and Dashboard & Reports (Module 5) without
guessing how Modules 1 & 2 work, and without breaking them. Based on `main`
as of Dec 3, 2026 (Lauryn's Modules 1 & 2 + Module 6 runbook).

## Shared facts — do not change these

- Users: `users.id`, `role` is `admin` or `staff`. Login state lives in
  `$_SESSION['uid']`; use `user()`, `require_user()` and `require_admin()`
  from `src/bootstrap.php`. Never write a second session check.
- Products: `products.id` is the identity, `sku` is unique. Never delete a
  product that sales or orders reference — use `active = 0` (archive only
  works at zero stock, see `public/index.php`).
- Stock audit: every quantity change must go through `adjust_stock()` in
  `src/bootstrap.php`. It locks the product row, updates the quantity and
  writes one `stock_movements` row in a single transaction. Never
  `UPDATE products SET quantity = ...` directly — that skips the audit and
  the lock.
- Images: `products.image_key` holds an S3 object key, nothing else. Format:
  `products/<product-id>/<uuid>.<ext>`. The bucket is private; Module 6
  provides the upload helper. Never store AWS keys in the repo.

## Module 3 — Suppliers & purchase orders (Tanvir)

- New tables: `suppliers`, `purchase_orders`, `purchase_order_items`.
  Add them to `database/schema.sql` (fresh installs) and as one migration
  file under `database/migrations/`, e.g. `002-suppliers-orders.sql`
  (live database). Later modules take the next numbers.
- Receiving stock from a purchase order must call `adjust_stock()` with
  reason `purchase order #<id>`, one call per product. Do not update
  quantities directly.
- Do not delete products referenced by an order; use `active = 0`.

## Module 4 — Sales & checkout (Christine)

- New tables: `sales`, `sale_items`. Minimum columns the dashboard needs:
  sale date, total, product id, quantity, price at sale time.
- Checkout must be one database transaction covering the sale rows AND the
  stock change. `adjust_stock()` owns its own transaction, so do not call it
  inside another transaction — refactor the row-lock + update + audit insert
  into a shared helper that accepts an existing transaction, or perform the
  stock update with the same locking pattern (`SELECT ... FOR UPDATE`,
  then update + audit insert) inside the checkout transaction.
- Never let stock go below zero: the same check as in `adjust_stock()`
  (resulting quantity < 0 rejects the sale).
- Never delete products referenced by a sale; use `active = 0`.

## Module 5 — Dashboard & Reports (Christine)

- Read-only over `products` and `stock_movements` for stock reports
  (low stock = `quantity <= reorder_level`; the catalog page already
  computes this).
- Sales charts need Module 4's `sales` / `sale_items` tables — agree the
  column names with Module 4 first, before building charts.
- Dashboard pages require login (`require_user()`); admin-only reports use
  `require_admin()`.

## Module 6 — what deployment, S3 and testing provide

- Deployment: `docs/EC2_DEPLOYMENT.md` (EC2, LAMP, port 8080). The live
  instance is the shared integration target — keep `main` deployable.
- S3: private bucket + IAM role, scoped to the `products/` prefix. Upload
  helper: `src/s3.php` (dependency-free SigV4 client, no AWS SDK, no keys in
  the repo); display images through presigned URLs only.
- Tests: `tests/TEST_PLAN.md` must be run against the live instance and the
  actual outcomes recorded — a row is not "passed" until it was run.

## Workflow

- Work in Lauryn's shared repo when you have access, or fork + pull request.
  Keep `main` deployable at all times; the Dec 10 internal deadline leaves
  no room for a broken `main`.
- Before opening a pull request, sync your fork with upstream `main`.
- Database changes always come as: update `database/schema.sql` +
  one migration file in `database/migrations/`, so fresh installs and the
  live database stay in sync.
