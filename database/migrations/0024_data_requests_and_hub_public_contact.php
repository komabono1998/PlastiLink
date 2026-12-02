<?php
declare(strict_types=1);

return [
    'up' => function (PDO $pdo): void {
        // Public requests to see, correct or delete personal data (answered by the Super Administrator)
        $pdo->exec("CREATE TABLE data_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            reference VARCHAR(20) NULL UNIQUE,
            request_type ENUM('access','correct','delete') NOT NULL,
            full_name VARCHAR(150) NOT NULL,
            phone_e164 VARCHAR(20) NOT NULL,
            email VARCHAR(150) NULL,
            details VARCHAR(1000) NULL,
            status ENUM('new','in_progress','completed','refused') NOT NULL DEFAULT 'new',
            admin_note VARCHAR(1000) NULL,
            handled_by INT UNSIGNED NULL,
            handled_at DATETIME NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_data_requests_status (status, id),
            KEY idx_data_requests_ip (ip_address, created_at),
            CONSTRAINT fk_data_requests_user FOREIGN KEY (handled_by) REFERENCES users (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Shown to the public next to a hub on the landing-page map
        $pdo->exec('ALTER TABLE collection_hubs
            ADD COLUMN opening_hours VARCHAR(120) NULL AFTER address_note,
            ADD COLUMN public_phone VARCHAR(20) NULL AFTER opening_hours');
    },

    'down' => function (PDO $pdo): void {
        $pdo->exec('ALTER TABLE collection_hubs DROP COLUMN public_phone, DROP COLUMN opening_hours');
        $pdo->exec('DROP TABLE data_requests');
    },
];
