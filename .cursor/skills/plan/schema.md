# system_settings

`system_settings` already exists. Run the `CREATE TABLE` only if the table is missing. Always run the `INSERT`.

`booking_status`: `1` = new bookings enabled, `0` = new bookings disabled.

```sql
CREATE TABLE IF NOT EXISTS `system_settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `group_key` VARCHAR(32) NOT NULL,
  `setting_key` VARCHAR(64) NOT NULL,
  `setting_value` TEXT NULL,
  `value_type` VARCHAR(20) NOT NULL DEFAULT 'string',
  `description` VARCHAR(255) NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `system_settings_setting_key_unique` (`setting_key`),
  KEY `system_settings_group_key_index` (`group_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `system_settings` (`group_key`, `setting_key`, `setting_value`, `value_type`, `description`)
VALUES ('scheduling', 'booking_status', '1', 'integer', '1 = new bookings enabled, 0 = new bookings disabled')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;
```
