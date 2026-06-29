-- ============================================================
-- KASFLOW — Database Schema
-- Aplikasi Pencatatan Keuangan Pribadi
-- Jalankan di phpMyAdmin atau terminal MySQL
-- ============================================================

CREATE DATABASE IF NOT EXISTS kasflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kasflow;

-- ------------------------------------------------------------
-- Table: users
-- ------------------------------------------------------------
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Table: transactions
-- ------------------------------------------------------------
CREATE TABLE transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    date DATE NOT NULL,
    store VARCHAR(150) NOT NULL,
    category VARCHAR(50) NOT NULL DEFAULT 'lainnya',
    amount BIGINT NOT NULL DEFAULT 0,
    type ENUM('expense','income') NOT NULL DEFAULT 'expense',
    notes TEXT DEFAULT NULL,
    source ENUM('manual','scan') NOT NULL DEFAULT 'manual',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Table: transaction_items  (item belanja dari hasil scan / manual)
-- ------------------------------------------------------------
CREATE TABLE transaction_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    price BIGINT NOT NULL DEFAULT 0,
    qty INT NOT NULL DEFAULT 1,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Table: budgets  (anggaran per kategori per bulan)
-- ------------------------------------------------------------
CREATE TABLE budgets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    category VARCHAR(50) NOT NULL,
    amount BIGINT NOT NULL DEFAULT 0,
    month CHAR(7) NOT NULL,  -- format: YYYY-MM
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_budget (user_id, category, month),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- SEED DATA
-- ============================================================

-- Default user (password: kasflow123)
INSERT INTO users (name, email, password) VALUES
('Manuel', 'manuel@kasflow.id', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- Sample transactions (user_id = 1)
INSERT INTO transactions (user_id, date, store, category, amount, type, notes, source) VALUES
(1, '2026-06-26', 'Starbucks Reserve', 'makanan',   75000,   'expense', 'Kerja remote', 'manual'),
(1, '2026-06-25', 'Alfamart Sudirman','belanja',    134500,  'expense', '', 'scan'),
(1, '2026-06-24', 'Gojek',            'transportasi',28000,  'expense', '', 'manual'),
(1, '2026-06-23', 'Apotek Kimia Farma','kesehatan', 87000,   'expense', '', 'scan'),
(1, '2026-06-22', 'Spotify Premium',  'hiburan',    54990,   'expense', 'Langganan bulanan', 'manual'),
(1, '2026-06-21', 'Kantor — Gaji',    'lainnya',    8500000, 'income',  'Gaji bulan Juni', 'manual'),
(1, '2026-06-20', 'Mie Ayam Pak Budi','makanan',    25000,   'expense', '', 'manual'),
(1, '2026-06-19', 'PLN Mobile',       'tagihan',    215000,  'expense', 'Token listrik', 'manual'),
(1, '2026-06-18', 'Gramedia',         'pendidikan', 185000,  'expense', '', 'scan'),
(1, '2026-06-17', 'Transmart Carrefour','belanja',  425000,  'expense', '', 'scan'),
(1, '2026-05-31', 'Kantor — Gaji',    'lainnya',    8500000, 'income',  'Gaji bulan Mei', 'manual'),
(1, '2026-05-28', 'KFC Galaxy',       'makanan',    112000,  'expense', 'Makan bareng keluarga', 'scan'),
(1, '2026-05-25', 'Alfamart',         'belanja',    89000,   'expense', '', 'scan'),
(1, '2026-05-22', 'Grab',             'transportasi',45000,  'expense', '', 'manual'),
(1, '2026-05-20', 'Netflix',          'hiburan',    65000,   'expense', '', 'manual');

-- Sample items untuk beberapa transaksi
INSERT INTO transaction_items (transaction_id, name, price, qty) VALUES
(1, 'Cold Brew', 55000, 1),
(1, 'Croissant', 20000, 1),
(2, 'Indomie Goreng', 3500, 5),
(2, 'Teh Botol', 5000, 3),
(2, 'Roti Tawar', 12000, 1),
(3, 'GoRide', 28000, 1),
(4, 'Vitamin C 1000mg', 45000, 1),
(4, 'Paracetamol', 12000, 1),
(4, 'Masker 50pcs', 30000, 1),
(5, 'Spotify Premium Family', 54990, 1),
(9, 'Atomic Habits', 125000, 1),
(9, 'Buku Catatan', 60000, 1);
