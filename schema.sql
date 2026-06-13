-- ═══════════════════════════════════════════════════════════════════════════
-- KASI COLLABORATOR — C2C MARKETPLACE DATABASE SCHEMA
-- Compatible with: MySQL 5.7+ / MariaDB 10.3+ (via XAMPP)
-- ═══════════════════════════════════════════════════════════════════════════

-- CREATE DATABASE IF NOT EXISTS kasi_collaborator
-- CHARACTER SET utf8mb4
-- COLLATE utf8mb4_unicode_ci;

-- -- USE kasi_collaborator;

-- ───────────────────────────────────────────────────────────────────────────
-- USERS
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    id              INT PRIMARY KEY AUTO_INCREMENT,
    username        VARCHAR(100) UNIQUE NOT NULL,
    email           VARCHAR(150) UNIQUE NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    full_name       VARCHAR(150) NOT NULL,
    role            ENUM('buyer','seller','both','employer','employee','admin') DEFAULT 'buyer',
    phone           VARCHAR(20),
    avatar_url      VARCHAR(255),          -- renamed from profile_picture for consistency with PHP
    bio             TEXT,
    is_verified     TINYINT(1) DEFAULT 0,
    status          ENUM('active','suspended','banned') DEFAULT 'active',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_email    (email),
    KEY idx_username (username),
    KEY idx_role     (role)
);

-- ───────────────────────────────────────────────────────────────────────────
-- VENDOR PROFILES
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS vendor_profiles (
    id               INT PRIMARY KEY AUTO_INCREMENT,
    user_id          INT UNIQUE NOT NULL,
    store_name       VARCHAR(150) NOT NULL,
    store_description TEXT,
    store_logo       VARCHAR(255),
    store_banner     VARCHAR(255),
    -- SA-relevant township business categories
    category         ENUM(
                        'spaza_shop','internet_cafe','salon_barber',
                        'repair_services','food_stall','clothing',
                        'electronics','furniture','transport',
                        'tutoring','other'
                     ) DEFAULT 'other',
    phone_business   VARCHAR(20),
    address          VARCHAR(255),
    city             VARCHAR(100),
    province         VARCHAR(100),          -- SA uses provinces, not generic 'country'
    postal_code      VARCHAR(10),           -- SA postal codes are 4 digits
    bank_name        VARCHAR(100),
    account_holder   VARCHAR(150),
    account_number   VARCHAR(50),
    kyc_verified     TINYINT(1) DEFAULT 0,
    kyc_doc          VARCHAR(255),
    rating           DECIMAL(3,2) DEFAULT 0.00,
    total_reviews    INT DEFAULT 0,
    total_sales      INT DEFAULT 0,
    followers        INT DEFAULT 0,
    response_time    INT COMMENT 'Average response time in minutes',
    is_active        TINYINT(1) DEFAULT 1,
    is_featured      TINYINT(1) DEFAULT 0,
    approved_at      TIMESTAMP NULL,
    rejected_at      TIMESTAMP NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    KEY idx_user_id   (user_id),
    KEY idx_store_name (store_name),
    KEY idx_category  (category)
);

-- ───────────────────────────────────────────────────────────────────────────
-- PRODUCTS
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS products (
    id              INT PRIMARY KEY AUTO_INCREMENT,
    vendor_id       INT NOT NULL,
    name            VARCHAR(255) NOT NULL,
    slug            VARCHAR(255) UNIQUE,
    description     TEXT,
    category        VARCHAR(100),
    price           DECIMAL(10,2) NOT NULL,
    compare_price   DECIMAL(10,2),
    cost_price      DECIMAL(10,2),
    stock_quantity  INT DEFAULT 0,
    sku             VARCHAR(100) UNIQUE,
    status          ENUM('active','inactive','discontinued') DEFAULT 'active',
    is_featured     TINYINT(1) DEFAULT 0,
    approved_at     TIMESTAMP NULL,
    rating          DECIMAL(3,2) DEFAULT 0.00,
    total_reviews   INT DEFAULT 0,
    total_sold      INT DEFAULT 0,
    thumbnail       VARCHAR(255),
    main_image      VARCHAR(255),
    gallery_images  JSON,
    tags            JSON,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (vendor_id) REFERENCES vendor_profiles(id) ON DELETE CASCADE,
    KEY idx_vendor_id (vendor_id),
    KEY idx_category  (category),
    KEY idx_status    (status),
    FULLTEXT idx_search (name, description)
);

