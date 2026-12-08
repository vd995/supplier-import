-- MySQL runs the files of this folder once: at its very first start, when its data folder
-- is still empty. By then the main database and the user "app" exist already, made from
-- the MYSQL_... values in docker-compose.yml.
--
-- This file adds the database that the automated tests use, so that a test never touches
-- the data of the running application.
CREATE DATABASE IF NOT EXISTS supplier_import_test;

-- In a GRANT, an underscore in a database name stands for "any one character". The
-- backslashes make it mean exactly this name and no other.
GRANT ALL PRIVILEGES ON `supplier\_import\_test`.* TO 'app'@'%';
