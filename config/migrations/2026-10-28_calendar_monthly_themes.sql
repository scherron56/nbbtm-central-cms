-- Run once from the repository root with the mysql client:
-- mysql nbbtm_central < config/migrations/2026-10-28_calendar_monthly_themes.sql
-- A separate record for each year/month preserves past themes.
CREATE TABLE calendar_monthly_themes (
    month_start DATE NOT NULL COMMENT 'First day of the year/month this theme belongs to',
    monthly_theme VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (month_start),
    CONSTRAINT calendar_theme_month CHECK (
        month_start BETWEEN '1900-01-01' AND '2200-12-01' AND DAY(month_start) = 1
    ),
    CONSTRAINT calendar_theme_text CHECK (CHAR_LENGTH(TRIM(monthly_theme)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SOURCE config/mysql/calendar_month_grid.sql;
