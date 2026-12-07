# EC2 deployment runbook — Module 6

Target: Andrew's CS506 EC2 instance (t3.micro, Ubuntu, public IP
`54.197.146.108`, no Elastic IP). LAMP path, no Docker: the instance has
1 GB RAM and already runs a low-memory-tuned MySQL; a Docker stack on top of
it would not fit comfortably.

Result: the Stockroom app served on port 8080 at
`http://54.197.146.108:8080`. The old site on port 80 is left untouched.

> Run the server commands over SSH from your Mac:
> `ssh -i ~/Downloads/CS506-key.pem ubuntu@54.197.146.108`
> The public IP is not elastic: if the instance is stopped and started again,
> re-check the IP in the AWS console and update the URL and ServerName below.

## 1. Security group (AWS console, one-time)

- Allow inbound TCP 8080 (the app) from anywhere — the instructor needs to
  reach it for the demo.
- Keep TCP 3306 (MySQL) closed. Keep SSH 22 restricted to your IP.

## 2. Install PHP + Apache (on the server)

Apache is already installed (currently stopped); PHP is not.

```sh
sudo apt update
sudo apt install -y apache2 php libapache2-mod-php php-mysql git
php -v   # must be 8.3 or newer
sudo systemctl enable --now apache2
```

## 3. Database + app user (on the server)

MySQL is already running with the low-memory config — do not change it, and
do not reuse the HW5 `testuser`. Create a separate least-privilege account:

```sh
APP_DB_PASSWORD="$(openssl rand -base64 24)"
echo "Save this password somewhere safe: $APP_DB_PASSWORD"
sudo mysql -e "CREATE DATABASE IF NOT EXISTS inventory CHARACTER SET utf8mb4; CREATE USER IF NOT EXISTS 'inventory'@'localhost' IDENTIFIED BY '$APP_DB_PASSWORD'; GRANT SELECT, INSERT, UPDATE, DELETE ON inventory.* TO 'inventory'@'localhost'; FLUSH PRIVILEGES;"
```

## 4. Clone the fork (on the server)

The repository is private. Create a fine-grained personal access token at
github.com/settings/tokens with read-only Contents access to
`adamchyk/retail-inventory`, then:

```sh
cd /var/www/html
sudo git clone https://<YOUR_TOKEN>@github.com/adamchyk/retail-inventory.git retail-inventory
sudo git -C /var/www/html/retail-inventory remote set-url origin https://github.com/adamchyk/retail-inventory.git
```

The second command removes the token from the stored remote URL.

## 5. Import the schema (on the server)

```sh
mysql -u inventory -p inventory < /var/www/html/retail-inventory/database/schema.sql
```

(Enter the password generated in step 3.)

## 6. Apache virtual host (on the server)

The app reads its database credentials from the process environment
(`getenv()` in `src/bootstrap.php`) — there is no `.env` loader, so the
credentials go into the virtual host with `SetEnv`. The app listens on port
8080 so the existing site on port 80 keeps working.

```sh
sudo tee /etc/apache2/sites-available/retail-inventory.conf > /dev/null <<EOF
Listen 8080
<VirtualHost *:8080>
    ServerName 54.197.146.108
    DocumentRoot /var/www/html/retail-inventory/public
    SetEnv DB_DSN "mysql:host=127.0.0.1;dbname=inventory;charset=utf8mb4"
    SetEnv DB_USER "inventory"
    SetEnv DB_PASSWORD "$APP_DB_PASSWORD"
    <Directory /var/www/html/retail-inventory/public>
        AllowOverride None
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/retail-inventory-error.log
    CustomLog \${APACHE_LOG_DIR}/retail-inventory-access.log combined
</VirtualHost>
EOF
sudo a2ensite retail-inventory
sudo apache2ctl configtest
sudo systemctl restart apache2
```

Notes:
- The heredoc above expands `$APP_DB_PASSWORD` from step 3, so run it in the
  same shell session. `\${APACHE_LOG_DIR}` stays literal on purpose.
- Restarting Apache also brings back the previous site on port 80 (it has
  been down since Dec 1) — that is expected and harmless.

## 7. Create the admin account (on the server)

```sh
cd /var/www/html/retail-inventory
NEW_USER_PASSWORD='choose-a-password-12-chars-or-more' php scripts/create_user.php aadamchyk1s@semo.edu admin
```

Use a password you will remember — it is the login for the demo. Staff
accounts are created later from the Users page in the app.

## 8. Verify (from your Mac / browser)

```sh
curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8080/   # on the server, expect 200 (login page)
```

Then open `http://54.197.146.108:8080`, log in, add product `DEMO-01`,
apply a +20 stock adjustment with reason `delivery`, and check that it
appears in Stock history. Record the actual outcome of each row in
`tests/TEST_PLAN.md` — do not mark anything passed without running it.

## Out of scope for this runbook

- TLS/HTTPS (needs a domain name and a certificate; the demo runs on plain
  HTTP on port 8080).
- Backups and monitoring (see `docs/DEPLOYMENT.md`).

## 9. S3 image upload (done 2026-12-07)

- Bucket `cs506-retail-inventory-images` (private, Block Public Access ON,
  versioning off), region us-east-1.
- IAM role `CS506-EC2-S3-RetailInventory` (trusted entity EC2, scoped inline
  policy: Put/Get/Delete on `products/*`, ListBucket on the bucket only),
  attached to this instance. No keys in the repo; the app reads credentials
  from the instance metadata service.
- The instance requires IMDSv2 (plain metadata GETs return 401), so
  `src/s3.php` fetches a session token first (see `s3_imds_token()`).
- The app needs the PHP cURL extension — it was missing on this server and
  the first upload test failed with HTTP 500 (`Call to undefined function
  curl_init()`). Install it if it is absent:
  `sudo apt install -y php-curl && sudo systemctl restart apache2`
- Configure the bucket in the virtual host (added 2026-12-07):

```sh
sudo sed -i '/SetEnv DB_PASSWORD/a\    SetEnv S3_BUCKET "cs506-retail-inventory-images"\n    SetEnv S3_REGION "us-east-1"' /etc/apache2/sites-available/retail-inventory.conf
sudo apache2ctl configtest
sudo systemctl restart apache2
```

- Verified end to end 2026-12-07: product S3-01 with a test PNG saved
  ("Product saved."), thumbnail displays in the catalog and on the edit
  page via a presigned URL. See `tests/TEST_PLAN.md` row S03.
