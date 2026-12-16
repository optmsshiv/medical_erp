-- ============================================================
-- CLIENT DATABASE SCHEMA TEMPLATE
-- Applied once per new client by scripts/provision-client.php,
-- then kept in sync via database/migrations/ + scripts/migrate-all.php.
--
-- medicines/batches match the fields the frontend (dashboard.html,
-- medicine-master.html etc.) actually expects. Still missing:
-- customers, suppliers, sales, sale_items, purchases, purchase_items,
-- payments, expenses — add these as those modules get built.
-- ============================================================

CREATE TABLE IF NOT EXISTS users (,
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(150) NOT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,
    mobile        VARCHAR(20)  NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          VARCHAR(50)  NOT NULL DEFAULT 'staff',
    status        ENUM('active','disabled') NOT NULL DEFAULT 'active',
    last_login    TIMESTAMP NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `avatar` varchar(190) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Simple key/value store for Store/Invoice/Tax settings — one row per
-- setting, read/written as a flat object by api/v1/settings.php.
CREATE TABLE IF NOT EXISTS settings (
    setting_key   VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Role permission matrix. NOTE: this is configuration storage only —
-- no page or API endpoint currently checks these values before allowing
-- an action. Wiring up real enforcement is a separate, larger task.
CREATE TABLE IF NOT EXISTS role_permissions (
    id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role    VARCHAR(50) NOT NULL,
    module  VARCHAR(50) NOT NULL,
    allowed TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY uniq_role_module (role, module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NULL,
    user_name  VARCHAR(150) NULL,   -- snapshot, survives the user being deleted later
    action     VARCHAR(50) NOT NULL,
    detail     VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS categories (
    id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(100) NOT NULL,
    UNIQUE KEY uniq_category_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS manufacturers (,
    id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(150) NOT NULL,
    `contact_person` varchar(120) DEFAULT NULL,
    `email` varchar(160) DEFAULT NULL,
    `phone` varchar(32) DEFAULT NULL,
    `gstin` varchar(15) DEFAULT NULL,
    `address` varchar(500) DEFAULT NULL,
    `status` varchar(16) NOT NULL DEFAULT 'Active',
    UNIQUE KEY uniq_manufacturer_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medicines (,
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(200) NOT NULL,
    generic_name    VARCHAR(200) NULL,
    composition     VARCHAR(255) NULL,
    category_id     INT UNSIGNED NULL,
    manufacturer_id INT UNSIGNED NULL,
    brand_ref       VARCHAR(150) NULL, -- e.g. "Crocin Advance"
    hsn_code        VARCHAR(20)  NULL,
    gst_rate        DECIMAL(5,2) NOT NULL DEFAULT 0,
    unit            VARCHAR(30)  NOT NULL DEFAULT 'Strip',
    pack_size       VARCHAR(50)  NULL, -- e.g. "15 Tablets"
    mrp             DECIMAL(10,2) NOT NULL DEFAULT 0,
    purchase_rate   DECIMAL(10,2) NOT NULL DEFAULT 0,
    wholesale_rate  DECIMAL(10,2) NOT NULL DEFAULT 0,
    min_stock       INT NOT NULL DEFAULT 0,
    reorder_level   INT NOT NULL DEFAULT 0,
    schedule_class  VARCHAR(10)  NULL, -- OTC / H / H1 / X etc.
    rx_required     TINYINT(1) NOT NULL DEFAULT 0,
    cold_chain      TINYINT(1) NOT NULL DEFAULT 0,
    status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `brand_name` varchar(150) NOT NULL DEFAULT '',
    `pack_qty` int(10) UNSIGNED NOT NULL DEFAULT '1' COMMENT 'Sub-units per pack, e.g. 10 tablets per strip',
    `sub_unit` varchar(30) DEFAULT NULL COMMENT 'Loose-sale unit label, e.g. Tablet, Capsule, Ml',
    `allow_loose_sale` tinyint(1) NOT NULL DEFAULT '0',
    `retail_rate` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT 'Actual counter selling price — may differ from mrp',
    `barcode` varchar(64) DEFAULT NULL,
    `generic_group_id` int(10) UNSIGNED DEFAULT NULL,
    `expiry_alert_days` smallint(5) UNSIGNED DEFAULT NULL COMMENT 'Days-before-expiry warning threshold; NULL = use the 90-day default',
    `box_qty` int(10) UNSIGNED DEFAULT NULL COMMENT 'Packs/strips per purchase box, e.g. 10 strips per box',
    `box_unit` varchar(30) DEFAULT NULL,
    `schedule_id` int(10) UNSIGNED DEFAULT NULL,
    `class_id` int(10) UNSIGNED DEFAULT NULL,
    `dosage_form` varchar(40) DEFAULT NULL,
    `rack` varchar(60) DEFAULT NULL,
    `default_discount` decimal(10,2) DEFAULT NULL,
    `discount_type` varchar(10) DEFAULT NULL,
    `generic_group` varchar(500) DEFAULT NULL,
    `batch_no` varchar(50) DEFAULT NULL,
    `opening_qty` int(11) DEFAULT NULL,
    `expiry_date` date DEFAULT NULL,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    FOREIGN KEY (manufacturer_id) REFERENCES manufacturers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS batches (,
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    medicine_id    INT UNSIGNED NOT NULL,
    batch_no       VARCHAR(50) NOT NULL,
    purchase_date  DATE NULL,
    expiry_date    DATE NOT NULL,
    quantity       INT NOT NULL DEFAULT 0,
    reserved       INT NOT NULL DEFAULT 0, -- held against unconfirmed sales, if used later
    purchase_rate  DECIMAL(10,2) NOT NULL DEFAULT 0,
    mrp            DECIMAL(10,2) NOT NULL DEFAULT 0,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `loose_qty` int(11) NOT NULL DEFAULT '0' COMMENT 'Sub-units currently loose from an opened pack of this batch',
    FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add: doctors, prescriptions, sales_returns, payments, expenses,
-- audit_log, etc. as those modules get built.

CREATE TABLE IF NOT EXISTS customers (,
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(150) NOT NULL,
    type       ENUM('retail','wholesale') NOT NULL DEFAULT 'retail',
    phone      VARCHAR(20)  NULL,
    gstin      VARCHAR(20)  NULL,
    dl_no      VARCHAR(50)  NULL,
    address    VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `business_name` varchar(150) DEFAULT NULL,
    `org_type` varchar(20) DEFAULT NULL,
    `credit_limit` decimal(12,2) DEFAULT NULL,
    `credit_days` int(11) DEFAULT NULL,
    `whatsapp` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales (,
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id   INT UNSIGNED NOT NULL,
    channel       ENUM('retail','wholesale') NOT NULL DEFAULT 'retail',
    invoice_no    VARCHAR(30)  NOT NULL,
    sale_date     DATE NOT NULL,
    gstin         VARCHAR(20)  NULL, -- snapshot of the billed party's GSTIN at invoice time
    dl_no         VARCHAR(50)  NULL,
    subtotal      DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount      DECIMAL(12,2) NOT NULL DEFAULT 0,
    gst_amount    DECIMAL(12,2) NOT NULL DEFAULT 0, -- cgst+sgst+igst, kept for quick totals
    cgst          DECIMAL(12,2) NOT NULL DEFAULT 0,
    sgst          DECIMAL(12,2) NOT NULL DEFAULT 0,
    igst          DECIMAL(12,2) NOT NULL DEFAULT 0,
    round_off     DECIMAL(10,2) NOT NULL DEFAULT 0,
    grand_total   DECIMAL(12,2) NOT NULL DEFAULT 0,
    payment_mode  ENUM('cash','upi','card','bank','credit','split') NOT NULL DEFAULT 'cash',
    cash_amount   DECIMAL(12,2) NOT NULL DEFAULT 0, -- only meaningful for split
    upi_amount    DECIMAL(12,2) NOT NULL DEFAULT 0, -- only meaningful for split
    amount_paid   DECIMAL(12,2) NOT NULL DEFAULT 0,
    balance_due   DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `doctor_id` int(10) UNSIGNED DEFAULT NULL,
    `patient_name` varchar(150) DEFAULT NULL,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sale_items (,
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sale_id      INT UNSIGNED NOT NULL,
    medicine_id  INT UNSIGNED NOT NULL,
    batch_id     INT UNSIGNED NOT NULL,
    qty          INT NOT NULL DEFAULT 0,
    free_qty     INT NOT NULL DEFAULT 0,
    rate         DECIMAL(10,2) NOT NULL DEFAULT 0,
    disc_pct     DECIMAL(5,2) NOT NULL DEFAULT 0,
    gst_pct      DECIMAL(5,2) NOT NULL DEFAULT 0,
    amount       DECIMAL(12,2) NOT NULL DEFAULT 0,
    `unit_sold` enum('pack','loose') NOT NULL DEFAULT 'pack',
    `pack_qty_at_sale` int(10) UNSIGNED DEFAULT NULL COMMENT 'Snapshot of medicines.pack_qty at sale time — keeps old invoices correct if pack_qty is edited later',
    FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE RESTRICT,
    FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every client needs at least one customer to bill against from day one.
INSERT INTO customers (name, type) VALUES ('Walk-in Customer', 'retail');

CREATE TABLE IF NOT EXISTS payments (,
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    party_type   ENUM('customer','supplier') NOT NULL,
    party_id     INT UNSIGNED NOT NULL,
    amount       DECIMAL(12,2) NOT NULL,
    mode         ENUM('Cash','Bank','UPI','Cheque') NOT NULL DEFAULT 'Cash',
    payment_date DATE NOT NULL,
    note         VARCHAR(255) NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `direction` varchar(8) DEFAULT NULL,
    `receipt_no` varchar(24) DEFAULT NULL,
    INDEX idx_party (party_type, party_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stock_adjustments (,
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    medicine_id      INT UNSIGNED NOT NULL,
    batch_id         INT UNSIGNED NOT NULL,
    old_qty          INT NOT NULL,
    new_qty          INT NOT NULL,
    reason           VARCHAR(100) NOT NULL,
    note             VARCHAR(255) NULL,
    adjusted_by_user_id INT UNSIGNED NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `qty_change` int(11) NOT NULL,
    `notes` varchar(255) DEFAULT NULL,
    `adjusted_by` varchar(150) DEFAULT NULL,
    FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE CASCADE,
    FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE,
    FOREIGN KEY (adjusted_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suppliers (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(200) NOT NULL,
    gstin      VARCHAR(20)  NULL,
    dl_no      VARCHAR(50)  NULL,       -- Drug License number
    phone      VARCHAR(20)  NULL,
    address    VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchases (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    supplier_id   INT UNSIGNED NOT NULL,
    invoice_no    VARCHAR(100) NOT NULL,   -- the SUPPLIER's own invoice number
    invoice_date  DATE NOT NULL,
    subtotal      DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount      DECIMAL(12,2) NOT NULL DEFAULT 0,
    taxable       DECIMAL(12,2) NOT NULL DEFAULT 0,
    cgst          DECIMAL(12,2) NOT NULL DEFAULT 0,
    sgst          DECIMAL(12,2) NOT NULL DEFAULT 0,
    igst          DECIMAL(12,2) NOT NULL DEFAULT 0,
    round_off     DECIMAL(10,2) NOT NULL DEFAULT 0,
    grand_total   DECIMAL(12,2) NOT NULL DEFAULT 0,
    payment_mode  ENUM('Cash','Bank','UPI','Credit') NOT NULL DEFAULT 'Credit',
    amount_paid   DECIMAL(12,2) NOT NULL DEFAULT 0,
    balance_due   DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchase_items (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purchase_id   INT UNSIGNED NOT NULL,
    medicine_id   INT UNSIGNED NOT NULL,
    batch_id      INT UNSIGNED NULL,      -- the batch this line created
    qty           INT NOT NULL DEFAULT 0,
    free_qty      INT NOT NULL DEFAULT 0,
    rate          DECIMAL(10,2) NOT NULL DEFAULT 0,
    disc_pct      DECIMAL(5,2) NOT NULL DEFAULT 0,
    gst_pct       DECIMAL(5,2) NOT NULL DEFAULT 0,
    amount        DECIMAL(12,2) NOT NULL DEFAULT 0,
    FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE CASCADE,
    FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE RESTRICT,
    FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_returns (,
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sale_id       INT UNSIGNED NOT NULL,
    return_no     VARCHAR(30)  NOT NULL,
    return_date   DATE NOT NULL,
    reason        VARCHAR(100) NOT NULL,
    note          VARCHAR(255) NULL,
    refund_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `refund_mode` varchar(20) DEFAULT NULL,
    FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_return_items (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    return_id     INT UNSIGNED NOT NULL,
    sale_item_id  INT UNSIGNED NOT NULL,
    medicine_id   INT UNSIGNED NOT NULL,
    batch_id      INT UNSIGNED NOT NULL,
    qty           INT NOT NULL DEFAULT 0,
    rate          DECIMAL(10,2) NOT NULL DEFAULT 0,
    amount        DECIMAL(12,2) NOT NULL DEFAULT 0,
    FOREIGN KEY (return_id) REFERENCES sales_returns(id) ON DELETE CASCADE,
    FOREIGN KEY (sale_item_id) REFERENCES sale_items(id) ON DELETE RESTRICT,
    FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE RESTRICT,
    FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchase_returns (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purchase_id   INT UNSIGNED NOT NULL,
    return_no     VARCHAR(30)  NOT NULL,
    return_date   DATE NOT NULL,
    reason        VARCHAR(100) NOT NULL,
    note          VARCHAR(255) NULL,
    credit_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (purchase_id) REFERENCES purchases(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchase_return_items (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    return_id         INT UNSIGNED NOT NULL,
    purchase_item_id  INT UNSIGNED NOT NULL,
    medicine_id       INT UNSIGNED NOT NULL,
    batch_id          INT UNSIGNED NOT NULL,
    qty               INT NOT NULL DEFAULT 0,
    rate              DECIMAL(10,2) NOT NULL DEFAULT 0,
    amount            DECIMAL(12,2) NOT NULL DEFAULT 0,
    FOREIGN KEY (return_id) REFERENCES purchase_returns(id) ON DELETE CASCADE,
    FOREIGN KEY (purchase_item_id) REFERENCES purchase_items(id) ON DELETE RESTRICT,
    FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE RESTRICT,
    FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Starter categories/manufacturers so the Add Medicine dropdowns
-- aren't empty on day one. Every client can edit/expand this list
-- later — these are just a sensible common Indian-pharmacy default.
-- ------------------------------------------------------------
INSERT INTO manufacturers (name) VALUES
    ('Sun Pharma'), ('Cipla'), ('Dr. Reddy''s'), ('Mankind'), ('Abbott'),
    ('Alkem'), ('Lupin'), ('Zydus'), ('Glenmark'), ('Torrent'), ('USV'),
    ('GSK Pharma'), ('Alembic'), ('Micro Labs'), ('Pfizer'), ('Bayer'),
    ('Sanofi'), ('FDC Ltd'), ('J&J');

INSERT INTO categories (name) VALUES
    ('Analgesic & Antipyretic'), ('Antibiotic'), ('Antacid & PPI'),
    ('Cardiovascular'), ('Antidiabetic'), ('Antihistamine'), ('Respiratory'),
    ('Nutraceutical'), ('Rehydration (ORS)'), ('Antiemetic'),
    ('Hormones & Insulin'), ('Topical & Dermatology');

-- Default role permission matrix (display/config only — see note above).
INSERT INTO role_permissions (role, module, allowed) VALUES
    ('Owner / Admin','Retail POS',1),('Owner / Admin','Wholesale Billing',1),('Owner / Admin','Purchase',1),
    ('Owner / Admin','Inventory',1),('Owner / Admin','Expiry',1),('Owner / Admin','Reports',1),
    ('Owner / Admin','Payments',1),('Owner / Admin','Administration',1),
    ('Pharmacist','Retail POS',1),('Pharmacist','Wholesale Billing',1),('Pharmacist','Purchase',0),
    ('Pharmacist','Inventory',1),('Pharmacist','Expiry',1),('Pharmacist','Reports',1),
    ('Pharmacist','Payments',1),('Pharmacist','Administration',0),
    ('Billing Clerk','Retail POS',1),('Billing Clerk','Wholesale Billing',1),('Billing Clerk','Purchase',0),
    ('Billing Clerk','Inventory',0),('Billing Clerk','Expiry',0),('Billing Clerk','Reports',0),
    ('Billing Clerk','Payments',1),('Billing Clerk','Administration',0),
    ('Purchase Manager','Retail POS',0),('Purchase Manager','Wholesale Billing',0),('Purchase Manager','Purchase',1),
    ('Purchase Manager','Inventory',1),('Purchase Manager','Expiry',1),('Purchase Manager','Reports',1),
    ('Purchase Manager','Payments',0),('Purchase Manager','Administration',0);

-- ------------------------------------------------------------
-- Doctors & Prescriptions
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS doctors (,
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(150) NOT NULL,
    specialty  VARCHAR(100) NULL,
    phone      VARCHAR(20)  NULL,
    reg_no     VARCHAR(50)  NULL, -- medical registration number
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `email` varchar(160) DEFAULT NULL,
    `clinic` varchar(150) DEFAULT NULL,
    `address` varchar(255) DEFAULT NULL,
    `status` varchar(16) NOT NULL DEFAULT 'Active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE sales ADD COLUMN doctor_id INT UNSIGNED NULL AFTER customer_id,
    ADD FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL;

-- ------------------------------------------------------------
-- Expenses
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS expense_categories (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS expenses (,
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id   INT UNSIGNED NOT NULL,
    amount        DECIMAL(12,2) NOT NULL,
    expense_date  DATE NOT NULL,
    payment_mode  ENUM('Cash','Bank','UPI','Cheque') NOT NULL DEFAULT 'Cash',
    note          VARCHAR(255) NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `mode` varchar(16) NOT NULL DEFAULT 'Cash',
    FOREIGN KEY (category_id) REFERENCES expense_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO expense_categories (name) VALUES
    ('Rent'), ('Electricity'), ('Staff Salaries'), ('Transport & Delivery'),
    ('Equipment & Maintenance'), ('Marketing'), ('Licenses & Compliance'), ('Miscellaneous');


-- ============================================================
-- ADDED BY THE R69 TEMPLATE PATCH, definitions copied verbatim from the working
-- client (edrppymy_sumati). Everything here is IF NOT EXISTS / CREATE OR REPLACE,
-- so this template is also safe to run against an EXISTING tenant to bring it up
-- to date. Reason: a new client created from the old template was 48 columns, 16 tables and 10 views behind the working client, which is what made
-- api/v1/stock-overview.php 500 (no v_stock_overview) and api/v1/bootstrap.php
-- emit undefined-key warnings (no medicines.retail_rate / batches.loose_qty).
-- ============================================================

CREATE TABLE IF NOT EXISTS `api_idempotency` (
    `k` varchar(64) NOT NULL,
    `invoice_no` varchar(60) NOT NULL,
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `cash_counts` (
    `count_date` date NOT NULL,
    `amount` decimal(12,2) DEFAULT NULL,
    `float_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
    `note` varchar(200) NOT NULL DEFAULT '',
    `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `counters` (
    `id` int(11) NOT NULL,
    `name` varchar(100) COLLATE utf8_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `generic_groups` (
    `id` int(10) UNSIGNED NOT NULL,
    `name` varchar(150) NOT NULL,
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `invoice_series` (
    `fy` varchar(9) NOT NULL,
    `prefix` varchar(12) NOT NULL,
    `last_no` int(10) UNSIGNED NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `locations` (
    `id` int(10) UNSIGNED NOT NULL,
    `name` varchar(150) NOT NULL,
    `address` varchar(255) DEFAULT NULL,
    `phone` varchar(30) DEFAULT NULL,
    `is_active` tinyint(1) NOT NULL DEFAULT '1',
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `offline_devices` (
    `device_id` varchar(32) NOT NULL,
    `user_id` int(11) DEFAULT NULL,
    `role` varchar(24) NOT NULL DEFAULT 'owner',
    `salt` char(32) NOT NULL,
    `pin_hash` char(64) NOT NULL,
    `ticket_v` int(11) NOT NULL DEFAULT '1',
    `revoked_at` datetime DEFAULT NULL,
    `last_seen` datetime DEFAULT NULL,
    `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `offline_journal` (
    `client_key` varchar(64) NOT NULL,
    `device_id` varchar(32) NOT NULL,
    `user_id` int(11) DEFAULT NULL,
    `status` varchar(12) NOT NULL DEFAULT 'starting',
    `invoice_no` varchar(32) DEFAULT NULL,
    `hold_reason` varchar(190) DEFAULT NULL,
    `payload` mediumtext,
    `applied_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `prescription_items` (
    `id` int(10) UNSIGNED NOT NULL,
    `prescription_id` int(10) UNSIGNED NOT NULL,
    `medicine_id` int(10) UNSIGNED DEFAULT NULL,
    `medicine_name` varchar(200) NOT NULL,
    `dosage` varchar(80) DEFAULT NULL,
    `frequency` varchar(80) DEFAULT NULL,
    `duration` varchar(80) DEFAULT NULL,
    `qty` int(11) NOT NULL DEFAULT '1',
    `instructions` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `prescriptions` (
    `id` int(10) UNSIGNED NOT NULL,
    `rx_no` varchar(30) NOT NULL,
    `rx_date` date NOT NULL,
    `customer_id` int(10) UNSIGNED DEFAULT NULL,
    `patient_name` varchar(150) NOT NULL,
    `patient_age` smallint(5) UNSIGNED DEFAULT NULL,
    `patient_phone` varchar(32) DEFAULT NULL,
    `doctor_id` int(10) UNSIGNED DEFAULT NULL,
    `diagnosis` varchar(255) DEFAULT NULL,
    `status` varchar(20) NOT NULL DEFAULT 'Recorded',
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `image_path` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `refill_logs` (
    `id` int(10) UNSIGNED NOT NULL,
    `customer_id` int(10) UNSIGNED NOT NULL,
    `customer_name` varchar(150) NOT NULL DEFAULT '',
    `items` text NOT NULL,
    `item_count` int(11) NOT NULL DEFAULT '0',
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `rx_inbox` (
    `id` int(10) UNSIGNED NOT NULL,
    `sender_phone` varchar(20) NOT NULL DEFAULT '',
    `image_path` varchar(190) NOT NULL,
    `note` varchar(190) NOT NULL DEFAULT '',
    `claimed` tinyint(4) NOT NULL DEFAULT '0',
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `sale_audit` (
    `id` int(10) UNSIGNED NOT NULL,
    `invoice_no` varchar(60) NOT NULL,
    `event` varchar(40) NOT NULL,
    `detail` text,
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `schedule_classes` (
    `id` int(10) UNSIGNED NOT NULL,
    `kind` varchar(16) COLLATE utf8_unicode_ci NOT NULL,
    `code` varchar(20) COLLATE utf8_unicode_ci NOT NULL,
    `name` varchar(80) COLLATE utf8_unicode_ci NOT NULL,
    `description` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
    `rx_required` tinyint(1) NOT NULL DEFAULT '0',
    `register_required` tinyint(1) NOT NULL DEFAULT '0',
    `status` varchar(16) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'Active',
    `sort_order` int(11) NOT NULL DEFAULT '100',
    `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `stock_transfers` (
    `id` int(10) UNSIGNED NOT NULL,
    `medicine_id` int(10) UNSIGNED NOT NULL,
    `batch_id` int(10) UNSIGNED NOT NULL,
    `from_location_id` int(10) UNSIGNED NOT NULL,
    `to_location_id` int(10) UNSIGNED NOT NULL,
    `qty` int(11) NOT NULL,
    `status` enum('completed','cancelled') NOT NULL DEFAULT 'completed',
    `notes` varchar(255) DEFAULT NULL,
    `transferred_by` varchar(150) DEFAULT NULL,
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `user_pass_challenges` (
    `id` int(10) UNSIGNED NOT NULL,
    `user_id` int(10) UNSIGNED NOT NULL,
    `otp_hash` varchar(190) NOT NULL,
    `verify_token` char(64) DEFAULT NULL,
    `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT '0',
    `expires_at` datetime NOT NULL,
    `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Views last: they depend on the tables above. DEFINER clause dropped on
-- purpose (a hard-coded DEFINER=`root`@`localhost` fails with error 1227 when
-- provisioning runs as another user).

CREATE OR REPLACE VIEW `v_customer_due_bills` AS SELECT `s`.`id` AS `id`, `s`.`customer_id` AS `customer_id`, `c`.`name` AS `customer_name`, `c`.`type` AS `customer_type`, coalesce(`c`.`phone`,'') AS `phone`, `s`.`invoice_no` AS `invoice_no`, `s`.`sale_date` AS `sale_date`, `s`.`channel` AS `channel`, `s`.`payment_mode` AS `payment_mode`, `s`.`grand_total` AS `grand_total`, `s`.`amount_paid` AS `amount_paid`, `s`.`balance_due` AS `balance_due`, coalesce(`r`.`refund_amount`,0) AS `refund_amount` FROM ((`sales` `s` join `customers` `c` on((`c`.`id` = `s`.`customer_id`))) left join (select `sales_returns`.`sale_id` AS `sale_id`,coalesce(sum(`sales_returns`.`refund_amount`),0) AS `refund_amount` from `sales_returns` group by `sales_returns`.`sale_id`) `r` on((`r`.`sale_id` = `s`.`id`)));

CREATE OR REPLACE VIEW `v_customer_dues` AS SELECT `c`.`id` AS `customer_id`, `c`.`name` AS `customer_name`, `c`.`type` AS `customer_type`, coalesce(`c`.`phone`,'') AS `phone`, coalesce(`c`.`gstin`,'') AS `gstin`, coalesce(`c`.`dl_no`,'') AS `dl_no`, coalesce(`c`.`address`,'') AS `address`, coalesce(`b`.`bill_count`,0) AS `bill_count`, coalesce(`b`.`open_bills`,0) AS `open_bills`, coalesce(`b`.`billed`,0) AS `billed`, coalesce(`b`.`amount_paid`,0) AS `amount_paid`, coalesce(`b`.`balance_due`,0) AS `balance_due`, coalesce(`b`.`refund_amount`,0) AS `refund_amount`, coalesce(`pay`.`payments`,0) AS `payments`, `b`.`oldest_open` AS `oldest_open` FROM ((`customers` `c` left join (select `s`.`customer_id` AS `customer_id`,count(0) AS `bill_count`,sum((case when (`s`.`balance_due` > 0) then 1 else 0 end)) AS `open_bills`,coalesce(sum(`s`.`grand_total`),0) AS `billed`,coalesce(sum(`s`.`amount_paid`),0) AS `amount_paid`,coalesce(sum(`s`.`balance_due`),0) AS `balance_due`,coalesce(sum(`r`.`refund_amount`),0) AS `refund_amount`,min((case when (`s`.`balance_due` > 0) then `s`.`sale_date` end)) AS `oldest_open` from (`sales` `s` left join (select `sales_returns`.`sale_id` AS `sale_id`,coalesce(sum(`sales_returns`.`refund_amount`),0) AS `refund_amount` from `sales_returns` group by `sales_returns`.`sale_id`) `r` on((`r`.`sale_id` = `s`.`id`))) group by `s`.`customer_id`) `b` on((`b`.`customer_id` = `c`.`id`))) left join (select `payments`.`party_id` AS `party_id`,coalesce(sum(`payments`.`amount`),0) AS `payments` from `payments` where (`payments`.`party_type` = 'customer') group by `payments`.`party_id`) `pay` on((`pay`.`party_id` = `c`.`id`))) WHERE ((`b`.`bill_count` > 0) OR (`pay`.`payments` > 0));

CREATE OR REPLACE VIEW `v_prescriptions` AS SELECT `p`.`id` AS `id`, `p`.`rx_no` AS `rx_no`, `p`.`rx_date` AS `rx_date`, `p`.`customer_id` AS `customer_id`, `p`.`patient_name` AS `patient_name`, `p`.`doctor_id` AS `doctor_id`, coalesce(`d`.`name`,'') AS `doctor_name`, coalesce(`d`.`specialty`,'') AS `specialty`, coalesce(`p`.`diagnosis`,'') AS `diagnosis`, `p`.`status` AS `status`, `p`.`created_at` AS `created_at`, coalesce(`it`.`item_count`,0) AS `item_count` FROM ((`prescriptions` `p` left join `doctors` `d` on((`d`.`id` = `p`.`doctor_id`))) left join (select `prescription_items`.`prescription_id` AS `prescription_id`,count(0) AS `item_count` from `prescription_items` group by `prescription_items`.`prescription_id`) `it` on((`it`.`prescription_id` = `p`.`id`)));

CREATE OR REPLACE VIEW `v_purchase_invoice_items` AS SELECT `pi`.`id` AS `id`, `pi`.`purchase_id` AS `purchase_id`, `pi`.`medicine_id` AS `medicine_id`, coalesce(`m`.`name`,'Removed medicine') AS `medicine_name`, coalesce(`m`.`unit`,'') AS `unit`, `pi`.`batch_id` AS `batch_id`, coalesce(`b`.`batch_no`,'') AS `batch_no`, `b`.`expiry_date` AS `expiry_date`, `pi`.`qty` AS `qty`, `pi`.`free_qty` AS `free_qty`, `pi`.`rate` AS `rate`, `pi`.`disc_pct` AS `disc_pct`, `pi`.`gst_pct` AS `gst_pct`, `pi`.`amount` AS `amount`, coalesce(`ri`.`returned_qty`,0) AS `returned_qty` FROM (((`purchase_items` `pi` left join `medicines` `m` on((`m`.`id` = `pi`.`medicine_id`))) left join `batches` `b` on((`b`.`id` = `pi`.`batch_id`))) left join (select `purchase_return_items`.`purchase_item_id` AS `purchase_item_id`,coalesce(sum(`purchase_return_items`.`qty`),0) AS `returned_qty` from `purchase_return_items` group by `purchase_return_items`.`purchase_item_id`) `ri` on((`ri`.`purchase_item_id` = `pi`.`id`)));

CREATE OR REPLACE VIEW `v_purchase_invoices` AS SELECT `p`.`id` AS `id`, `p`.`invoice_no` AS `invoice_no`, `p`.`invoice_date` AS `invoice_date`, `p`.`supplier_id` AS `supplier_id`, coalesce(`s`.`name`,'Supplier') AS `supplier_name`, coalesce(`s`.`phone`,'') AS `supplier_phone`, coalesce(`s`.`gstin`,'') AS `gstin`, coalesce(`s`.`dl_no`,'') AS `dl_no`, `p`.`subtotal` AS `subtotal`, `p`.`discount` AS `discount`, `p`.`taxable` AS `taxable`, `p`.`cgst` AS `cgst`, `p`.`sgst` AS `sgst`, `p`.`igst` AS `igst`, `p`.`round_off` AS `round_off`, `p`.`grand_total` AS `grand_total`, `p`.`payment_mode` AS `payment_mode`, `p`.`amount_paid` AS `amount_paid`, `p`.`balance_due` AS `balance_due`, `p`.`created_at` AS `created_at`, coalesce(`it`.`item_count`,0) AS `item_count`, coalesce(`it`.`qty`,0) AS `qty`, coalesce(`it`.`free_qty`,0) AS `free_qty`, coalesce(`rt`.`return_count`,0) AS `return_count`, coalesce(`rt`.`credit_amount`,0) AS `credit_amount` FROM (((`purchases` `p` left join `suppliers` `s` on((`s`.`id` = `p`.`supplier_id`))) left join (select `purchase_items`.`purchase_id` AS `purchase_id`,count(0) AS `item_count`,coalesce(sum(`purchase_items`.`qty`),0) AS `qty`,coalesce(sum(`purchase_items`.`free_qty`),0) AS `free_qty` from `purchase_items` group by `purchase_items`.`purchase_id`) `it` on((`it`.`purchase_id` = `p`.`id`))) left join (select `purchase_returns`.`purchase_id` AS `purchase_id`,count(0) AS `return_count`,coalesce(sum(`purchase_returns`.`credit_amount`),0) AS `credit_amount` from `purchase_returns` group by `purchase_returns`.`purchase_id`) `rt` on((`rt`.`purchase_id` = `p`.`id`)));

CREATE OR REPLACE VIEW `v_sales_invoice_items` AS SELECT `si`.`id` AS `id`, `si`.`sale_id` AS `sale_id`, `si`.`medicine_id` AS `medicine_id`, coalesce(`m`.`name`,'Removed medicine') AS `medicine_name`, coalesce(`m`.`unit`,'') AS `unit`, `si`.`batch_id` AS `batch_id`, coalesce(`b`.`batch_no`,'') AS `batch_no`, `b`.`expiry_date` AS `expiry_date`, `si`.`qty` AS `qty`, `si`.`free_qty` AS `free_qty`, `si`.`rate` AS `rate`, `si`.`disc_pct` AS `disc_pct`, `si`.`gst_pct` AS `gst_pct`, `si`.`amount` AS `amount`, `si`.`unit_sold` AS `unit_sold`, `si`.`pack_qty_at_sale` AS `pack_qty_at_sale`, coalesce(`ri`.`returned_qty`,0) AS `returned_qty` FROM (((`sale_items` `si` left join `medicines` `m` on((`m`.`id` = `si`.`medicine_id`))) left join `batches` `b` on((`b`.`id` = `si`.`batch_id`))) left join (select `sales_return_items`.`sale_item_id` AS `sale_item_id`,coalesce(sum(`sales_return_items`.`qty`),0) AS `returned_qty` from `sales_return_items` group by `sales_return_items`.`sale_item_id`) `ri` on((`ri`.`sale_item_id` = `si`.`id`)));

CREATE OR REPLACE VIEW `v_sales_invoices` AS SELECT `s`.`id` AS `id`, `s`.`invoice_no` AS `invoice_no`, `s`.`sale_date` AS `sale_date`, `s`.`channel` AS `channel`, `s`.`customer_id` AS `customer_id`, coalesce(`c`.`name`,'Walk-in') AS `customer_name`, coalesce(`c`.`phone`,'') AS `customer_phone`, coalesce(`c`.`type`,`s`.`channel`) AS `customer_type`, `s`.`doctor_id` AS `doctor_id`, coalesce(`d`.`name`,'') AS `doctor_name`, coalesce(`s`.`gstin`,'') AS `gstin`, coalesce(`s`.`dl_no`,'') AS `dl_no`, `s`.`subtotal` AS `subtotal`, `s`.`discount` AS `discount`, `s`.`gst_amount` AS `gst_amount`, `s`.`cgst` AS `cgst`, `s`.`sgst` AS `sgst`, `s`.`igst` AS `igst`, `s`.`round_off` AS `round_off`, `s`.`grand_total` AS `grand_total`, `s`.`payment_mode` AS `payment_mode`, `s`.`cash_amount` AS `cash_amount`, `s`.`upi_amount` AS `upi_amount`, `s`.`amount_paid` AS `amount_paid`, `s`.`balance_due` AS `balance_due`, `s`.`created_at` AS `created_at`, coalesce(`it`.`item_count`,0) AS `item_count`, coalesce(`it`.`qty`,0) AS `qty`, coalesce(`it`.`free_qty`,0) AS `free_qty`, coalesce(`rt`.`return_count`,0) AS `return_count`, coalesce(`rt`.`refund_amount`,0) AS `refund_amount` FROM ((((`sales` `s` left join `customers` `c` on((`c`.`id` = `s`.`customer_id`))) left join `doctors` `d` on((`d`.`id` = `s`.`doctor_id`))) left join (select `sale_items`.`sale_id` AS `sale_id`,count(0) AS `item_count`,coalesce(sum(`sale_items`.`qty`),0) AS `qty`,coalesce(sum(`sale_items`.`free_qty`),0) AS `free_qty` from `sale_items` group by `sale_items`.`sale_id`) `it` on((`it`.`sale_id` = `s`.`id`))) left join (select `sales_returns`.`sale_id` AS `sale_id`,count(0) AS `return_count`,coalesce(sum(`sales_returns`.`refund_amount`),0) AS `refund_amount` from `sales_returns` group by `sales_returns`.`sale_id`) `rt` on((`rt`.`sale_id` = `s`.`id`)));

CREATE OR REPLACE VIEW `v_stock_overview` AS SELECT `m`.`id` AS `medicine_id`, `m`.`name` AS `medicine_name`, coalesce(`c`.`name`,'Unassigned') AS `category_name`, coalesce(`mf`.`name`,'Unassigned') AS `manufacturer_name`, `m`.`unit` AS `unit`, `m`.`brand_name` AS `brand_name`, coalesce(`m`.`min_stock`,0) AS `min_stock`, coalesce(`m`.`purchase_rate`,0) AS `purchase_rate`, coalesce(`m`.`mrp`,0) AS `mrp`, coalesce(sum(`b`.`quantity`),0) AS `qty`, greatest((coalesce(sum(`b`.`quantity`),0) - coalesce(sum(`b`.`reserved`),0)),0) AS `available`, coalesce(sum(`b`.`reserved`),0) AS `reserved`, coalesce((select sum(abs(`sa`.`qty_change`)) from `stock_adjustments` `sa` where ((`sa`.`medicine_id` = `m`.`id`) and (`sa`.`reason` = 'Damage'))),0) AS `damaged`, count(`b`.`id`) AS `batch_count`, coalesce(sum((`b`.`quantity` * `b`.`purchase_rate`)),0) AS `stock_value`, coalesce(sum((`b`.`quantity` * `b`.`mrp`)),0) AS `mrp_value`, min((case when (`b`.`quantity` > 0) then `b`.`expiry_date` end)) AS `next_expiry`, (select `b2`.`batch_no` from `batches` `b2` where ((`b2`.`medicine_id` = `m`.`id`) and (`b2`.`quantity` > 0)) order by `b2`.`expiry_date`,`b2`.`id` limit 1) AS `next_batch_no` FROM (((`medicines` `m` left join `batches` `b` on((`b`.`medicine_id` = `m`.`id`))) left join `categories` `c` on((`c`.`id` = `m`.`category_id`))) left join `manufacturers` `mf` on((`mf`.`id` = `m`.`manufacturer_id`))) GROUP BY `m`.`id`, `m`.`name`, `m`.`brand_name`, `c`.`name`, `mf`.`name`, `m`.`unit`, `m`.`min_stock`, `m`.`purchase_rate`, `m`.`mrp`;

CREATE OR REPLACE VIEW `v_supplier_due_bills` AS SELECT `p`.`id` AS `id`, `p`.`supplier_id` AS `supplier_id`, `s`.`name` AS `supplier_name`, coalesce(`s`.`phone`,'') AS `phone`, coalesce(`s`.`gstin`,'') AS `gstin`, `p`.`invoice_no` AS `invoice_no`, `p`.`invoice_date` AS `invoice_date`, `p`.`payment_mode` AS `payment_mode`, `p`.`grand_total` AS `grand_total`, `p`.`amount_paid` AS `amount_paid`, `p`.`balance_due` AS `balance_due`, coalesce(`r`.`credit_amount`,0) AS `return_credit` FROM ((`purchases` `p` join `suppliers` `s` on((`s`.`id` = `p`.`supplier_id`))) left join (select `purchase_returns`.`purchase_id` AS `purchase_id`,coalesce(sum(`purchase_returns`.`credit_amount`),0) AS `credit_amount` from `purchase_returns` group by `purchase_returns`.`purchase_id`) `r` on((`r`.`purchase_id` = `p`.`id`)));

CREATE OR REPLACE VIEW `v_supplier_dues` AS SELECT `s`.`id` AS `supplier_id`, `s`.`name` AS `supplier_name`, coalesce(`s`.`phone`,'') AS `phone`, coalesce(`s`.`gstin`,'') AS `gstin`, coalesce(`s`.`dl_no`,'') AS `dl_no`, coalesce(`s`.`address`,'') AS `address`, coalesce(`b`.`bill_count`,0) AS `bill_count`, coalesce(`b`.`open_bills`,0) AS `open_bills`, coalesce(`b`.`billed`,0) AS `billed`, coalesce(`b`.`amount_paid`,0) AS `amount_paid`, coalesce(`b`.`balance_due`,0) AS `balance_due`, coalesce(`b`.`return_credit`,0) AS `return_credit`, coalesce(`pay`.`payments`,0) AS `payments`, `b`.`oldest_open` AS `oldest_open` FROM ((`suppliers` `s` left join (select `p`.`supplier_id` AS `supplier_id`,count(0) AS `bill_count`,sum((case when (`p`.`balance_due` > 0) then 1 else 0 end)) AS `open_bills`,coalesce(sum(`p`.`grand_total`),0) AS `billed`,coalesce(sum(`p`.`amount_paid`),0) AS `amount_paid`,coalesce(sum(`p`.`balance_due`),0) AS `balance_due`,coalesce(sum(`r`.`credit_amount`),0) AS `return_credit`,min((case when (`p`.`balance_due` > 0) then `p`.`invoice_date` end)) AS `oldest_open` from (`purchases` `p` left join (select `purchase_returns`.`purchase_id` AS `purchase_id`,coalesce(sum(`purchase_returns`.`credit_amount`),0) AS `credit_amount` from `purchase_returns` group by `purchase_returns`.`purchase_id`) `r` on((`r`.`purchase_id` = `p`.`id`))) group by `p`.`supplier_id`) `b` on((`b`.`supplier_id` = `s`.`id`))) left join (select `payments`.`party_id` AS `party_id`,coalesce(sum(`payments`.`amount`),0) AS `payments` from `payments` where (`payments`.`party_type` = 'supplier') group by `payments`.`party_id`) `pay` on((`pay`.`party_id` = `s`.`id`))) WHERE ((`b`.`bill_count` > 0) OR (`pay`.`payments` > 0));
