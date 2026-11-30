ALTER TABLE `#__dharma_mcp_confirmations` DROP COLUMN `payload_json`;

CREATE TABLE IF NOT EXISTS `#__dharma_mcp_rate` (
  `bucket` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `minute` int unsigned NOT NULL,
  `hits` int unsigned NOT NULL,
  PRIMARY KEY (`bucket`, `minute`),
  KEY `idx_minute` (`minute`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `#__dharma_mcp_oauth_refresh` ADD COLUMN `used_at` datetime DEFAULT NULL;
