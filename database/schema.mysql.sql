CREATE TABLE IF NOT EXISTS products (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  category VARCHAR(60) NOT NULL,
  description TEXT NOT NULL,
  price_cents INT UNSIGNED NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  is_combo TINYINT(1) NOT NULL DEFAULT 0,
  stock_quantity INT UNSIGNED NULL DEFAULT NULL,
  stock_alert_threshold INT UNSIGNED NOT NULL DEFAULT 5,
  image_url VARCHAR(1000) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_products_public_menu (active, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_components (
  combo_product_id INT UNSIGNED NOT NULL,
  component_product_id INT UNSIGNED NOT NULL,
  quantity SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (combo_product_id, component_product_id),
  KEY idx_product_components_component (component_product_id),
  CONSTRAINT fk_product_components_combo FOREIGN KEY (combo_product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_product_components_component FOREIGN KEY (component_product_id) REFERENCES products (id) ON DELETE RESTRICT,
  CONSTRAINT chk_product_components_quantity CHECK (quantity > 0),
  CONSTRAINT chk_product_components_not_self CHECK (combo_product_id <> component_product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(32) NOT NULL,
  address TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  consent_given TINYINT(1) NOT NULL DEFAULT 0,
  consented_at DATETIME NULL,
  privacy_policy_version VARCHAR(20) NOT NULL DEFAULT '1.0',
  data_retention_until DATETIME NULL,
  email VARCHAR(254) NULL,
  password_hash VARCHAR(255) NULL,
  session_version INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customers_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(32) NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  fulfillment VARCHAR(20) NOT NULL,
  address TEXT NULL,
  notes VARCHAR(240) NULL,
  total_cents INT UNSIGNED NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'Recebido',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  delivery_fee_cents INT UNSIGNED NOT NULL DEFAULT 0,
  canceled_at DATETIME NULL,
  cancellation_reason VARCHAR(40) NULL,
  cancelled_by VARCHAR(20) NULL,
  cancel_token VARCHAR(128) NOT NULL DEFAULT '',
  printed_at DATETIME NULL,
  archived_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_code (code),
  KEY idx_orders_status_created (status, created_at),
  KEY idx_orders_customer (customer_id),
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS delivery_users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(254) NOT NULL,
  username VARCHAR(40) NOT NULL,
  name VARCHAR(80) NOT NULL,
  avatar_data MEDIUMTEXT NULL,
  password_hash VARCHAR(255) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  session_version INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_delivery_users_email (email),
  UNIQUE KEY uq_delivery_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  product_name VARCHAR(120) NOT NULL,
  quantity SMALLINT UNSIGNED NOT NULL,
  unit_price_cents INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_order_items_product_order (product_id, order_id),
  KEY idx_order_items_order (order_id),
  CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_stock_deductions (
  order_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  restored_at DATETIME NULL,
  PRIMARY KEY (order_id, product_id),
  KEY idx_order_stock_deductions_product (product_id, restored_at),
  CONSTRAINT fk_order_stock_deductions_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_order_stock_deductions_product FOREIGN KEY (product_id) REFERENCES products (id),
  CONSTRAINT chk_order_stock_deductions_quantity CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  product_name VARCHAR(120) NOT NULL,
  movement_type VARCHAR(24) NOT NULL,
  quantity_delta INT NULL,
  quantity_before INT UNSIGNED NULL,
  quantity_after INT UNSIGNED NULL,
  reason VARCHAR(120) NOT NULL,
  order_code VARCHAR(32) NULL,
  actor_name VARCHAR(80) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_stock_movements_product_created (product_id, id),
  CONSTRAINT fk_stock_movements_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id INT UNSIGNED NOT NULL,
  method VARCHAR(24) NOT NULL,
  pay_on_delivery TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(40) NOT NULL DEFAULT 'Aguardando',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  provider VARCHAR(40) NOT NULL DEFAULT '',
  provider_payment_id VARCHAR(120) NOT NULL DEFAULT '',
  provider_checkout_url VARCHAR(1000) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uq_payments_order (order_id),
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS store_settings (
  id TINYINT UNSIGNED NOT NULL,
  store_name VARCHAR(80) NOT NULL,
  tagline VARCHAR(120) NOT NULL DEFAULT '',
  logo_url VARCHAR(1000) NOT NULL DEFAULT '',
  phone VARCHAR(32) NOT NULL DEFAULT '',
  whatsapp_phone VARCHAR(32) NOT NULL DEFAULT '+55 33 99804-5336',
  opening_hours VARCHAR(120) NOT NULL DEFAULT '',
  opening_schedule TEXT NULL,
  is_open TINYINT(1) NOT NULL DEFAULT 1,
  printer_paper_width_mm TINYINT UNSIGNED NOT NULL DEFAULT 80,
  printer_auto_print TINYINT(1) NOT NULL DEFAULT 1,
  delivery_enabled TINYINT(1) NOT NULL DEFAULT 1,
  pickup_enabled TINYINT(1) NOT NULL DEFAULT 1,
  delivery_fee_cents INT UNSIGNED NOT NULL DEFAULT 0,
  minimum_order_cents INT UNSIGNED NOT NULL DEFAULT 0,
  pix_enabled TINYINT(1) NOT NULL DEFAULT 1,
  pix_key VARCHAR(77) NOT NULL DEFAULT '',
  pix_receiver_name VARCHAR(25) NOT NULL DEFAULT 'AD LANCHES',
  pix_merchant_city VARCHAR(15) NOT NULL DEFAULT 'BRASIL',
  card_enabled TINYINT(1) NOT NULL DEFAULT 1,
  cash_enabled TINYINT(1) NOT NULL DEFAULT 1,
  pay_on_delivery_enabled TINYINT(1) NOT NULL DEFAULT 1,
  payment_provider VARCHAR(40) NOT NULL DEFAULT 'none',
  payment_sandbox TINYINT(1) NOT NULL DEFAULT 1,
  customer_data_retention_days SMALLINT UNSIGNED NOT NULL DEFAULT 365,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(254) NOT NULL,
  username VARCHAR(40) NULL,
  name VARCHAR(80) NOT NULL DEFAULT 'Administrador',
  avatar_data MEDIUMTEXT NULL,
  password_hash VARCHAR(255) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  approval_status VARCHAR(20) NOT NULL DEFAULT 'approved',
  admin_role VARCHAR(20) NOT NULL DEFAULT 'staff',
  staff_role VARCHAR(24) NOT NULL DEFAULT 'attendant',
  can_manage_orders TINYINT(1) NOT NULL DEFAULT 0,
  can_manage_products TINYINT(1) NOT NULL DEFAULT 0,
  can_manage_delivery TINYINT(1) NOT NULL DEFAULT 0,
  totp_secret VARCHAR(64) NOT NULL DEFAULT '',
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  session_version INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admin_users_email (email),
  UNIQUE KEY uq_admin_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_setup_state (
  id TINYINT UNSIGNED NOT NULL,
  completed_at DATETIME NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_deliveries (
  order_id INT UNSIGNED NOT NULL,
  delivery_user_id INT UNSIGNED NOT NULL,
  assigned_by INT UNSIGNED NOT NULL,
  assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (order_id),
  KEY idx_order_deliveries_driver (delivery_user_id, order_id),
  CONSTRAINT fk_order_deliveries_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_order_deliveries_driver FOREIGN KEY (delivery_user_id) REFERENCES delivery_users (id),
  CONSTRAINT fk_order_deliveries_admin FOREIGN KEY (assigned_by) REFERENCES admin_users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_invites (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_hash CHAR(64) NOT NULL,
  account_type VARCHAR(16) NOT NULL,
  email VARCHAR(254) NOT NULL,
  invited_by INT UNSIGNED NOT NULL,
  expires_at BIGINT UNSIGNED NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_account_invites_token (token_hash),
  KEY idx_account_invites_expiry (expires_at),
  CONSTRAINT fk_account_invites_admin FOREIGN KEY (invited_by) REFERENCES admin_users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_type VARCHAR(16) NOT NULL,
  account_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at BIGINT UNSIGNED NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_password_reset_tokens_hash (token_hash),
  KEY idx_password_reset_account (account_type, account_id, used_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id INT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  details TEXT NOT NULL,
  ip_address VARCHAR(45) NOT NULL DEFAULT '',
  user_agent VARCHAR(300) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(254) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  successful TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_login_attempts_email_ip_time (email, ip_address, created_at),
  KEY idx_login_attempts_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email_key CHAR(64) NOT NULL,
  client_key CHAR(64) NOT NULL,
  successful TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_customer_login_email_ip_time (email_key, client_key, created_at),
  KEY idx_customer_login_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider_payment_id VARCHAR(120) NULL,
  order_code VARCHAR(32) NULL,
  status VARCHAR(40) NOT NULL,
  payload LONGTEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_payment_events_provider (provider_payment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_rate_limits (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  endpoint VARCHAR(80) NOT NULL,
  client_key CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_api_rate_limits_window (endpoint, client_key, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS whatsapp_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider VARCHAR(40) NOT NULL DEFAULT '',
  external_id VARCHAR(200) NOT NULL DEFAULT '',
  sender_phone VARCHAR(40) NOT NULL DEFAULT '',
  sender_name VARCHAR(120) NOT NULL DEFAULT '',
  message_text TEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'pending',
  payload LONGTEXT NOT NULL,
  printed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_whatsapp_events_created (created_at),
  KEY idx_whatsapp_events_external (provider, external_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cancellations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id INT UNSIGNED NOT NULL,
  reason VARCHAR(40) NOT NULL,
  details VARCHAR(240) NOT NULL DEFAULT '',
  cancelled_by VARCHAR(20) NOT NULL,
  ip_address VARCHAR(45) NOT NULL DEFAULT '',
  user_agent VARCHAR(300) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cancellations_order (order_id),
  CONSTRAINT fk_cancellations_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
