CREATE TABLE IF NOT EXISTS bookings (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slot_start        DATETIME     NOT NULL,
    slot_end          DATETIME     NOT NULL,
    customer_name     VARCHAR(120) NOT NULL,
    customer_phone    VARCHAR(30)  NOT NULL,
    status            ENUM('confirmed', 'cancelled') NOT NULL DEFAULT 'confirmed',
    active_slot_start DATETIME GENERATED ALWAYS AS (
        CASE WHEN status = 'confirmed' THEN slot_start ELSE NULL END
    ) STORED,
    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_at      TIMESTAMP    NULL DEFAULT NULL,

    UNIQUE KEY uq_bookings_active_slot (active_slot_start),
    KEY idx_bookings_slot_start (slot_start),
    KEY idx_bookings_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
