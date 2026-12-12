-- The test suite uses its own database (see src/Server/phpunit.xml).
CREATE DATABASE IF NOT EXISTS regalcms_test;
GRANT ALL ON regalcms_test.* TO 'regal'@'%';