-- ───────────────────────────────────────────────────────────────────────────
-- PRODUCT VARIANTS (size, colour, etc.)
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS product_variants (
    id          INT PRIMARY KEY AUTO_INCREMENT,
    product_id  INT NOT NULL,
    name        VARCHAR(100),
    sku         VARCHAR(100),
    price       DECIMAL(10,2),
    stock       INT DEFAULT 0,
    images      JSON,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    KEY idx_product_id (product_id)
);

-- ───────────────────────────────────────────────────────────────────────────
-- CART ITEMS
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cart_items (
    id          INT PRIMARY KEY AUTO_INCREMENT,
    user_id     INT NOT NULL,
    product_id  INT NOT NULL,
    variant_id  INT DEFAULT NULL,
    quantity    INT DEFAULT 1,
    added_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(id)             ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id)          ON DELETE CASCADE,
    FOREIGN KEY (variant_id) REFERENCES product_variants(id)  ON DELETE SET NULL,
    UNIQUE KEY unique_cart (user_id, product_id, variant_id)
);

-- ───────────────────────────────────────────────────────────────────────────
-- ORDERS
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS orders (
    id                  INT PRIMARY KEY AUTO_INCREMENT,
    order_number        VARCHAR(50) UNIQUE NOT NULL,
    buyer_id            INT NOT NULL,
    vendor_id           INT NOT NULL,
    status              ENUM('pending','confirmed','shipped','delivered','cancelled','refunded') DEFAULT 'pending',
    payment_status      ENUM('unpaid','paid','failed','refunded') DEFAULT 'unpaid',
    subtotal            DECIMAL(10,2) NOT NULL,
    tax                 DECIMAL(10,2) DEFAULT 0.00,
    shipping_cost       DECIMAL(10,2) DEFAULT 0.00,
    total               DECIMAL(10,2) NOT NULL,
    shipping_address    TEXT,
    shipping_city       VARCHAR(100),
    shipping_province   VARCHAR(100),          -- SA context
    shipping_postal     VARCHAR(10),
    tracking_number     VARCHAR(100),
    notes               TEXT,
    payment_method      VARCHAR(50),
    payment_reference   VARCHAR(100),
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (buyer_id)  REFERENCES users(id)            ON DELETE CASCADE,
    FOREIGN KEY (vendor_id) REFERENCES vendor_profiles(id)  ON DELETE CASCADE,
    KEY idx_buyer_id   (buyer_id),
    KEY idx_vendor_id  (vendor_id),
    KEY idx_status     (status),
    KEY idx_created_at (created_at)
);

-- ───────────────────────────────────────────────────────────────────────────
-- ORDER ITEMS
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS order_items (
    id          INT PRIMARY KEY AUTO_INCREMENT,
    order_id    INT NOT NULL,
    product_id  INT NOT NULL,
    variant_id  INT DEFAULT NULL,
    quantity    INT NOT NULL,
    unit_price  DECIMAL(10,2) NOT NULL,
    total       DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (order_id)   REFERENCES orders(id)           ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id)         ON DELETE CASCADE,
    FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
);

-- ───────────────────────────────────────────────────────────────────────────
-- MESSAGES (Buyer ↔ Seller Communication)
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS messages (
    id           INT PRIMARY KEY AUTO_INCREMENT,
    sender_id    INT NOT NULL,
    recipient_id INT NOT NULL,
    product_id   INT DEFAULT NULL,
    order_id     INT DEFAULT NULL,
    subject      VARCHAR(255),
    body         TEXT NOT NULL,
    is_read      TINYINT(1) DEFAULT 0,
    read_at      TIMESTAMP NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id)    REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (recipient_id) REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (product_id)   REFERENCES products(id) ON DELETE SET NULL,
    FOREIGN KEY (order_id)     REFERENCES orders(id)   ON DELETE SET NULL,
    KEY idx_sender_id    (sender_id),
    KEY idx_recipient_id (recipient_id),
    KEY idx_created_at   (created_at)
);

-- ───────────────────────────────────────────────────────────────────────────
-- REVIEWS & RATINGS
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS reviews (
    id                INT PRIMARY KEY AUTO_INCREMENT,
    product_id        INT NOT NULL,
    order_id          INT NOT NULL,
    reviewer_id       INT NOT NULL,
    vendor_id         INT NOT NULL,
    rating            TINYINT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    title             VARCHAR(200),
    comment           TEXT,
    verified_purchase TINYINT(1) DEFAULT 1,
    helpful_count     INT DEFAULT 0,
    unhelpful_count   INT DEFAULT 0,
    images            JSON,
    status            ENUM('pending','approved','rejected') DEFAULT 'pending',
    approved_at       TIMESTAMP NULL,
    created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id)   REFERENCES products(id)        ON DELETE CASCADE,
    FOREIGN KEY (order_id)     REFERENCES orders(id)          ON DELETE CASCADE,
    FOREIGN KEY (reviewer_id)  REFERENCES users(id)           ON DELETE CASCADE,
    FOREIGN KEY (vendor_id)    REFERENCES vendor_profiles(id) ON DELETE CASCADE,
    UNIQUE KEY unique_review (product_id, order_id),
    KEY idx_product_id  (product_id),
    KEY idx_reviewer_id (reviewer_id)
);

