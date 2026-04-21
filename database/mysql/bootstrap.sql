CREATE DATABASE IF NOT EXISTS `sistem_pos_central`
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

CREATE DATABASE IF NOT EXISTS `sistem_pos_branch_001`
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

CREATE DATABASE IF NOT EXISTS `sistem_pos_branch_002`
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

-- Optional least-privilege users. Adjust host and password before use.
-- CREATE USER IF NOT EXISTS 'pos_central'@'127.0.0.1' IDENTIFIED BY 'change-this-password';
-- CREATE USER IF NOT EXISTS 'pos_branch_001'@'127.0.0.1' IDENTIFIED BY 'change-this-password';
-- CREATE USER IF NOT EXISTS 'pos_branch_002'@'127.0.0.1' IDENTIFIED BY 'change-this-password';
--
-- GRANT ALL PRIVILEGES ON `sistem_pos_central`.* TO 'pos_central'@'127.0.0.1';
-- GRANT ALL PRIVILEGES ON `sistem_pos_branch_001`.* TO 'pos_branch_001'@'127.0.0.1';
-- GRANT ALL PRIVILEGES ON `sistem_pos_branch_002`.* TO 'pos_branch_002'@'127.0.0.1';
-- FLUSH PRIVILEGES;
