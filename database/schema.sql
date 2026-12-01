CREATE TABLE IF NOT EXISTS contacts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(254) NOT NULL,
    phone VARCHAR(10) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contacts_email (email),
    UNIQUE KEY uq_contacts_phone (phone),
    KEY idx_contacts_created_at_id (created_at DESC, id DESC),
    CONSTRAINT chk_contacts_phone_format CHECK (
        phone IS NULL OR (
            CHAR_LENGTH(phone) = 9
            AND REGEXP_LIKE(phone, '^09[0-9]{7}$', 'c')
        )
    )
) ENGINE = InnoDB DEFAULT CHARACTER SET = utf8mb4 COLLATE = utf8mb4_0900_as_ci;
