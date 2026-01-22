-- Table for return requests
CREATE TABLE IF NOT EXISTS `return_requests` (
    `return_id` INT PRIMARY KEY AUTO_INCREMENT,
    `order_id` INT NOT NULL,
    `cust_id` INT NOT NULL,
    `return_reason` TEXT NOT NULL,
    `return_quantity` INT NOT NULL,
    `return_status` ENUM('pending', 'approved', 'declined') NOT NULL DEFAULT 'pending',
    `request_date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `processed_date` TIMESTAMP NULL DEFAULT NULL,
    `processed_by` INT DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    FOREIGN KEY (`order_id`) REFERENCES `orders`(`order_id`),
    FOREIGN KEY (`cust_id`) REFERENCES `customers`(`cust_id`),
    FOREIGN KEY (`processed_by`) REFERENCES `users`(`id`)
);

-- Table for return request audit logs
CREATE TABLE IF NOT EXISTS `return_audit_log` (
    `log_id` INT PRIMARY KEY AUTO_INCREMENT,
    `return_id` INT NOT NULL,
    `status_from` VARCHAR(50) DEFAULT NULL,
    `status_to` VARCHAR(50) NOT NULL,
    `changed_by` INT NOT NULL,
    `change_date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `notes` TEXT DEFAULT NULL,
    FOREIGN KEY (`return_id`) REFERENCES `return_requests`(`return_id`),
    FOREIGN KEY (`changed_by`) REFERENCES `users`(`id`)
); 