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

CREATE TABLE IF NOT EXISTS users (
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
-- ---------------------------------------------------------------------------
-- ROLE IDENTITY (R72/R78), now built in rather than migrated in.
-- A brand-new client used to be born with role_permissions keyed on the DISPLAY LABEL and no
-- `roles` table, so every fresh tenant needed role-identity.sql run against it by hand — and until
-- that happened, a renamed role label silently re-granted everything, because a label that matches
-- no row falls through to "allow". roles.slug is the key; label is presentation only.
-- No COLLATE is declared anywhere in this file: every object inherits the database default, so
-- roles.slug and role_permissions.role cannot be in different collations (that mismatch was #1267,
-- which my revision-1 migration caused by hardcoding utf8mb4_unicode_ci).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS roles (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug       VARCHAR(50)  NOT NULL,
    label      VARCHAR(100) NOT NULL,
    system     TINYINT(1)   NOT NULL DEFAULT 0,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_roles_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO roles (slug, label, system) VALUES
    ('owner_admin', 'Owner / Admin', 1),
    ('pharmacist', 'Pharmacist', 0),
    ('billing_clerk', 'Billing Clerk', 0),
    ('purchase_manager', 'Purchase Manager', 0),
    ('staff', 'Staff', 0)
ON DUPLICATE KEY UPDATE label = VALUES(label);

CREATE TABLE IF NOT EXISTS role_permissions (
    id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role    VARCHAR(50) NOT NULL,                    -- roles.slug, not the label
    module  VARCHAR(50) NOT NULL,                    -- a label core/MenuGate.php actually enforces
    allowed TINYINT(1) NOT NULL DEFAULT 0,
    role_id INT UNSIGNED NULL,                       -- denormalised from roles.slug, backfilled below
    UNIQUE KEY uniq_role_module (role, module),
    KEY idx_rp_role_id (role_id)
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

CREATE TABLE IF NOT EXISTS manufacturers (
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

CREATE TABLE IF NOT EXISTS medicines (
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

CREATE TABLE IF NOT EXISTS batches (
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

CREATE TABLE IF NOT EXISTS customers (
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

CREATE TABLE IF NOT EXISTS sales (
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

CREATE TABLE IF NOT EXISTS sale_items (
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
INSERT IGNORE INTO customers (name, type) VALUES ('Walk-in Customer', 'retail');

CREATE TABLE IF NOT EXISTS payments (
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

CREATE TABLE IF NOT EXISTS stock_adjustments (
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

CREATE TABLE IF NOT EXISTS sales_returns (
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
INSERT IGNORE INTO manufacturers (name) VALUES
    ('Sun Pharma'), ('Cipla'), ('Dr. Reddy''s'), ('Mankind'), ('Abbott'),
    ('Alkem'), ('Lupin'), ('Zydus'), ('Glenmark'), ('Torrent'), ('USV'),
    ('GSK Pharma'), ('Alembic'), ('Micro Labs'), ('Pfizer'), ('Bayer'),
    ('Sanofi'), ('FDC Ltd'), ('J&J');

INSERT IGNORE INTO categories (name) VALUES
    ('Analgesic & Antipyretic'), ('Antibiotic'), ('Antacid & PPI'),
    ('Cardiovascular'), ('Antidiabetic'), ('Antihistamine'), ('Respiratory'),
    ('Nutraceutical'), ('Rehydration (ORS)'), ('Antiemetic'),
    ('Hormones & Insulin'), ('Topical & Dermatology');

-- Default role permission matrix for a NEW client. Generated from the app's own two lists —
-- settings.php MATRIX_MENUS (the checkboxes the owner sees) and core/MenuGate.php's enforced labels
-- (the ones that actually gate a page) — by tools/roletest/mkseed.py, so a fresh tenant cannot be
-- born with a checkbox that enforces nothing. 230 rows: 5 roles x 46 modules. Roles are
-- SLUGS, modules are MenuGate labels; that is the pair role-identity.sql converges every tenant on.
-- Owner keeps everything; WhatsApp / Offline Billing live in Administration so only Owner starts
-- ticked for them, and every non-owner row below can be changed in Settings on day one.
INSERT IGNORE INTO role_permissions (role, module, allowed) VALUES

-- owner_admin (Owner / Admin)
    ('owner_admin', 'Dashboard', 1),
    ('owner_admin', 'Retail POS', 1),
    ('owner_admin', 'Wholesale Billing', 1),
    ('owner_admin', 'Sales Invoices', 1),
    ('owner_admin', 'Sales Returns', 1),
    ('owner_admin', 'Customers', 1),
    ('owner_admin', 'Customer Dues', 1),
    ('owner_admin', 'New Purchase', 1),
    ('owner_admin', 'Purchase Invoices', 1),
    ('owner_admin', 'Purchase Returns', 1),
    ('owner_admin', 'Suppliers', 1),
    ('owner_admin', 'Supplier Dues', 1),
    ('owner_admin', 'Products / Medicines', 1),
    ('owner_admin', 'Stock Overview', 1),
    ('owner_admin', 'Medicine Ledger', 1),
    ('owner_admin', 'Batch Management', 1),
    ('owner_admin', 'Expiry Management', 1),
    ('owner_admin', 'Low Stock', 1),
    ('owner_admin', 'Stock Adjustment', 1),
    ('owner_admin', 'Stock Transfer', 1),
    ('owner_admin', 'Prescriptions', 1),
    ('owner_admin', 'Doctors', 1),
    ('owner_admin', 'Manufacturers', 1),
    ('owner_admin', 'Medicine Categories', 1),
    ('owner_admin', 'Schedule / Class', 1),
    ('owner_admin', 'Compliance Register', 1),
    ('owner_admin', 'Payments', 1),
    ('owner_admin', 'Expenses', 1),
    ('owner_admin', 'Cash Book', 1),
    ('owner_admin', 'GST', 1),
    ('owner_admin', 'Sales Reports', 1),
    ('owner_admin', 'Purchase Reports', 1),
    ('owner_admin', 'Stock Reports', 1),
    ('owner_admin', 'Expiry Reports', 1),
    ('owner_admin', 'Profit Reports', 1),
    ('owner_admin', 'GST Reports', 1),
    ('owner_admin', 'Due Reports', 1),
    ('owner_admin', 'Users', 1),
    ('owner_admin', 'Roles & Permissions', 1),
    ('owner_admin', 'WhatsApp', 1),
    ('owner_admin', 'Offline Billing', 1),
    ('owner_admin', 'Store Settings', 1),
    ('owner_admin', 'Invoice Settings', 1),
    ('owner_admin', 'Tax Settings', 1),
    ('owner_admin', 'Audit Logs', 1),
    ('owner_admin', 'My Subscription', 1),

-- pharmacist (Pharmacist)
    ('pharmacist', 'Dashboard', 1),
    ('pharmacist', 'Retail POS', 1),
    ('pharmacist', 'Wholesale Billing', 1),
    ('pharmacist', 'Sales Invoices', 1),
    ('pharmacist', 'Sales Returns', 1),
    ('pharmacist', 'Customers', 1),
    ('pharmacist', 'Customer Dues', 1),
    ('pharmacist', 'New Purchase', 0),
    ('pharmacist', 'Purchase Invoices', 0),
    ('pharmacist', 'Purchase Returns', 0),
    ('pharmacist', 'Suppliers', 0),
    ('pharmacist', 'Supplier Dues', 0),
    ('pharmacist', 'Products / Medicines', 1),
    ('pharmacist', 'Stock Overview', 1),
    ('pharmacist', 'Medicine Ledger', 1),
    ('pharmacist', 'Batch Management', 1),
    ('pharmacist', 'Expiry Management', 1),
    ('pharmacist', 'Low Stock', 1),
    ('pharmacist', 'Stock Adjustment', 1),
    ('pharmacist', 'Stock Transfer', 1),
    ('pharmacist', 'Prescriptions', 1),
    ('pharmacist', 'Doctors', 1),
    ('pharmacist', 'Manufacturers', 1),
    ('pharmacist', 'Medicine Categories', 1),
    ('pharmacist', 'Schedule / Class', 1),
    ('pharmacist', 'Compliance Register', 1),
    ('pharmacist', 'Payments', 1),
    ('pharmacist', 'Expenses', 1),
    ('pharmacist', 'Cash Book', 1),
    ('pharmacist', 'GST', 1),
    ('pharmacist', 'Sales Reports', 1),
    ('pharmacist', 'Purchase Reports', 1),
    ('pharmacist', 'Stock Reports', 1),
    ('pharmacist', 'Expiry Reports', 1),
    ('pharmacist', 'Profit Reports', 1),
    ('pharmacist', 'GST Reports', 1),
    ('pharmacist', 'Due Reports', 1),
    ('pharmacist', 'Users', 0),
    ('pharmacist', 'Roles & Permissions', 0),
    ('pharmacist', 'WhatsApp', 0),
    ('pharmacist', 'Offline Billing', 0),
    ('pharmacist', 'Store Settings', 0),
    ('pharmacist', 'Invoice Settings', 0),
    ('pharmacist', 'Tax Settings', 0),
    ('pharmacist', 'Audit Logs', 0),
    ('pharmacist', 'My Subscription', 0),

-- billing_clerk (Billing Clerk)
    ('billing_clerk', 'Dashboard', 1),
    ('billing_clerk', 'Retail POS', 1),
    ('billing_clerk', 'Wholesale Billing', 1),
    ('billing_clerk', 'Sales Invoices', 1),
    ('billing_clerk', 'Sales Returns', 1),
    ('billing_clerk', 'Customers', 1),
    ('billing_clerk', 'Customer Dues', 1),
    ('billing_clerk', 'New Purchase', 0),
    ('billing_clerk', 'Purchase Invoices', 0),
    ('billing_clerk', 'Purchase Returns', 0),
    ('billing_clerk', 'Suppliers', 0),
    ('billing_clerk', 'Supplier Dues', 0),
    ('billing_clerk', 'Products / Medicines', 0),
    ('billing_clerk', 'Stock Overview', 0),
    ('billing_clerk', 'Medicine Ledger', 0),
    ('billing_clerk', 'Batch Management', 0),
    ('billing_clerk', 'Expiry Management', 0),
    ('billing_clerk', 'Low Stock', 0),
    ('billing_clerk', 'Stock Adjustment', 0),
    ('billing_clerk', 'Stock Transfer', 0),
    ('billing_clerk', 'Prescriptions', 1),
    ('billing_clerk', 'Doctors', 1),
    ('billing_clerk', 'Manufacturers', 1),
    ('billing_clerk', 'Medicine Categories', 1),
    ('billing_clerk', 'Schedule / Class', 1),
    ('billing_clerk', 'Compliance Register', 1),
    ('billing_clerk', 'Payments', 1),
    ('billing_clerk', 'Expenses', 1),
    ('billing_clerk', 'Cash Book', 1),
    ('billing_clerk', 'GST', 1),
    ('billing_clerk', 'Sales Reports', 1),
    ('billing_clerk', 'Purchase Reports', 1),
    ('billing_clerk', 'Stock Reports', 1),
    ('billing_clerk', 'Expiry Reports', 1),
    ('billing_clerk', 'Profit Reports', 1),
    ('billing_clerk', 'GST Reports', 1),
    ('billing_clerk', 'Due Reports', 1),
    ('billing_clerk', 'Users', 0),
    ('billing_clerk', 'Roles & Permissions', 0),
    ('billing_clerk', 'WhatsApp', 0),
    ('billing_clerk', 'Offline Billing', 0),
    ('billing_clerk', 'Store Settings', 0),
    ('billing_clerk', 'Invoice Settings', 0),
    ('billing_clerk', 'Tax Settings', 0),
    ('billing_clerk', 'Audit Logs', 0),
    ('billing_clerk', 'My Subscription', 0),

-- purchase_manager (Purchase Manager)
    ('purchase_manager', 'Dashboard', 1),
    ('purchase_manager', 'Retail POS', 0),
    ('purchase_manager', 'Wholesale Billing', 0),
    ('purchase_manager', 'Sales Invoices', 0),
    ('purchase_manager', 'Sales Returns', 0),
    ('purchase_manager', 'Customers', 0),
    ('purchase_manager', 'Customer Dues', 0),
    ('purchase_manager', 'New Purchase', 1),
    ('purchase_manager', 'Purchase Invoices', 1),
    ('purchase_manager', 'Purchase Returns', 1),
    ('purchase_manager', 'Suppliers', 1),
    ('purchase_manager', 'Supplier Dues', 1),
    ('purchase_manager', 'Products / Medicines', 1),
    ('purchase_manager', 'Stock Overview', 1),
    ('purchase_manager', 'Medicine Ledger', 1),
    ('purchase_manager', 'Batch Management', 1),
    ('purchase_manager', 'Expiry Management', 1),
    ('purchase_manager', 'Low Stock', 1),
    ('purchase_manager', 'Stock Adjustment', 1),
    ('purchase_manager', 'Stock Transfer', 1),
    ('purchase_manager', 'Prescriptions', 0),
    ('purchase_manager', 'Doctors', 0),
    ('purchase_manager', 'Manufacturers', 0),
    ('purchase_manager', 'Medicine Categories', 0),
    ('purchase_manager', 'Schedule / Class', 0),
    ('purchase_manager', 'Compliance Register', 0),
    ('purchase_manager', 'Payments', 0),
    ('purchase_manager', 'Expenses', 0),
    ('purchase_manager', 'Cash Book', 0),
    ('purchase_manager', 'GST', 0),
    ('purchase_manager', 'Sales Reports', 1),
    ('purchase_manager', 'Purchase Reports', 1),
    ('purchase_manager', 'Stock Reports', 1),
    ('purchase_manager', 'Expiry Reports', 1),
    ('purchase_manager', 'Profit Reports', 1),
    ('purchase_manager', 'GST Reports', 1),
    ('purchase_manager', 'Due Reports', 1),
    ('purchase_manager', 'Users', 0),
    ('purchase_manager', 'Roles & Permissions', 0),
    ('purchase_manager', 'WhatsApp', 0),
    ('purchase_manager', 'Offline Billing', 0),
    ('purchase_manager', 'Store Settings', 0),
    ('purchase_manager', 'Invoice Settings', 0),
    ('purchase_manager', 'Tax Settings', 0),
    ('purchase_manager', 'Audit Logs', 0),
    ('purchase_manager', 'My Subscription', 0),

-- staff (Staff)
    ('staff', 'Dashboard', 1),
    ('staff', 'Retail POS', 1),
    ('staff', 'Wholesale Billing', 0),
    ('staff', 'Sales Invoices', 0),
    ('staff', 'Sales Returns', 0),
    ('staff', 'Customers', 0),
    ('staff', 'Customer Dues', 0),
    ('staff', 'New Purchase', 0),
    ('staff', 'Purchase Invoices', 0),
    ('staff', 'Purchase Returns', 0),
    ('staff', 'Suppliers', 0),
    ('staff', 'Supplier Dues', 0),
    ('staff', 'Products / Medicines', 0),
    ('staff', 'Stock Overview', 0),
    ('staff', 'Medicine Ledger', 0),
    ('staff', 'Batch Management', 0),
    ('staff', 'Expiry Management', 0),
    ('staff', 'Low Stock', 0),
    ('staff', 'Stock Adjustment', 0),
    ('staff', 'Stock Transfer', 0),
    ('staff', 'Prescriptions', 0),
    ('staff', 'Doctors', 0),
    ('staff', 'Manufacturers', 0),
    ('staff', 'Medicine Categories', 0),
    ('staff', 'Schedule / Class', 0),
    ('staff', 'Compliance Register', 0),
    ('staff', 'Payments', 0),
    ('staff', 'Expenses', 0),
    ('staff', 'Cash Book', 0),
    ('staff', 'GST', 0),
    ('staff', 'Sales Reports', 0),
    ('staff', 'Purchase Reports', 0),
    ('staff', 'Stock Reports', 0),
    ('staff', 'Expiry Reports', 0),
    ('staff', 'Profit Reports', 0),
    ('staff', 'GST Reports', 0),
    ('staff', 'Due Reports', 0),
    ('staff', 'Users', 0),
    ('staff', 'Roles & Permissions', 0),
    ('staff', 'WhatsApp', 0),
    ('staff', 'Offline Billing', 0),
    ('staff', 'Store Settings', 0),
    ('staff', 'Invoice Settings', 0),
    ('staff', 'Tax Settings', 0),
    ('staff', 'Audit Logs', 0),
    ('staff', 'My Subscription', 0);

-- Fill the denormalised key. Written as a JOIN rather than hard-coded ids because roles.id depends
-- on insertion order.
UPDATE role_permissions rp JOIN roles r ON r.slug = rp.role SET rp.role_id = r.id WHERE rp.role_id IS NULL;

-- Belt and braces for a tenant whose role_permissions predates this file (provisioning ran an older
-- schema): convert any label-spelled rows and fill role_id. Harmless when there are none.
UPDATE role_permissions rp JOIN roles r ON LOWER(rp.role) = LOWER(r.label) SET rp.role = r.slug
    WHERE LOWER(rp.role) <> LOWER(r.slug);
UPDATE role_permissions rp JOIN roles r ON r.slug = rp.role SET rp.role_id = r.id WHERE rp.role_id IS NULL;

-- ------------------------------------------------------------
-- Doctors & Prescriptions
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS doctors (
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

/* doctor_id is declared inside CREATE TABLE sales above — this template was regenerated from a live
   tenant that had already run the statement, and leaving the ADD COLUMN here made MySQL abort the
   whole load with 1060 Duplicate column name 'doctor_id', so every table and view after this point
   was never created. Only the constraint is added now. Found by actually loading the file into a
   server, which none of my earlier text-only checks could do. */
/* Guarded so re-running this template is safe (MySQL has no ADD CONSTRAINT IF NOT EXISTS; errno 121
   was what a second run hit). Same PREPARE pattern role-identity.sql uses. */
SET @hasfk = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales' AND CONSTRAINT_NAME = 'fk_sales_doctor');
SET @sql = IF(@hasfk = 0,
    'ALTER TABLE sales ADD CONSTRAINT fk_sales_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL',
    'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ------------------------------------------------------------
-- Expenses
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS expense_categories (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS expenses (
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

INSERT IGNORE INTO expense_categories (name) VALUES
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

CREATE TABLE IF NOT EXISTS locations (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        code VARCHAR(16) NOT NULL,
        name VARCHAR(120) NOT NULL,
        address VARCHAR(255) DEFAULT NULL,
        city VARCHAR(80) DEFAULT NULL,
        state VARCHAR(80) DEFAULT NULL,
        pincode VARCHAR(10) DEFAULT NULL,
        phone VARCHAR(20) DEFAULT NULL,
        gstin VARCHAR(15) DEFAULT NULL,
        manager_name VARCHAR(120) DEFAULT NULL,
        manager_phone VARCHAR(20) DEFAULT NULL,
        is_main TINYINT(1) NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        notes VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_locations_code (code),
        KEY idx_locations_active (is_active, is_main)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- (replaced the keyless 6-column definition, round 115)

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
