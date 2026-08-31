-- Idempotent migration: atomic, bounded-window rate limiting for the controller.
CREATE TABLE IF NOT EXISTS `license_rate_limits` (
    `bucket_key`        CHAR(64)     NOT NULL PRIMARY KEY,
    `endpoint`          VARCHAR(64)  NOT NULL,
    `window_started_at` DATETIME     NOT NULL,
    `attempt_count`     INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at`        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    KEY `idx_updated_at` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
