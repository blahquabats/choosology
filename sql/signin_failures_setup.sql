-- Failed sign-in attempts, for the limit in lib/signin-helpers.php
-- (choosology_signin_ensure_schema() creates it automatically). The typed
-- name or email is stored only as a SHA-256 key. Safe to re-run.
CREATE TABLE IF NOT EXISTS signin_failures (
	id INT UNSIGNED NOT NULL AUTO_INCREMENT,
	ident CHAR(64) NOT NULL,
	ip VARCHAR(45) NOT NULL DEFAULT '',
	failed_at DATETIME NOT NULL,
	PRIMARY KEY (id),
	KEY ident_time (ident, failed_at),
	KEY ip_time (ip, failed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
