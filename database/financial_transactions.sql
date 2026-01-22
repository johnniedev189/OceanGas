CREATE TABLE IF NOT EXISTS `financial_transactions` (
    `transaction_id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT DEFAULT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `transaction_type` ENUM('sale', 'return', 'procurement') NOT NULL,
    `status` ENUM('pending', 'approved', 'declined') DEFAULT 'pending',
    `transaction_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `notes` TEXT,
    FOREIGN KEY (`order_id`) REFERENCES `orders`(`order_id`) ON DELETE SET NULL
); 