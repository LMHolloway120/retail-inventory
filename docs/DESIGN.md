# Final presentation evidence — Modules 1 & 2
## Analysis
Problem: manual stock records lead to discrepancies, duplicate SKUs and unauthorized changes.
Objectives: authenticated access, role separation, searchable catalog, reliable stock levels, low-stock alerts and auditable adjustments.
Scope: users, catalog and stock. Payments, supplier fulfillment, reporting and S3 uploads belong to other modules.

## Alternatives
| Option | Benefits | Costs / disadvantages |
|---|---|---|
| Spreadsheet | Fast, minimal setup | Weak concurrency and role control |
| Self-hosted PHP/MySQL | Familiar LAMP stack, SQL consistency, inexpensive prototype | Server maintenance, backups, security configuration |
| Managed serverless API/database | Less server administration, elasticity | New tools, integration complexity, usage costs |
Choice: PHP/MySQL on EC2 fits group skills and the existing deployment proposal. EC2, storage and data transfer may incur charges; exact costs depend on region and account. Docker supports repeatable development.

## Design
```mermaid
flowchart TD
 A[Browser] --> B[PHP route]
 B --> C{Session valid?}
 C -->|No| D[Login]
 C -->|Yes| E{Authorized role?}
 E -->|No| F[403]
 E -->|Yes| G[Catalog or stock]
 G --> H[(MySQL)]
```
Screen layouts: login has email/password; catalog has three inventory metrics, admin product form, search and inventory table; stock history lists user/date/SKU/delta/reason; user management has account form and role listing.

Stock pseudocode:
```
validate signed integer and reason
begin transaction
lock active product row
if missing or resulting quantity invalid: rollback
update product quantity
insert stock movement with actor
commit
```
Data relationships: users 1:N stock_movements; products 1:N stock_movements.
## Development
PHP PDO prepared statements, password_hash/password_verify, session ID rotation, role checks, CSRF tokens, server-side validation, escaped HTML. SQL constraints and transaction locking maintain integrity.
## Evaluation
Implemented features map to stated objectives; integration and live deployment require group coordination. Verify using test plan and record actual outcomes before presenting. Resources needed: PHP, MySQL, EC2, GitHub, teammates, HTTPS certificate and deployment time.
## Future work
Login throttling at reverse proxy, MFA, password reset and account lifecycle, pagination, automated integration tests, centralized logs, backup/restore exercise, S3 image integration and stock adjustment permissions with finer granularity.
