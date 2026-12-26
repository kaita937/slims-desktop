-- SLiMS Desktop v9.8.1 automatic migration
-- Records desktop release metadata safely without altering existing user data
INSERT INTO `setting` (`setting_name`, `setting_value`)
VALUES ('slims_desktop_schema_version', 's:5:"9.8.1";')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);
