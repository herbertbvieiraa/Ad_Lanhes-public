PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS products (
  id INTEGER PRIMARY KEY,
  name TEXT NOT NULL,
  category TEXT NOT NULL,
  description TEXT NOT NULL,
  price_cents INTEGER NOT NULL CHECK(price_cents >= 0),
  active INTEGER NOT NULL DEFAULT 1,
  is_combo INTEGER NOT NULL DEFAULT 0,
  stock_quantity INTEGER CHECK(stock_quantity IS NULL OR stock_quantity >= 0),
  stock_alert_threshold INTEGER NOT NULL DEFAULT 5 CHECK(stock_alert_threshold >= 0 AND stock_alert_threshold <= 1000000),
  image_url TEXT NOT NULL DEFAULT '',
  sort_order INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS product_components (
  combo_product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
  component_product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
  quantity INTEGER NOT NULL CHECK(quantity > 0),
  PRIMARY KEY (combo_product_id, component_product_id),
  CHECK(combo_product_id <> component_product_id)
);

CREATE TABLE IF NOT EXISTS customers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  phone TEXT NOT NULL,
  address TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  consent_given INTEGER NOT NULL DEFAULT 0,
  consented_at TEXT,
  privacy_policy_version TEXT NOT NULL DEFAULT '1.0',
  data_retention_until TEXT,
  email VARCHAR(254),
  password_hash VARCHAR(255),
  session_version INTEGER NOT NULL DEFAULT 0
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_customers_email ON customers(email);

CREATE TABLE IF NOT EXISTS orders (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  code TEXT UNIQUE NOT NULL,
  customer_id INTEGER NOT NULL REFERENCES customers(id),
  fulfillment TEXT NOT NULL CHECK(fulfillment IN ('delivery','pickup')),
  address TEXT,
  notes TEXT,
  total_cents INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'Recebido',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  delivery_fee_cents INTEGER NOT NULL DEFAULT 0,
  canceled_at TEXT,
  cancellation_reason TEXT,
  cancelled_by TEXT CHECK(cancelled_by IN ('customer','store','system')),
  cancel_token TEXT,
  printed_at TEXT,
  archived_at TEXT
);

CREATE TABLE IF NOT EXISTS delivery_users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL UNIQUE,
  username TEXT NOT NULL COLLATE NOCASE UNIQUE,
  name TEXT NOT NULL,
  avatar_data TEXT NOT NULL DEFAULT '',
  password_hash TEXT NOT NULL,
  active INTEGER NOT NULL DEFAULT 1,
  session_version INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS order_deliveries (
  order_id INTEGER PRIMARY KEY REFERENCES orders(id) ON DELETE CASCADE,
  delivery_user_id INTEGER NOT NULL REFERENCES delivery_users(id),
  assigned_by INTEGER NOT NULL REFERENCES admin_users(id),
  assigned_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS order_items (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  product_id INTEGER NOT NULL REFERENCES products(id),
  product_name TEXT NOT NULL,
  quantity INTEGER NOT NULL CHECK(quantity > 0),
  unit_price_cents INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS order_stock_deductions (
  order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  product_id INTEGER NOT NULL REFERENCES products(id),
  quantity INTEGER NOT NULL CHECK(quantity > 0),
  restored_at TEXT,
  PRIMARY KEY (order_id, product_id)
);

CREATE TABLE IF NOT EXISTS stock_movements (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
  product_name TEXT NOT NULL,
  movement_type TEXT NOT NULL CHECK(movement_type IN ('initial','manual','control_enabled','control_disabled','order_reserved','order_released')),
  quantity_delta INTEGER,
  quantity_before INTEGER,
  quantity_after INTEGER,
  reason TEXT NOT NULL,
  order_code TEXT,
  actor_name TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS payments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id INTEGER NOT NULL UNIQUE REFERENCES orders(id) ON DELETE CASCADE,
  method TEXT NOT NULL CHECK(method IN ('pix','cartao','dinheiro')),
  pay_on_delivery INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'Aguardando',
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  provider TEXT NOT NULL DEFAULT '',
  provider_payment_id TEXT NOT NULL DEFAULT '',
  provider_checkout_url TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS cancellations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE RESTRICT,
  reason TEXT NOT NULL,
  details TEXT NOT NULL DEFAULT '',
  cancelled_by TEXT NOT NULL CHECK(cancelled_by IN ('customer','store','system')),
  ip_address TEXT NOT NULL DEFAULT '',
  user_agent TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS store_settings (
  id INTEGER PRIMARY KEY CHECK(id = 1),
  store_name TEXT NOT NULL,
  tagline TEXT NOT NULL DEFAULT '',
  logo_url TEXT NOT NULL DEFAULT '',
  phone TEXT NOT NULL DEFAULT '',
  whatsapp_phone TEXT NOT NULL DEFAULT '+55 33 99804-5336',
  opening_hours TEXT NOT NULL DEFAULT '',
  opening_schedule TEXT NOT NULL DEFAULT '',
  is_open INTEGER NOT NULL DEFAULT 1,
  printer_paper_width_mm INTEGER NOT NULL DEFAULT 80,
  printer_auto_print INTEGER NOT NULL DEFAULT 1,
  delivery_enabled INTEGER NOT NULL DEFAULT 1,
  pickup_enabled INTEGER NOT NULL DEFAULT 1,
  delivery_fee_cents INTEGER NOT NULL DEFAULT 0,
  minimum_order_cents INTEGER NOT NULL DEFAULT 0,
  pix_enabled INTEGER NOT NULL DEFAULT 1,
  pix_key TEXT NOT NULL DEFAULT '',
  pix_receiver_name TEXT NOT NULL DEFAULT 'AD LANCHES',
  pix_merchant_city TEXT NOT NULL DEFAULT 'BRASIL',
  card_enabled INTEGER NOT NULL DEFAULT 1,
  cash_enabled INTEGER NOT NULL DEFAULT 1,
  pay_on_delivery_enabled INTEGER NOT NULL DEFAULT 1,
  payment_provider TEXT NOT NULL DEFAULT 'none',
  payment_sandbox INTEGER NOT NULL DEFAULT 1,
  customer_data_retention_days INTEGER NOT NULL DEFAULT 365
);

CREATE TABLE IF NOT EXISTS admin_users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL UNIQUE,
  username TEXT COLLATE NOCASE,
  name TEXT NOT NULL DEFAULT 'Administrador',
  avatar_data TEXT NOT NULL DEFAULT '',
  password_hash TEXT NOT NULL,
  active INTEGER NOT NULL DEFAULT 1,
  approval_status TEXT NOT NULL DEFAULT 'approved',
  admin_role TEXT NOT NULL DEFAULT 'staff',
  staff_role TEXT NOT NULL DEFAULT 'attendant',
  can_manage_orders INTEGER NOT NULL DEFAULT 0,
  can_manage_products INTEGER NOT NULL DEFAULT 0,
  can_manage_delivery INTEGER NOT NULL DEFAULT 0,
  totp_secret TEXT NOT NULL DEFAULT '',
  totp_enabled INTEGER NOT NULL DEFAULT 0,
  session_version INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_admin_users_username_ci
  ON admin_users(username COLLATE NOCASE) WHERE username IS NOT NULL AND username<>'';

CREATE TABLE IF NOT EXISTS admin_setup_state (
  id INTEGER PRIMARY KEY CHECK(id = 1),
  completed_at TEXT
);

CREATE TABLE IF NOT EXISTS account_invites (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  token_hash TEXT NOT NULL UNIQUE,
  account_type TEXT NOT NULL CHECK(account_type IN ('admin','delivery')),
  email TEXT NOT NULL,
  invited_by INTEGER NOT NULL REFERENCES admin_users(id),
  expires_at INTEGER NOT NULL,
  used_at TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  account_type TEXT NOT NULL CHECK(account_type IN ('admin','delivery')),
  account_id INTEGER NOT NULL,
  token_hash TEXT NOT NULL UNIQUE,
  expires_at INTEGER NOT NULL,
  used_at TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS audit_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id INTEGER,
  action TEXT NOT NULL,
  details TEXT NOT NULL DEFAULT '',
  ip_address TEXT NOT NULL DEFAULT '',
  user_agent TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS login_attempts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL,
  ip_address TEXT NOT NULL,
  successful INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS customer_login_attempts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email_key TEXT NOT NULL,
  client_key TEXT NOT NULL,
  successful INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS payment_events (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  provider_payment_id TEXT,
  order_code TEXT,
  status TEXT NOT NULL,
  payload TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_products_public_menu ON products(active,sort_order,id);
CREATE INDEX IF NOT EXISTS idx_orders_status_created ON orders(status,created_at);
CREATE INDEX IF NOT EXISTS idx_orders_customer ON orders(customer_id);
CREATE INDEX IF NOT EXISTS idx_order_items_product_order ON order_items(product_id,order_id);
CREATE INDEX IF NOT EXISTS idx_product_components_component ON product_components(component_product_id);
CREATE INDEX IF NOT EXISTS idx_order_stock_deductions_product ON order_stock_deductions(product_id,restored_at);
CREATE INDEX IF NOT EXISTS idx_stock_movements_product_created ON stock_movements(product_id,id);
CREATE INDEX IF NOT EXISTS idx_login_attempts_created ON login_attempts(created_at);
CREATE INDEX IF NOT EXISTS idx_customer_login_email_ip_time ON customer_login_attempts(email_key,client_key,created_at);
CREATE INDEX IF NOT EXISTS idx_customer_login_created ON customer_login_attempts(created_at);

CREATE TABLE IF NOT EXISTS api_rate_limits (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  endpoint TEXT NOT NULL,
  client_key TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_api_rate_limits_window ON api_rate_limits(endpoint,client_key,created_at);
