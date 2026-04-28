CREATE DATABASE IF NOT EXISTS meridian CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS meridian_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON meridian.* TO 'meridian'@'%';
GRANT ALL PRIVILEGES ON meridian_test.* TO 'meridian'@'%';
FLUSH PRIVILEGES;
