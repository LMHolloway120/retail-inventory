-- Apply once to an existing inventory database; schema.sql includes the same tables for new installs.
CREATE TABLE IF NOT EXISTS sales (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 request_key CHAR(64) NOT NULL UNIQUE,
 total DECIMAL(14,2) NOT NULL CHECK(total >= 0),
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id),
 INDEX sales_created_at (created_at)
);
CREATE TABLE IF NOT EXISTS sale_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 sale_id BIGINT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 sku VARCHAR(64) NOT NULL,
 product_name VARCHAR(150) NOT NULL,
 quantity INT NOT NULL CHECK(quantity > 0),
 unit_price DECIMAL(10,2) NOT NULL CHECK(unit_price >= 0),
 line_total DECIMAL(14,2) NOT NULL CHECK(line_total >= 0),
 FOREIGN KEY(sale_id) REFERENCES sales(id),
 FOREIGN KEY(product_id) REFERENCES products(id),
 UNIQUE KEY sale_product (sale_id,product_id)
);
