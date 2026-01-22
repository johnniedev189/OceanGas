-- 1. Add credit-related fields to customers table
ALTER TABLE customers
  ADD COLUMN credit_limit DECIMAL(10,2) DEFAULT 0 AFTER email,
  ADD COLUMN credit_terms INT DEFAULT 0 AFTER credit_limit,
  ADD COLUMN current_balance DECIMAL(10,2) DEFAULT 0 AFTER credit_terms,
  ADD COLUMN credit_status ENUM('none','pending','approved','rejected') DEFAULT 'none' AFTER current_balance,
  ADD COLUMN kyc_id VARCHAR(100) AFTER credit_status,
  ADD COLUMN kyc_mobile VARCHAR(20) AFTER kyc_id;

-- 2. Create credit_applications table
CREATE TABLE IF NOT EXISTS credit_applications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  kyc_id VARCHAR(100) NOT NULL,
  kyc_mobile VARCHAR(20) NOT NULL,
  status ENUM('pending','approved','rejected') DEFAULT 'pending',
  applied_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  approved_at DATETIME NULL,
  credit_limit DECIMAL(10,2) NULL,
  credit_terms INT NULL,
  admin_notes TEXT NULL,
  FOREIGN KEY (customer_id) REFERENCES customers(id)
);

-- 3. Create payments table
CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  order_id INT NULL,
  amount DECIMAL(10,2) NOT NULL,
  method VARCHAR(50) NOT NULL,
  transaction_id VARCHAR(100) NOT NULL,
  status ENUM('pending','verified','rejected') DEFAULT 'pending',
  submitted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  verified_at DATETIME NULL,
  admin_notes TEXT NULL,
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (order_id) REFERENCES orders(id)
);

-- 4. Update orders table for credit tracking
ALTER TABLE orders
  ADD COLUMN payment_status ENUM('paid','on_account','pending') DEFAULT 'pending' AFTER total,
  ADD COLUMN due_date DATETIME NULL AFTER payment_status; 