-- ───────────────────────────────────────────────────────────────────────────
-- VENDOR FOLLOWERS
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS vendor_followers (
    id          INT PRIMARY KEY AUTO_INCREMENT,
    user_id     INT NOT NULL,
    vendor_id   INT NOT NULL,
    followed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)   REFERENCES users(id)            ON DELETE CASCADE,
    FOREIGN KEY (vendor_id) REFERENCES vendor_profiles(id)  ON DELETE CASCADE,
    UNIQUE KEY unique_follow (user_id, vendor_id),
    KEY idx_vendor_id (vendor_id)
);

-- ───────────────────────────────────────────────────────────────────────────
-- WISHLIST
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS wishlist (
    id          INT PRIMARY KEY AUTO_INCREMENT,
    user_id     INT NOT NULL,
    product_id  INT NOT NULL,
    added_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_wishlist (user_id, product_id)
);

-- ───────────────────────────────────────────────────────────────────────────
-- TRANSACTIONS (Payment tracking)
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS transactions (
    id               INT PRIMARY KEY AUTO_INCREMENT,
    order_id         INT NOT NULL,
    user_id          INT NOT NULL,
    amount           DECIMAL(10,2) NOT NULL,
    type             ENUM('payment','refund','payout') DEFAULT 'payment',
    status           ENUM('pending','completed','failed') DEFAULT 'pending',
    payment_gateway  VARCHAR(50),
    reference_id     VARCHAR(100),
    response         JSON,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completed_at     TIMESTAMP NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
    KEY idx_order_id (order_id),
    KEY idx_status   (status)
);

-- ───────────────────────────────────────────────────────────────────────────
-- DISPUTES
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS disputes (
    id               INT PRIMARY KEY AUTO_INCREMENT,
    order_id         INT NOT NULL,
    raised_by        INT NOT NULL,
    reason           VARCHAR(255) NOT NULL,
    description      TEXT,
    status           ENUM('open','resolved','closed','appealed') DEFAULT 'open',
    priority         ENUM('low','medium','high','urgent') DEFAULT 'medium',
    images           JSON,
    resolution       TEXT,
    resolution_date  TIMESTAMP NULL,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id)  REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (raised_by) REFERENCES users(id)  ON DELETE CASCADE,
    KEY idx_status   (status),
    KEY idx_order_id (order_id)
);

-- ───────────────────────────────────────────────────────────────────────────
-- SETTINGS
-- ───────────────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS settings (
    id          INT PRIMARY KEY AUTO_INCREMENT,
    key_name    VARCHAR(100) UNIQUE NOT NULL,
    value       TEXT,
    description TEXT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Default settings (SA-localised)
INSERT IGNORE INTO settings (key_name, value, description) VALUES
('site_name',                 'Kasi Collaborator',       'Site name'),
('site_email',                'admin@kasicollaborator.co.za', 'Admin contact email'),
('commission_rate',           '5',                       'Platform commission percentage'),
('maintenance_mode',          '0',                       'Maintenance mode (0=off, 1=on)'),
('allow_vendor_registration', '1',                       'Allow new vendor registrations'),
('require_vendor_approval',   '1',                       'Require admin approval for vendors'),
('default_currency',          'ZAR',                     'Default currency — South African Rand'),
('shipping_cost',             '50.00',                   'Default shipping cost in Rands'),
('vat_rate',                  '15',                      'SA VAT rate percentage');

-- ───────────────────────────────────────────────────────────────────────────
-- DEFAULT ADMIN USER
-- Password: Admin@1234  (change immediately after first login)
-- Hash generated with PASSWORD_BCRYPT
-- ───────────────────────────────────────────────────────────────────────────
INSERT IGNORE INTO users (username, email, password_hash, full_name, role, is_verified, status)
VALUES (
    'admin',
    'admin@kasicollaborator.co.za',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- Admin@1234
    'Site Administrator',
    'admin',
    1,
    'active'
);
