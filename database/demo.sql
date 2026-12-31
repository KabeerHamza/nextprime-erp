
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `branch`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `branch` (
  `branchID` varchar(64) NOT NULL COMMENT '	',
  `branchname` varchar(45) DEFAULT NULL,
  `branchhead` varchar(45) NOT NULL,
  `state` varchar(45) DEFAULT NULL,
  `lga` varchar(45) DEFAULT NULL,
  `location` varchar(45) DEFAULT NULL,
  `createdby` varchar(45) DEFAULT NULL,
  `closure_status` int(11) NOT NULL,
  PRIMARY KEY (`branchID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `branch` WRITE;
/*!40000 ALTER TABLE `branch` DISABLE KEYS */;
INSERT INTO `branch` VALUES ('B01','Main Branch','S01','33','719','Abuja','superadmin',1);
/*!40000 ALTER TABLE `branch` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `config` (
  `name` varchar(64) NOT NULL,
  `value` varchar(1024) DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `config` WRITE;
/*!40000 ALTER TABLE `config` DISABLE KEYS */;
/*!40000 ALTER TABLE `config` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `delegated_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `delegated_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `delegated_by` varchar(62) NOT NULL,
  `userID` varchar(62) NOT NULL,
  `permID` int(11) NOT NULL,
  `expiry_date` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `delegated_lookup` (`userID`,`permID`,`expiry_date`),
  KEY `delegated_by_user_fk` (`delegated_by`),
  KEY `delegated_permission_fk` (`permID`),
  CONSTRAINT `delegated_permission_fk` FOREIGN KEY (`permID`) REFERENCES `permission` (`permID`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `delegated_permissions` WRITE;
/*!40000 ALTER TABLE `delegated_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `delegated_permissions` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `login_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `login_attempts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(64) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `attempted_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_login_attempts` (`username`,`ip`,`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `login_attempts` WRITE;
/*!40000 ALTER TABLE `login_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_attempts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_account`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_account` (
  `account_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `group_id` int(10) unsigned NOT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(150) NOT NULL,
  `opening_balance` decimal(18,2) NOT NULL DEFAULT 0.00,
  `opening_type` enum('Dr','Cr') NOT NULL DEFAULT 'Dr',
  `system_key` varchar(30) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`account_id`),
  UNIQUE KEY `uq_np_account_code` (`company_id`,`code`),
  UNIQUE KEY `uq_np_account_name` (`company_id`,`name`),
  UNIQUE KEY `uq_np_account_system` (`company_id`,`system_key`),
  KEY `ix_np_account_group` (`group_id`),
  CONSTRAINT `fk_np_account_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_account_group` FOREIGN KEY (`group_id`) REFERENCES `np_account_group` (`group_id`)
) ENGINE=InnoDB AUTO_INCREMENT=1052 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_account` WRITE;
/*!40000 ALTER TABLE `np_account` DISABLE KEYS */;
INSERT INTO `np_account` VALUES (1,1,14,'1000','Cash',0.00,'Dr','cash',NULL,1,'S011','2026-10-16 14:33:37',NULL),(2,1,13,'1010','Bank Account',0.00,'Dr','bank',NULL,1,'S011','2026-10-16 14:33:37',NULL),(3,1,7,'2100','VAT Output',0.00,'Dr','vat_output',NULL,1,'S011','2026-10-16 14:33:37',NULL),(4,1,1,'3000','Capital',0.00,'Dr','capital',NULL,1,'S011','2026-10-16 14:33:37',NULL),(5,1,19,'4000','Sales',0.00,'Dr','sales',NULL,1,'S011','2026-10-16 14:33:37',NULL),(6,1,22,'5000','Purchases',0.00,'Dr','purchases',NULL,1,'S011','2026-10-16 14:33:37',NULL),(7,1,24,'6000','General Expenses',0.00,'Dr','expenses',NULL,1,'S011','2026-10-16 14:33:37',NULL),(8,1,24,'6100','Discount Allowed',0.00,'Dr','discount',NULL,1,'S011','2026-10-16 14:33:37',NULL),(29,1,15,'C00001','Danjuma Retail Stores',1000000.00,'Cr',NULL,'Customer ledger',1,'S011','2026-10-16 15:58:10','2026-12-31 14:07:29'),(49,1,7,'2110','VAT Input',0.00,'Dr','vat_input',NULL,1,NULL,'2026-10-17 13:39:10',NULL),(125,13,315,'1000','Cash',0.00,'Dr','cash',NULL,1,'S011','2026-10-18 08:05:51',NULL),(126,13,314,'1010','Bank Account',0.00,'Dr','bank',NULL,1,'S011','2026-10-18 08:05:51',NULL),(127,13,308,'2100','VAT Output',0.00,'Dr','vat_output',NULL,1,'S011','2026-10-18 08:05:51',NULL),(128,13,308,'2110','VAT Input',0.00,'Dr','vat_input',NULL,1,'S011','2026-10-18 08:05:51',NULL),(129,13,302,'3000','Capital',0.00,'Dr','capital',NULL,1,'S011','2026-10-18 08:05:51',NULL),(130,13,320,'4000','Sales',0.00,'Dr','sales',NULL,1,'S011','2026-10-18 08:05:51',NULL),(131,13,323,'5000','Purchases',0.00,'Dr','purchases',NULL,1,'S011','2026-10-18 08:05:51',NULL),(132,13,325,'6000','General Expenses',0.00,'Dr','expenses',NULL,1,'S011','2026-10-18 08:05:51',NULL),(133,13,325,'6100','Discount Allowed',0.00,'Dr','discount',NULL,1,'S011','2026-10-18 08:05:51',NULL),(144,13,320,'4100','Sales Returns',0.00,'Dr','sales_returns',NULL,1,NULL,'2026-10-19 09:31:26',NULL),(145,1,19,'4100','Sales Returns',0.00,'Dr','sales_returns',NULL,1,NULL,'2026-10-19 09:31:26',NULL),(169,13,309,'S00001','Unity Wholesale Ltd',10000000.00,'Dr',NULL,'Supplier ledger',1,'S011','2026-10-19 09:50:06','2026-12-31 14:07:29'),(271,13,308,'2120','WHT Payable',0.00,'Dr','wht_payable',NULL,1,NULL,'2026-10-19 12:12:23',NULL),(272,1,7,'2120','WHT Payable',0.00,'Dr','wht_payable',NULL,1,NULL,'2026-10-19 12:12:23',NULL),(274,13,308,'2130','VAT Payable',0.00,'Dr','vat_payable',NULL,1,NULL,'2026-10-19 12:12:23',NULL),(275,1,7,'2130','VAT Payable',0.00,'Dr','vat_payable',NULL,1,NULL,'2026-10-19 12:12:23',NULL),(843,1,13,'1020','Zenith Bank Current',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:48:48',NULL),(844,1,24,'6200','Salaries & Wages',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:48:49',NULL),(845,1,24,'6210','Office Rent',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:48:49',NULL),(846,1,24,'6220','Electricity & Diesel',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:48:49',NULL),(847,1,24,'6230','Internet & Data',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:48:49',NULL),(848,1,24,'6240','Transport & Fuel',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:48:49',NULL),(849,1,20,'4200','Consultancy Income',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:48:50',NULL),(850,1,15,'C00002','Sahel Logistics Ltd',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:48:50',NULL),(851,1,15,'C00003','Amana Microfinance Bank',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:48:50',NULL),(852,1,15,'C00004','Gidan Haske Specialist Hospital',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:48:51',NULL),(853,1,15,'C00005','Northfield International Schools',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:48:51',NULL),(854,1,15,'C00006','Zuma Agro Processing Ltd',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:48:51',NULL),(855,1,15,'C00007','Bello & Sons Trading Co',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:48:51',NULL),(856,1,8,'S00001','Techno Distributors Nigeria Ltd',0.00,'Cr',NULL,'Supplier ledger',1,'S011','2026-10-20 11:48:52',NULL),(857,1,8,'S00002','Netlink Supplies Abuja',0.00,'Cr',NULL,'Supplier ledger',1,'S011','2026-10-20 11:48:52',NULL),(858,1,8,'S00003','Bright Power Solutions',0.00,'Cr',NULL,'Supplier ledger',1,'S011','2026-10-20 11:48:53',NULL),(859,1,8,'S00004','Office Plus Stationers',0.00,'Cr',NULL,'Supplier ledger',1,'S011','2026-10-20 11:48:53',NULL),(860,1,8,'S00005','Nassarawa GRA Properties Ltd',0.00,'Cr',NULL,'Supplier ledger',1,'S011','2026-10-20 11:48:53',NULL),(1031,13,314,'1020','Jaiz Bank Current',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:56:50',NULL),(1032,13,325,'6200','Staff Salaries',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:56:50',NULL),(1033,13,325,'6210','Campus Rent',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:56:51',NULL),(1034,13,325,'6220','Electricity & Generator',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:56:51',NULL),(1035,13,325,'6230','Internet & Cloud Services',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:56:51',NULL),(1036,13,324,'6250','Instructor Fees',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:56:52',NULL),(1037,13,320,'4200','Tuition Fees',0.00,'Dr',NULL,NULL,1,'S011','2026-10-20 11:56:52',NULL),(1038,13,316,'C00001','Aisha Bello',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:56:53',NULL),(1039,13,316,'C00002','Ibrahim Musa',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:56:53',NULL),(1040,13,316,'C00003','Chiamaka Okafor',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:56:53',NULL),(1041,13,316,'C00004','Yusuf Abdullahi',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:56:54',NULL),(1042,13,316,'C00005','Maryam Sadiq',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:56:54',NULL),(1043,13,316,'C00006','Sahel Logistics Ltd (Staff Training)',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:56:55',NULL),(1044,13,316,'C00007','Northern Youth Skills Foundation',0.00,'Dr',NULL,'Customer ledger',1,'S011','2026-10-20 11:56:55',NULL),(1045,13,309,'S00002','Zaria Book Distributors',0.00,'Cr',NULL,'Supplier ledger',1,'S011','2026-10-20 11:56:56',NULL),(1046,13,309,'S00003','Pi Hub Electronics',0.00,'Cr',NULL,'Supplier ledger',1,'S011','2026-10-20 11:56:56',NULL),(1047,13,309,'S00004','Kano Print & Branding',0.00,'Cr',NULL,'Supplier ledger',1,'S011','2026-10-20 11:56:57',NULL),(1048,13,309,'S00005','Alhaji Sani Properties',0.00,'Cr',NULL,'Supplier ledger',1,'S011','2026-10-20 11:56:57',NULL),(1049,13,309,'S00006','Dr. Fatima Sule Consulting',0.00,'Cr',NULL,'Supplier ledger',1,'S011','2026-10-20 11:56:58',NULL),(1050,1,4,'2200','Bank of Industry Term Loan',0.00,'Cr',NULL,NULL,1,'S011','2026-10-20 11:58:41',NULL),(1051,13,306,'2200','Founders\' Loan',0.00,'Cr',NULL,NULL,1,'S011','2026-10-20 11:58:42',NULL);
/*!40000 ALTER TABLE `np_account` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_account_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_account_group` (
  `group_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `parent_id` int(10) unsigned DEFAULT NULL,
  `nature` enum('Asset','Liability','Equity','Income','Expense') NOT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`group_id`),
  UNIQUE KEY `uq_np_group` (`company_id`,`name`),
  KEY `ix_np_group_parent` (`parent_id`),
  CONSTRAINT `fk_np_group_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_group_parent` FOREIGN KEY (`parent_id`) REFERENCES `np_account_group` (`group_id`)
) ENGINE=InnoDB AUTO_INCREMENT=1702 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_account_group` WRITE;
/*!40000 ALTER TABLE `np_account_group` DISABLE KEYS */;
INSERT INTO `np_account_group` VALUES (1,1,'Capital Account',NULL,'Equity',1,1,'2026-10-16 14:33:37'),(2,1,'Reserves & Surplus',1,'Equity',1,2,'2026-10-16 14:33:37'),(3,1,'Loans (Liability)',NULL,'Liability',1,3,'2026-10-16 14:33:37'),(4,1,'Secured Loans',3,'Liability',1,4,'2026-10-16 14:33:37'),(5,1,'Unsecured Loans',3,'Liability',1,5,'2026-10-16 14:33:37'),(6,1,'Current Liabilities',NULL,'Liability',1,6,'2026-10-16 14:33:37'),(7,1,'Duties & Taxes',6,'Liability',1,7,'2026-10-16 14:33:37'),(8,1,'Sundry Creditors',6,'Liability',1,8,'2026-10-16 14:33:37'),(9,1,'Provisions',6,'Liability',1,9,'2026-10-16 14:33:37'),(10,1,'Fixed Assets',NULL,'Asset',1,10,'2026-10-16 14:33:37'),(11,1,'Investments',NULL,'Asset',1,11,'2026-10-16 14:33:37'),(12,1,'Current Assets',NULL,'Asset',1,12,'2026-10-16 14:33:37'),(13,1,'Bank Accounts',12,'Asset',1,13,'2026-10-16 14:33:37'),(14,1,'Cash-in-Hand',12,'Asset',1,14,'2026-10-16 14:33:37'),(15,1,'Sundry Debtors',12,'Asset',1,15,'2026-10-16 14:33:37'),(16,1,'Stock-in-Hand',12,'Asset',1,16,'2026-10-16 14:33:37'),(17,1,'Deposits (Asset)',12,'Asset',1,17,'2026-10-16 14:33:37'),(18,1,'Loans & Advances (Asset)',12,'Asset',1,18,'2026-10-16 14:33:37'),(19,1,'Sales Accounts',NULL,'Income',1,19,'2026-10-16 14:33:37'),(20,1,'Direct Income',NULL,'Income',1,20,'2026-10-16 14:33:37'),(21,1,'Indirect Income',NULL,'Income',1,21,'2026-10-16 14:33:37'),(22,1,'Purchase Accounts',NULL,'Expense',1,22,'2026-10-16 14:33:37'),(23,1,'Direct Expenses',NULL,'Expense',1,23,'2026-10-16 14:33:37'),(24,1,'Indirect Expenses',NULL,'Expense',1,24,'2026-10-16 14:33:37'),(25,1,'Suspense Account',NULL,'Liability',1,25,'2026-10-16 14:33:37'),(302,13,'Capital Account',NULL,'Equity',1,1,'2026-10-18 08:05:51'),(303,13,'Reserves & Surplus',302,'Equity',1,2,'2026-10-18 08:05:51'),(304,13,'Loans (Liability)',NULL,'Liability',1,3,'2026-10-18 08:05:51'),(305,13,'Secured Loans',304,'Liability',1,4,'2026-10-18 08:05:51'),(306,13,'Unsecured Loans',304,'Liability',1,5,'2026-10-18 08:05:51'),(307,13,'Current Liabilities',NULL,'Liability',1,6,'2026-10-18 08:05:51'),(308,13,'Duties & Taxes',307,'Liability',1,7,'2026-10-18 08:05:51'),(309,13,'Sundry Creditors',307,'Liability',1,8,'2026-10-18 08:05:51'),(310,13,'Provisions',307,'Liability',1,9,'2026-10-18 08:05:51'),(311,13,'Fixed Assets',NULL,'Asset',1,10,'2026-10-18 08:05:51'),(312,13,'Investments',NULL,'Asset',1,11,'2026-10-18 08:05:51'),(313,13,'Current Assets',NULL,'Asset',1,12,'2026-10-18 08:05:51'),(314,13,'Bank Accounts',313,'Asset',1,13,'2026-10-18 08:05:51'),(315,13,'Cash-in-Hand',313,'Asset',1,14,'2026-10-18 08:05:51'),(316,13,'Sundry Debtors',313,'Asset',1,15,'2026-10-18 08:05:51'),(317,13,'Stock-in-Hand',313,'Asset',1,16,'2026-10-18 08:05:51'),(318,13,'Deposits (Asset)',313,'Asset',1,17,'2026-10-18 08:05:51'),(319,13,'Loans & Advances (Asset)',313,'Asset',1,18,'2026-10-18 08:05:51'),(320,13,'Sales Accounts',NULL,'Income',1,19,'2026-10-18 08:05:51'),(321,13,'Direct Income',NULL,'Income',1,20,'2026-10-18 08:05:51'),(322,13,'Indirect Income',NULL,'Income',1,21,'2026-10-18 08:05:51'),(323,13,'Purchase Accounts',NULL,'Expense',1,22,'2026-10-18 08:05:51'),(324,13,'Direct Expenses',NULL,'Expense',1,23,'2026-10-18 08:05:51'),(325,13,'Indirect Expenses',NULL,'Expense',1,24,'2026-10-18 08:05:51'),(326,13,'Suspense Account',NULL,'Liability',1,25,'2026-10-18 08:05:51');
/*!40000 ALTER TABLE `np_account_group` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_backup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_backup` (
  `backup_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `file_name` varchar(120) NOT NULL,
  `size_bytes` bigint(20) unsigned NOT NULL DEFAULT 0,
  `tables` int(11) NOT NULL DEFAULT 0,
  `row_count` bigint(20) unsigned NOT NULL DEFAULT 0,
  `sha256` char(64) DEFAULT NULL,
  `kind` enum('Manual','Automatic') NOT NULL DEFAULT 'Manual',
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`backup_id`),
  UNIQUE KEY `uq_np_backup_file` (`file_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_backup` WRITE;
/*!40000 ALTER TABLE `np_backup` DISABLE KEYS */;
/*!40000 ALTER TABLE `np_backup` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_backup_event`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_backup_event` (
  `event_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `backup_id` int(10) unsigned DEFAULT NULL,
  `file_name` varchar(120) NOT NULL,
  `action` varchar(30) NOT NULL,
  `detail` varchar(255) DEFAULT NULL,
  `staff_id` varchar(15) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`event_id`),
  KEY `ix_np_backup_event` (`backup_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_backup_event` WRITE;
/*!40000 ALTER TABLE `np_backup_event` DISABLE KEYS */;
/*!40000 ALTER TABLE `np_backup_event` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_bank_clearance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_bank_clearance` (
  `line_id` int(10) unsigned NOT NULL,
  `company_id` int(10) unsigned NOT NULL,
  `cleared_date` date NOT NULL,
  `statement_ref` varchar(100) DEFAULT NULL,
  `cleared_by` varchar(15) DEFAULT NULL,
  `cleared_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`line_id`),
  KEY `fk_np_clear_company` (`company_id`),
  CONSTRAINT `fk_np_clear_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_clear_line` FOREIGN KEY (`line_id`) REFERENCES `np_voucher_line` (`line_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_bank_clearance` WRITE;
/*!40000 ALTER TABLE `np_bank_clearance` DISABLE KEYS */;
INSERT INTO `np_bank_clearance` VALUES (3095,1,'2026-07-03','Statement 2026-07','S011','2026-10-20 11:56:45'),(3097,1,'2026-07-04','Statement 2026-07','S011','2026-10-20 11:56:47'),(3098,1,'2026-07-04','Statement 2026-07','S011','2026-10-20 11:56:45'),(3100,1,'2026-07-04','Statement 2026-07','S011','2026-10-20 11:56:45'),(3119,1,'2026-07-05','Statement 2026-07','S011','2026-10-20 11:56:45'),(3122,1,'2026-07-07','Statement 2026-07','S011','2026-10-20 11:56:45'),(3124,1,'2026-07-09','Statement 2026-07','S011','2026-10-20 11:56:47'),(3152,1,'2026-07-28','Statement 2026-07','S011','2026-10-20 11:56:46'),(3153,1,'2026-07-19','Statement 2026-07','S011','2026-10-20 11:56:47'),(3155,1,'2026-07-18','Statement 2026-07','S011','2026-10-20 11:56:46'),(3157,1,'2026-07-18','Statement 2026-07','S011','2026-10-20 11:56:46'),(3159,1,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:56:46'),(3161,1,'2026-07-24','Statement 2026-07','S011','2026-10-20 11:56:46'),(3164,1,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:56:46'),(3167,1,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:56:46'),(3170,1,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:56:46'),(3172,1,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:56:47'),(3175,1,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:56:46'),(3178,1,'2026-08-07','Statement 2026-07','S011','2026-10-20 11:56:46'),(3180,1,'2026-08-09','Statement 2026-07','S011','2026-10-20 11:56:47'),(3221,1,'2026-08-28','Statement 2026-07','S011','2026-10-20 11:56:46'),(3222,1,'2026-08-25','Statement 2026-07','S011','2026-10-20 11:56:46'),(3224,1,'2026-08-20','Statement 2026-07','S011','2026-10-20 11:56:47'),(3226,1,'2026-08-25','Statement 2026-07','S011','2026-10-20 11:56:46'),(3228,1,'2026-08-14','Statement 2026-07','S011','2026-10-20 11:56:47'),(3230,1,'2026-08-15','Statement 2026-07','S011','2026-10-20 11:56:46'),(3232,1,'2026-08-19','Statement 2026-07','S011','2026-10-20 11:56:46'),(3234,1,'2026-08-21','Statement 2026-07','S011','2026-10-20 11:56:46'),(3237,1,'2026-08-22','Statement 2026-07','S011','2026-10-20 11:56:46'),(3240,1,'2026-08-22','Statement 2026-07','S011','2026-10-20 11:56:46'),(3243,1,'2026-08-22','Statement 2026-07','S011','2026-10-20 11:56:46'),(3246,1,'2026-09-07','Statement 2026-07','S011','2026-10-20 11:56:46'),(3248,1,'2026-09-09','Statement 2026-07','S011','2026-10-20 11:56:47'),(3292,1,'2026-09-16','Statement 2026-07','S011','2026-10-20 11:56:46'),(3294,1,'2026-09-25','Statement 2026-07','S011','2026-10-20 11:56:47'),(3296,1,'2026-09-23','Statement 2026-07','S011','2026-10-20 11:56:46'),(3298,1,'2026-09-17','Statement 2026-07','S011','2026-10-20 11:56:47'),(3300,1,'2026-09-23','Statement 2026-07','S011','2026-10-20 11:56:46'),(3302,1,'2026-09-21','Statement 2026-07','S011','2026-10-20 11:56:47'),(3305,1,'2026-09-22','Statement 2026-07','S011','2026-10-20 11:56:46'),(3308,1,'2026-09-22','Statement 2026-07','S011','2026-10-20 11:56:46'),(3356,13,'2026-07-03','Statement 2026-07','S011','2026-10-20 11:57:50'),(3358,13,'2026-07-04','Statement 2026-07','S011','2026-10-20 11:57:51'),(3359,13,'2026-07-04','Statement 2026-07','S011','2026-10-20 11:57:50'),(3361,13,'2026-07-04','Statement 2026-07','S011','2026-10-20 11:57:50'),(3380,13,'2026-07-05','Statement 2026-07','S011','2026-10-20 11:57:50'),(3385,13,'2026-07-17','Statement 2026-07','S011','2026-10-20 11:57:50'),(3388,13,'2026-07-07','Statement 2026-07','S011','2026-10-20 11:57:50'),(3390,13,'2026-07-09','Statement 2026-07','S011','2026-10-20 11:57:51'),(3419,13,'2026-07-28','Statement 2026-07','S011','2026-10-20 11:57:50'),(3420,13,'2026-07-23','Statement 2026-07','S011','2026-10-20 11:57:50'),(3422,13,'2026-07-16','Statement 2026-07','S011','2026-10-20 11:57:50'),(3424,13,'2026-07-21','Statement 2026-07','S011','2026-10-20 11:57:50'),(3427,13,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:57:50'),(3430,13,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:57:51'),(3433,13,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:57:51'),(3436,13,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:57:50'),(3439,13,'2026-07-22','Statement 2026-07','S011','2026-10-20 11:57:51'),(3444,13,'2026-08-17','Statement 2026-07','S011','2026-10-20 11:57:51'),(3447,13,'2026-08-07','Statement 2026-07','S011','2026-10-20 11:57:50'),(3449,13,'2026-08-09','Statement 2026-07','S011','2026-10-20 11:57:51'),(3480,13,'2026-08-28','Statement 2026-07','S011','2026-10-20 11:57:50'),(3481,13,'2026-08-12','Statement 2026-07','S011','2026-10-20 11:57:50'),(3483,13,'2026-08-30','Statement 2026-07','S011','2026-10-20 11:57:50'),(3485,13,'2026-08-19','Statement 2026-07','S011','2026-10-20 11:57:50'),(3487,13,'2026-08-23','Statement 2026-07','S011','2026-10-20 11:57:51'),(3489,13,'2026-08-22','Statement 2026-07','S011','2026-10-20 11:57:51'),(3492,13,'2026-08-22','Statement 2026-07','S011','2026-10-20 11:57:50'),(3495,13,'2026-08-22','Statement 2026-07','S011','2026-10-20 11:57:50'),(3500,13,'2026-09-17','Statement 2026-07','S011','2026-10-20 11:57:51'),(3503,13,'2026-09-07','Statement 2026-07','S011','2026-10-20 11:57:50'),(3505,13,'2026-09-09','Statement 2026-07','S011','2026-10-20 11:57:51'),(3540,13,'2026-09-26','Statement 2026-07','S011','2026-10-20 11:57:50'),(3542,13,'2026-09-21','Statement 2026-07','S011','2026-10-20 11:57:51'),(3544,13,'2026-09-12','Statement 2026-07','S011','2026-10-20 11:57:50'),(3546,13,'2026-09-26','Statement 2026-07','S011','2026-10-20 11:57:50'),(3548,13,'2026-09-14','Statement 2026-07','S011','2026-10-20 11:57:50'),(3552,13,'2026-09-22','Statement 2026-07','S011','2026-10-20 11:57:51'),(3554,13,'2026-09-27','Statement 2026-07','S011','2026-10-20 11:57:51'),(3557,13,'2026-09-22','Statement 2026-07','S011','2026-10-20 11:57:50'),(3560,13,'2026-09-22','Statement 2026-07','S011','2026-10-20 11:57:50');
/*!40000 ALTER TABLE `np_bank_clearance` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_bank_statement_line`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_bank_statement_line` (
  `stmt_line_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `txn_date` date NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `amount` decimal(18,2) NOT NULL,
  `matched_line_id` int(10) unsigned DEFAULT NULL,
  `batch` varchar(40) NOT NULL,
  `imported_by` varchar(15) DEFAULT NULL,
  `imported_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`stmt_line_id`),
  KEY `ix_np_stmt_account` (`company_id`,`account_id`,`txn_date`),
  KEY `fk_np_stmt_account` (`account_id`),
  CONSTRAINT `fk_np_stmt_account` FOREIGN KEY (`account_id`) REFERENCES `np_account` (`account_id`),
  CONSTRAINT `fk_np_stmt_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_bank_statement_line` WRITE;
/*!40000 ALTER TABLE `np_bank_statement_line` DISABLE KEYS */;
/*!40000 ALTER TABLE `np_bank_statement_line` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_company`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_company` (
  `company_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `legal_name` varchar(200) DEFAULT NULL,
  `mailing_name` varchar(200) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `country` varchar(100) NOT NULL DEFAULT 'Nigeria',
  `pincode` varchar(20) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `mobile` varchar(40) DEFAULT NULL,
  `fax` varchar(40) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `website` varchar(150) DEFAULT NULL,
  `tax_id` varchar(60) DEFAULT NULL,
  `currency_code` char(3) NOT NULL DEFAULT 'NGN',
  `currency_symbol` varchar(5) NOT NULL DEFAULT '₦',
  `currency_formal_name` varchar(40) NOT NULL DEFAULT 'Naira',
  `currency_suffix` tinyint(1) NOT NULL DEFAULT 0,
  `currency_space` tinyint(1) NOT NULL DEFAULT 0,
  `show_millions` tinyint(1) NOT NULL DEFAULT 1,
  `decimal_places` tinyint(4) NOT NULL DEFAULT 2,
  `decimal_word` varchar(20) NOT NULL DEFAULT 'Kobo',
  `words_decimal_places` tinyint(4) NOT NULL DEFAULT 2,
  `vat_rate` decimal(5,2) NOT NULL DEFAULT 7.50,
  `fy_start` date NOT NULL,
  `books_begin` date NOT NULL,
  `locked_until` date DEFAULT NULL,
  `vault_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `vault_hash` varchar(255) DEFAULT NULL,
  `uac_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `edit_log_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `allow_self_approval` tinyint(1) NOT NULL DEFAULT 0,
  `allow_negative_stock` tinyint(1) NOT NULL DEFAULT 0,
  `so_auto_approve_limit` decimal(18,2) NOT NULL DEFAULT 0.00,
  `po_auto_approve_limit` decimal(18,2) NOT NULL DEFAULT 0.00,
  `req_auto_approve_limit` decimal(18,2) NOT NULL DEFAULT 0.00,
  `reminder_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `reminder_after_days` smallint(5) unsigned NOT NULL DEFAULT 3,
  `reminder_every_days` smallint(5) unsigned NOT NULL DEFAULT 7,
  `reminder_last_run` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`company_id`),
  UNIQUE KEY `uq_np_company_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=69 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_company` WRITE;
/*!40000 ALTER TABLE `np_company` DISABLE KEYS */;
INSERT INTO `np_company` VALUES (1,'Savanna Technologies','Savanna Technologies Ltd',NULL,'1 Example Road','Abuja','FCT','Nigeria',NULL,'0800 000 0001',NULL,NULL,'info@savanna-tech.example',NULL,NULL,'NGN','₦','Naira',0,0,1,2,'Kobo',2,7.50,'2026-01-01','2026-01-01','2026-01-01',0,NULL,1,0,0,0,0.00,0.00,0.00,0,3,7,NULL,1,'S011','2026-10-16 14:33:37','2026-12-31 14:07:29'),(13,'Savanna Academy','Savanna Academy','SA','2 Example Road','Abuja','FCT','Nigeria',NULL,NULL,NULL,NULL,'info@savanna-academy.example',NULL,NULL,'NGN','₦','Naira',0,0,1,2,'Kobo',2,7.50,'2026-01-01','2026-01-01',NULL,0,NULL,1,1,0,0,0.00,0.00,0.00,0,3,7,NULL,1,'S011','2026-10-18 08:05:51','2026-12-31 14:07:29');
/*!40000 ALTER TABLE `np_company` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_company_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_company_access` (
  `company_id` int(10) unsigned NOT NULL,
  `staff_id` varchar(15) NOT NULL,
  `granted_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`company_id`,`staff_id`),
  CONSTRAINT `fk_np_access_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_company_access` WRITE;
/*!40000 ALTER TABLE `np_company_access` DISABLE KEYS */;
INSERT INTO `np_company_access` VALUES (1,'S01','S011','2026-12-31 14:13:44'),(1,'S011','S011','2026-10-16 14:33:37'),(1,'S02','S011','2026-12-31 14:13:44'),(1,'S03','S011','2026-12-31 14:13:44'),(13,'S01','S011','2026-12-31 14:13:44'),(13,'S011','S011','2026-10-18 08:05:51'),(13,'S02','S011','2026-12-31 14:13:44'),(13,'S03','S011','2026-12-31 14:13:44');
/*!40000 ALTER TABLE `np_company_access` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_counter`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_counter` (
  `company_id` int(10) unsigned NOT NULL,
  `counter_key` varchar(20) NOT NULL,
  `next_no` int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`company_id`,`counter_key`),
  CONSTRAINT `fk_np_counter_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_counter` WRITE;
/*!40000 ALTER TABLE `np_counter` DISABLE KEYS */;
INSERT INTO `np_counter` VALUES (1,'adjustment',3),(1,'credit_note',2),(1,'customer',8),(1,'delivery',4),(1,'grn',12),(1,'journal',21),(1,'payment',13),(1,'po',13),(1,'purchase',14),(1,'quotation',2),(1,'receipt',29),(1,'requisition',7),(1,'sales',33),(1,'sales_order',5),(1,'supplier',6),(1,'tax_payment',2),(1,'transfer',2),(1,'vat_return',2),(13,'adjustment',3),(13,'credit_note',2),(13,'customer',8),(13,'delivery',4),(13,'grn',12),(13,'journal',18),(13,'payment',16),(13,'po',13),(13,'purchase',17),(13,'quotation',2),(13,'receipt',29),(13,'requisition',6),(13,'sales',32),(13,'sales_order',5),(13,'supplier',7),(13,'tax_payment',3),(13,'transfer',2),(13,'vat_return',2);
/*!40000 ALTER TABLE `np_counter` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_customer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_customer` (
  `customer_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(150) NOT NULL,
  `contact_person` varchar(120) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `tax_id` varchar(60) DEFAULT NULL,
  `credit_limit` decimal(18,2) NOT NULL DEFAULT 0.00,
  `credit_days` int(11) NOT NULL DEFAULT 0,
  `price_list_id` int(10) unsigned DEFAULT NULL,
  `tax_code_id` int(10) unsigned DEFAULT NULL,
  `credit_control` enum('Warn','Block') NOT NULL DEFAULT 'Warn',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`customer_id`),
  UNIQUE KEY `uq_np_customer_code` (`company_id`,`code`),
  UNIQUE KEY `uq_np_customer_account` (`account_id`),
  KEY `fk_np_customer_pl` (`price_list_id`),
  KEY `fk_np_customer_tax` (`tax_code_id`),
  CONSTRAINT `fk_np_customer_account` FOREIGN KEY (`account_id`) REFERENCES `np_account` (`account_id`),
  CONSTRAINT `fk_np_customer_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_customer_pl` FOREIGN KEY (`price_list_id`) REFERENCES `np_price_list` (`price_list_id`),
  CONSTRAINT `fk_np_customer_tax` FOREIGN KEY (`tax_code_id`) REFERENCES `np_tax_code` (`tax_code_id`)
) ENGINE=InnoDB AUTO_INCREMENT=145 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_customer` WRITE;
/*!40000 ALTER TABLE `np_customer` DISABLE KEYS */;
INSERT INTO `np_customer` VALUES (5,1,29,'C00001','Danjuma Retail Stores','Ladi Danjuma','0800 000 0021','orders@danjuma-retail.example','Kaduna','Sokoto','Sokoto','6767777-0001',1500000.00,5,NULL,NULL,'Warn',1,'S011','2026-10-16 15:58:10','2026-12-31 14:07:29'),(94,1,850,'C00002','Sahel Logistics Ltd','Umar Danladi','0800 100 0094','accounts@sahel-logistics.example',NULL,'Kano','Kano',NULL,15000000.00,30,23,NULL,'Warn',1,'S011','2026-10-20 11:48:50','2026-12-31 14:07:29'),(95,1,851,'C00003','Amana Microfinance Bank','Hauwa Garba','0800 100 0095','it@amanamfb.example',NULL,'Kano','Kano',NULL,0.00,30,NULL,NULL,'Warn',1,'S011','2026-10-20 11:48:50','2026-12-31 14:07:29'),(96,1,852,'C00004','Gidan Haske Specialist Hospital','Dr. Sani Lawan','0800 100 0096','admin@gidanhaske.example',NULL,'Kaduna','Kaduna',NULL,0.00,45,NULL,NULL,'Warn',1,'S011','2026-10-20 11:48:51','2026-12-31 14:07:29'),(97,1,853,'C00005','Northfield International Schools','Mrs. Grace Ojo','0800 100 0097','bursar@northfield.example',NULL,'Abuja','FCT',NULL,8000000.00,14,23,NULL,'Warn',1,'S011','2026-10-20 11:48:51','2026-12-31 14:07:29'),(98,1,854,'C00006','Zuma Agro Processing Ltd','Bashir Zuma','0800 100 0098','finance@zuma-agro.example',NULL,'Zaria','Kaduna',NULL,0.00,30,NULL,NULL,'Warn',1,'S011','2026-10-20 11:48:51','2026-12-31 14:07:29'),(99,1,855,'C00007','Bello & Sons Trading Co','Aminu Bello','0800 100 0099','bello.sons@example.com',NULL,'Kano','Kano',NULL,0.00,7,NULL,NULL,'Warn',1,'S011','2026-10-20 11:48:51','2026-12-31 14:07:29'),(138,13,1038,'C00001','Aisha Bello',NULL,'0800 100 0138','aisha.bello@example.com',NULL,'Kano','Kano',NULL,0.00,30,24,NULL,'Warn',1,'S011','2026-10-20 11:56:53','2026-12-31 14:07:29'),(139,13,1039,'C00002','Ibrahim Musa',NULL,'0800 100 0139','ibrahim.musa@example.com',NULL,'Kano','Kano',NULL,0.00,30,24,NULL,'Warn',1,'S011','2026-10-20 11:56:53','2026-12-31 14:07:29'),(140,13,1040,'C00003','Chiamaka Okafor',NULL,'0800 100 0140','chiamaka.okafor@example.com',NULL,'Abuja','FCT',NULL,0.00,30,24,NULL,'Warn',1,'S011','2026-10-20 11:56:53','2026-12-31 14:07:29'),(141,13,1041,'C00004','Yusuf Abdullahi',NULL,'0800 100 0141','yusuf.abdullahi@example.com',NULL,'Kaduna','Kaduna',NULL,0.00,30,24,NULL,'Warn',1,'S011','2026-10-20 11:56:54','2026-12-31 14:07:29'),(142,13,1042,'C00005','Maryam Sadiq',NULL,'0800 100 0142','maryam.sadiq@example.com',NULL,'Kano','Kano',NULL,0.00,30,24,NULL,'Warn',1,'S011','2026-10-20 11:56:54','2026-12-31 14:07:29'),(143,13,1043,'C00006','Sahel Logistics Ltd (Staff Training)','Umar Danladi','0800 100 0143','hr@sahel-logistics.example',NULL,'Kano','Kano',NULL,0.00,30,24,NULL,'Warn',1,'S011','2026-10-20 11:56:55','2026-12-31 14:07:29'),(144,13,1044,'C00007','Northern Youth Skills Foundation','Halima Abubakar','0800 100 0144','grants@nysf.example',NULL,'Kano','Kano',NULL,0.00,45,NULL,NULL,'Warn',1,'S011','2026-10-20 11:56:55','2026-12-31 14:07:29');
/*!40000 ALTER TABLE `np_customer` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_delivery`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_delivery` (
  `delivery_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `delivery_no` varchar(30) NOT NULL,
  `sales_doc_id` int(10) unsigned NOT NULL,
  `customer_id` int(10) unsigned NOT NULL,
  `warehouse_id` int(10) unsigned NOT NULL,
  `delivery_date` date NOT NULL,
  `vehicle` varchar(60) DEFAULT NULL,
  `driver` varchar(100) DEFAULT NULL,
  `ship_to` varchar(255) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `status` enum('Posted','Partly invoiced','Invoiced','Reversed') NOT NULL DEFAULT 'Posted',
  `post_token` varchar(64) DEFAULT NULL,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reversed_by` varchar(15) DEFAULT NULL,
  `reversed_at` datetime DEFAULT NULL,
  `reverse_reason` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`delivery_id`),
  UNIQUE KEY `uq_np_delivery_no` (`company_id`,`delivery_no`),
  UNIQUE KEY `uq_np_delivery_token` (`company_id`,`post_token`),
  KEY `fk_np_dlv_order` (`sales_doc_id`),
  KEY `fk_np_dlv_customer` (`customer_id`),
  KEY `fk_np_dlv_wh` (`warehouse_id`),
  CONSTRAINT `fk_np_dlv_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_dlv_customer` FOREIGN KEY (`customer_id`) REFERENCES `np_customer` (`customer_id`),
  CONSTRAINT `fk_np_dlv_order` FOREIGN KEY (`sales_doc_id`) REFERENCES `np_sales_doc` (`doc_id`),
  CONSTRAINT `fk_np_dlv_wh` FOREIGN KEY (`warehouse_id`) REFERENCES `np_warehouse` (`warehouse_id`)
) ENGINE=InnoDB AUTO_INCREMENT=45 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_delivery` WRITE;
/*!40000 ALTER TABLE `np_delivery` DISABLE KEYS */;
INSERT INTO `np_delivery` VALUES (39,1,'GDN-00001',84,95,1,'2026-07-13','KAN 818 XA','Sani Bala',NULL,NULL,'Invoiced','seed-mvgmnbm6-35-x8aqe712crl','S011','2026-10-20 11:56:01',NULL,NULL,NULL),(40,1,'GDN-00002',85,96,1,'2026-08-13','KAN 544 XA','Emeka John',NULL,NULL,'Invoiced','seed-mvgmnkq7-68-1bt49sdsyaq','S011','2026-10-20 11:56:12',NULL,NULL,NULL),(41,1,'GDN-00003',86,97,1,'2026-09-13','KAN 363 XA','Musa Ali',NULL,NULL,'Invoiced','seed-mvgmntdk-101-4jib3m6qiht','S011','2026-10-20 11:56:24',NULL,NULL,NULL),(42,13,'GDN-00001',89,139,15,'2026-07-13','KAN 175 XA','Emeka John',NULL,NULL,'Invoiced','seed-mvgmoy84-35-ccpepyg1o5','S011','2026-10-20 11:57:17',NULL,NULL,NULL),(43,13,'GDN-00002',90,140,15,'2026-08-13','KAN 765 XA','Musa Ali',NULL,NULL,'Invoiced','seed-mvgmp6g3-64-cfnflbm5njc','S011','2026-10-20 11:57:27',NULL,NULL,NULL),(44,13,'GDN-00003',91,141,15,'2026-09-13','KAN 708 XA','Musa Ali',NULL,NULL,'Invoiced','seed-mvgmpfvl-95-f1s8zx4sc4','S011','2026-10-20 11:57:39',NULL,NULL,NULL);
/*!40000 ALTER TABLE `np_delivery` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_delivery_line`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_delivery_line` (
  `line_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `delivery_id` int(10) unsigned NOT NULL,
  `order_line_id` int(10) unsigned NOT NULL,
  `item_id` int(10) unsigned NOT NULL,
  `description` varchar(255) NOT NULL,
  `quantity` decimal(14,3) NOT NULL,
  `invoiced_qty` decimal(14,3) NOT NULL DEFAULT 0.000,
  PRIMARY KEY (`line_id`),
  KEY `fk_np_dlvl_dlv` (`delivery_id`),
  KEY `fk_np_dlvl_ol` (`order_line_id`),
  KEY `fk_np_dlvl_item` (`item_id`),
  CONSTRAINT `fk_np_dlvl_dlv` FOREIGN KEY (`delivery_id`) REFERENCES `np_delivery` (`delivery_id`),
  CONSTRAINT `fk_np_dlvl_item` FOREIGN KEY (`item_id`) REFERENCES `np_item` (`item_id`),
  CONSTRAINT `fk_np_dlvl_ol` FOREIGN KEY (`order_line_id`) REFERENCES `np_sales_doc_line` (`line_id`)
) ENGINE=InnoDB AUTO_INCREMENT=45 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_delivery_line` WRITE;
/*!40000 ALTER TABLE `np_delivery_line` DISABLE KEYS */;
INSERT INTO `np_delivery_line` VALUES (39,39,153,181,'Cisco Catalyst 1000 24-Port Switch',2.000,2.000),(40,40,155,239,'Cat6 UTP Cable Box (305m)',2.000,2.000),(41,41,157,244,'Seagate 2TB External Hard Drive',5.000,5.000),(42,42,163,249,'Arduino Uno Starter Kit',5.000,5.000),(43,43,165,250,'Casio fx-991ES Calculator',5.000,5.000),(44,44,167,251,'Academy T-Shirt',5.000,5.000);
/*!40000 ALTER TABLE `np_delivery_line` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_edit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_edit_log` (
  `log_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `entity` varchar(30) NOT NULL,
  `entity_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(30) NOT NULL,
  `summary` varchar(500) NOT NULL,
  `before_json` mediumtext DEFAULT NULL,
  `after_json` mediumtext DEFAULT NULL,
  `staff_id` varchar(15) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `ix_np_log_company` (`company_id`,`created_at`),
  KEY `ix_np_log_entity` (`company_id`,`entity`,`entity_id`),
  CONSTRAINT `fk_np_log_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_edit_log` WRITE;
/*!40000 ALTER TABLE `np_edit_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `np_edit_log` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_grn`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_grn` (
  `grn_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `grn_no` varchar(30) NOT NULL,
  `po_id` int(10) unsigned DEFAULT NULL,
  `supplier_id` int(10) unsigned NOT NULL,
  `warehouse_id` int(10) unsigned NOT NULL,
  `grn_date` date NOT NULL,
  `reference` varchar(100) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `status` enum('Posted','Reversed') NOT NULL DEFAULT 'Posted',
  `bill_voucher_id` int(10) unsigned DEFAULT NULL,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `reversed_by` varchar(15) DEFAULT NULL,
  `reversed_at` datetime DEFAULT NULL,
  `reverse_reason` varchar(255) DEFAULT NULL,
  `post_token` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`grn_id`),
  UNIQUE KEY `uq_np_grn_no` (`company_id`,`grn_no`),
  UNIQUE KEY `uq_np_grn_token` (`company_id`,`post_token`),
  KEY `fk_np_grn_supplier` (`supplier_id`),
  KEY `fk_np_grn_po` (`po_id`),
  CONSTRAINT `fk_np_grn_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_grn_po` FOREIGN KEY (`po_id`) REFERENCES `np_purchase_order` (`po_id`),
  CONSTRAINT `fk_np_grn_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `np_supplier` (`supplier_id`)
) ENGINE=InnoDB AUTO_INCREMENT=160 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_grn` WRITE;
/*!40000 ALTER TABLE `np_grn` DISABLE KEYS */;
INSERT INTO `np_grn` VALUES (138,1,'GRN-00001',146,45,1,'2026-07-06','DN-5124',NULL,'Posted',1319,'S011','2026-10-20 11:55:47',NULL,NULL,NULL,'seed-mvgmn0y8-6-j99srhmksnb'),(139,1,'GRN-00002',147,47,1,'2026-07-06','DN-5914',NULL,'Posted',1320,'S011','2026-10-20 11:55:49',NULL,NULL,NULL,'seed-mvgmn2ls-10-e4bu6wuky4'),(140,1,'GRN-00003',148,48,1,'2026-07-06','DN-2764',NULL,'Posted',1321,'S011','2026-10-20 11:55:51',NULL,NULL,NULL,'seed-mvgmn3ui-14-we6g1511l39'),(141,1,'GRN-00004',149,46,1,'2026-07-04','DN-8657',NULL,'Posted',1322,'S011','2026-10-20 11:55:52',NULL,NULL,NULL,'seed-mvgmn4o8-17-jd8a4j2vbr'),(142,1,'GRN-00005',150,45,1,'2026-07-04','DN-4671',NULL,'Posted',1323,'S011','2026-10-20 11:55:53',NULL,NULL,NULL,'seed-mvgmn5uc-20-jer4a7a3ft'),(143,1,'GRN-00006',151,45,1,'2026-08-05','DN-1141',NULL,'Posted',1351,'S011','2026-10-20 11:56:06',NULL,NULL,NULL,'seed-mvgmnfym-52-79dginpneus'),(144,1,'GRN-00007',152,46,1,'2026-08-05','DN-5563',NULL,'Posted',1352,'S011','2026-10-20 11:56:07',NULL,NULL,NULL,'seed-mvgmngjv-55-gtftbk2so5'),(145,1,'GRN-00008',153,47,1,'2026-08-05','DN-7805',NULL,'Posted',1353,'S011','2026-10-20 11:56:08',NULL,NULL,NULL,'seed-mvgmnh6i-58-8qh1mzxy578'),(146,1,'GRN-00009',154,45,1,'2026-09-05','DN-3742',NULL,'Posted',1378,'S011','2026-10-20 11:56:17',NULL,NULL,NULL,'seed-mvgmnnyt-87-czkskqdlbkg'),(147,1,'GRN-00010',155,46,1,'2026-09-05','DN-5324',NULL,'Posted',1379,'S011','2026-10-20 11:56:18',NULL,NULL,NULL,'seed-mvgmnoyy-91-4pkgntwouft'),(148,1,'GRN-00011',156,45,1,'2026-10-05','DN-8947',NULL,'Posted',1406,'S011','2026-10-20 11:56:31',NULL,NULL,NULL,'seed-mvgmnz6m-120-cx33wqkbrub'),(149,13,'GRN-00001',158,80,15,'2026-07-06','DN-5124',NULL,'Posted',1422,'S011','2026-10-20 11:57:04',NULL,NULL,NULL,'seed-mvgmoocp-6-m9sdmq7g47'),(150,13,'GRN-00002',159,81,15,'2026-07-06','DN-5914',NULL,'Posted',1423,'S011','2026-10-20 11:57:05',NULL,NULL,NULL,'seed-mvgmopp8-10-wimw3utx3gj'),(151,13,'GRN-00003',160,80,15,'2026-07-04','DN-2764',NULL,'Posted',1424,'S011','2026-10-20 11:57:06',NULL,NULL,NULL,'seed-mvgmoq9u-13-bslkikc24qk'),(152,13,'GRN-00004',161,81,15,'2026-07-04','DN-8657',NULL,'Posted',1425,'S011','2026-10-20 11:57:07',NULL,NULL,NULL,'seed-mvgmoqqs-16-3kj1c0qfl68'),(153,13,'GRN-00005',162,82,15,'2026-07-04','DN-4671',NULL,'Posted',1426,'S011','2026-10-20 11:57:08',NULL,NULL,NULL,'seed-mvgmorp6-19-gqqv2jgpew'),(154,13,'GRN-00006',163,80,15,'2026-08-05','DN-3357',NULL,'Posted',1456,'S011','2026-10-20 11:57:22',NULL,NULL,NULL,'seed-mvgmp22z-51-slqa9dk08j'),(155,13,'GRN-00007',164,81,15,'2026-08-05','DN-2579',NULL,'Posted',1457,'S011','2026-10-20 11:57:23',NULL,NULL,NULL,'seed-mvgmp30d-54-ov7mnkdkm38'),(156,13,'GRN-00008',165,80,15,'2026-09-05','DN-4030',NULL,'Posted',1478,'S011','2026-10-20 11:57:33',NULL,NULL,NULL,'seed-mvgmpar8-81-wivl9xc2kyf'),(157,13,'GRN-00009',166,81,15,'2026-09-05','DN-7342',NULL,'Posted',1479,'S011','2026-10-20 11:57:34',NULL,NULL,NULL,'seed-mvgmpc04-85-i0lzbuwxaj'),(158,13,'GRN-00010',167,80,15,'2026-10-05','DN-1362',NULL,'Posted',1505,'S011','2026-10-20 11:57:44',NULL,NULL,NULL,'seed-mvgmpjfo-115-qxi492u2zcq'),(159,13,'GRN-00011',168,81,15,'2026-10-05','DN-2280',NULL,'Posted',1506,'S011','2026-10-20 11:57:45',NULL,NULL,NULL,'seed-mvgmpjya-118-9ao1crog0sn');
/*!40000 ALTER TABLE `np_grn` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_grn_line`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_grn_line` (
  `line_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `grn_id` int(10) unsigned NOT NULL,
  `po_line_id` int(10) unsigned DEFAULT NULL,
  `item_id` int(10) unsigned NOT NULL,
  `quantity` decimal(14,3) NOT NULL,
  `rate` decimal(18,2) NOT NULL,
  PRIMARY KEY (`line_id`),
  KEY `fk_np_grnline_grn` (`grn_id`),
  KEY `fk_np_grnline_item` (`item_id`),
  CONSTRAINT `fk_np_grnline_grn` FOREIGN KEY (`grn_id`) REFERENCES `np_grn` (`grn_id`),
  CONSTRAINT `fk_np_grnline_item` FOREIGN KEY (`item_id`) REFERENCES `np_item` (`item_id`)
) ENGINE=InnoDB AUTO_INCREMENT=217 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_grn_line` WRITE;
/*!40000 ALTER TABLE `np_grn_line` DISABLE KEYS */;
INSERT INTO `np_grn_line` VALUES (184,138,239,179,8.000,780000.00),(185,138,240,180,8.000,720000.00),(186,139,241,241,8.000,180000.00),(187,140,242,243,60.000,55000.00),(188,141,243,181,6.000,420000.00),(189,141,244,238,40.000,45000.00),(190,141,245,239,25.000,85000.00),(191,141,246,240,120.000,6000.00),(192,141,247,242,60.000,38000.00),(193,142,248,244,30.000,62000.00),(194,143,249,179,9.000,780000.00),(195,144,250,181,6.000,420000.00),(196,145,251,241,20.000,180000.00),(197,146,252,180,9.000,720000.00),(198,147,253,239,20.000,85000.00),(199,148,254,179,9.000,780000.00),(200,149,256,245,60.000,9500.00),(201,149,257,246,60.000,7000.00),(202,150,258,248,8.000,125000.00),(203,151,259,247,60.000,6500.00),(204,151,260,250,50.000,14000.00),(205,152,261,249,30.000,38000.00),(206,153,262,251,150.000,3500.00),(207,153,263,252,400.000,900.00),(208,154,264,246,60.000,7000.00),(209,154,265,247,45.000,6500.00),(210,154,266,250,45.000,14000.00),(211,155,267,248,20.000,125000.00),(212,156,268,247,45.000,6500.00),(213,157,269,249,24.000,38000.00),(214,158,270,246,60.000,7000.00),(215,158,271,247,45.000,6500.00),(216,159,272,248,20.000,125000.00);
/*!40000 ALTER TABLE `np_grn_line` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_invoice_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_invoice_item` (
  `item_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `voucher_id` int(10) unsigned NOT NULL,
  `stock_item_id` int(10) unsigned DEFAULT NULL,
  `warehouse_id` int(10) unsigned DEFAULT NULL,
  `sales_doc_line_id` int(10) unsigned DEFAULT NULL,
  `delivery_line_id` int(10) unsigned DEFAULT NULL,
  `source_item_id` int(10) unsigned DEFAULT NULL,
  `description` varchar(255) NOT NULL,
  `quantity` decimal(14,3) NOT NULL DEFAULT 1.000,
  `rate` decimal(18,2) NOT NULL DEFAULT 0.00,
  `amount` decimal(18,2) NOT NULL DEFAULT 0.00,
  `credited_qty` decimal(14,3) NOT NULL DEFAULT 0.000,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`item_id`),
  KEY `ix_np_item_voucher` (`voucher_id`),
  CONSTRAINT `fk_np_item_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `np_voucher` (`voucher_id`)
) ENGINE=InnoDB AUTO_INCREMENT=983 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_invoice_item` WRITE;
/*!40000 ALTER TABLE `np_invoice_item` DISABLE KEYS */;
INSERT INTO `np_invoice_item` VALUES (3,3,NULL,NULL,NULL,NULL,NULL,'Biscusit',1.000,16000.00,16000.00,0.000,1),(4,3,NULL,NULL,NULL,NULL,NULL,'Soap',100.000,1500.00,150000.00,0.000,2),(812,1319,NULL,NULL,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',8.000,780000.00,6240000.00,0.000,1),(813,1319,NULL,NULL,NULL,NULL,NULL,'Dell Latitude 5440 Laptop',8.000,720000.00,5760000.00,0.000,2),(814,1320,NULL,NULL,NULL,NULL,NULL,'APC Back-UPS 1500VA',8.000,180000.00,1440000.00,0.000,1),(815,1321,NULL,NULL,NULL,NULL,NULL,'HP 26A Toner Cartridge',60.000,55000.00,3300000.00,0.000,1),(816,1322,NULL,NULL,NULL,NULL,NULL,'Cisco Catalyst 1000 24-Port Switch',6.000,420000.00,2520000.00,0.000,1),(817,1322,NULL,NULL,NULL,NULL,NULL,'TP-Link Archer AX55 Router',40.000,45000.00,1800000.00,0.000,2),(818,1322,NULL,NULL,NULL,NULL,NULL,'Cat6 UTP Cable Box (305m)',25.000,85000.00,2125000.00,0.000,3),(819,1322,NULL,NULL,NULL,NULL,NULL,'RJ45 Connectors (pack of 100)',120.000,6000.00,720000.00,0.000,4),(820,1322,NULL,NULL,NULL,NULL,NULL,'Hikvision 4MP IP Camera',60.000,38000.00,2280000.00,0.000,5),(821,1323,NULL,NULL,NULL,NULL,NULL,'Seagate 2TB External Hard Drive',30.000,62000.00,1860000.00,0.000,1),(822,1324,NULL,NULL,NULL,NULL,NULL,'Office rent (quarter) Jul-Sep',1.000,3600000.00,3600000.00,0.000,1),(823,1329,241,1,NULL,NULL,NULL,'APC Back-UPS 1500VA',2.000,238000.00,476000.00,0.000,1),(824,1330,181,1,NULL,NULL,NULL,'Cisco Catalyst 1000 24-Port Switch',3.000,525000.00,1575000.00,0.000,1),(825,1330,242,1,NULL,NULL,NULL,'Hikvision 4MP IP Camera',8.000,52000.00,416000.00,0.000,2),(826,1330,241,1,NULL,NULL,NULL,'APC Back-UPS 1500VA',5.000,238000.00,1190000.00,0.000,3),(827,1331,243,1,NULL,NULL,NULL,'HP 26A Toner Cartridge',5.000,78000.00,390000.00,0.000,1),(828,1331,238,1,NULL,NULL,NULL,'TP-Link Archer AX55 Router',6.000,62000.00,372000.00,0.000,2),(829,1331,242,1,NULL,NULL,NULL,'Hikvision 4MP IP Camera',7.000,52000.00,364000.00,0.000,3),(830,1331,NULL,NULL,NULL,NULL,NULL,'CCTV installation labour',1.000,120000.00,120000.00,0.000,4),(831,1332,240,1,NULL,NULL,NULL,'RJ45 Connectors (pack of 100)',32.000,9500.00,304000.00,0.000,1),(832,1332,179,1,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',1.000,950000.00,950000.00,0.000,2),(833,1333,243,1,NULL,NULL,NULL,'HP 26A Toner Cartridge',2.000,78000.00,156000.00,0.000,1),(834,1333,238,1,NULL,NULL,NULL,'TP-Link Archer AX55 Router',7.000,62000.00,434000.00,0.000,2),(835,1334,179,1,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',3.000,950000.00,2850000.00,0.000,1),(836,1334,239,1,NULL,NULL,NULL,'Cat6 UTP Cable Box (305m)',8.000,112000.00,896000.00,0.000,2),(837,1335,NULL,NULL,NULL,NULL,NULL,'Annual IT support contract (quarterly fee)',1.000,900000.00,900000.00,0.000,1),(838,1336,181,1,153,39,NULL,'Cisco Catalyst 1000 24-Port Switch',2.000,525000.00,1050000.00,0.000,1),(839,1336,NULL,NULL,154,NULL,NULL,'Network installation and configuration',1.000,180000.00,180000.00,0.000,2),(840,1351,NULL,NULL,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',9.000,780000.00,7020000.00,0.000,1),(841,1352,NULL,NULL,NULL,NULL,NULL,'Cisco Catalyst 1000 24-Port Switch',6.000,420000.00,2520000.00,0.000,1),(842,1353,NULL,NULL,NULL,NULL,NULL,'APC Back-UPS 1500VA',20.000,180000.00,3600000.00,0.000,1),(843,1354,180,1,NULL,NULL,NULL,'Dell Latitude 5440 Laptop',2.000,885000.00,1770000.00,0.000,1),(844,1356,238,1,NULL,NULL,NULL,'TP-Link Archer AX55 Router',2.000,62000.00,124000.00,1.000,1),(845,1357,239,1,NULL,NULL,NULL,'Cat6 UTP Cable Box (305m)',3.000,112000.00,336000.00,0.000,1),(846,1358,179,1,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',2.000,893000.00,1786000.00,0.000,1),(847,1358,241,1,NULL,NULL,NULL,'APC Back-UPS 1500VA',2.000,223700.00,447400.00,0.000,2),(848,1358,NULL,NULL,NULL,NULL,NULL,'Annual IT support contract (quarterly fee)',1.000,900000.00,900000.00,0.000,3),(849,1360,239,1,NULL,NULL,NULL,'Cat6 UTP Cable Box (305m)',7.000,112000.00,784000.00,0.000,1),(850,1360,240,1,NULL,NULL,NULL,'RJ45 Connectors (pack of 100)',10.000,9500.00,95000.00,0.000,2),(851,1360,179,1,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',1.000,950000.00,950000.00,0.000,3),(852,1360,NULL,NULL,NULL,NULL,NULL,'Annual IT support contract (quarterly fee)',1.000,900000.00,900000.00,0.000,4),(853,1361,179,1,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',3.000,950000.00,2850000.00,0.000,1),(854,1361,180,1,NULL,NULL,NULL,'Dell Latitude 5440 Laptop',2.000,885000.00,1770000.00,0.000,2),(855,1362,241,1,NULL,NULL,NULL,'APC Back-UPS 1500VA',6.000,223700.00,1342200.00,0.000,1),(856,1362,239,1,NULL,NULL,NULL,'Cat6 UTP Cable Box (305m)',4.000,105300.00,421200.00,0.000,2),(857,1363,239,1,155,40,NULL,'Cat6 UTP Cable Box (305m)',2.000,112000.00,224000.00,0.000,1),(858,1363,NULL,NULL,156,NULL,NULL,'Network installation and configuration',1.000,180000.00,180000.00,0.000,2),(859,1378,NULL,NULL,NULL,NULL,NULL,'Dell Latitude 5440 Laptop',9.000,720000.00,6480000.00,0.000,1),(860,1379,NULL,NULL,NULL,NULL,NULL,'Cat6 UTP Cable Box (305m)',20.000,85000.00,1700000.00,0.000,1),(861,1380,180,1,NULL,NULL,NULL,'Dell Latitude 5440 Laptop',1.000,885000.00,885000.00,0.000,1),(862,1380,179,1,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',3.000,950000.00,2850000.00,0.000,2),(863,1380,NULL,NULL,NULL,NULL,NULL,'Data analytics consultancy (per day)',1.000,250000.00,250000.00,0.000,3),(864,1381,179,1,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',1.000,950000.00,950000.00,0.000,1),(865,1381,239,1,NULL,NULL,NULL,'Cat6 UTP Cable Box (305m)',2.000,112000.00,224000.00,0.000,2),(866,1383,242,1,NULL,NULL,NULL,'Hikvision 4MP IP Camera',7.000,48900.00,342300.00,0.000,1),(867,1383,240,1,NULL,NULL,NULL,'RJ45 Connectors (pack of 100)',35.000,8900.00,311500.00,0.000,2),(868,1383,241,1,NULL,NULL,NULL,'APC Back-UPS 1500VA',4.000,223700.00,894800.00,0.000,3),(869,1383,NULL,NULL,NULL,NULL,NULL,'Network installation and configuration',1.000,180000.00,180000.00,0.000,4),(870,1384,NULL,NULL,NULL,NULL,NULL,'CCTV installation labour',1.000,120000.00,120000.00,0.000,1),(871,1386,NULL,NULL,NULL,NULL,NULL,'Annual IT support contract (quarterly fee)',1.000,900000.00,900000.00,0.000,1),(872,1387,242,1,NULL,NULL,NULL,'Hikvision 4MP IP Camera',3.000,52000.00,156000.00,0.000,1),(873,1387,NULL,NULL,NULL,NULL,NULL,'Power BI dashboard development',1.000,650000.00,650000.00,0.000,2),(874,1388,241,1,NULL,NULL,NULL,'APC Back-UPS 1500VA',2.000,238000.00,476000.00,0.000,1),(875,1390,244,1,157,41,NULL,'Seagate 2TB External Hard Drive',5.000,86000.00,430000.00,0.000,1),(876,1390,NULL,NULL,158,NULL,NULL,'Network installation and configuration',1.000,180000.00,180000.00,0.000,2),(877,1391,238,1,NULL,NULL,844,'TP-Link Archer AX55 Router',1.000,62000.00,62000.00,0.000,1),(878,1401,NULL,NULL,NULL,NULL,NULL,'Office rent (quarter) Oct-Dec',1.000,3600000.00,3600000.00,0.000,1),(879,1406,NULL,NULL,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',9.000,780000.00,7020000.00,0.000,1),(880,1407,242,1,NULL,NULL,NULL,'Hikvision 4MP IP Camera',4.000,48900.00,195600.00,0.000,1),(881,1407,239,1,NULL,NULL,NULL,'Cat6 UTP Cable Box (305m)',4.000,105300.00,421200.00,0.000,2),(882,1409,242,1,NULL,NULL,NULL,'Hikvision 4MP IP Camera',8.000,52000.00,416000.00,0.000,1),(883,1409,181,1,NULL,NULL,NULL,'Cisco Catalyst 1000 24-Port Switch',1.000,525000.00,525000.00,0.000,2),(884,1410,181,1,NULL,NULL,NULL,'Cisco Catalyst 1000 24-Port Switch',2.000,525000.00,1050000.00,0.000,1),(885,1410,NULL,NULL,NULL,NULL,NULL,'Annual IT support contract (quarterly fee)',1.000,900000.00,900000.00,0.000,2),(886,1411,181,1,NULL,NULL,NULL,'Cisco Catalyst 1000 24-Port Switch',2.000,525000.00,1050000.00,0.000,1),(887,1411,NULL,NULL,NULL,NULL,NULL,'Annual IT support contract (quarterly fee)',1.000,900000.00,900000.00,0.000,2),(888,1412,179,1,NULL,NULL,NULL,'HP ProBook 450 G10 Laptop',2.000,950000.00,1900000.00,0.000,1),(889,1412,NULL,NULL,NULL,NULL,NULL,'Network installation and configuration',1.000,180000.00,180000.00,0.000,2),(890,1413,244,1,NULL,NULL,NULL,'Seagate 2TB External Hard Drive',3.000,86000.00,258000.00,0.000,1),(891,1413,239,1,NULL,NULL,NULL,'Cat6 UTP Cable Box (305m)',7.000,112000.00,784000.00,0.000,2),(892,1413,180,1,NULL,NULL,NULL,'Dell Latitude 5440 Laptop',2.000,885000.00,1770000.00,0.000,3),(893,1413,NULL,NULL,NULL,NULL,NULL,'Data analytics consultancy (per day)',1.000,250000.00,250000.00,0.000,4),(894,1414,242,1,NULL,NULL,NULL,'Hikvision 4MP IP Camera',6.000,52000.00,312000.00,0.000,1),(895,1422,NULL,NULL,NULL,NULL,NULL,'Data Science Handbook (2nd ed.)',60.000,9500.00,570000.00,0.000,1),(896,1422,NULL,NULL,NULL,NULL,NULL,'Python Programming Workbook',60.000,7000.00,420000.00,0.000,2),(897,1423,NULL,NULL,NULL,NULL,NULL,'Raspberry Pi 5 Starter Kit',8.000,125000.00,1000000.00,0.000,1),(898,1424,NULL,NULL,NULL,NULL,NULL,'Excel for Analysts',60.000,6500.00,390000.00,0.000,1),(899,1424,NULL,NULL,NULL,NULL,NULL,'Casio fx-991ES Calculator',50.000,14000.00,700000.00,0.000,2),(900,1425,NULL,NULL,NULL,NULL,NULL,'Arduino Uno Starter Kit',30.000,38000.00,1140000.00,0.000,1),(901,1426,NULL,NULL,NULL,NULL,NULL,'Academy T-Shirt',150.000,3500.00,525000.00,0.000,1),(902,1426,NULL,NULL,NULL,NULL,NULL,'Branded A4 Notebook',400.000,900.00,360000.00,0.000,2),(903,1427,NULL,NULL,NULL,NULL,NULL,'Campus rent (quarter) Jul-Sep',1.000,2400000.00,2400000.00,0.000,1),(904,1429,NULL,NULL,NULL,NULL,NULL,'Guest instructor fees - Data Analytics cohort',1.000,750000.00,750000.00,0.000,1),(905,1433,251,15,NULL,NULL,NULL,'Academy T-Shirt',21.000,5400.00,113400.00,0.000,1),(906,1434,NULL,NULL,NULL,NULL,NULL,'Certification exam fee',1.000,35000.00,35000.00,0.000,1),(907,1435,248,15,NULL,NULL,NULL,'Raspberry Pi 5 Starter Kit',6.000,148500.00,891000.00,0.000,1),(908,1435,247,15,NULL,NULL,NULL,'Excel for Analysts',29.000,9000.00,261000.00,0.000,2),(909,1435,246,15,NULL,NULL,NULL,'Python Programming Workbook',30.000,9900.00,297000.00,0.000,3),(910,1436,252,15,NULL,NULL,NULL,'Branded A4 Notebook',26.000,1400.00,36400.00,0.000,1),(911,1436,250,15,NULL,NULL,NULL,'Casio fx-991ES Calculator',38.000,17600.00,668800.00,0.000,2),(912,1436,247,15,NULL,NULL,NULL,'Excel for Analysts',30.000,9000.00,270000.00,0.000,3),(913,1438,252,15,NULL,NULL,NULL,'Branded A4 Notebook',14.000,1400.00,19600.00,0.000,1),(914,1438,245,15,NULL,NULL,NULL,'Data Science Handbook (2nd ed.)',19.000,13100.00,248900.00,0.000,2),(915,1440,246,15,NULL,NULL,NULL,'Python Programming Workbook',14.000,9900.00,138600.00,0.000,1),(916,1440,NULL,NULL,NULL,NULL,NULL,'Certification exam fee',5.000,35000.00,175000.00,0.000,2),(917,1441,249,15,NULL,NULL,NULL,'Arduino Uno Starter Kit',5.000,46800.00,234000.00,0.000,1),(918,1442,249,15,163,42,NULL,'Arduino Uno Starter Kit',5.000,52000.00,260000.00,0.000,1),(919,1442,NULL,NULL,164,NULL,NULL,'Python for Beginners - tuition (6 weeks)',1.000,180000.00,180000.00,0.000,2),(920,1452,NULL,NULL,NULL,NULL,NULL,'Guest instructor fees - Data Analytics cohort',1.000,750000.00,750000.00,0.000,1),(921,1456,NULL,NULL,NULL,NULL,NULL,'Python Programming Workbook',60.000,7000.00,420000.00,0.000,1),(922,1456,NULL,NULL,NULL,NULL,NULL,'Excel for Analysts',45.000,6500.00,292500.00,0.000,2),(923,1456,NULL,NULL,NULL,NULL,NULL,'Casio fx-991ES Calculator',45.000,14000.00,630000.00,0.000,3),(924,1457,NULL,NULL,NULL,NULL,NULL,'Raspberry Pi 5 Starter Kit',20.000,125000.00,2500000.00,0.000,1),(925,1458,247,15,NULL,NULL,NULL,'Excel for Analysts',30.000,9000.00,270000.00,1.000,1),(926,1458,NULL,NULL,NULL,NULL,NULL,'Certification exam fee',5.000,35000.00,175000.00,0.000,2),(927,1459,248,15,NULL,NULL,NULL,'Raspberry Pi 5 Starter Kit',2.000,148500.00,297000.00,0.000,1),(928,1459,NULL,NULL,NULL,NULL,NULL,'Python for Beginners - tuition (6 weeks)',1.000,180000.00,180000.00,0.000,2),(929,1460,245,15,NULL,NULL,NULL,'Data Science Handbook (2nd ed.)',9.000,13100.00,117900.00,0.000,1),(930,1460,NULL,NULL,NULL,NULL,NULL,'Corporate training day (per participant)',2.000,75000.00,150000.00,0.000,2),(931,1461,248,15,NULL,NULL,NULL,'Raspberry Pi 5 Starter Kit',2.000,148500.00,297000.00,0.000,1),(932,1461,249,15,NULL,NULL,NULL,'Arduino Uno Starter Kit',6.000,46800.00,280800.00,0.000,2),(933,1462,248,15,NULL,NULL,NULL,'Raspberry Pi 5 Starter Kit',7.000,148500.00,1039500.00,0.000,1),(934,1462,246,15,NULL,NULL,NULL,'Python Programming Workbook',26.000,9900.00,257400.00,0.000,2),(935,1462,250,15,NULL,NULL,NULL,'Casio fx-991ES Calculator',9.000,17600.00,158400.00,0.000,3),(936,1463,NULL,NULL,NULL,NULL,NULL,'Certification exam fee',3.000,35000.00,105000.00,0.000,1),(937,1464,247,15,NULL,NULL,NULL,'Excel for Analysts',15.000,9000.00,135000.00,0.000,1),(938,1465,250,15,165,43,NULL,'Casio fx-991ES Calculator',5.000,19500.00,97500.00,0.000,1),(939,1465,NULL,NULL,166,NULL,NULL,'Python for Beginners - tuition (6 weeks)',1.000,180000.00,180000.00,0.000,2),(940,1474,NULL,NULL,NULL,NULL,NULL,'Guest instructor fees - Data Analytics cohort',1.000,750000.00,750000.00,0.000,1),(941,1478,NULL,NULL,NULL,NULL,NULL,'Excel for Analysts',45.000,6500.00,292500.00,0.000,1),(942,1479,NULL,NULL,NULL,NULL,NULL,'Arduino Uno Starter Kit',24.000,38000.00,912000.00,0.000,1),(943,1480,NULL,NULL,NULL,NULL,NULL,'Certification exam fee',4.000,35000.00,140000.00,0.000,1),(944,1481,247,15,NULL,NULL,NULL,'Excel for Analysts',17.000,9000.00,153000.00,0.000,1),(945,1481,246,15,NULL,NULL,NULL,'Python Programming Workbook',12.000,9900.00,118800.00,0.000,2),(946,1481,249,15,NULL,NULL,NULL,'Arduino Uno Starter Kit',5.000,46800.00,234000.00,0.000,3),(947,1482,NULL,NULL,NULL,NULL,NULL,'Corporate training day (per participant)',3.000,75000.00,225000.00,0.000,1),(948,1483,246,15,NULL,NULL,NULL,'Python Programming Workbook',25.000,9900.00,247500.00,0.000,1),(949,1483,247,15,NULL,NULL,NULL,'Excel for Analysts',25.000,9000.00,225000.00,0.000,2),(950,1483,252,15,NULL,NULL,NULL,'Branded A4 Notebook',10.000,1400.00,14000.00,0.000,3),(951,1483,NULL,NULL,NULL,NULL,NULL,'Certification exam fee',3.000,35000.00,105000.00,0.000,4),(952,1484,NULL,NULL,NULL,NULL,NULL,'Data Analytics Bootcamp - tuition (12 weeks)',1.000,450000.00,450000.00,0.000,1),(953,1485,247,15,NULL,NULL,NULL,'Excel for Analysts',2.000,9000.00,18000.00,0.000,1),(954,1485,246,15,NULL,NULL,NULL,'Python Programming Workbook',12.000,9900.00,118800.00,0.000,2),(955,1485,NULL,NULL,NULL,NULL,NULL,'Certification exam fee',4.000,35000.00,140000.00,0.000,3),(956,1487,248,15,NULL,NULL,NULL,'Raspberry Pi 5 Starter Kit',7.000,165000.00,1155000.00,0.000,1),(957,1488,251,15,167,44,NULL,'Academy T-Shirt',5.000,6000.00,30000.00,0.000,1),(958,1488,NULL,NULL,168,NULL,NULL,'Python for Beginners - tuition (6 weeks)',1.000,180000.00,180000.00,0.000,2),(959,1489,247,15,NULL,NULL,925,'Excel for Analysts',1.000,9000.00,9000.00,0.000,1),(960,1501,NULL,NULL,NULL,NULL,NULL,'Campus rent (quarter) Oct-Dec',1.000,2400000.00,2400000.00,0.000,1),(961,1505,NULL,NULL,NULL,NULL,NULL,'Python Programming Workbook',60.000,7000.00,420000.00,0.000,1),(962,1505,NULL,NULL,NULL,NULL,NULL,'Excel for Analysts',45.000,6500.00,292500.00,0.000,2),(963,1506,NULL,NULL,NULL,NULL,NULL,'Raspberry Pi 5 Starter Kit',20.000,125000.00,2500000.00,0.000,1),(964,1507,245,15,NULL,NULL,NULL,'Data Science Handbook (2nd ed.)',9.000,13100.00,117900.00,0.000,1),(965,1507,251,15,NULL,NULL,NULL,'Academy T-Shirt',30.000,5400.00,162000.00,0.000,2),(966,1507,246,15,NULL,NULL,NULL,'Python Programming Workbook',35.000,9900.00,346500.00,0.000,3),(967,1508,245,15,NULL,NULL,NULL,'Data Science Handbook (2nd ed.)',22.000,13100.00,288200.00,0.000,1),(968,1508,246,15,NULL,NULL,NULL,'Python Programming Workbook',18.000,9900.00,178200.00,0.000,2),(969,1508,NULL,NULL,NULL,NULL,NULL,'Power BI Masterclass - tuition (2 weeks)',1.000,120000.00,120000.00,0.000,3),(970,1510,249,15,NULL,NULL,NULL,'Arduino Uno Starter Kit',5.000,46800.00,234000.00,0.000,1),(971,1510,252,15,NULL,NULL,NULL,'Branded A4 Notebook',31.000,1400.00,43400.00,0.000,2),(972,1510,251,15,NULL,NULL,NULL,'Academy T-Shirt',30.000,5400.00,162000.00,0.000,3),(973,1510,NULL,NULL,NULL,NULL,NULL,'Power BI Masterclass - tuition (2 weeks)',1.000,120000.00,120000.00,0.000,4),(974,1511,249,15,NULL,NULL,NULL,'Arduino Uno Starter Kit',5.000,46800.00,234000.00,0.000,1),(975,1511,251,15,NULL,NULL,NULL,'Academy T-Shirt',10.000,5400.00,54000.00,0.000,2),(976,1511,NULL,NULL,NULL,NULL,NULL,'Python for Beginners - tuition (6 weeks)',1.000,180000.00,180000.00,0.000,3),(977,1512,NULL,NULL,NULL,NULL,NULL,'Corporate training day (per participant)',4.000,75000.00,300000.00,0.000,1),(978,1514,246,15,NULL,NULL,NULL,'Python Programming Workbook',7.000,9900.00,69300.00,0.000,1),(979,1514,251,15,NULL,NULL,NULL,'Academy T-Shirt',14.000,5400.00,75600.00,0.000,2),(980,1515,250,15,NULL,NULL,NULL,'Casio fx-991ES Calculator',18.000,17600.00,316800.00,0.000,1),(981,1515,249,15,NULL,NULL,NULL,'Arduino Uno Starter Kit',2.000,46800.00,93600.00,0.000,2),(982,1515,248,15,NULL,NULL,NULL,'Raspberry Pi 5 Starter Kit',2.000,148500.00,297000.00,0.000,3);
/*!40000 ALTER TABLE `np_invoice_item` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_item` (
  `item_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `code` varchar(30) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `category` varchar(80) DEFAULT NULL,
  `uom_id` int(10) unsigned NOT NULL,
  `sale_price` decimal(18,2) NOT NULL DEFAULT 0.00,
  `purchase_price` decimal(18,2) NOT NULL DEFAULT 0.00,
  `reorder_level` decimal(14,3) NOT NULL DEFAULT 0.000,
  `tracking` enum('None','Batch','Serial') NOT NULL DEFAULT 'None',
  `track_expiry` tinyint(1) NOT NULL DEFAULT 0,
  `expiry_warn_days` smallint(5) unsigned NOT NULL DEFAULT 30,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`item_id`),
  UNIQUE KEY `uq_np_item_code` (`company_id`,`code`),
  UNIQUE KEY `uq_np_item_name` (`company_id`,`name`),
  KEY `fk_np_item_uom` (`uom_id`),
  CONSTRAINT `fk_np_item_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_item_uom` FOREIGN KEY (`uom_id`) REFERENCES `np_uom` (`uom_id`)
) ENGINE=InnoDB AUTO_INCREMENT=253 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_item` WRITE;
/*!40000 ALTER TABLE `np_item` DISABLE KEYS */;
INSERT INTO `np_item` VALUES (28,1,'CMT','Cement 50kg','PORTLAND','Renewable',1,11000.00,10000.00,100.000,'None',0,30,1,'S011','2026-10-17 20:23:16',NULL),(179,1,'LAP-HP450','HP ProBook 450 G10 Laptop',NULL,'Computers',1,950000.00,780000.00,3.000,'Serial',0,30,1,'S011','2026-10-20 11:48:54',NULL),(180,1,'LAP-DL5440','Dell Latitude 5440 Laptop',NULL,'Computers',1,885000.00,720000.00,3.000,'Serial',0,30,1,'S011','2026-10-20 11:48:54',NULL),(181,1,'NET-C1000','Cisco Catalyst 1000 24-Port Switch',NULL,'Networking',1,525000.00,420000.00,2.000,'None',0,30,1,'S011','2026-10-20 11:48:54',NULL),(238,1,'NET-AX55','TP-Link Archer AX55 Router',NULL,'Networking',1,62000.00,45000.00,10.000,'None',0,30,1,'S011','2026-10-20 11:55:42',NULL),(239,1,'NET-CAT6','Cat6 UTP Cable Box (305m)',NULL,'Networking',1,112000.00,85000.00,5.000,'None',0,30,1,'S011','2026-10-20 11:55:43',NULL),(240,1,'NET-RJ45','RJ45 Connectors (pack of 100)',NULL,'Networking',2,9500.00,6000.00,20.000,'None',0,30,1,'S011','2026-10-20 11:55:43',NULL),(241,1,'PWR-UPS15','APC Back-UPS 1500VA',NULL,'Power',1,238000.00,180000.00,4.000,'Serial',0,30,1,'S011','2026-10-20 11:55:43',NULL),(242,1,'SEC-CAM4','Hikvision 4MP IP Camera',NULL,'Security',1,52000.00,38000.00,12.000,'None',0,30,1,'S011','2026-10-20 11:55:44',NULL),(243,1,'TON-HP26A','HP 26A Toner Cartridge',NULL,'Consumables',1,78000.00,55000.00,8.000,'Batch',0,30,1,'S011','2026-10-20 11:55:44',NULL),(244,1,'STO-2TB','Seagate 2TB External Hard Drive',NULL,'Storage',1,86000.00,62000.00,6.000,'None',0,30,1,'S011','2026-10-20 11:55:44',NULL),(245,13,'BK-DSH2','Data Science Handbook (2nd ed.)',NULL,'Textbooks',25,14500.00,9500.00,20.000,'Batch',0,30,1,'S011','2026-10-20 11:56:58',NULL),(246,13,'BK-PYW','Python Programming Workbook',NULL,'Textbooks',25,11000.00,7000.00,20.000,'Batch',0,30,1,'S011','2026-10-20 11:56:58',NULL),(247,13,'BK-XLA','Excel for Analysts',NULL,'Textbooks',25,10000.00,6500.00,15.000,'None',0,30,1,'S011','2026-10-20 11:56:59',NULL),(248,13,'KIT-RPI5','Raspberry Pi 5 Starter Kit',NULL,'Lab Kits',25,165000.00,125000.00,4.000,'Serial',0,30,1,'S011','2026-10-20 11:56:59',NULL),(249,13,'KIT-ARD','Arduino Uno Starter Kit',NULL,'Lab Kits',25,52000.00,38000.00,8.000,'None',0,30,1,'S011','2026-10-20 11:56:59',NULL),(250,13,'CAL-991','Casio fx-991ES Calculator',NULL,'Stationery',25,19500.00,14000.00,15.000,'None',0,30,1,'S011','2026-10-20 11:57:00',NULL),(251,13,'MER-TSH','Academy T-Shirt',NULL,'Merchandise',26,6000.00,3500.00,30.000,'None',0,30,1,'S011','2026-10-20 11:57:01',NULL),(252,13,'STA-NBA4','Branded A4 Notebook',NULL,'Stationery',26,1500.00,900.00,100.000,'None',0,30,1,'S011','2026-10-20 11:57:01',NULL);
/*!40000 ALTER TABLE `np_item` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_lot`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_lot` (
  `lot_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `item_id` int(10) unsigned NOT NULL,
  `lot_no` varchar(80) NOT NULL,
  `mfg_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`lot_id`),
  UNIQUE KEY `uq_np_lot` (`item_id`,`lot_no`),
  KEY `ix_np_lot_expiry` (`company_id`,`expiry_date`),
  CONSTRAINT `fk_np_lot_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_lot_item` FOREIGN KEY (`item_id`) REFERENCES `np_item` (`item_id`)
) ENGINE=InnoDB AUTO_INCREMENT=543 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_lot` WRITE;
/*!40000 ALTER TABLE `np_lot` DISABLE KEYS */;
INSERT INTO `np_lot` VALUES (419,1,179,'BA-HP450-00001',NULL,NULL,'S011','2026-10-20 11:55:47'),(420,1,179,'BA-HP450-00002',NULL,NULL,'S011','2026-10-20 11:55:47'),(421,1,179,'BA-HP450-00003',NULL,NULL,'S011','2026-10-20 11:55:47'),(422,1,179,'BA-HP450-00004',NULL,NULL,'S011','2026-10-20 11:55:47'),(423,1,179,'BA-HP450-00005',NULL,NULL,'S011','2026-10-20 11:55:47'),(424,1,179,'BA-HP450-00006',NULL,NULL,'S011','2026-10-20 11:55:47'),(425,1,179,'BA-HP450-00007',NULL,NULL,'S011','2026-10-20 11:55:47'),(426,1,179,'BA-HP450-00008',NULL,NULL,'S011','2026-10-20 11:55:47'),(427,1,180,'BA-DL5440-00009',NULL,NULL,'S011','2026-10-20 11:55:47'),(428,1,180,'BA-DL5440-00010',NULL,NULL,'S011','2026-10-20 11:55:47'),(429,1,180,'BA-DL5440-00011',NULL,NULL,'S011','2026-10-20 11:55:47'),(430,1,180,'BA-DL5440-00012',NULL,NULL,'S011','2026-10-20 11:55:47'),(431,1,180,'BA-DL5440-00013',NULL,NULL,'S011','2026-10-20 11:55:47'),(432,1,180,'BA-DL5440-00014',NULL,NULL,'S011','2026-10-20 11:55:47'),(433,1,180,'BA-DL5440-00015',NULL,NULL,'S011','2026-10-20 11:55:47'),(434,1,180,'BA-DL5440-00016',NULL,NULL,'S011','2026-10-20 11:55:47'),(435,1,241,'BA-UPS15-00017',NULL,NULL,'S011','2026-10-20 11:55:49'),(436,1,241,'BA-UPS15-00018',NULL,NULL,'S011','2026-10-20 11:55:49'),(437,1,241,'BA-UPS15-00019',NULL,NULL,'S011','2026-10-20 11:55:49'),(438,1,241,'BA-UPS15-00020',NULL,NULL,'S011','2026-10-20 11:55:49'),(439,1,241,'BA-UPS15-00021',NULL,NULL,'S011','2026-10-20 11:55:49'),(440,1,241,'BA-UPS15-00022',NULL,NULL,'S011','2026-10-20 11:55:49'),(441,1,241,'BA-UPS15-00023',NULL,NULL,'S011','2026-10-20 11:55:49'),(442,1,241,'BA-UPS15-00024',NULL,NULL,'S011','2026-10-20 11:55:49'),(443,1,243,'B0726-HP26A',NULL,NULL,'S011','2026-10-20 11:55:51'),(444,1,179,'BA-HP450-00025',NULL,NULL,'S011','2026-10-20 11:56:06'),(445,1,179,'BA-HP450-00026',NULL,NULL,'S011','2026-10-20 11:56:06'),(446,1,179,'BA-HP450-00027',NULL,NULL,'S011','2026-10-20 11:56:06'),(447,1,179,'BA-HP450-00028',NULL,NULL,'S011','2026-10-20 11:56:06'),(448,1,179,'BA-HP450-00029',NULL,NULL,'S011','2026-10-20 11:56:06'),(449,1,179,'BA-HP450-00030',NULL,NULL,'S011','2026-10-20 11:56:06'),(450,1,179,'BA-HP450-00031',NULL,NULL,'S011','2026-10-20 11:56:06'),(451,1,179,'BA-HP450-00032',NULL,NULL,'S011','2026-10-20 11:56:06'),(452,1,179,'BA-HP450-00033',NULL,NULL,'S011','2026-10-20 11:56:06'),(453,1,241,'BA-UPS15-00034',NULL,NULL,'S011','2026-10-20 11:56:08'),(454,1,241,'BA-UPS15-00035',NULL,NULL,'S011','2026-10-20 11:56:08'),(455,1,241,'BA-UPS15-00036',NULL,NULL,'S011','2026-10-20 11:56:08'),(456,1,241,'BA-UPS15-00037',NULL,NULL,'S011','2026-10-20 11:56:08'),(457,1,241,'BA-UPS15-00038',NULL,NULL,'S011','2026-10-20 11:56:08'),(458,1,241,'BA-UPS15-00039',NULL,NULL,'S011','2026-10-20 11:56:08'),(459,1,241,'BA-UPS15-00040',NULL,NULL,'S011','2026-10-20 11:56:08'),(460,1,241,'BA-UPS15-00041',NULL,NULL,'S011','2026-10-20 11:56:08'),(461,1,241,'BA-UPS15-00042',NULL,NULL,'S011','2026-10-20 11:56:08'),(462,1,241,'BA-UPS15-00043',NULL,NULL,'S011','2026-10-20 11:56:08'),(463,1,241,'BA-UPS15-00044',NULL,NULL,'S011','2026-10-20 11:56:08'),(464,1,241,'BA-UPS15-00045',NULL,NULL,'S011','2026-10-20 11:56:08'),(465,1,241,'BA-UPS15-00046',NULL,NULL,'S011','2026-10-20 11:56:08'),(466,1,241,'BA-UPS15-00047',NULL,NULL,'S011','2026-10-20 11:56:08'),(467,1,241,'BA-UPS15-00048',NULL,NULL,'S011','2026-10-20 11:56:08'),(468,1,241,'BA-UPS15-00049',NULL,NULL,'S011','2026-10-20 11:56:08'),(469,1,241,'BA-UPS15-00050',NULL,NULL,'S011','2026-10-20 11:56:08'),(470,1,241,'BA-UPS15-00051',NULL,NULL,'S011','2026-10-20 11:56:08'),(471,1,241,'BA-UPS15-00052',NULL,NULL,'S011','2026-10-20 11:56:08'),(472,1,241,'BA-UPS15-00053',NULL,NULL,'S011','2026-10-20 11:56:08'),(473,1,180,'BA-DL5440-00054',NULL,NULL,'S011','2026-10-20 11:56:17'),(474,1,180,'BA-DL5440-00055',NULL,NULL,'S011','2026-10-20 11:56:17'),(475,1,180,'BA-DL5440-00056',NULL,NULL,'S011','2026-10-20 11:56:17'),(476,1,180,'BA-DL5440-00057',NULL,NULL,'S011','2026-10-20 11:56:17'),(477,1,180,'BA-DL5440-00058',NULL,NULL,'S011','2026-10-20 11:56:17'),(478,1,180,'BA-DL5440-00059',NULL,NULL,'S011','2026-10-20 11:56:17'),(479,1,180,'BA-DL5440-00060',NULL,NULL,'S011','2026-10-20 11:56:17'),(480,1,180,'BA-DL5440-00061',NULL,NULL,'S011','2026-10-20 11:56:17'),(481,1,180,'BA-DL5440-00062',NULL,NULL,'S011','2026-10-20 11:56:17'),(482,1,179,'BA-HP450-00063',NULL,NULL,'S011','2026-10-20 11:56:31'),(483,1,179,'BA-HP450-00064',NULL,NULL,'S011','2026-10-20 11:56:31'),(484,1,179,'BA-HP450-00065',NULL,NULL,'S011','2026-10-20 11:56:31'),(485,1,179,'BA-HP450-00066',NULL,NULL,'S011','2026-10-20 11:56:31'),(486,1,179,'BA-HP450-00067',NULL,NULL,'S011','2026-10-20 11:56:31'),(487,1,179,'BA-HP450-00068',NULL,NULL,'S011','2026-10-20 11:56:31'),(488,1,179,'BA-HP450-00069',NULL,NULL,'S011','2026-10-20 11:56:31'),(489,1,179,'BA-HP450-00070',NULL,NULL,'S011','2026-10-20 11:56:31'),(490,1,179,'BA-HP450-00071',NULL,NULL,'S011','2026-10-20 11:56:31'),(491,13,245,'B0726-DSH2',NULL,NULL,'S011','2026-10-20 11:57:04'),(492,13,246,'B0726-PYW',NULL,NULL,'S011','2026-10-20 11:57:04'),(493,13,248,'AA-RPI5-00001',NULL,NULL,'S011','2026-10-20 11:57:05'),(494,13,248,'AA-RPI5-00002',NULL,NULL,'S011','2026-10-20 11:57:05'),(495,13,248,'AA-RPI5-00003',NULL,NULL,'S011','2026-10-20 11:57:06'),(496,13,248,'AA-RPI5-00004',NULL,NULL,'S011','2026-10-20 11:57:06'),(497,13,248,'AA-RPI5-00005',NULL,NULL,'S011','2026-10-20 11:57:06'),(498,13,248,'AA-RPI5-00006',NULL,NULL,'S011','2026-10-20 11:57:06'),(499,13,248,'AA-RPI5-00007',NULL,NULL,'S011','2026-10-20 11:57:06'),(500,13,248,'AA-RPI5-00008',NULL,NULL,'S011','2026-10-20 11:57:06'),(501,13,246,'B0826-PYW',NULL,NULL,'S011','2026-10-20 11:57:22'),(502,13,248,'AA-RPI5-00009',NULL,NULL,'S011','2026-10-20 11:57:23'),(503,13,248,'AA-RPI5-00010',NULL,NULL,'S011','2026-10-20 11:57:23'),(504,13,248,'AA-RPI5-00011',NULL,NULL,'S011','2026-10-20 11:57:23'),(505,13,248,'AA-RPI5-00012',NULL,NULL,'S011','2026-10-20 11:57:23'),(506,13,248,'AA-RPI5-00013',NULL,NULL,'S011','2026-10-20 11:57:23'),(507,13,248,'AA-RPI5-00014',NULL,NULL,'S011','2026-10-20 11:57:23'),(508,13,248,'AA-RPI5-00015',NULL,NULL,'S011','2026-10-20 11:57:23'),(509,13,248,'AA-RPI5-00016',NULL,NULL,'S011','2026-10-20 11:57:23'),(510,13,248,'AA-RPI5-00017',NULL,NULL,'S011','2026-10-20 11:57:23'),(511,13,248,'AA-RPI5-00018',NULL,NULL,'S011','2026-10-20 11:57:23'),(512,13,248,'AA-RPI5-00019',NULL,NULL,'S011','2026-10-20 11:57:23'),(513,13,248,'AA-RPI5-00020',NULL,NULL,'S011','2026-10-20 11:57:23'),(514,13,248,'AA-RPI5-00021',NULL,NULL,'S011','2026-10-20 11:57:23'),(515,13,248,'AA-RPI5-00022',NULL,NULL,'S011','2026-10-20 11:57:23'),(516,13,248,'AA-RPI5-00023',NULL,NULL,'S011','2026-10-20 11:57:23'),(517,13,248,'AA-RPI5-00024',NULL,NULL,'S011','2026-10-20 11:57:23'),(518,13,248,'AA-RPI5-00025',NULL,NULL,'S011','2026-10-20 11:57:23'),(519,13,248,'AA-RPI5-00026',NULL,NULL,'S011','2026-10-20 11:57:23'),(520,13,248,'AA-RPI5-00027',NULL,NULL,'S011','2026-10-20 11:57:23'),(521,13,248,'AA-RPI5-00028',NULL,NULL,'S011','2026-10-20 11:57:23'),(522,13,246,'B1026-PYW',NULL,NULL,'S011','2026-10-20 11:57:44'),(523,13,248,'AA-RPI5-00029',NULL,NULL,'S011','2026-10-20 11:57:45'),(524,13,248,'AA-RPI5-00030',NULL,NULL,'S011','2026-10-20 11:57:45'),(525,13,248,'AA-RPI5-00031',NULL,NULL,'S011','2026-10-20 11:57:45'),(526,13,248,'AA-RPI5-00032',NULL,NULL,'S011','2026-10-20 11:57:45'),(527,13,248,'AA-RPI5-00033',NULL,NULL,'S011','2026-10-20 11:57:45'),(528,13,248,'AA-RPI5-00034',NULL,NULL,'S011','2026-10-20 11:57:45'),(529,13,248,'AA-RPI5-00035',NULL,NULL,'S011','2026-10-20 11:57:45'),(530,13,248,'AA-RPI5-00036',NULL,NULL,'S011','2026-10-20 11:57:45'),(531,13,248,'AA-RPI5-00037',NULL,NULL,'S011','2026-10-20 11:57:45'),(532,13,248,'AA-RPI5-00038',NULL,NULL,'S011','2026-10-20 11:57:45'),(533,13,248,'AA-RPI5-00039',NULL,NULL,'S011','2026-10-20 11:57:45'),(534,13,248,'AA-RPI5-00040',NULL,NULL,'S011','2026-10-20 11:57:45'),(535,13,248,'AA-RPI5-00041',NULL,NULL,'S011','2026-10-20 11:57:45'),(536,13,248,'AA-RPI5-00042',NULL,NULL,'S011','2026-10-20 11:57:45'),(537,13,248,'AA-RPI5-00043',NULL,NULL,'S011','2026-10-20 11:57:45'),(538,13,248,'AA-RPI5-00044',NULL,NULL,'S011','2026-10-20 11:57:45'),(539,13,248,'AA-RPI5-00045',NULL,NULL,'S011','2026-10-20 11:57:45'),(540,13,248,'AA-RPI5-00046',NULL,NULL,'S011','2026-10-20 11:57:45'),(541,13,248,'AA-RPI5-00047',NULL,NULL,'S011','2026-10-20 11:57:45'),(542,13,248,'AA-RPI5-00048',NULL,NULL,'S011','2026-10-20 11:57:45');
/*!40000 ALTER TABLE `np_lot` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_mail`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_mail` (
  `mail_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned DEFAULT NULL,
  `kind` varchar(30) NOT NULL,
  `to_email` varchar(190) NOT NULL,
  `to_name` varchar(190) DEFAULT NULL,
  `subject` varchar(250) NOT NULL,
  `body_html` mediumtext NOT NULL,
  `body_text` mediumtext DEFAULT NULL,
  `attachments` text DEFAULT NULL,
  `ref_type` varchar(30) DEFAULT NULL,
  `ref_id` int(10) unsigned DEFAULT NULL,
  `status` enum('Queued','Sent','Failed','Cancelled') NOT NULL DEFAULT 'Queued',
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `last_error` varchar(500) DEFAULT NULL,
  `next_try_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`mail_id`),
  KEY `ix_np_mail_queue` (`status`,`next_try_at`),
  KEY `ix_np_mail_ref` (`company_id`,`ref_type`,`ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_mail` WRITE;
/*!40000 ALTER TABLE `np_mail` DISABLE KEYS */;
/*!40000 ALTER TABLE `np_mail` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_notification` (
  `notif_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` varchar(15) NOT NULL,
  `company_id` int(10) unsigned DEFAULT NULL,
  `kind` varchar(40) NOT NULL,
  `tone` enum('info','good','warn','bad') NOT NULL DEFAULT 'info',
  `title` varchar(200) NOT NULL,
  `body` varchar(500) DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `dedupe_key` varchar(160) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `read_at` datetime DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`notif_id`),
  UNIQUE KEY `uq_np_notif` (`staff_id`,`dedupe_key`),
  KEY `ix_np_notif_staff` (`staff_id`,`read_at`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_notification` WRITE;
/*!40000 ALTER TABLE `np_notification` DISABLE KEYS */;
/*!40000 ALTER TABLE `np_notification` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_po_line`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_po_line` (
  `line_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `po_id` int(10) unsigned NOT NULL,
  `item_id` int(10) unsigned NOT NULL,
  `requisition_line_id` int(10) unsigned DEFAULT NULL,
  `quantity` decimal(14,3) NOT NULL,
  `rate` decimal(18,2) NOT NULL,
  `amount` decimal(18,2) NOT NULL,
  `received_qty` decimal(14,3) NOT NULL DEFAULT 0.000,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`line_id`),
  KEY `fk_np_poline_po` (`po_id`),
  KEY `fk_np_poline_item` (`item_id`),
  CONSTRAINT `fk_np_poline_item` FOREIGN KEY (`item_id`) REFERENCES `np_item` (`item_id`),
  CONSTRAINT `fk_np_poline_po` FOREIGN KEY (`po_id`) REFERENCES `np_purchase_order` (`po_id`)
) ENGINE=InnoDB AUTO_INCREMENT=274 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_po_line` WRITE;
/*!40000 ALTER TABLE `np_po_line` DISABLE KEYS */;
INSERT INTO `np_po_line` VALUES (239,146,179,70,8.000,780000.00,6240000.00,8.000,1),(240,146,180,71,8.000,720000.00,5760000.00,8.000,2),(241,147,241,72,8.000,180000.00,1440000.00,8.000,1),(242,148,243,73,60.000,55000.00,3300000.00,60.000,1),(243,149,181,NULL,6.000,420000.00,2520000.00,6.000,1),(244,149,238,NULL,40.000,45000.00,1800000.00,40.000,2),(245,149,239,NULL,25.000,85000.00,2125000.00,25.000,3),(246,149,240,NULL,120.000,6000.00,720000.00,120.000,4),(247,149,242,NULL,60.000,38000.00,2280000.00,60.000,5),(248,150,244,NULL,30.000,62000.00,1860000.00,30.000,1),(249,151,179,NULL,9.000,780000.00,7020000.00,9.000,1),(250,152,181,NULL,6.000,420000.00,2520000.00,6.000,1),(251,153,241,NULL,20.000,180000.00,3600000.00,20.000,1),(252,154,180,74,9.000,720000.00,6480000.00,9.000,1),(253,155,239,75,20.000,85000.00,1700000.00,20.000,1),(254,156,179,NULL,9.000,780000.00,7020000.00,9.000,1),(255,157,180,NULL,6.000,720000.00,4320000.00,0.000,1),(256,158,245,78,60.000,9500.00,570000.00,60.000,1),(257,158,246,79,60.000,7000.00,420000.00,60.000,2),(258,159,248,80,8.000,125000.00,1000000.00,8.000,1),(259,160,247,NULL,60.000,6500.00,390000.00,60.000,1),(260,160,250,NULL,50.000,14000.00,700000.00,50.000,2),(261,161,249,NULL,30.000,38000.00,1140000.00,30.000,1),(262,162,251,NULL,150.000,3500.00,525000.00,150.000,1),(263,162,252,NULL,400.000,900.00,360000.00,400.000,2),(264,163,246,NULL,60.000,7000.00,420000.00,60.000,1),(265,163,247,NULL,45.000,6500.00,292500.00,45.000,2),(266,163,250,NULL,45.000,14000.00,630000.00,45.000,3),(267,164,248,NULL,20.000,125000.00,2500000.00,20.000,1),(268,165,247,81,45.000,6500.00,292500.00,45.000,1),(269,166,249,82,24.000,38000.00,912000.00,24.000,1),(270,167,246,NULL,60.000,7000.00,420000.00,60.000,1),(271,167,247,NULL,45.000,6500.00,292500.00,45.000,2),(272,168,248,NULL,20.000,125000.00,2500000.00,20.000,1),(273,169,249,NULL,6.000,38000.00,228000.00,0.000,1);
/*!40000 ALTER TABLE `np_po_line` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_price_list`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_price_list` (
  `price_list_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`price_list_id`),
  UNIQUE KEY `uq_np_price_list` (`company_id`,`name`),
  CONSTRAINT `fk_np_pl_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_price_list` WRITE;
/*!40000 ALTER TABLE `np_price_list` DISABLE KEYS */;
INSERT INTO `np_price_list` VALUES (3,1,'Wholesale','Wholesale Customer',1,'S011','2026-10-17 20:24:55',NULL),(23,1,'Corporate Contract','Agreed rates for contract customers',1,'S011','2026-10-20 11:55:45',NULL),(24,13,'Student Rate','Discount for enrolled students',1,'S011','2026-10-20 11:57:01',NULL);
/*!40000 ALTER TABLE `np_price_list` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_price_list_item`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_price_list_item` (
  `price_list_id` int(10) unsigned NOT NULL,
  `item_id` int(10) unsigned NOT NULL,
  `rate` decimal(18,2) NOT NULL,
  PRIMARY KEY (`price_list_id`,`item_id`),
  KEY `fk_np_pli_item` (`item_id`),
  CONSTRAINT `fk_np_pli_item` FOREIGN KEY (`item_id`) REFERENCES `np_item` (`item_id`),
  CONSTRAINT `fk_np_pli_list` FOREIGN KEY (`price_list_id`) REFERENCES `np_price_list` (`price_list_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_price_list_item` WRITE;
/*!40000 ALTER TABLE `np_price_list_item` DISABLE KEYS */;
INSERT INTO `np_price_list_item` VALUES (3,28,12000.00),(23,179,893000.00),(23,180,831900.00),(23,181,493500.00),(23,238,58300.00),(23,239,105300.00),(23,240,8900.00),(23,241,223700.00),(23,242,48900.00),(23,243,73300.00),(23,244,80800.00),(24,245,13100.00),(24,246,9900.00),(24,247,9000.00),(24,248,148500.00),(24,249,46800.00),(24,250,17600.00),(24,251,5400.00),(24,252,1400.00);
/*!40000 ALTER TABLE `np_price_list_item` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_purchase_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_purchase_order` (
  `po_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `po_no` varchar(30) NOT NULL,
  `supplier_id` int(10) unsigned NOT NULL,
  `warehouse_id` int(10) unsigned NOT NULL,
  `requisition_id` int(10) unsigned DEFAULT NULL,
  `po_date` date NOT NULL,
  `expected_date` date DEFAULT NULL,
  `reference` varchar(100) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(18,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(18,2) NOT NULL DEFAULT 0.00,
  `total` decimal(18,2) NOT NULL DEFAULT 0.00,
  `status` enum('Draft','Submitted','Approved','Rejected','Cancelled','Partly received','Received') NOT NULL DEFAULT 'Draft',
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `submitted_by` varchar(15) DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `decided_by` varchar(15) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_note` varchar(255) DEFAULT NULL,
  `self_approved` tinyint(1) NOT NULL DEFAULT 0,
  `auto_approved` tinyint(1) NOT NULL DEFAULT 0,
  `post_token` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`po_id`),
  UNIQUE KEY `uq_np_po_no` (`company_id`,`po_no`),
  UNIQUE KEY `uq_np_po_token` (`company_id`,`post_token`),
  KEY `ix_np_po_supplier` (`supplier_id`),
  KEY `fk_np_po_warehouse` (`warehouse_id`),
  KEY `fk_np_po_req` (`requisition_id`),
  CONSTRAINT `fk_np_po_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_po_req` FOREIGN KEY (`requisition_id`) REFERENCES `np_requisition` (`req_id`),
  CONSTRAINT `fk_np_po_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `np_supplier` (`supplier_id`),
  CONSTRAINT `fk_np_po_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `np_warehouse` (`warehouse_id`)
) ENGINE=InnoDB AUTO_INCREMENT=170 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_purchase_order` WRITE;
/*!40000 ALTER TABLE `np_purchase_order` DISABLE KEYS */;
INSERT INTO `np_purchase_order` VALUES (146,1,'PO-00001',45,1,52,'2026-07-04','2026-07-10','PR-00001','Restock for July demand',0.00,12000000.00,0.00,12000000.00,'Received','S011','2026-10-20 11:55:46','S011','2026-10-20 12:55:46','S01','2026-10-20 12:55:47',NULL,0,0,NULL),(147,1,'PO-00002',47,1,53,'2026-07-04','2026-07-10','PR-00002','Restock for July demand',0.00,1440000.00,0.00,1440000.00,'Received','S011','2026-10-20 11:55:48','S011','2026-10-20 12:55:48','S01','2026-10-20 12:55:49',NULL,0,0,NULL),(148,1,'PO-00003',48,1,54,'2026-07-04','2026-07-10','PR-00003','Restock for July demand',0.00,3300000.00,0.00,3300000.00,'Received','S011','2026-10-20 11:55:50','S011','2026-10-20 12:55:50','S01','2026-10-20 12:55:50',NULL,0,0,NULL),(149,1,'PO-00004',46,1,NULL,'2026-07-01',NULL,NULL,NULL,7.50,9445000.00,708375.00,10153375.00,'Received','S011','2026-10-20 11:55:51','S011','2026-10-20 12:55:51','S01','2026-10-20 12:55:51',NULL,0,0,'seed-mvgmn45x-16-j4h4wunboua'),(150,1,'PO-00005',45,1,NULL,'2026-07-01',NULL,NULL,NULL,7.50,1860000.00,139500.00,1999500.00,'Received','S011','2026-10-20 11:55:52','S011','2026-10-20 12:55:52','S01','2026-10-20 12:55:53',NULL,0,0,'seed-mvgmn52w-19-svfbga92dn8'),(151,1,'PO-00006',45,1,NULL,'2026-08-02',NULL,NULL,NULL,7.50,7020000.00,526500.00,7546500.00,'Received','S011','2026-10-20 11:56:06','S011','2026-10-20 12:56:06','S01','2026-10-20 12:56:06',NULL,0,0,'seed-mvgmnfjd-51-zqlgaep0lol'),(152,1,'PO-00007',46,1,NULL,'2026-08-02',NULL,NULL,NULL,7.50,2520000.00,189000.00,2709000.00,'Received','S011','2026-10-20 11:56:07','S011','2026-10-20 12:56:07','S01','2026-10-20 12:56:07',NULL,0,0,'seed-mvgmng76-54-dsmhptavqwn'),(153,1,'PO-00008',47,1,NULL,'2026-08-02',NULL,NULL,NULL,7.50,3600000.00,270000.00,3870000.00,'Received','S011','2026-10-20 11:56:07','S011','2026-10-20 12:56:07','S01','2026-10-20 12:56:08',NULL,0,0,'seed-mvgmngre-57-oer8800b9pp'),(154,1,'PO-00009',45,1,55,'2026-09-03','2026-09-09','PR-00004','Restock for September demand',0.00,6480000.00,0.00,6480000.00,'Received','S011','2026-10-20 11:56:16','S011','2026-10-20 12:56:16','S01','2026-10-20 12:56:16',NULL,0,0,NULL),(155,1,'PO-00010',46,1,56,'2026-09-03','2026-09-09','PR-00005','Restock for September demand',0.00,1700000.00,0.00,1700000.00,'Received','S011','2026-10-20 11:56:17','S011','2026-10-20 12:56:17','S01','2026-10-20 12:56:18',NULL,0,0,NULL),(156,1,'PO-00011',45,1,NULL,'2026-10-02',NULL,NULL,NULL,7.50,7020000.00,526500.00,7546500.00,'Received','S011','2026-10-20 11:56:30','S011','2026-10-20 12:56:30','S01','2026-10-20 12:56:31',NULL,0,0,'seed-mvgmny06-119-96rd2ivee5s'),(157,1,'PO-00012',45,1,NULL,'2026-10-18',NULL,NULL,NULL,7.50,4320000.00,324000.00,4644000.00,'Submitted','S011','2026-10-20 11:56:47','S011','2026-10-20 12:56:47',NULL,NULL,NULL,0,0,'seed-mvgmobnr-134-nrj3tpxoxrh'),(158,13,'PO-00001',80,15,58,'2026-07-04','2026-07-10','PR-00001','Restock for July demand',0.00,990000.00,0.00,990000.00,'Received','S011','2026-10-20 11:57:03','S011','2026-10-20 12:57:03','S01','2026-10-20 12:57:04',NULL,0,0,NULL),(159,13,'PO-00002',81,15,59,'2026-07-04','2026-07-10','PR-00002','Restock for July demand',0.00,1000000.00,0.00,1000000.00,'Received','S011','2026-10-20 11:57:05','S011','2026-10-20 12:57:05','S01','2026-10-20 12:57:05',NULL,0,0,NULL),(160,13,'PO-00003',80,15,NULL,'2026-07-01',NULL,NULL,NULL,7.50,1090000.00,81750.00,1171750.00,'Received','S011','2026-10-20 11:57:06','S011','2026-10-20 12:57:06','S01','2026-10-20 12:57:06',NULL,0,0,'seed-mvgmopx5-12-cr4ahelsj97'),(161,13,'PO-00004',81,15,NULL,'2026-07-01',NULL,NULL,NULL,7.50,1140000.00,85500.00,1225500.00,'Received','S011','2026-10-20 11:57:06','S011','2026-10-20 12:57:06','S01','2026-10-20 12:57:07',NULL,0,0,'seed-mvgmoqgy-15-hwupel47j2j'),(162,13,'PO-00005',82,15,NULL,'2026-07-01',NULL,NULL,NULL,7.50,885000.00,66375.00,951375.00,'Received','S011','2026-10-20 11:57:07','S011','2026-10-20 12:57:07','S01','2026-10-20 12:57:08',NULL,0,0,'seed-mvgmoqye-18-adw27w4ap4l'),(163,13,'PO-00006',80,15,NULL,'2026-08-02',NULL,NULL,NULL,7.50,1342500.00,100687.50,1443187.50,'Received','S011','2026-10-20 11:57:21','S011','2026-10-20 12:57:21','S01','2026-10-20 12:57:21',NULL,0,0,'seed-mvgmp1pi-50-9bivt4rd0lv'),(164,13,'PO-00007',81,15,NULL,'2026-08-02',NULL,NULL,NULL,7.50,2500000.00,187500.00,2687500.00,'Received','S011','2026-10-20 11:57:22','S011','2026-10-20 12:57:22','S01','2026-10-20 12:57:22',NULL,0,0,'seed-mvgmp2d6-53-0spfd6ljahd'),(165,13,'PO-00008',80,15,60,'2026-09-03','2026-09-09','PR-00003','Restock for September demand',0.00,292500.00,0.00,292500.00,'Received','S011','2026-10-20 11:57:32','S011','2026-10-20 12:57:32','S01','2026-10-20 12:57:33',NULL,0,0,NULL),(166,13,'PO-00009',81,15,61,'2026-09-03','2026-09-09','PR-00004','Restock for September demand',0.00,912000.00,0.00,912000.00,'Received','S011','2026-10-20 11:57:34','S011','2026-10-20 12:57:34','S01','2026-10-20 12:57:34',NULL,0,0,NULL),(167,13,'PO-00010',80,15,NULL,'2026-10-02',NULL,NULL,NULL,7.50,712500.00,53437.50,765937.50,'Received','S011','2026-10-20 11:57:44','S011','2026-10-20 12:57:44','S01','2026-10-20 12:57:44',NULL,0,0,'seed-mvgmpj2i-114-1uw6zqm99sm'),(168,13,'PO-00011',81,15,NULL,'2026-10-02',NULL,NULL,NULL,7.50,2500000.00,187500.00,2687500.00,'Received','S011','2026-10-20 11:57:44','S011','2026-10-20 12:57:44','S01','2026-10-20 12:57:45',NULL,0,0,'seed-mvgmpjms-117-6yrl6x2rw8h'),(169,13,'PO-00012',81,15,NULL,'2026-10-18',NULL,NULL,NULL,7.50,228000.00,17100.00,245100.00,'Submitted','S011','2026-10-20 11:57:51','S011','2026-10-20 12:57:51',NULL,NULL,NULL,0,0,'seed-mvgmpon9-138-wvrus2vv2s');
/*!40000 ALTER TABLE `np_purchase_order` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_receipt_allocation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_receipt_allocation` (
  `allocation_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `receipt_voucher_id` int(10) unsigned NOT NULL,
  `invoice_voucher_id` int(10) unsigned NOT NULL,
  `amount` decimal(18,2) NOT NULL,
  PRIMARY KEY (`allocation_id`),
  KEY `ix_np_alloc_receipt` (`receipt_voucher_id`),
  KEY `ix_np_alloc_invoice` (`invoice_voucher_id`),
  CONSTRAINT `fk_np_alloc_invoice` FOREIGN KEY (`invoice_voucher_id`) REFERENCES `np_voucher` (`voucher_id`),
  CONSTRAINT `fk_np_alloc_receipt` FOREIGN KEY (`receipt_voucher_id`) REFERENCES `np_voucher` (`voucher_id`)
) ENGINE=InnoDB AUTO_INCREMENT=341 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_receipt_allocation` WRITE;
/*!40000 ALTER TABLE `np_receipt_allocation` DISABLE KEYS */;
INSERT INTO `np_receipt_allocation` VALUES (1,4,3,178450.00),(261,1325,1324,3600000.00),(262,1338,1329,511700.00),(263,1339,1330,1709787.50),(264,1340,1331,1339450.00),(265,1341,1332,1348050.00),(266,1342,1336,1322250.00),(267,1343,1319,12900000.00),(268,1344,1320,1548000.00),(269,1345,1321,3547500.00),(270,1346,1322,10153375.00),(271,1347,1323,1999500.00),(272,1355,1354,1902750.00),(273,1359,1358,3368405.00),(274,1365,1330,1709787.50),(275,1366,1333,634250.00),(276,1367,1334,2013475.00),(277,1368,1335,967500.00),(278,1369,1356,133300.00),(279,1370,1357,361200.00),(280,1371,1363,434300.00),(281,1372,1351,7546500.00),(282,1373,1352,2709000.00),(283,1374,1353,3870000.00),(284,1382,1381,1262050.00),(285,1385,1384,129000.00),(286,1389,1388,511700.00),(287,1393,1334,2013475.00),(288,1394,1360,2933675.00),(289,1395,1361,4966500.00),(290,1396,1380,4283875.00),(291,1397,1383,1858245.00),(292,1398,1390,655750.00),(293,1399,1378,6966000.00),(294,1400,1379,1827500.00),(295,1402,1401,3600000.00),(296,1408,1407,663060.00),(297,1415,1386,967500.00),(298,1416,1387,433225.00),(299,1428,1427,2400000.00),(300,1430,1429,750000.00),(301,1437,1436,1048340.00),(302,1439,1438,288637.50),(303,1444,1433,121905.00),(304,1445,1434,35000.00),(305,1446,1442,473000.00),(306,1447,1422,1064250.00),(307,1448,1423,1075000.00),(308,1449,1424,1171750.00),(309,1450,1425,1225500.00),(310,1451,1426,951375.00),(311,1453,1452,750000.00),(312,1467,1435,778837.50),(313,1468,1441,251550.00),(314,1469,1458,478375.00),(315,1470,1460,287992.50),(316,1471,1461,621135.00),(317,1472,1456,1443187.50),(318,1473,1457,2687500.00),(319,1475,1474,750000.00),(320,1486,1485,297560.00),(321,1491,1435,778837.50),(322,1492,1440,168560.00),(323,1493,1463,105000.00),(324,1494,1464,145125.00),(325,1495,1465,149156.25),(326,1496,1482,225000.00),(327,1497,1483,635862.50),(328,1498,1488,225750.00),(329,1499,1478,314437.50),(330,1500,1479,980400.00),(331,1502,1501,2400000.00),(332,1509,1508,630380.00),(333,1513,1512,300000.00),(334,1516,1440,168560.00),(335,1517,1462,1564447.50),(336,1518,1465,74578.13),(337,1519,1480,140000.00),(338,1520,1484,225000.00),(339,1521,1487,1241625.00),(340,1522,1507,336690.00);
/*!40000 ALTER TABLE `np_receipt_allocation` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_requisition`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_requisition` (
  `req_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `req_no` varchar(30) NOT NULL,
  `req_date` date NOT NULL,
  `needed_by` date DEFAULT NULL,
  `department` varchar(80) DEFAULT NULL,
  `warehouse_id` int(10) unsigned NOT NULL,
  `purpose` varchar(500) DEFAULT NULL,
  `est_total` decimal(18,2) NOT NULL DEFAULT 0.00,
  `status` enum('Draft','Submitted','Approved','Rejected','Partly ordered','Ordered','Cancelled') NOT NULL DEFAULT 'Draft',
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `submitted_by` varchar(15) DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `decided_by` varchar(15) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_note` varchar(255) DEFAULT NULL,
  `self_approved` tinyint(1) NOT NULL DEFAULT 0,
  `auto_approved` tinyint(1) NOT NULL DEFAULT 0,
  `post_token` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`req_id`),
  UNIQUE KEY `uq_np_req_no` (`company_id`,`req_no`),
  UNIQUE KEY `uq_np_req_token` (`company_id`,`post_token`),
  KEY `fk_np_req_wh` (`warehouse_id`),
  CONSTRAINT `fk_np_req_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_req_wh` FOREIGN KEY (`warehouse_id`) REFERENCES `np_warehouse` (`warehouse_id`)
) ENGINE=InnoDB AUTO_INCREMENT=63 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_requisition` WRITE;
/*!40000 ALTER TABLE `np_requisition` DISABLE KEYS */;
INSERT INTO `np_requisition` VALUES (52,1,'PR-00001','2026-07-03','2026-07-10','Operations',1,'Restock for July demand',12000000.00,'Ordered','S011','2026-10-20 11:55:45','S011','2026-10-20 12:55:46','S01','2026-10-20 12:55:46',NULL,0,0,'seed-mvgmmzym-4-e1jxc1nmfw'),(53,1,'PR-00002','2026-07-03','2026-07-10','Operations',1,'Restock for July demand',1440000.00,'Ordered','S011','2026-10-20 11:55:47','S011','2026-10-20 12:55:47','S01','2026-10-20 12:55:47',NULL,0,0,'seed-mvgmn1cn-8-5ent6h6q092'),(54,1,'PR-00003','2026-07-03','2026-07-10','Operations',1,'Restock for July demand',3300000.00,'Ordered','S011','2026-10-20 11:55:49','S011','2026-10-20 12:55:49','S01','2026-10-20 12:55:49',NULL,0,0,'seed-mvgmn2tu-12-kmsyulf3kr'),(55,1,'PR-00004','2026-09-02','2026-09-09','Operations',1,'Restock for September demand',6480000.00,'Ordered','S011','2026-10-20 11:56:16','S011','2026-10-20 12:56:16','S01','2026-10-20 12:56:16',NULL,0,0,'seed-mvgmnnc6-85-q6xndfsp77'),(56,1,'PR-00005','2026-09-02','2026-09-09','Operations',1,'Restock for September demand',1700000.00,'Ordered','S011','2026-10-20 11:56:17','S011','2026-10-20 12:56:17','S01','2026-10-20 12:56:17',NULL,0,0,'seed-mvgmno72-89-6w5n5fiy1ml'),(57,1,'PR-00006','2026-10-17','2026-10-31','Operations',1,'Stock for November orders',7320000.00,'Submitted','S011','2026-10-20 11:56:47','S011','2026-10-20 12:56:47',NULL,NULL,NULL,0,0,'seed-mvgmobkc-133-fyi8n30y185'),(58,13,'PR-00001','2026-07-03','2026-07-10','Operations',15,'Restock for July demand',990000.00,'Ordered','S011','2026-10-20 11:57:03','S011','2026-10-20 12:57:03','S01','2026-10-20 12:57:03',NULL,0,0,'seed-mvgmoni1-4-hhd71l6crgm'),(59,13,'PR-00002','2026-07-03','2026-07-10','Operations',15,'Restock for July demand',1000000.00,'Ordered','S011','2026-10-20 11:57:04','S011','2026-10-20 12:57:04','S01','2026-10-20 12:57:05',NULL,0,0,'seed-mvgmoori-8-y3s91b7y6m'),(60,13,'PR-00003','2026-09-02','2026-09-09','Operations',15,'Restock for September demand',292500.00,'Ordered','S011','2026-10-20 11:57:32','S011','2026-10-20 12:57:32','S01','2026-10-20 12:57:32',NULL,0,0,'seed-mvgmp9tx-79-81lr0819jxe'),(61,13,'PR-00004','2026-09-02','2026-09-09','Operations',15,'Restock for September demand',912000.00,'Ordered','S011','2026-10-20 11:57:33','S011','2026-10-20 12:57:33','S01','2026-10-20 12:57:33',NULL,0,0,'seed-mvgmpb44-83-8nm2ow87ewr'),(62,13,'PR-00005','2026-10-17','2026-10-31','Operations',15,'Stock for November orders',640000.00,'Submitted','S011','2026-10-20 11:57:51','S011','2026-10-20 12:57:51',NULL,NULL,NULL,0,0,'seed-mvgmpole-137-5vgol3o0b48');
/*!40000 ALTER TABLE `np_requisition` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_requisition_line`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_requisition_line` (
  `line_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `req_id` int(10) unsigned NOT NULL,
  `item_id` int(10) unsigned NOT NULL,
  `quantity` decimal(14,3) NOT NULL,
  `est_rate` decimal(18,2) NOT NULL DEFAULT 0.00,
  `ordered_qty` decimal(14,3) NOT NULL DEFAULT 0.000,
  `note` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`line_id`),
  KEY `fk_np_reql_req` (`req_id`),
  KEY `fk_np_reql_item` (`item_id`),
  CONSTRAINT `fk_np_reql_item` FOREIGN KEY (`item_id`) REFERENCES `np_item` (`item_id`),
  CONSTRAINT `fk_np_reql_req` FOREIGN KEY (`req_id`) REFERENCES `np_requisition` (`req_id`)
) ENGINE=InnoDB AUTO_INCREMENT=85 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_requisition_line` WRITE;
/*!40000 ALTER TABLE `np_requisition_line` DISABLE KEYS */;
INSERT INTO `np_requisition_line` VALUES (70,52,179,8.000,780000.00,8.000,NULL,1),(71,52,180,8.000,720000.00,8.000,NULL,2),(72,53,241,8.000,180000.00,8.000,NULL,1),(73,54,243,60.000,55000.00,60.000,NULL,1),(74,55,180,9.000,720000.00,9.000,NULL,1),(75,56,239,20.000,85000.00,20.000,NULL,1),(76,57,179,4.000,780000.00,0.000,NULL,1),(77,57,181,10.000,420000.00,0.000,NULL,2),(78,58,245,60.000,9500.00,60.000,NULL,1),(79,58,246,60.000,7000.00,60.000,NULL,2),(80,59,248,8.000,125000.00,8.000,NULL,1),(81,60,247,45.000,6500.00,45.000,NULL,1),(82,61,249,24.000,38000.00,24.000,NULL,1),(83,62,248,4.000,125000.00,0.000,NULL,1),(84,62,250,10.000,14000.00,0.000,NULL,2);
/*!40000 ALTER TABLE `np_requisition_line` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_sales_doc`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_sales_doc` (
  `doc_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `doc_type` enum('Quotation','Order') NOT NULL,
  `doc_no` varchar(30) NOT NULL,
  `customer_id` int(10) unsigned NOT NULL,
  `doc_date` date NOT NULL,
  `valid_until` date DEFAULT NULL,
  `expected_date` date DEFAULT NULL,
  `warehouse_id` int(10) unsigned DEFAULT NULL,
  `reference` varchar(100) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `tax_code_id` int(10) unsigned DEFAULT NULL,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(18,2) NOT NULL DEFAULT 0.00,
  `discount` decimal(18,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(18,2) NOT NULL DEFAULT 0.00,
  `total` decimal(18,2) NOT NULL DEFAULT 0.00,
  `status` enum('Draft','Sent','Accepted','Declined','Submitted','Approved','Rejected','Partly invoiced','Invoiced','Cancelled') NOT NULL DEFAULT 'Draft',
  `source_doc_id` int(10) unsigned DEFAULT NULL,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `submitted_by` varchar(15) DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `decided_by` varchar(15) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_note` varchar(255) DEFAULT NULL,
  `self_approved` tinyint(1) NOT NULL DEFAULT 0,
  `auto_approved` tinyint(1) NOT NULL DEFAULT 0,
  `post_token` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`doc_id`),
  UNIQUE KEY `uq_np_sales_doc_no` (`company_id`,`doc_no`),
  UNIQUE KEY `uq_np_sales_doc_token` (`company_id`,`post_token`),
  KEY `ix_np_sales_doc` (`company_id`,`doc_type`,`status`),
  KEY `fk_np_sdoc_customer` (`customer_id`),
  KEY `fk_np_sdoc_wh` (`warehouse_id`),
  KEY `fk_np_sdoc_tax` (`tax_code_id`),
  KEY `fk_np_sdoc_source` (`source_doc_id`),
  CONSTRAINT `fk_np_sdoc_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_sdoc_customer` FOREIGN KEY (`customer_id`) REFERENCES `np_customer` (`customer_id`),
  CONSTRAINT `fk_np_sdoc_source` FOREIGN KEY (`source_doc_id`) REFERENCES `np_sales_doc` (`doc_id`),
  CONSTRAINT `fk_np_sdoc_tax` FOREIGN KEY (`tax_code_id`) REFERENCES `np_tax_code` (`tax_code_id`),
  CONSTRAINT `fk_np_sdoc_wh` FOREIGN KEY (`warehouse_id`) REFERENCES `np_warehouse` (`warehouse_id`)
) ENGINE=InnoDB AUTO_INCREMENT=94 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_sales_doc` WRITE;
/*!40000 ALTER TABLE `np_sales_doc` DISABLE KEYS */;
INSERT INTO `np_sales_doc` VALUES (84,1,'Order','SO-00001',95,'2026-07-10',NULL,'2026-07-14',1,NULL,NULL,1,7.50,1230000.00,0.00,92250.00,1322250.00,'Invoiced',NULL,'S011','2026-10-20 11:56:00','S011','2026-10-20 12:56:00','S01','2026-10-20 12:56:00',NULL,0,0,'seed-mvgmnb8i-34-79gcnfjamh7'),(85,1,'Order','SO-00002',96,'2026-08-10',NULL,'2026-08-14',1,NULL,NULL,1,7.50,404000.00,0.00,30300.00,434300.00,'Invoiced',NULL,'S011','2026-10-20 11:56:12','S011','2026-10-20 12:56:12','S01','2026-10-20 12:56:12',NULL,0,0,'seed-mvgmnki5-67-uh9cf6kz9n'),(86,1,'Order','SO-00003',97,'2026-09-10',NULL,'2026-09-14',1,NULL,NULL,1,7.50,610000.00,0.00,45750.00,655750.00,'Invoiced',NULL,'S011','2026-10-20 11:56:23','S011','2026-10-20 12:56:23','S01','2026-10-20 12:56:23',NULL,0,0,'seed-mvgmnt4n-100-5b02ukj4mqb'),(87,1,'Order','SO-00004',94,'2026-10-18',NULL,'2026-10-28',1,NULL,NULL,1,7.50,1226000.00,0.00,91950.00,1317950.00,'Submitted',NULL,'S011','2026-10-20 11:56:47','S011','2026-10-20 12:56:47',NULL,NULL,NULL,0,0,'seed-mvgmobqh-135-zlephzump2'),(88,1,'Quotation','QT-00001',96,'2026-10-19','2026-11-18',NULL,NULL,NULL,NULL,1,7.50,890000.00,0.00,66750.00,956750.00,'Sent',NULL,'S011','2026-10-20 11:56:48',NULL,NULL,NULL,NULL,NULL,0,0,'seed-mvgmobta-136-v2cbmb73bs'),(89,13,'Order','SO-00001',139,'2026-07-10',NULL,'2026-07-14',15,NULL,NULL,15,7.50,440000.00,0.00,33000.00,473000.00,'Invoiced',NULL,'S011','2026-10-20 11:57:16','S011','2026-10-20 12:57:16','S01','2026-10-20 12:57:16',NULL,0,0,'seed-mvgmoxzh-34-99ct86ppovj'),(90,13,'Order','SO-00002',140,'2026-08-10',NULL,'2026-08-14',15,NULL,NULL,15,7.50,277500.00,0.00,20812.50,298312.50,'Invoiced',NULL,'S011','2026-10-20 11:57:27','S011','2026-10-20 12:57:27','S01','2026-10-20 12:57:27',NULL,0,0,'seed-mvgmp68m-63-er3v6c2qe78'),(91,13,'Order','SO-00003',141,'2026-09-10',NULL,'2026-09-14',15,NULL,NULL,15,7.50,210000.00,0.00,15750.00,225750.00,'Invoiced',NULL,'S011','2026-10-20 11:57:39','S011','2026-10-20 12:57:39','S01','2026-10-20 12:57:39',NULL,0,0,'seed-mvgmpfmn-94-iqldgl3l92m'),(92,13,'Order','SO-00004',138,'2026-10-18',NULL,'2026-10-28',15,NULL,NULL,15,7.50,1379000.00,0.00,103425.00,1482425.00,'Submitted',NULL,'S011','2026-10-20 11:57:51','S011','2026-10-20 12:57:51',NULL,NULL,NULL,0,0,'seed-mvgmpopr-139-bk681ngs9a6'),(93,13,'Quotation','QT-00001',140,'2026-10-19','2026-11-18',NULL,NULL,NULL,NULL,17,0.00,190000.00,0.00,0.00,190000.00,'Sent',NULL,'S011','2026-10-20 11:57:51',NULL,NULL,NULL,NULL,NULL,0,0,'seed-mvgmposz-140-5k02gxy5s49');
/*!40000 ALTER TABLE `np_sales_doc` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_sales_doc_line`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_sales_doc_line` (
  `line_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `doc_id` int(10) unsigned NOT NULL,
  `item_id` int(10) unsigned DEFAULT NULL,
  `description` varchar(255) NOT NULL,
  `quantity` decimal(14,3) NOT NULL,
  `rate` decimal(18,2) NOT NULL,
  `amount` decimal(18,2) NOT NULL,
  `invoiced_qty` decimal(14,3) NOT NULL DEFAULT 0.000,
  `delivered_qty` decimal(14,3) NOT NULL DEFAULT 0.000,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`line_id`),
  KEY `fk_np_sdl_doc` (`doc_id`),
  KEY `fk_np_sdl_item` (`item_id`),
  CONSTRAINT `fk_np_sdl_doc` FOREIGN KEY (`doc_id`) REFERENCES `np_sales_doc` (`doc_id`),
  CONSTRAINT `fk_np_sdl_item` FOREIGN KEY (`item_id`) REFERENCES `np_item` (`item_id`)
) ENGINE=InnoDB AUTO_INCREMENT=173 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_sales_doc_line` WRITE;
/*!40000 ALTER TABLE `np_sales_doc_line` DISABLE KEYS */;
INSERT INTO `np_sales_doc_line` VALUES (153,84,181,'Cisco Catalyst 1000 24-Port Switch',2.000,525000.00,1050000.00,2.000,2.000,1),(154,84,NULL,'Network installation and configuration',1.000,180000.00,180000.00,1.000,0.000,2),(155,85,239,'Cat6 UTP Cable Box (305m)',2.000,112000.00,224000.00,2.000,2.000,1),(156,85,NULL,'Network installation and configuration',1.000,180000.00,180000.00,1.000,0.000,2),(157,86,244,'Seagate 2TB External Hard Drive',5.000,86000.00,430000.00,5.000,5.000,1),(158,86,NULL,'Network installation and configuration',1.000,180000.00,180000.00,1.000,0.000,2),(159,87,NULL,'Data analytics consultancy (per day)',3.000,250000.00,750000.00,0.000,0.000,1),(160,87,241,'APC Back-UPS 1500VA',2.000,238000.00,476000.00,0.000,0.000,2),(161,88,NULL,'Power BI dashboard development',1.000,650000.00,650000.00,0.000,0.000,1),(162,88,NULL,'CCTV installation labour',2.000,120000.00,240000.00,0.000,0.000,2),(163,89,249,'Arduino Uno Starter Kit',5.000,52000.00,260000.00,5.000,5.000,1),(164,89,NULL,'Python for Beginners - tuition (6 weeks)',1.000,180000.00,180000.00,1.000,0.000,2),(165,90,250,'Casio fx-991ES Calculator',5.000,19500.00,97500.00,5.000,5.000,1),(166,90,NULL,'Python for Beginners - tuition (6 weeks)',1.000,180000.00,180000.00,1.000,0.000,2),(167,91,251,'Academy T-Shirt',5.000,6000.00,30000.00,5.000,5.000,1),(168,91,NULL,'Python for Beginners - tuition (6 weeks)',1.000,180000.00,180000.00,1.000,0.000,2),(169,92,NULL,'Data Analytics Bootcamp - tuition (12 weeks)',3.000,450000.00,1350000.00,0.000,0.000,1),(170,92,245,'Data Science Handbook (2nd ed.)',2.000,14500.00,29000.00,0.000,0.000,2),(171,93,NULL,'Power BI Masterclass - tuition (2 weeks)',1.000,120000.00,120000.00,0.000,0.000,1),(172,93,NULL,'Certification exam fee',2.000,35000.00,70000.00,0.000,0.000,2);
/*!40000 ALTER TABLE `np_sales_doc_line` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_staff_pref`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_staff_pref` (
  `staff_id` varchar(15) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `email_approvals` tinyint(1) NOT NULL DEFAULT 1,
  `email_decisions` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_staff_pref` WRITE;
/*!40000 ALTER TABLE `np_staff_pref` DISABLE KEYS */;
/*!40000 ALTER TABLE `np_staff_pref` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_stock_adjustment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_stock_adjustment` (
  `adjustment_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `adjustment_no` varchar(30) NOT NULL,
  `adjustment_date` date NOT NULL,
  `warehouse_id` int(10) unsigned NOT NULL,
  `reason` varchar(255) NOT NULL,
  `status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `decided_by` varchar(15) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_note` varchar(255) DEFAULT NULL,
  `self_approved` tinyint(1) NOT NULL DEFAULT 0,
  `post_token` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`adjustment_id`),
  UNIQUE KEY `uq_np_adjustment_no` (`company_id`,`adjustment_no`),
  UNIQUE KEY `uq_np_adjustment_token` (`company_id`,`post_token`),
  CONSTRAINT `fk_np_adjustment_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB AUTO_INCREMENT=60 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_stock_adjustment` WRITE;
/*!40000 ALTER TABLE `np_stock_adjustment` DISABLE KEYS */;
INSERT INTO `np_stock_adjustment` VALUES (56,1,'SA-00001','2026-09-27',10,'Quarter-end stock count','Approved','S011','2026-10-20 11:56:24','S01','2026-10-20 12:56:25',NULL,0,'seed-mvgmntyd-103-upmjz4lkayi'),(57,1,'SA-00002','2026-10-19',1,'Spot check - October','Pending','S011','2026-10-20 11:56:48',NULL,NULL,NULL,0,'seed-mvgmobzx-137-bzni90r9ml7'),(58,13,'SA-00001','2026-09-27',120,'Quarter-end stock count','Approved','S011','2026-10-20 11:57:40','S01','2026-10-20 12:57:40',NULL,0,'seed-mvgmpgip-97-ma0g65zzjys'),(59,13,'SA-00002','2026-10-19',15,'Spot check - October','Pending','S011','2026-10-20 11:57:51',NULL,NULL,NULL,0,'seed-mvgmpoxr-141-5fjehmt3kku');
/*!40000 ALTER TABLE `np_stock_adjustment` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_stock_adjustment_line`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_stock_adjustment_line` (
  `line_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `adjustment_id` int(10) unsigned NOT NULL,
  `item_id` int(10) unsigned NOT NULL,
  `system_qty` decimal(14,3) NOT NULL,
  `counted_qty` decimal(14,3) NOT NULL,
  `lot_spec` text DEFAULT NULL,
  PRIMARY KEY (`line_id`),
  KEY `fk_np_adjline_adj` (`adjustment_id`),
  KEY `fk_np_adjline_item` (`item_id`),
  CONSTRAINT `fk_np_adjline_adj` FOREIGN KEY (`adjustment_id`) REFERENCES `np_stock_adjustment` (`adjustment_id`),
  CONSTRAINT `fk_np_adjline_item` FOREIGN KEY (`item_id`) REFERENCES `np_item` (`item_id`)
) ENGINE=InnoDB AUTO_INCREMENT=71 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_stock_adjustment_line` WRITE;
/*!40000 ALTER TABLE `np_stock_adjustment_line` DISABLE KEYS */;
INSERT INTO `np_stock_adjustment_line` VALUES (63,56,181,1.000,0.000,NULL),(64,56,238,6.000,6.000,NULL),(65,56,239,1.000,1.000,NULL),(66,57,240,43.000,41.000,NULL),(67,58,247,1.000,0.000,NULL),(68,58,249,3.000,3.000,NULL),(69,58,250,10.000,10.000,NULL),(70,59,251,40.000,38.000,NULL);
/*!40000 ALTER TABLE `np_stock_adjustment_line` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_stock_move`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_stock_move` (
  `move_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `item_id` int(10) unsigned NOT NULL,
  `warehouse_id` int(10) unsigned NOT NULL,
  `move_date` date NOT NULL,
  `qty` decimal(14,3) NOT NULL,
  `rate` decimal(18,4) NOT NULL DEFAULT 0.0000,
  `source_type` enum('Opening','GRN','Sale','Transfer','Adjustment','Reversal','Delivery','Return') NOT NULL,
  `source_id` int(10) unsigned DEFAULT NULL,
  `source_no` varchar(30) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`move_id`),
  KEY `ix_np_move_item` (`company_id`,`item_id`,`warehouse_id`,`move_date`),
  KEY `ix_np_move_source` (`source_type`,`source_id`),
  KEY `fk_np_move_item` (`item_id`),
  KEY `fk_np_move_warehouse` (`warehouse_id`),
  CONSTRAINT `fk_np_move_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_move_item` FOREIGN KEY (`item_id`) REFERENCES `np_item` (`item_id`),
  CONSTRAINT `fk_np_move_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `np_warehouse` (`warehouse_id`)
) ENGINE=InnoDB AUTO_INCREMENT=1193 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_stock_move` WRITE;
/*!40000 ALTER TABLE `np_stock_move` DISABLE KEYS */;
INSERT INTO `np_stock_move` VALUES (1049,1,179,1,'2026-07-06',8.000,780000.0000,'GRN',138,'GRN-00001','From Techno Distributors Nigeria Ltd','S011','2026-10-20 11:55:47'),(1050,1,180,1,'2026-07-06',8.000,720000.0000,'GRN',138,'GRN-00001','From Techno Distributors Nigeria Ltd','S011','2026-10-20 11:55:47'),(1051,1,241,1,'2026-07-06',8.000,180000.0000,'GRN',139,'GRN-00002','From Bright Power Solutions','S011','2026-10-20 11:55:49'),(1052,1,243,1,'2026-07-06',60.000,55000.0000,'GRN',140,'GRN-00003','From Office Plus Stationers','S011','2026-10-20 11:55:51'),(1053,1,181,1,'2026-07-04',6.000,420000.0000,'GRN',141,'GRN-00004','From Netlink Supplies Abuja','S011','2026-10-20 11:55:52'),(1054,1,238,1,'2026-07-04',40.000,45000.0000,'GRN',141,'GRN-00004','From Netlink Supplies Abuja','S011','2026-10-20 11:55:52'),(1055,1,239,1,'2026-07-04',25.000,85000.0000,'GRN',141,'GRN-00004','From Netlink Supplies Abuja','S011','2026-10-20 11:55:52'),(1056,1,240,1,'2026-07-04',120.000,6000.0000,'GRN',141,'GRN-00004','From Netlink Supplies Abuja','S011','2026-10-20 11:55:52'),(1057,1,242,1,'2026-07-04',60.000,38000.0000,'GRN',141,'GRN-00004','From Netlink Supplies Abuja','S011','2026-10-20 11:55:52'),(1058,1,244,1,'2026-07-04',30.000,62000.0000,'GRN',142,'GRN-00005','From Techno Distributors Nigeria Ltd','S011','2026-10-20 11:55:53'),(1059,1,241,1,'2026-07-04',-2.000,180000.0000,'Sale',1329,'SI-00002','Sold to Amana Microfinance Bank','S011','2026-10-20 11:55:55'),(1060,1,181,1,'2026-07-07',-3.000,420000.0000,'Sale',1330,'SI-00003','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:55:56'),(1061,1,242,1,'2026-07-07',-8.000,38000.0000,'Sale',1330,'SI-00003','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:55:56'),(1062,1,241,1,'2026-07-07',-5.000,180000.0000,'Sale',1330,'SI-00003','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:55:56'),(1063,1,243,1,'2026-07-11',-5.000,55000.0000,'Sale',1331,'SI-00004','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:55:57'),(1064,1,238,1,'2026-07-11',-6.000,45000.0000,'Sale',1331,'SI-00004','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:55:57'),(1065,1,242,1,'2026-07-11',-7.000,38000.0000,'Sale',1331,'SI-00004','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:55:57'),(1066,1,240,1,'2026-07-15',-32.000,6000.0000,'Sale',1332,'SI-00005','Sold to Amana Microfinance Bank','S011','2026-10-20 11:55:57'),(1067,1,179,1,'2026-07-15',-1.000,780000.0000,'Sale',1332,'SI-00005','Sold to Amana Microfinance Bank','S011','2026-10-20 11:55:57'),(1068,1,243,1,'2026-07-17',-2.000,55000.0000,'Sale',1333,'SI-00006','Sold to Amana Microfinance Bank','S011','2026-10-20 11:55:58'),(1069,1,238,1,'2026-07-17',-7.000,45000.0000,'Sale',1333,'SI-00006','Sold to Amana Microfinance Bank','S011','2026-10-20 11:55:58'),(1070,1,179,1,'2026-07-21',-3.000,780000.0000,'Sale',1334,'SI-00007','Sold to Bello & Sons Trading Co','S011','2026-10-20 11:55:59'),(1071,1,239,1,'2026-07-21',-8.000,85000.0000,'Sale',1334,'SI-00007','Sold to Bello & Sons Trading Co','S011','2026-10-20 11:55:59'),(1072,1,181,1,'2026-07-13',-2.000,420000.0000,'Delivery',39,'GDN-00001','Delivered to Amana Microfinance Bank','S011','2026-10-20 11:56:01'),(1073,1,179,1,'2026-08-05',9.000,780000.0000,'GRN',143,'GRN-00006','From Techno Distributors Nigeria Ltd','S011','2026-10-20 11:56:06'),(1074,1,181,1,'2026-08-05',6.000,420000.0000,'GRN',144,'GRN-00007','From Netlink Supplies Abuja','S011','2026-10-20 11:56:07'),(1075,1,241,1,'2026-08-05',20.000,180000.0000,'GRN',145,'GRN-00008','From Bright Power Solutions','S011','2026-10-20 11:56:08'),(1076,1,180,1,'2026-08-05',-2.000,720000.0000,'Sale',1354,'SI-00010','Sold to Amana Microfinance Bank','S011','2026-10-20 11:56:08'),(1077,1,238,1,'2026-08-07',-2.000,45000.0000,'Sale',1356,'SI-00011','Sold to Amana Microfinance Bank','S011','2026-10-20 11:56:09'),(1078,1,239,1,'2026-08-12',-3.000,85000.0000,'Sale',1357,'SI-00012','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:56:09'),(1079,1,179,1,'2026-08-16',-2.000,780000.0000,'Sale',1358,'SI-00013','Sold to Sahel Logistics Ltd','S011','2026-10-20 11:56:10'),(1080,1,241,1,'2026-08-16',-2.000,180000.0000,'Sale',1358,'SI-00013','Sold to Sahel Logistics Ltd','S011','2026-10-20 11:56:10'),(1081,1,239,1,'2026-08-18',-7.000,85000.0000,'Sale',1360,'SI-00014','Sold to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:10'),(1082,1,240,1,'2026-08-18',-10.000,6000.0000,'Sale',1360,'SI-00014','Sold to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:10'),(1083,1,179,1,'2026-08-18',-1.000,780000.0000,'Sale',1360,'SI-00014','Sold to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:10'),(1084,1,179,1,'2026-08-21',-3.000,780000.0000,'Sale',1361,'SI-00015','Sold to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:11'),(1085,1,180,1,'2026-08-21',-2.000,720000.0000,'Sale',1361,'SI-00015','Sold to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:11'),(1086,1,241,1,'2026-08-25',-6.000,180000.0000,'Sale',1362,'SI-00016','Sold to Sahel Logistics Ltd','S011','2026-10-20 11:56:11'),(1087,1,239,1,'2026-08-25',-4.000,85000.0000,'Sale',1362,'SI-00016','Sold to Sahel Logistics Ltd','S011','2026-10-20 11:56:11'),(1088,1,239,1,'2026-08-13',-2.000,85000.0000,'Delivery',40,'GDN-00002','Delivered to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:12'),(1089,1,181,1,'2026-08-16',-1.000,420000.0000,'Transfer',148,'ST-00001','To Kano Location','S011','2026-10-20 11:56:13'),(1090,1,181,10,'2026-08-16',1.000,420000.0000,'Transfer',148,'ST-00001','From Main Location','S011','2026-10-20 11:56:13'),(1091,1,238,1,'2026-08-16',-6.000,45000.0000,'Transfer',148,'ST-00001','To Kano Location','S011','2026-10-20 11:56:13'),(1092,1,238,10,'2026-08-16',6.000,45000.0000,'Transfer',148,'ST-00001','From Main Location','S011','2026-10-20 11:56:13'),(1093,1,239,1,'2026-08-16',-1.000,85000.0000,'Transfer',148,'ST-00001','To Kano Location','S011','2026-10-20 11:56:13'),(1094,1,239,10,'2026-08-16',1.000,85000.0000,'Transfer',148,'ST-00001','From Main Location','S011','2026-10-20 11:56:13'),(1095,1,180,1,'2026-09-05',9.000,720000.0000,'GRN',146,'GRN-00009','From Techno Distributors Nigeria Ltd','S011','2026-10-20 11:56:17'),(1096,1,239,1,'2026-09-05',20.000,85000.0000,'GRN',147,'GRN-00010','From Netlink Supplies Abuja','S011','2026-10-20 11:56:18'),(1097,1,180,1,'2026-09-06',-1.000,720000.0000,'Sale',1380,'SI-00018','Sold to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:18'),(1098,1,179,1,'2026-09-06',-3.000,780000.0000,'Sale',1380,'SI-00018','Sold to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:19'),(1099,1,179,1,'2026-09-07',-1.000,780000.0000,'Sale',1381,'SI-00019','Sold to Bello & Sons Trading Co','S011','2026-10-20 11:56:19'),(1100,1,239,1,'2026-09-07',-2.000,85000.0000,'Sale',1381,'SI-00019','Sold to Bello & Sons Trading Co','S011','2026-10-20 11:56:19'),(1101,1,242,1,'2026-09-13',-7.000,38000.0000,'Sale',1383,'SI-00020','Sold to Sahel Logistics Ltd','S011','2026-10-20 11:56:20'),(1102,1,240,1,'2026-09-13',-35.000,6000.0000,'Sale',1383,'SI-00020','Sold to Sahel Logistics Ltd','S011','2026-10-20 11:56:20'),(1103,1,241,1,'2026-09-13',-4.000,180000.0000,'Sale',1383,'SI-00020','Sold to Sahel Logistics Ltd','S011','2026-10-20 11:56:20'),(1104,1,242,1,'2026-09-21',-3.000,38000.0000,'Sale',1387,'SI-00023','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:56:21'),(1105,1,241,1,'2026-09-24',-2.000,180000.0000,'Sale',1388,'SI-00024','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:56:22'),(1106,1,244,1,'2026-09-13',-5.000,62000.0000,'Delivery',41,'GDN-00003','Delivered to Northfield International Schools','S011','2026-10-20 11:56:24'),(1107,1,181,10,'2026-09-27',-1.000,420000.0000,'Adjustment',56,'SA-00001','Count shortage: Quarter-end stock count','S01','2026-10-20 11:56:25'),(1108,1,238,1,'2026-09-12',1.000,45000.0000,'Return',1391,'CN-00001','Returned by Amana Microfinance Bank','S011','2026-10-20 11:56:25'),(1109,1,179,1,'2026-10-05',9.000,780000.0000,'GRN',148,'GRN-00011','From Techno Distributors Nigeria Ltd','S011','2026-10-20 11:56:31'),(1110,1,242,1,'2026-10-06',-4.000,38000.0000,'Sale',1407,'SI-00026','Sold to Northfield International Schools','S011','2026-10-20 11:56:33'),(1111,1,239,1,'2026-10-06',-4.000,85000.0000,'Sale',1407,'SI-00026','Sold to Northfield International Schools','S011','2026-10-20 11:56:33'),(1112,1,242,1,'2026-10-08',-8.000,38000.0000,'Sale',1409,'SI-00027','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:56:35'),(1113,1,181,1,'2026-10-08',-1.000,420000.0000,'Sale',1409,'SI-00027','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:56:36'),(1114,1,181,1,'2026-10-09',-2.000,420000.0000,'Sale',1410,'SI-00028','Sold to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:38'),(1115,1,181,1,'2026-10-10',-2.000,420000.0000,'Sale',1411,'SI-00029','Sold to Bello & Sons Trading Co','S011','2026-10-20 11:56:40'),(1116,1,179,1,'2026-10-14',-2.000,780000.0000,'Sale',1412,'SI-00030','Sold to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:42'),(1117,1,244,1,'2026-10-16',-3.000,62000.0000,'Sale',1413,'SI-00031','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:56:43'),(1118,1,239,1,'2026-10-16',-7.000,85000.0000,'Sale',1413,'SI-00031','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:56:43'),(1119,1,180,1,'2026-10-16',-2.000,720000.0000,'Sale',1413,'SI-00031','Sold to Zuma Agro Processing Ltd','S011','2026-10-20 11:56:43'),(1120,1,242,1,'2026-10-17',-6.000,38000.0000,'Sale',1414,'SI-00032','Sold to Gidan Haske Specialist Hospital','S011','2026-10-20 11:56:44'),(1121,13,245,15,'2026-07-06',60.000,9500.0000,'GRN',149,'GRN-00001','From Zaria Book Distributors','S011','2026-10-20 11:57:04'),(1122,13,246,15,'2026-07-06',60.000,7000.0000,'GRN',149,'GRN-00001','From Zaria Book Distributors','S011','2026-10-20 11:57:04'),(1123,13,248,15,'2026-07-06',8.000,125000.0000,'GRN',150,'GRN-00002','From Pi Hub Electronics','S011','2026-10-20 11:57:06'),(1124,13,247,15,'2026-07-04',60.000,6500.0000,'GRN',151,'GRN-00003','From Zaria Book Distributors','S011','2026-10-20 11:57:06'),(1125,13,250,15,'2026-07-04',50.000,14000.0000,'GRN',151,'GRN-00003','From Zaria Book Distributors','S011','2026-10-20 11:57:06'),(1126,13,249,15,'2026-07-04',30.000,38000.0000,'GRN',152,'GRN-00004','From Pi Hub Electronics','S011','2026-10-20 11:57:07'),(1127,13,251,15,'2026-07-04',150.000,3500.0000,'GRN',153,'GRN-00005','From Kano Print & Branding','S011','2026-10-20 11:57:08'),(1128,13,252,15,'2026-07-04',400.000,900.0000,'GRN',153,'GRN-00005','From Kano Print & Branding','S011','2026-10-20 11:57:08'),(1129,13,251,15,'2026-07-04',-21.000,3500.0000,'Sale',1433,'SI-00001','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:11'),(1130,13,248,15,'2026-07-11',-6.000,125000.0000,'Sale',1435,'SI-00003','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:12'),(1131,13,247,15,'2026-07-11',-29.000,6500.0000,'Sale',1435,'SI-00003','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:13'),(1132,13,246,15,'2026-07-11',-30.000,7000.0000,'Sale',1435,'SI-00003','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:13'),(1133,13,252,15,'2026-07-15',-26.000,900.0000,'Sale',1436,'SI-00004','Sold to Yusuf Abdullahi','S011','2026-10-20 11:57:14'),(1134,13,250,15,'2026-07-15',-38.000,14000.0000,'Sale',1436,'SI-00004','Sold to Yusuf Abdullahi','S011','2026-10-20 11:57:14'),(1135,13,247,15,'2026-07-15',-30.000,6500.0000,'Sale',1436,'SI-00004','Sold to Yusuf Abdullahi','S011','2026-10-20 11:57:14'),(1136,13,252,15,'2026-07-17',-14.000,900.0000,'Sale',1438,'SI-00005','Sold to Maryam Sadiq','S011','2026-10-20 11:57:14'),(1137,13,245,15,'2026-07-17',-19.000,9500.0000,'Sale',1438,'SI-00005','Sold to Maryam Sadiq','S011','2026-10-20 11:57:14'),(1138,13,246,15,'2026-07-20',-14.000,7000.0000,'Sale',1440,'SI-00006','Sold to Aisha Bello','S011','2026-10-20 11:57:15'),(1139,13,249,15,'2026-07-26',-5.000,38000.0000,'Sale',1441,'SI-00007','Sold to Sahel Logistics Ltd (Staff Training)','S011','2026-10-20 11:57:15'),(1140,13,249,15,'2026-07-13',-5.000,38000.0000,'Delivery',42,'GDN-00001','Delivered to Ibrahim Musa','S011','2026-10-20 11:57:17'),(1141,13,246,15,'2026-08-05',60.000,7000.0000,'GRN',154,'GRN-00006','From Zaria Book Distributors','S011','2026-10-20 11:57:22'),(1142,13,247,15,'2026-08-05',45.000,6500.0000,'GRN',154,'GRN-00006','From Zaria Book Distributors','S011','2026-10-20 11:57:22'),(1143,13,250,15,'2026-08-05',45.000,14000.0000,'GRN',154,'GRN-00006','From Zaria Book Distributors','S011','2026-10-20 11:57:22'),(1144,13,248,15,'2026-08-05',20.000,125000.0000,'GRN',155,'GRN-00007','From Pi Hub Electronics','S011','2026-10-20 11:57:23'),(1145,13,247,15,'2026-08-06',-30.000,6500.0000,'Sale',1458,'SI-00009','Sold to Ibrahim Musa','S011','2026-10-20 11:57:23'),(1146,13,248,15,'2026-08-09',-2.000,125000.0000,'Sale',1459,'SI-00010','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:24'),(1147,13,245,15,'2026-08-13',-9.000,9500.0000,'Sale',1460,'SI-00011','Sold to Sahel Logistics Ltd (Staff Training)','S011','2026-10-20 11:57:24'),(1148,13,248,15,'2026-08-15',-2.000,125000.0000,'Sale',1461,'SI-00012','Sold to Ibrahim Musa','S011','2026-10-20 11:57:25'),(1149,13,249,15,'2026-08-15',-6.000,38000.0000,'Sale',1461,'SI-00012','Sold to Ibrahim Musa','S011','2026-10-20 11:57:25'),(1150,13,248,15,'2026-08-19',-7.000,125000.0000,'Sale',1462,'SI-00013','Sold to Ibrahim Musa','S011','2026-10-20 11:57:25'),(1151,13,246,15,'2026-08-19',-26.000,7000.0000,'Sale',1462,'SI-00013','Sold to Ibrahim Musa','S011','2026-10-20 11:57:25'),(1152,13,250,15,'2026-08-19',-9.000,14000.0000,'Sale',1462,'SI-00013','Sold to Ibrahim Musa','S011','2026-10-20 11:57:25'),(1153,13,247,15,'2026-08-24',-15.000,6500.0000,'Sale',1464,'SI-00015','Sold to Sahel Logistics Ltd (Staff Training)','S011','2026-10-20 11:57:26'),(1154,13,250,15,'2026-08-13',-5.000,14000.0000,'Delivery',43,'GDN-00002','Delivered to Chiamaka Okafor','S011','2026-10-20 11:57:27'),(1155,13,247,15,'2026-08-16',-1.000,6500.0000,'Transfer',149,'ST-00001','To Bookshop','S011','2026-10-20 11:57:28'),(1156,13,247,120,'2026-08-16',1.000,6500.0000,'Transfer',149,'ST-00001','From Main Location','S011','2026-10-20 11:57:28'),(1157,13,249,15,'2026-08-16',-3.000,38000.0000,'Transfer',149,'ST-00001','To Bookshop','S011','2026-10-20 11:57:28'),(1158,13,249,120,'2026-08-16',3.000,38000.0000,'Transfer',149,'ST-00001','From Main Location','S011','2026-10-20 11:57:28'),(1159,13,250,15,'2026-08-16',-10.000,14000.0000,'Transfer',149,'ST-00001','To Bookshop','S011','2026-10-20 11:57:28'),(1160,13,250,120,'2026-08-16',10.000,14000.0000,'Transfer',149,'ST-00001','From Main Location','S011','2026-10-20 11:57:28'),(1161,13,247,15,'2026-09-05',45.000,6500.0000,'GRN',156,'GRN-00008','From Zaria Book Distributors','S011','2026-10-20 11:57:33'),(1162,13,249,15,'2026-09-05',24.000,38000.0000,'GRN',157,'GRN-00009','From Pi Hub Electronics','S011','2026-10-20 11:57:34'),(1163,13,247,15,'2026-09-09',-17.000,6500.0000,'Sale',1481,'SI-00018','Sold to Sahel Logistics Ltd (Staff Training)','S011','2026-10-20 11:57:35'),(1164,13,246,15,'2026-09-09',-12.000,7000.0000,'Sale',1481,'SI-00018','Sold to Sahel Logistics Ltd (Staff Training)','S011','2026-10-20 11:57:35'),(1165,13,249,15,'2026-09-09',-5.000,38000.0000,'Sale',1481,'SI-00018','Sold to Sahel Logistics Ltd (Staff Training)','S011','2026-10-20 11:57:35'),(1166,13,246,15,'2026-09-15',-25.000,7000.0000,'Sale',1483,'SI-00020','Sold to Maryam Sadiq','S011','2026-10-20 11:57:36'),(1167,13,247,15,'2026-09-15',-25.000,6500.0000,'Sale',1483,'SI-00020','Sold to Maryam Sadiq','S011','2026-10-20 11:57:36'),(1168,13,252,15,'2026-09-15',-10.000,900.0000,'Sale',1483,'SI-00020','Sold to Maryam Sadiq','S011','2026-10-20 11:57:36'),(1169,13,247,15,'2026-09-20',-2.000,6500.0000,'Sale',1485,'SI-00022','Sold to Ibrahim Musa','S011','2026-10-20 11:57:37'),(1170,13,246,15,'2026-09-20',-12.000,7000.0000,'Sale',1485,'SI-00022','Sold to Ibrahim Musa','S011','2026-10-20 11:57:38'),(1171,13,248,15,'2026-09-26',-7.000,125000.0000,'Sale',1487,'SI-00023','Sold to Northern Youth Skills Foundation','S011','2026-10-20 11:57:38'),(1172,13,251,15,'2026-09-13',-5.000,3500.0000,'Delivery',44,'GDN-00003','Delivered to Yusuf Abdullahi','S011','2026-10-20 11:57:39'),(1173,13,247,120,'2026-09-27',-1.000,6500.0000,'Adjustment',58,'SA-00001','Count shortage: Quarter-end stock count','S01','2026-10-20 11:57:40'),(1174,13,247,15,'2026-09-12',1.000,6500.0000,'Return',1489,'CN-00001','Returned by Ibrahim Musa','S011','2026-10-20 11:57:41'),(1175,13,246,15,'2026-10-05',60.000,7000.0000,'GRN',158,'GRN-00010','From Zaria Book Distributors','S011','2026-10-20 11:57:44'),(1176,13,247,15,'2026-10-05',45.000,6500.0000,'GRN',158,'GRN-00010','From Zaria Book Distributors','S011','2026-10-20 11:57:44'),(1177,13,248,15,'2026-10-05',20.000,125000.0000,'GRN',159,'GRN-00011','From Pi Hub Electronics','S011','2026-10-20 11:57:45'),(1178,13,245,15,'2026-10-04',-9.000,9500.0000,'Sale',1507,'SI-00025','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:46'),(1179,13,251,15,'2026-10-04',-30.000,3500.0000,'Sale',1507,'SI-00025','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:46'),(1180,13,246,15,'2026-10-04',-35.000,7000.0000,'Sale',1507,'SI-00025','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:46'),(1181,13,245,15,'2026-10-08',-22.000,9500.0000,'Sale',1508,'SI-00026','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:46'),(1182,13,246,15,'2026-10-08',-18.000,7000.0000,'Sale',1508,'SI-00026','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:46'),(1183,13,249,15,'2026-10-09',-5.000,38000.0000,'Sale',1510,'SI-00027','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:47'),(1184,13,252,15,'2026-10-09',-31.000,900.0000,'Sale',1510,'SI-00027','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:47'),(1185,13,251,15,'2026-10-09',-30.000,3500.0000,'Sale',1510,'SI-00027','Sold to Chiamaka Okafor','S011','2026-10-20 11:57:47'),(1186,13,249,15,'2026-10-12',-5.000,38000.0000,'Sale',1511,'SI-00028','Sold to Aisha Bello','S011','2026-10-20 11:57:47'),(1187,13,251,15,'2026-10-12',-10.000,3500.0000,'Sale',1511,'SI-00028','Sold to Aisha Bello','S011','2026-10-20 11:57:47'),(1188,13,246,15,'2026-10-15',-7.000,7000.0000,'Sale',1514,'SI-00030','Sold to Maryam Sadiq','S011','2026-10-20 11:57:48'),(1189,13,251,15,'2026-10-15',-14.000,3500.0000,'Sale',1514,'SI-00030','Sold to Maryam Sadiq','S011','2026-10-20 11:57:48'),(1190,13,250,15,'2026-10-16',-18.000,14000.0000,'Sale',1515,'SI-00031','Sold to Yusuf Abdullahi','S011','2026-10-20 11:57:49'),(1191,13,249,15,'2026-10-16',-2.000,38000.0000,'Sale',1515,'SI-00031','Sold to Yusuf Abdullahi','S011','2026-10-20 11:57:49'),(1192,13,248,15,'2026-10-16',-2.000,125000.0000,'Sale',1515,'SI-00031','Sold to Yusuf Abdullahi','S011','2026-10-20 11:57:49');
/*!40000 ALTER TABLE `np_stock_move` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_stock_move_lot`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_stock_move_lot` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `move_id` bigint(20) unsigned NOT NULL,
  `lot_id` int(10) unsigned NOT NULL,
  `qty` decimal(14,3) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_np_ml_move` (`move_id`),
  KEY `ix_np_ml_lot` (`lot_id`),
  CONSTRAINT `fk_np_ml_lot` FOREIGN KEY (`lot_id`) REFERENCES `np_lot` (`lot_id`),
  CONSTRAINT `fk_np_ml_move` FOREIGN KEY (`move_id`) REFERENCES `np_stock_move` (`move_id`)
) ENGINE=InnoDB AUTO_INCREMENT=905 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_stock_move_lot` WRITE;
/*!40000 ALTER TABLE `np_stock_move_lot` DISABLE KEYS */;
INSERT INTO `np_stock_move_lot` VALUES (694,1049,419,1.000),(695,1049,420,1.000),(696,1049,421,1.000),(697,1049,422,1.000),(698,1049,423,1.000),(699,1049,424,1.000),(700,1049,425,1.000),(701,1049,426,1.000),(702,1050,427,1.000),(703,1050,428,1.000),(704,1050,429,1.000),(705,1050,430,1.000),(706,1050,431,1.000),(707,1050,432,1.000),(708,1050,433,1.000),(709,1050,434,1.000),(710,1051,435,1.000),(711,1051,436,1.000),(712,1051,437,1.000),(713,1051,438,1.000),(714,1051,439,1.000),(715,1051,440,1.000),(716,1051,441,1.000),(717,1051,442,1.000),(718,1052,443,60.000),(719,1059,435,-1.000),(720,1059,436,-1.000),(721,1062,437,-1.000),(722,1062,438,-1.000),(723,1062,439,-1.000),(724,1062,440,-1.000),(725,1062,441,-1.000),(726,1063,443,-5.000),(727,1067,419,-1.000),(728,1068,443,-2.000),(729,1070,420,-1.000),(730,1070,421,-1.000),(731,1070,422,-1.000),(732,1073,444,1.000),(733,1073,445,1.000),(734,1073,446,1.000),(735,1073,447,1.000),(736,1073,448,1.000),(737,1073,449,1.000),(738,1073,450,1.000),(739,1073,451,1.000),(740,1073,452,1.000),(741,1075,453,1.000),(742,1075,454,1.000),(743,1075,455,1.000),(744,1075,456,1.000),(745,1075,457,1.000),(746,1075,458,1.000),(747,1075,459,1.000),(748,1075,460,1.000),(749,1075,461,1.000),(750,1075,462,1.000),(751,1075,463,1.000),(752,1075,464,1.000),(753,1075,465,1.000),(754,1075,466,1.000),(755,1075,467,1.000),(756,1075,468,1.000),(757,1075,469,1.000),(758,1075,470,1.000),(759,1075,471,1.000),(760,1075,472,1.000),(761,1076,427,-1.000),(762,1076,428,-1.000),(763,1079,423,-1.000),(764,1079,424,-1.000),(765,1080,442,-1.000),(766,1080,453,-1.000),(767,1083,425,-1.000),(768,1084,426,-1.000),(769,1084,444,-1.000),(770,1084,445,-1.000),(771,1085,429,-1.000),(772,1085,430,-1.000),(773,1086,454,-1.000),(774,1086,455,-1.000),(775,1086,456,-1.000),(776,1086,457,-1.000),(777,1086,458,-1.000),(778,1086,459,-1.000),(779,1095,473,1.000),(780,1095,474,1.000),(781,1095,475,1.000),(782,1095,476,1.000),(783,1095,477,1.000),(784,1095,478,1.000),(785,1095,479,1.000),(786,1095,480,1.000),(787,1095,481,1.000),(788,1097,431,-1.000),(789,1098,446,-1.000),(790,1098,447,-1.000),(791,1098,448,-1.000),(792,1099,449,-1.000),(793,1103,460,-1.000),(794,1103,461,-1.000),(795,1103,462,-1.000),(796,1103,463,-1.000),(797,1105,464,-1.000),(798,1105,465,-1.000),(799,1109,482,1.000),(800,1109,483,1.000),(801,1109,484,1.000),(802,1109,485,1.000),(803,1109,486,1.000),(804,1109,487,1.000),(805,1109,488,1.000),(806,1109,489,1.000),(807,1109,490,1.000),(808,1116,450,-1.000),(809,1116,451,-1.000),(810,1119,432,-1.000),(811,1119,433,-1.000),(812,1121,491,60.000),(813,1122,492,60.000),(814,1123,493,1.000),(815,1123,494,1.000),(816,1123,495,1.000),(817,1123,496,1.000),(818,1123,497,1.000),(819,1123,498,1.000),(820,1123,499,1.000),(821,1123,500,1.000),(822,1130,493,-1.000),(823,1130,494,-1.000),(824,1130,495,-1.000),(825,1130,496,-1.000),(826,1130,497,-1.000),(827,1130,498,-1.000),(828,1132,492,-30.000),(829,1137,491,-19.000),(830,1138,492,-14.000),(831,1141,501,60.000),(832,1144,502,1.000),(833,1144,503,1.000),(834,1144,504,1.000),(835,1144,505,1.000),(836,1144,506,1.000),(837,1144,507,1.000),(838,1144,508,1.000),(839,1144,509,1.000),(840,1144,510,1.000),(841,1144,511,1.000),(842,1144,512,1.000),(843,1144,513,1.000),(844,1144,514,1.000),(845,1144,515,1.000),(846,1144,516,1.000),(847,1144,517,1.000),(848,1144,518,1.000),(849,1144,519,1.000),(850,1144,520,1.000),(851,1144,521,1.000),(852,1146,499,-1.000),(853,1146,500,-1.000),(854,1147,491,-9.000),(855,1148,502,-1.000),(856,1148,503,-1.000),(857,1150,504,-1.000),(858,1150,505,-1.000),(859,1150,506,-1.000),(860,1150,507,-1.000),(861,1150,508,-1.000),(862,1150,509,-1.000),(863,1150,510,-1.000),(864,1151,492,-16.000),(865,1151,501,-10.000),(866,1164,501,-12.000),(867,1166,501,-25.000),(868,1170,501,-12.000),(869,1171,511,-1.000),(870,1171,512,-1.000),(871,1171,513,-1.000),(872,1171,514,-1.000),(873,1171,515,-1.000),(874,1171,516,-1.000),(875,1171,517,-1.000),(876,1175,522,60.000),(877,1177,523,1.000),(878,1177,524,1.000),(879,1177,525,1.000),(880,1177,526,1.000),(881,1177,527,1.000),(882,1177,528,1.000),(883,1177,529,1.000),(884,1177,530,1.000),(885,1177,531,1.000),(886,1177,532,1.000),(887,1177,533,1.000),(888,1177,534,1.000),(889,1177,535,1.000),(890,1177,536,1.000),(891,1177,537,1.000),(892,1177,538,1.000),(893,1177,539,1.000),(894,1177,540,1.000),(895,1177,541,1.000),(896,1177,542,1.000),(897,1178,491,-9.000),(898,1180,501,-1.000),(899,1180,522,-34.000),(900,1181,491,-22.000),(901,1182,522,-18.000),(902,1188,522,-7.000),(903,1192,518,-1.000),(904,1192,519,-1.000);
/*!40000 ALTER TABLE `np_stock_move_lot` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_stock_transfer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_stock_transfer` (
  `transfer_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `transfer_no` varchar(30) NOT NULL,
  `transfer_date` date NOT NULL,
  `from_warehouse_id` int(10) unsigned NOT NULL,
  `to_warehouse_id` int(10) unsigned NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `post_token` varchar(64) DEFAULT NULL,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`transfer_id`),
  UNIQUE KEY `uq_np_transfer_no` (`company_id`,`transfer_no`),
  UNIQUE KEY `uq_np_transfer_token` (`company_id`,`post_token`),
  CONSTRAINT `fk_np_transfer_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB AUTO_INCREMENT=150 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_stock_transfer` WRITE;
/*!40000 ALTER TABLE `np_stock_transfer` DISABLE KEYS */;
INSERT INTO `np_stock_transfer` VALUES (148,1,'ST-00001','2026-08-16',1,10,NULL,'seed-mvgmnl8q-70-snzf42hm7j','S011','2026-10-20 11:56:13'),(149,13,'ST-00001','2026-08-16',15,120,NULL,'seed-mvgmp75k-66-eknum9toflp','S011','2026-10-20 11:57:28');
/*!40000 ALTER TABLE `np_stock_transfer` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_supplier`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_supplier` (
  `supplier_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(150) NOT NULL,
  `contact_person` varchar(120) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `tax_id` varchar(60) DEFAULT NULL,
  `wht_code_id` int(10) unsigned DEFAULT NULL,
  `bank_name` varchar(100) DEFAULT NULL,
  `bank_account` varchar(40) DEFAULT NULL,
  `credit_days` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`supplier_id`),
  UNIQUE KEY `uq_np_supplier_code` (`company_id`,`code`),
  UNIQUE KEY `uq_np_supplier_account` (`account_id`),
  CONSTRAINT `fk_np_supplier_account` FOREIGN KEY (`account_id`) REFERENCES `np_account` (`account_id`),
  CONSTRAINT `fk_np_supplier_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB AUTO_INCREMENT=85 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_supplier` WRITE;
/*!40000 ALTER TABLE `np_supplier` DISABLE KEYS */;
INSERT INTO `np_supplier` VALUES (6,13,169,'S00001','Unity Wholesale Ltd','Bala Umar','0800 000 0031','sales@unity-wholesale.example','Kano','Kano','Kano',NULL,NULL,'GTBank','0000000001',30,1,'S011','2026-10-19 09:50:06','2026-12-31 14:07:29'),(45,1,856,'S00001','Techno Distributors Nigeria Ltd','Chidi Eze','0800 200 0045','sales@technodist.example',NULL,'Lagos','Lagos',NULL,2,'GTBank','0123456701',30,1,'S011','2026-10-20 11:48:52','2026-12-31 14:07:29'),(46,1,857,'S00002','Netlink Supplies Abuja','Ibrahim Yakubu','0800 200 0046','orders@netlink.example',NULL,'Abuja','FCT',NULL,2,'Access Bank','0123456702',21,1,'S011','2026-10-20 11:48:52','2026-12-31 14:07:29'),(47,1,858,'S00003','Bright Power Solutions','Tunde Afolabi','0800 200 0047','bright.power@example.com',NULL,'Kano','Kano',NULL,2,'UBA','0123456703',14,1,'S011','2026-10-20 11:48:53','2026-12-31 14:07:29'),(48,1,859,'S00004','Office Plus Stationers','Ngozi Obi','0800 200 0048','officeplus@example.com',NULL,'Kano','Kano',NULL,NULL,'First Bank','0123456704',7,1,'S011','2026-10-20 11:48:53','2026-12-31 14:07:29'),(49,1,860,'S00005','Nassarawa GRA Properties Ltd','Alhaji Sani Musa','0800 200 0049','rent@nassarawa-props.example',NULL,'Kano','Kano',NULL,6,'Zenith Bank','0123456705',0,1,'S011','2026-10-20 11:48:53','2026-12-31 14:07:29'),(80,13,1045,'S00002','Zaria Book Distributors','Malam Idris','0800 200 0080','orders@zariabooks.example',NULL,'Zaria','Kaduna',NULL,1,'Jaiz Bank','0223456701',30,1,'S011','2026-10-20 11:56:56','2026-12-31 14:07:29'),(81,13,1046,'S00003','Pi Hub Electronics','Femi Adeyemi','0800 200 0081','sales@pihub.example',NULL,'Lagos','Lagos',NULL,1,'GTBank','0223456702',14,1,'S011','2026-10-20 11:56:56','2026-12-31 14:07:29'),(82,13,1047,'S00004','Kano Print & Branding','Sadiq Lawal','0800 200 0082','kanoprint@example.com',NULL,'Kano','Kano',NULL,1,'UBA','0223456703',7,1,'S011','2026-10-20 11:56:57','2026-12-31 14:07:29'),(83,13,1048,'S00005','Alhaji Sani Properties','Alhaji Sani','0800 200 0083','sani.properties@example.com',NULL,'Kano','Kano',NULL,5,'Zenith Bank','0223456704',0,1,'S011','2026-10-20 11:56:57','2026-12-31 14:07:29'),(84,13,1049,'S00006','Dr. Fatima Sule Consulting','Dr. Fatima Sule','0800 200 0084','fatima.sule@example.com',NULL,'Abuja','FCT',NULL,3,'Access Bank','0223456705',14,1,'S011','2026-10-20 11:56:58','2026-12-31 14:07:29');
/*!40000 ALTER TABLE `np_supplier` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_tax_code`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_tax_code` (
  `tax_code_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `kind` enum('Standard','Zero-rated','Exempt') NOT NULL DEFAULT 'Standard',
  `rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `account_id` int(10) unsigned DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`tax_code_id`),
  UNIQUE KEY `uq_np_tax_code` (`company_id`,`code`),
  KEY `fk_np_tax_account` (`account_id`),
  CONSTRAINT `fk_np_tax_account` FOREIGN KEY (`account_id`) REFERENCES `np_account` (`account_id`),
  CONSTRAINT `fk_np_tax_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB AUTO_INCREMENT=196 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_tax_code` WRITE;
/*!40000 ALTER TABLE `np_tax_code` DISABLE KEYS */;
INSERT INTO `np_tax_code` VALUES (1,1,'VAT','VAT 7.5%','Standard',7.50,3,1,1,'Standard rate on most goods and services','2026-10-17 19:58:10'),(2,1,'ZERO','Zero-rated (0%)','Zero-rated',0.00,3,0,1,'Taxable at 0%, e.g. exports and basic food items','2026-10-17 19:58:10'),(3,1,'EXEMPT','Exempt (no VAT)','Exempt',0.00,NULL,0,1,'Outside VAT, e.g. medical and educational services','2026-10-17 19:58:10'),(15,13,'VAT','VAT 7.5%','Standard',7.50,127,1,1,'Standard rate on most goods and services','2026-10-18 08:05:51'),(16,13,'ZERO','Zero-rated (0%)','Zero-rated',0.00,127,0,1,'Taxable at 0%, e.g. exports and basic food items','2026-10-18 08:05:51'),(17,13,'EXEMPT','Exempt (no VAT)','Exempt',0.00,NULL,0,1,'Outside VAT, e.g. medical and educational services','2026-10-18 08:05:51');
/*!40000 ALTER TABLE `np_tax_code` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_uom`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_uom` (
  `uom_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `code` varchar(15) NOT NULL,
  `name` varchar(60) NOT NULL,
  `decimals` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`uom_id`),
  UNIQUE KEY `uq_np_uom` (`company_id`,`code`),
  CONSTRAINT `fk_np_uom_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB AUTO_INCREMENT=193 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_uom` WRITE;
/*!40000 ALTER TABLE `np_uom` DISABLE KEYS */;
INSERT INTO `np_uom` VALUES (1,1,'NOS','Numbers',0),(2,1,'PCS','Pieces',0),(3,1,'KG','Kilograms',3),(25,13,'NOS','Numbers',0),(26,13,'PCS','Pieces',0),(27,13,'KG','Kilograms',3);
/*!40000 ALTER TABLE `np_uom` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_vat_return`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_vat_return` (
  `return_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `return_no` varchar(30) NOT NULL,
  `period_from` date NOT NULL,
  `period_to` date NOT NULL,
  `sales_standard` decimal(18,2) NOT NULL DEFAULT 0.00,
  `sales_zero` decimal(18,2) NOT NULL DEFAULT 0.00,
  `sales_exempt` decimal(18,2) NOT NULL DEFAULT 0.00,
  `purchases_taxed` decimal(18,2) NOT NULL DEFAULT 0.00,
  `output_vat` decimal(18,2) NOT NULL DEFAULT 0.00,
  `input_vat` decimal(18,2) NOT NULL DEFAULT 0.00,
  `net_vat` decimal(18,2) NOT NULL DEFAULT 0.00,
  `late_lines` int(11) NOT NULL DEFAULT 0,
  `voucher_id` int(10) unsigned DEFAULT NULL,
  `status` enum('Filed','Paid','Reversed') NOT NULL DEFAULT 'Filed',
  `filing_ref` varchar(100) DEFAULT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `filed_by` varchar(15) DEFAULT NULL,
  `filed_at` datetime DEFAULT NULL,
  `post_token` varchar(64) DEFAULT NULL,
  PRIMARY KEY (`return_id`),
  UNIQUE KEY `uq_np_vat_return_no` (`company_id`,`return_no`),
  UNIQUE KEY `uq_np_vat_return_token` (`company_id`,`post_token`),
  CONSTRAINT `fk_np_vat_return_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_vat_return` WRITE;
/*!40000 ALTER TABLE `np_vat_return` DISABLE KEYS */;
INSERT INTO `np_vat_return` VALUES (31,1,'VR-00001','2026-01-01','2026-09-30',37240400.00,0.00,0.00,49365000.00,2793030.00,3702375.00,-909345.00,0,1417,'Paid',NULL,NULL,'S011','2026-10-20 12:56:45','seed-mvgmo9i6-131-mz8gmmv4ep'),(32,13,'VR-00001','2026-01-01','2026-09-30',10159300.00,0.00,955000.00,10152000.00,761947.50,761400.00,547.50,0,1523,'Paid',NULL,NULL,'S011','2026-10-20 12:57:50','seed-mvgmpnnw-134-l2s4dtux5hp');
/*!40000 ALTER TABLE `np_vat_return` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_voucher`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_voucher` (
  `voucher_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `voucher_type` enum('Sales','Journal','Receipt','Reversal','Purchase','Payment','CreditNote','Refund','VatReturn','TaxPayment') NOT NULL,
  `voucher_no` varchar(30) NOT NULL,
  `voucher_date` date NOT NULL,
  `customer_id` int(10) unsigned DEFAULT NULL,
  `supplier_id` int(10) unsigned DEFAULT NULL,
  `sales_doc_id` int(10) unsigned DEFAULT NULL,
  `delivery_id` int(10) unsigned DEFAULT NULL,
  `against_voucher_id` int(10) unsigned DEFAULT NULL,
  `reference` varchar(100) DEFAULT NULL,
  `narration` varchar(500) DEFAULT NULL,
  `subtotal` decimal(18,2) NOT NULL DEFAULT 0.00,
  `discount` decimal(18,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tax_code_id` int(10) unsigned DEFAULT NULL,
  `tax_amount` decimal(18,2) NOT NULL DEFAULT 0.00,
  `wht_code_id` int(10) unsigned DEFAULT NULL,
  `wht_base` decimal(18,2) NOT NULL DEFAULT 0.00,
  `wht_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `wht_amount` decimal(18,2) NOT NULL DEFAULT 0.00,
  `wht_remit_voucher_id` int(10) unsigned DEFAULT NULL,
  `tax_kind` enum('VAT','WHT') DEFAULT NULL,
  `vat_return_id` int(10) unsigned DEFAULT NULL,
  `total` decimal(18,2) NOT NULL DEFAULT 0.00,
  `due_date` date DEFAULT NULL,
  `payment_mode` enum('Credit','Cash') NOT NULL DEFAULT 'Credit',
  `status` enum('Posted','Cancelled','Reversed') NOT NULL DEFAULT 'Posted',
  `created_by` varchar(15) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `cancelled_by` varchar(15) DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancel_reason` varchar(255) DEFAULT NULL,
  `reversal_of` int(10) unsigned DEFAULT NULL,
  `reversed_by` int(10) unsigned DEFAULT NULL,
  `post_token` varchar(64) DEFAULT NULL,
  `share_token` char(40) DEFAULT NULL,
  PRIMARY KEY (`voucher_id`),
  UNIQUE KEY `uq_np_voucher_no` (`company_id`,`voucher_type`,`voucher_no`),
  UNIQUE KEY `uq_np_voucher_token` (`company_id`,`post_token`),
  UNIQUE KEY `uq_np_voucher_share` (`share_token`),
  KEY `ix_np_voucher_date` (`company_id`,`voucher_date`),
  KEY `ix_np_voucher_customer` (`customer_id`),
  KEY `ix_np_voucher_reversal` (`reversal_of`),
  KEY `ix_np_voucher_supplier` (`supplier_id`),
  KEY `fk_np_voucher_tax` (`tax_code_id`),
  KEY `fk_np_voucher_sdoc` (`sales_doc_id`),
  KEY `fk_np_voucher_dlv` (`delivery_id`),
  KEY `ix_np_voucher_against` (`against_voucher_id`),
  KEY `ix_np_voucher_wht` (`company_id`,`wht_remit_voucher_id`),
  CONSTRAINT `fk_np_voucher_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`),
  CONSTRAINT `fk_np_voucher_customer` FOREIGN KEY (`customer_id`) REFERENCES `np_customer` (`customer_id`),
  CONSTRAINT `fk_np_voucher_dlv` FOREIGN KEY (`delivery_id`) REFERENCES `np_delivery` (`delivery_id`),
  CONSTRAINT `fk_np_voucher_sdoc` FOREIGN KEY (`sales_doc_id`) REFERENCES `np_sales_doc` (`doc_id`),
  CONSTRAINT `fk_np_voucher_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `np_supplier` (`supplier_id`),
  CONSTRAINT `fk_np_voucher_tax` FOREIGN KEY (`tax_code_id`) REFERENCES `np_tax_code` (`tax_code_id`)
) ENGINE=InnoDB AUTO_INCREMENT=1531 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_voucher` WRITE;
/*!40000 ALTER TABLE `np_voucher` DISABLE KEYS */;
INSERT INTO `np_voucher` VALUES (3,1,'Sales','SI-00001','2026-10-16',5,NULL,NULL,NULL,NULL,'68688LUO','Sold',166000.00,0.00,7.50,NULL,12450.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,178450.00,'2026-10-16','Cash','Posted','S011','2026-10-16 15:59:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(4,1,'Receipt','RV-00001','2026-10-16',5,NULL,NULL,NULL,NULL,'SI-00001','Cash sale SI-00001',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,178450.00,NULL,'Cash','Posted','S011','2026-10-16 15:59:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(5,1,'Receipt','RV-00002','2026-10-16',5,NULL,NULL,NULL,NULL,'GTBANK',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,100000.00,NULL,'Credit','Posted','S011','2026-10-16 16:22:40',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(132,13,'Payment','PV-00001','2026-10-19',NULL,6,NULL,NULL,NULL,'908IOP',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,10000000.00,NULL,'','Posted','S011','2026-10-19 09:51:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1316,1,'Journal','JV-00001','2026-07-01',NULL,NULL,NULL,NULL,NULL,NULL,'Capital injection by the directors',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,35000000.00,NULL,'Credit','Posted','S011','2026-10-20 11:55:45',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1317,1,'Journal','JV-00002','2026-07-02',NULL,NULL,NULL,NULL,NULL,NULL,'Transfer to second bank account for operations',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,3000000.00,NULL,'Credit','Posted','S011','2026-10-20 11:55:45',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1318,1,'Journal','JV-00003','2026-07-02',NULL,NULL,NULL,NULL,NULL,NULL,'Petty cash float',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,500000.00,NULL,'Credit','Posted','S011','2026-10-20 11:55:45',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1319,1,'Purchase','PI-00001','2026-07-07',NULL,45,NULL,NULL,NULL,'INV-TEC-92994',NULL,12000000.00,0.00,7.50,NULL,900000.00,NULL,0.00,0.00,0.00,NULL,NULL,31,12900000.00,'2026-08-06','Credit','Posted','S011','2026-10-20 11:55:47',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1320,1,'Purchase','PI-00002','2026-07-07',NULL,47,NULL,NULL,NULL,'INV-BRI-53470',NULL,1440000.00,0.00,7.50,NULL,108000.00,NULL,0.00,0.00,0.00,NULL,NULL,31,1548000.00,'2026-07-21','Credit','Posted','S011','2026-10-20 11:55:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1321,1,'Purchase','PI-00003','2026-07-07',NULL,48,NULL,NULL,NULL,'INV-OFF-77763',NULL,3300000.00,0.00,7.50,NULL,247500.00,NULL,0.00,0.00,0.00,NULL,NULL,31,3547500.00,'2026-07-14','Credit','Posted','S011','2026-10-20 11:55:51',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1322,1,'Purchase','PI-00004','2026-07-05',NULL,46,NULL,NULL,NULL,'INV-NET-56392',NULL,9445000.00,0.00,7.50,NULL,708375.00,NULL,0.00,0.00,0.00,NULL,NULL,31,10153375.00,'2026-07-26','Credit','Posted','S011','2026-10-20 11:55:52',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1323,1,'Purchase','PI-00005','2026-07-05',NULL,45,NULL,NULL,NULL,'INV-TEC-74389',NULL,1860000.00,0.00,7.50,NULL,139500.00,NULL,0.00,0.00,0.00,NULL,NULL,31,1999500.00,'2026-08-04','Credit','Posted','S011','2026-10-20 11:55:53',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1324,1,'Purchase','PI-00006','2026-07-01',NULL,49,NULL,NULL,NULL,'EXP-76581',NULL,3600000.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,31,3600000.00,'2026-07-01','Credit','Posted','S011','2026-10-20 11:55:54',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1325,1,'Payment','PV-00001','2026-07-03',NULL,49,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,6,3600000.00,10.00,360000.00,1418,NULL,NULL,3600000.00,NULL,'','Posted','S011','2026-10-20 11:55:54',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1326,1,'Journal','JV-00004','2026-07-05',NULL,NULL,NULL,NULL,NULL,NULL,'Diesel and NEPA bills - July',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,420000.00,NULL,'Credit','Posted','S011','2026-10-20 11:55:54',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1327,1,'Journal','JV-00005','2026-07-07',NULL,NULL,NULL,NULL,NULL,NULL,'MainOne fibre + staff data - July',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,185000.00,NULL,'Credit','Posted','S011','2026-10-20 11:55:55',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1328,1,'Journal','JV-00006','2026-07-09',NULL,NULL,NULL,NULL,NULL,NULL,'Fuel and site visits',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,95000.00,NULL,'Credit','Posted','S011','2026-10-20 11:55:55',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1329,1,'Sales','SI-00002','2026-07-04',95,NULL,NULL,NULL,NULL,NULL,NULL,476000.00,0.00,7.50,1,35700.00,NULL,0.00,0.00,0.00,NULL,NULL,31,511700.00,'2026-08-03','Credit','Posted','S011','2026-10-20 11:55:55',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1330,1,'Sales','SI-00003','2026-07-07',98,NULL,NULL,NULL,NULL,NULL,NULL,3181000.00,0.00,7.50,1,238575.00,NULL,0.00,0.00,0.00,NULL,NULL,31,3419575.00,'2026-08-06','Credit','Posted','S011','2026-10-20 11:55:56',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1331,1,'Sales','SI-00004','2026-07-11',98,NULL,NULL,NULL,NULL,NULL,NULL,1246000.00,0.00,7.50,1,93450.00,NULL,0.00,0.00,0.00,NULL,NULL,31,1339450.00,'2026-08-10','Credit','Posted','S011','2026-10-20 11:55:57',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1332,1,'Sales','SI-00005','2026-07-15',95,NULL,NULL,NULL,NULL,NULL,NULL,1254000.00,0.00,7.50,1,94050.00,NULL,0.00,0.00,0.00,NULL,NULL,31,1348050.00,'2026-08-14','Credit','Posted','S011','2026-10-20 11:55:57',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1333,1,'Sales','SI-00006','2026-07-17',95,NULL,NULL,NULL,NULL,NULL,NULL,590000.00,0.00,7.50,1,44250.00,NULL,0.00,0.00,0.00,NULL,NULL,31,634250.00,'2026-08-16','Credit','Posted','S011','2026-10-20 11:55:58',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1334,1,'Sales','SI-00007','2026-07-21',99,NULL,NULL,NULL,NULL,NULL,NULL,3746000.00,0.00,7.50,1,280950.00,NULL,0.00,0.00,0.00,NULL,NULL,31,4026950.00,'2026-07-28','Credit','Posted','S011','2026-10-20 11:55:59',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1335,1,'Sales','SI-00008','2026-07-24',95,NULL,NULL,NULL,NULL,NULL,NULL,900000.00,0.00,7.50,1,67500.00,NULL,0.00,0.00,0.00,NULL,NULL,31,967500.00,'2026-08-23','Credit','Posted','S011','2026-10-20 11:55:59',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1336,1,'Sales','SI-00009','2026-07-14',95,NULL,84,39,NULL,'SO-00001',NULL,1230000.00,0.00,7.50,1,92250.00,NULL,0.00,0.00,0.00,NULL,NULL,31,1322250.00,'2026-08-13','Credit','Posted','S011','2026-10-20 11:56:01',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1337,1,'Journal','JV-00007','2026-07-26',NULL,NULL,NULL,NULL,NULL,NULL,'Staff salaries - July',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2850000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:01',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1338,1,'Receipt','RV-00003','2026-07-17',95,NULL,NULL,NULL,NULL,'Cheque 839498',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,511700.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:01',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1339,1,'Receipt','RV-00004','2026-07-16',98,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1709787.50,NULL,'Credit','Posted','S011','2026-10-20 11:56:01',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1340,1,'Receipt','RV-00005','2026-07-16',98,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1339450.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:01',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1341,1,'Receipt','RV-00006','2026-07-20',95,NULL,NULL,NULL,NULL,'Cheque 117786',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1348050.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:02',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1342,1,'Receipt','RV-00007','2026-07-22',95,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1322250.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:02',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1343,1,'Payment','PV-00002','2026-07-20',NULL,45,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,2,12000000.00,5.00,600000.00,1418,NULL,NULL,12900000.00,NULL,'','Posted','S011','2026-10-20 11:56:02',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1344,1,'Payment','PV-00003','2026-07-20',NULL,47,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,2,1440000.00,5.00,72000.00,1418,NULL,NULL,1548000.00,NULL,'','Posted','S011','2026-10-20 11:56:02',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1345,1,'Payment','PV-00004','2026-07-20',NULL,48,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,3547500.00,NULL,'','Posted','S011','2026-10-20 11:56:02',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1346,1,'Payment','PV-00005','2026-07-20',NULL,46,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,2,9445000.00,5.00,472250.00,1418,NULL,NULL,10153375.00,NULL,'','Posted','S011','2026-10-20 11:56:03',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1347,1,'Payment','PV-00006','2026-07-20',NULL,45,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,2,1860000.00,5.00,93000.00,1418,NULL,NULL,1999500.00,NULL,'','Posted','S011','2026-10-20 11:56:03',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1348,1,'Journal','JV-00008','2026-08-05',NULL,NULL,NULL,NULL,NULL,NULL,'Diesel and NEPA bills - August',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,420000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:04',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1349,1,'Journal','JV-00009','2026-08-07',NULL,NULL,NULL,NULL,NULL,NULL,'MainOne fibre + staff data - August',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,185000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:04',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1350,1,'Journal','JV-00010','2026-08-09',NULL,NULL,NULL,NULL,NULL,NULL,'Fuel and site visits',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,95000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:04',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1351,1,'Purchase','PI-00007','2026-08-06',NULL,45,NULL,NULL,NULL,'INV-TEC-97084',NULL,7020000.00,0.00,7.50,NULL,526500.00,NULL,0.00,0.00,0.00,NULL,NULL,31,7546500.00,'2026-09-05','Credit','Posted','S011','2026-10-20 11:56:06',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1352,1,'Purchase','PI-00008','2026-08-06',NULL,46,NULL,NULL,NULL,'INV-NET-71890',NULL,2520000.00,0.00,7.50,NULL,189000.00,NULL,0.00,0.00,0.00,NULL,NULL,31,2709000.00,'2026-08-27','Credit','Posted','S011','2026-10-20 11:56:07',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1353,1,'Purchase','PI-00009','2026-08-06',NULL,47,NULL,NULL,NULL,'INV-BRI-19972',NULL,3600000.00,0.00,7.50,NULL,270000.00,NULL,0.00,0.00,0.00,NULL,NULL,31,3870000.00,'2026-08-20','Credit','Posted','S011','2026-10-20 11:56:08',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1354,1,'Sales','SI-00010','2026-08-05',95,NULL,NULL,NULL,NULL,NULL,NULL,1770000.00,0.00,7.50,1,132750.00,NULL,0.00,0.00,0.00,NULL,NULL,31,1902750.00,'2026-08-05','Cash','Posted','S011','2026-10-20 11:56:08',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1355,1,'Receipt','RV-00008','2026-08-05',95,NULL,NULL,NULL,NULL,'SI-00010','Cash sale SI-00010',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1902750.00,NULL,'Cash','Posted','S011','2026-10-20 11:56:08',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1356,1,'Sales','SI-00011','2026-08-07',95,NULL,NULL,NULL,NULL,NULL,NULL,124000.00,0.00,7.50,1,9300.00,NULL,0.00,0.00,0.00,NULL,NULL,31,133300.00,'2026-09-06','Credit','Posted','S011','2026-10-20 11:56:09',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1357,1,'Sales','SI-00012','2026-08-12',98,NULL,NULL,NULL,NULL,NULL,NULL,336000.00,0.00,7.50,1,25200.00,NULL,0.00,0.00,0.00,NULL,NULL,31,361200.00,'2026-09-11','Credit','Posted','S011','2026-10-20 11:56:09',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1358,1,'Sales','SI-00013','2026-08-16',94,NULL,NULL,NULL,NULL,NULL,NULL,3133400.00,0.00,7.50,1,235005.00,NULL,0.00,0.00,0.00,NULL,NULL,31,3368405.00,'2026-08-16','Cash','Posted','S011','2026-10-20 11:56:10',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1359,1,'Receipt','RV-00009','2026-08-16',94,NULL,NULL,NULL,NULL,'SI-00013','Cash sale SI-00013',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,3368405.00,NULL,'Cash','Posted','S011','2026-10-20 11:56:10',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1360,1,'Sales','SI-00014','2026-08-18',96,NULL,NULL,NULL,NULL,NULL,NULL,2729000.00,0.00,7.50,1,204675.00,NULL,0.00,0.00,0.00,NULL,NULL,31,2933675.00,'2026-10-02','Credit','Posted','S011','2026-10-20 11:56:10',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1361,1,'Sales','SI-00015','2026-08-21',96,NULL,NULL,NULL,NULL,NULL,NULL,4620000.00,0.00,7.50,1,346500.00,NULL,0.00,0.00,0.00,NULL,NULL,31,4966500.00,'2026-10-05','Credit','Posted','S011','2026-10-20 11:56:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1362,1,'Sales','SI-00016','2026-08-25',94,NULL,NULL,NULL,NULL,NULL,NULL,1763400.00,0.00,7.50,1,132255.00,NULL,0.00,0.00,0.00,NULL,NULL,31,1895655.00,'2026-09-24','Credit','Posted','S011','2026-10-20 11:56:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1363,1,'Sales','SI-00017','2026-08-14',96,NULL,85,40,NULL,'SO-00002',NULL,404000.00,0.00,7.50,1,30300.00,NULL,0.00,0.00,0.00,NULL,NULL,31,434300.00,'2026-09-28','Credit','Posted','S011','2026-10-20 11:56:13',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1364,1,'Journal','JV-00011','2026-08-26',NULL,NULL,NULL,NULL,NULL,NULL,'Staff salaries - August',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2850000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:13',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1365,1,'Receipt','RV-00010','2026-08-23',98,NULL,NULL,NULL,NULL,'NIP transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1709787.50,NULL,'Credit','Posted','S011','2026-10-20 11:56:13',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1366,1,'Receipt','RV-00011','2026-08-18',95,NULL,NULL,NULL,NULL,'POS',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,634250.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:13',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1367,1,'Receipt','RV-00012','2026-08-23',99,NULL,NULL,NULL,NULL,'Cheque 658708',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2013475.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:13',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1368,1,'Receipt','RV-00013','2026-08-12',95,NULL,NULL,NULL,NULL,'Cheque 315040',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,967500.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:13',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1369,1,'Receipt','RV-00014','2026-08-13',95,NULL,NULL,NULL,NULL,'NIP transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,133300.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:14',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1370,1,'Receipt','RV-00015','2026-08-17',98,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,361200.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:14',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1371,1,'Receipt','RV-00016','2026-08-19',96,NULL,NULL,NULL,NULL,'Cheque 339522',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,434300.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:14',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1372,1,'Payment','PV-00007','2026-08-20',NULL,45,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,2,7020000.00,5.00,351000.00,1418,NULL,NULL,7546500.00,NULL,'','Posted','S011','2026-10-20 11:56:14',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1373,1,'Payment','PV-00008','2026-08-20',NULL,46,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,2,2520000.00,5.00,126000.00,1418,NULL,NULL,2709000.00,NULL,'','Posted','S011','2026-10-20 11:56:14',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1374,1,'Payment','PV-00009','2026-08-20',NULL,47,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,2,3600000.00,5.00,180000.00,1418,NULL,NULL,3870000.00,NULL,'','Posted','S011','2026-10-20 11:56:14',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1375,1,'Journal','JV-00012','2026-09-05',NULL,NULL,NULL,NULL,NULL,NULL,'Diesel and NEPA bills - September',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,420000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:15',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1376,1,'Journal','JV-00013','2026-09-07',NULL,NULL,NULL,NULL,NULL,NULL,'MainOne fibre + staff data - September',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,185000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:15',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1377,1,'Journal','JV-00014','2026-09-09',NULL,NULL,NULL,NULL,NULL,NULL,'Fuel and site visits',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,95000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:15',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1378,1,'Purchase','PI-00010','2026-09-06',NULL,45,NULL,NULL,NULL,'INV-TEC-90803',NULL,6480000.00,0.00,7.50,NULL,486000.00,NULL,0.00,0.00,0.00,NULL,NULL,31,6966000.00,'2026-10-06','Credit','Posted','S011','2026-10-20 11:56:17',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1379,1,'Purchase','PI-00011','2026-09-06',NULL,46,NULL,NULL,NULL,'INV-NET-36905',NULL,1700000.00,0.00,7.50,NULL,127500.00,NULL,0.00,0.00,0.00,NULL,NULL,31,1827500.00,'2026-09-27','Credit','Posted','S011','2026-10-20 11:56:18',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1380,1,'Sales','SI-00018','2026-09-06',96,NULL,NULL,NULL,NULL,NULL,NULL,3985000.00,0.00,7.50,1,298875.00,NULL,0.00,0.00,0.00,NULL,NULL,31,4283875.00,'2026-10-21','Credit','Posted','S011','2026-10-20 11:56:18',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1381,1,'Sales','SI-00019','2026-09-07',99,NULL,NULL,NULL,NULL,NULL,NULL,1174000.00,0.00,7.50,1,88050.00,NULL,0.00,0.00,0.00,NULL,NULL,31,1262050.00,'2026-09-07','Cash','Posted','S011','2026-10-20 11:56:19',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1382,1,'Receipt','RV-00017','2026-09-07',99,NULL,NULL,NULL,NULL,'SI-00019','Cash sale SI-00019',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1262050.00,NULL,'Cash','Posted','S011','2026-10-20 11:56:19',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1383,1,'Sales','SI-00020','2026-09-13',94,NULL,NULL,NULL,NULL,NULL,NULL,1728600.00,0.00,7.50,1,129645.00,NULL,0.00,0.00,0.00,NULL,NULL,31,1858245.00,'2026-10-13','Credit','Posted','S011','2026-10-20 11:56:20',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1384,1,'Sales','SI-00021','2026-09-14',96,NULL,NULL,NULL,NULL,NULL,NULL,120000.00,0.00,7.50,1,9000.00,NULL,0.00,0.00,0.00,NULL,NULL,31,129000.00,'2026-09-14','Cash','Posted','S011','2026-10-20 11:56:21',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1385,1,'Receipt','RV-00018','2026-09-14',96,NULL,NULL,NULL,NULL,'SI-00021','Cash sale SI-00021',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,129000.00,NULL,'Cash','Posted','S011','2026-10-20 11:56:21',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1386,1,'Sales','SI-00022','2026-09-19',94,NULL,NULL,NULL,NULL,NULL,NULL,900000.00,0.00,7.50,1,67500.00,NULL,0.00,0.00,0.00,NULL,NULL,31,967500.00,'2026-10-19','Credit','Posted','S011','2026-10-20 11:56:21',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1387,1,'Sales','SI-00023','2026-09-21',98,NULL,NULL,NULL,NULL,NULL,NULL,806000.00,0.00,7.50,1,60450.00,NULL,0.00,0.00,0.00,NULL,NULL,31,866450.00,'2026-10-21','Credit','Posted','S011','2026-10-20 11:56:21',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1388,1,'Sales','SI-00024','2026-09-24',98,NULL,NULL,NULL,NULL,NULL,NULL,476000.00,0.00,7.50,1,35700.00,NULL,0.00,0.00,0.00,NULL,NULL,31,511700.00,'2026-09-24','Cash','Posted','S011','2026-10-20 11:56:22',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1389,1,'Receipt','RV-00019','2026-09-24',98,NULL,NULL,NULL,NULL,'SI-00024','Cash sale SI-00024',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,511700.00,NULL,'Cash','Posted','S011','2026-10-20 11:56:22',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1390,1,'Sales','SI-00025','2026-09-14',97,NULL,86,41,NULL,'SO-00003',NULL,610000.00,0.00,7.50,1,45750.00,NULL,0.00,0.00,0.00,NULL,NULL,31,655750.00,'2026-09-28','Credit','Posted','S011','2026-10-20 11:56:24',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1391,1,'CreditNote','CN-00001','2026-09-12',95,NULL,NULL,NULL,1356,'SI-00011','Customer returned one unit (damaged in transit)',62000.00,0.00,7.50,1,4650.00,NULL,0.00,0.00,0.00,NULL,NULL,31,66650.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1392,1,'Journal','JV-00015','2026-09-26',NULL,NULL,NULL,NULL,NULL,NULL,'Staff salaries - September',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2850000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1393,1,'Receipt','RV-00020','2026-09-14',99,NULL,NULL,NULL,NULL,'Cheque 453040',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2013475.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1394,1,'Receipt','RV-00021','2026-09-23',96,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2933675.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1395,1,'Receipt','RV-00022','2026-09-21',96,NULL,NULL,NULL,NULL,'POS',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,4966500.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1396,1,'Receipt','RV-00023','2026-09-15',96,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,4283875.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1397,1,'Receipt','RV-00024','2026-09-21',94,NULL,NULL,NULL,NULL,'Cheque 460852',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1858245.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1398,1,'Receipt','RV-00025','2026-09-19',97,NULL,NULL,NULL,NULL,'Cheque 668822',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,655750.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1399,1,'Payment','PV-00010','2026-09-20',NULL,45,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,2,6480000.00,5.00,324000.00,1418,NULL,NULL,6966000.00,NULL,'','Posted','S011','2026-10-20 11:56:26',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1400,1,'Payment','PV-00011','2026-09-20',NULL,46,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,2,1700000.00,5.00,85000.00,1418,NULL,NULL,1827500.00,NULL,'','Posted','S011','2026-10-20 11:56:26',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1401,1,'Purchase','PI-00012','2026-10-01',NULL,49,NULL,NULL,NULL,'EXP-16112',NULL,3600000.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,3600000.00,'2026-10-01','Credit','Posted','S011','2026-10-20 11:56:26',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1402,1,'Payment','PV-00012','2026-10-03',NULL,49,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,6,3600000.00,10.00,360000.00,NULL,NULL,NULL,3600000.00,NULL,'','Posted','S011','2026-10-20 11:56:27',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1403,1,'Journal','JV-00016','2026-10-05',NULL,NULL,NULL,NULL,NULL,NULL,'Diesel and NEPA bills - October',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,420000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:27',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1404,1,'Journal','JV-00017','2026-10-07',NULL,NULL,NULL,NULL,NULL,NULL,'MainOne fibre + staff data - October',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,185000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:27',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1405,1,'Journal','JV-00018','2026-10-09',NULL,NULL,NULL,NULL,NULL,NULL,'Fuel and site visits',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,95000.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:27',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1406,1,'Purchase','PI-00013','2026-10-06',NULL,45,NULL,NULL,NULL,'INV-TEC-12933',NULL,7020000.00,0.00,7.50,NULL,526500.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,7546500.00,'2026-11-05','Credit','Posted','S011','2026-10-20 11:56:31',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1407,1,'Sales','SI-00026','2026-10-06',97,NULL,NULL,NULL,NULL,NULL,NULL,616800.00,0.00,7.50,1,46260.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,663060.00,'2026-10-06','Cash','Posted','S011','2026-10-20 11:56:33',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1408,1,'Receipt','RV-00026','2026-10-06',97,NULL,NULL,NULL,NULL,'SI-00026','Cash sale SI-00026',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,663060.00,NULL,'Cash','Posted','S011','2026-10-20 11:56:33',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1409,1,'Sales','SI-00027','2026-10-08',98,NULL,NULL,NULL,NULL,NULL,NULL,941000.00,0.00,7.50,1,70575.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1011575.00,'2026-11-07','Credit','Posted','S011','2026-10-20 11:56:35',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1410,1,'Sales','SI-00028','2026-10-09',96,NULL,NULL,NULL,NULL,NULL,NULL,1950000.00,0.00,7.50,1,146250.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2096250.00,'2026-11-23','Credit','Posted','S011','2026-10-20 11:56:38',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1411,1,'Sales','SI-00029','2026-10-10',99,NULL,NULL,NULL,NULL,NULL,NULL,1950000.00,0.00,7.50,1,146250.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2096250.00,'2026-10-17','Credit','Posted','S011','2026-10-20 11:56:40',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1412,1,'Sales','SI-00030','2026-10-14',96,NULL,NULL,NULL,NULL,NULL,NULL,2080000.00,0.00,7.50,1,156000.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2236000.00,'2026-11-28','Credit','Posted','S011','2026-10-20 11:56:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1413,1,'Sales','SI-00031','2026-10-16',98,NULL,NULL,NULL,NULL,NULL,NULL,3062000.00,0.00,7.50,1,229650.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,3291650.00,'2026-11-15','Credit','Posted','S011','2026-10-20 11:56:43',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1414,1,'Sales','SI-00032','2026-10-17',96,NULL,NULL,NULL,NULL,NULL,NULL,312000.00,0.00,7.50,1,23400.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,335400.00,'2026-12-01','Credit','Posted','S011','2026-10-20 11:56:44',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1415,1,'Receipt','RV-00027','2026-10-18',94,NULL,NULL,NULL,NULL,'POS',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,967500.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:44',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1416,1,'Receipt','RV-00028','2026-10-15',98,NULL,NULL,NULL,NULL,'Cheque 709195',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,433225.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:44',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1417,1,'VatReturn','VR-00001','2026-09-30',NULL,NULL,NULL,NULL,NULL,NULL,'VAT return 01 Jan 2026 to 30 Sep 2026',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,'VAT',31,909345.00,NULL,'Credit','Posted','S011','2026-10-20 11:56:45',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1418,1,'TaxPayment','TP-00001','2026-10-15',NULL,NULL,NULL,NULL,NULL,NULL,'WHT remitted to FIRS: 10 deductions',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,'WHT',NULL,2663250.00,NULL,'Cash','Posted','S011','2026-10-20 11:56:45',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1419,13,'Journal','JV-00001','2026-07-01',NULL,NULL,NULL,NULL,NULL,NULL,'Capital injection by the directors',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,12000000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:02',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1420,13,'Journal','JV-00002','2026-07-02',NULL,NULL,NULL,NULL,NULL,NULL,'Transfer to second bank account for operations',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,3000000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:02',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1421,13,'Journal','JV-00003','2026-07-02',NULL,NULL,NULL,NULL,NULL,NULL,'Petty cash float',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,500000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:03',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1422,13,'Purchase','PI-00001','2026-07-07',NULL,80,NULL,NULL,NULL,'INV-ZAR-92994',NULL,990000.00,0.00,7.50,NULL,74250.00,NULL,0.00,0.00,0.00,NULL,NULL,32,1064250.00,'2026-08-06','Credit','Posted','S011','2026-10-20 11:57:04',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1423,13,'Purchase','PI-00002','2026-07-07',NULL,81,NULL,NULL,NULL,'INV-PI -53470',NULL,1000000.00,0.00,7.50,NULL,75000.00,NULL,0.00,0.00,0.00,NULL,NULL,32,1075000.00,'2026-07-21','Credit','Posted','S011','2026-10-20 11:57:06',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1424,13,'Purchase','PI-00003','2026-07-05',NULL,80,NULL,NULL,NULL,'INV-ZAR-77763',NULL,1090000.00,0.00,7.50,NULL,81750.00,NULL,0.00,0.00,0.00,NULL,NULL,32,1171750.00,'2026-08-04','Credit','Posted','S011','2026-10-20 11:57:06',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1425,13,'Purchase','PI-00004','2026-07-05',NULL,81,NULL,NULL,NULL,'INV-PI -56392',NULL,1140000.00,0.00,7.50,NULL,85500.00,NULL,0.00,0.00,0.00,NULL,NULL,32,1225500.00,'2026-07-19','Credit','Posted','S011','2026-10-20 11:57:07',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1426,13,'Purchase','PI-00005','2026-07-05',NULL,82,NULL,NULL,NULL,'INV-KAN-74389',NULL,885000.00,0.00,7.50,NULL,66375.00,NULL,0.00,0.00,0.00,NULL,NULL,32,951375.00,'2026-07-12','Credit','Posted','S011','2026-10-20 11:57:08',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1427,13,'Purchase','PI-00006','2026-07-01',NULL,83,NULL,NULL,NULL,'EXP-76581',NULL,2400000.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,32,2400000.00,'2026-07-01','Credit','Posted','S011','2026-10-20 11:57:09',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1428,13,'Payment','PV-00002','2026-07-03',NULL,83,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,5,2400000.00,10.00,240000.00,1525,NULL,NULL,2400000.00,NULL,'','Posted','S011','2026-10-20 11:57:09',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1429,13,'Purchase','PI-00007','2026-07-08',NULL,84,NULL,NULL,NULL,'EXP-15357',NULL,750000.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,32,750000.00,'2026-07-22','Credit','Posted','S011','2026-10-20 11:57:09',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1430,13,'Payment','PV-00003','2026-07-15',NULL,84,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,3,750000.00,10.00,75000.00,1525,NULL,NULL,750000.00,NULL,'','Posted','S011','2026-10-20 11:57:10',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1431,13,'Journal','JV-00004','2026-07-05',NULL,NULL,NULL,NULL,NULL,NULL,'Generator diesel and power bills - July',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,260000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:10',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1432,13,'Journal','JV-00005','2026-07-07',NULL,NULL,NULL,NULL,NULL,NULL,'Starlink + cloud lab credits - July',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,140000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1433,13,'Sales','SI-00001','2026-07-04',140,NULL,NULL,NULL,NULL,NULL,NULL,113400.00,0.00,7.50,15,8505.00,NULL,0.00,0.00,0.00,NULL,NULL,32,121905.00,'2026-08-03','Credit','Posted','S011','2026-10-20 11:57:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1434,13,'Sales','SI-00002','2026-07-08',143,NULL,NULL,NULL,NULL,NULL,NULL,35000.00,0.00,0.00,17,0.00,NULL,0.00,0.00,0.00,NULL,NULL,32,35000.00,'2026-08-07','Credit','Posted','S011','2026-10-20 11:57:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1435,13,'Sales','SI-00003','2026-07-11',140,NULL,NULL,NULL,NULL,NULL,NULL,1449000.00,0.00,7.50,15,108675.00,NULL,0.00,0.00,0.00,NULL,NULL,32,1557675.00,'2026-08-10','Credit','Posted','S011','2026-10-20 11:57:12',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1436,13,'Sales','SI-00004','2026-07-15',141,NULL,NULL,NULL,NULL,NULL,NULL,975200.00,0.00,7.50,15,73140.00,NULL,0.00,0.00,0.00,NULL,NULL,32,1048340.00,'2026-07-15','Cash','Posted','S011','2026-10-20 11:57:13',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1437,13,'Receipt','RV-00001','2026-07-15',141,NULL,NULL,NULL,NULL,'SI-00004','Cash sale SI-00004',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1048340.00,NULL,'Cash','Posted','S011','2026-10-20 11:57:14',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1438,13,'Sales','SI-00005','2026-07-17',142,NULL,NULL,NULL,NULL,NULL,NULL,268500.00,0.00,7.50,15,20137.50,NULL,0.00,0.00,0.00,NULL,NULL,32,288637.50,'2026-07-17','Cash','Posted','S011','2026-10-20 11:57:14',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1439,13,'Receipt','RV-00002','2026-07-17',142,NULL,NULL,NULL,NULL,'SI-00005','Cash sale SI-00005',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,288637.50,NULL,'Cash','Posted','S011','2026-10-20 11:57:14',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1440,13,'Sales','SI-00006','2026-07-20',138,NULL,NULL,NULL,NULL,NULL,NULL,313600.00,0.00,7.50,15,23520.00,NULL,0.00,0.00,0.00,NULL,NULL,32,337120.00,'2026-08-19','Credit','Posted','S011','2026-10-20 11:57:15',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1441,13,'Sales','SI-00007','2026-07-26',143,NULL,NULL,NULL,NULL,NULL,NULL,234000.00,0.00,7.50,15,17550.00,NULL,0.00,0.00,0.00,NULL,NULL,32,251550.00,'2026-08-25','Credit','Posted','S011','2026-10-20 11:57:15',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1442,13,'Sales','SI-00008','2026-07-14',139,NULL,89,42,NULL,'SO-00001',NULL,440000.00,0.00,7.50,15,33000.00,NULL,0.00,0.00,0.00,NULL,NULL,32,473000.00,'2026-08-13','Credit','Posted','S011','2026-10-20 11:57:17',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1443,13,'Journal','JV-00006','2026-07-26',NULL,NULL,NULL,NULL,NULL,NULL,'Staff salaries - July',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1650000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:17',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1444,13,'Receipt','RV-00003','2026-07-21',140,NULL,NULL,NULL,NULL,'Cheque 214224',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,121905.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:17',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1445,13,'Receipt','RV-00004','2026-07-14',143,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,35000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:17',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1446,13,'Receipt','RV-00005','2026-07-19',139,NULL,NULL,NULL,NULL,'Cheque 415589',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,473000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:17',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1447,13,'Payment','PV-00004','2026-07-20',NULL,80,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,1,990000.00,5.00,49500.00,1525,NULL,NULL,1064250.00,NULL,'','Posted','S011','2026-10-20 11:57:18',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1448,13,'Payment','PV-00005','2026-07-20',NULL,81,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,1,1000000.00,5.00,50000.00,1525,NULL,NULL,1075000.00,NULL,'','Posted','S011','2026-10-20 11:57:18',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1449,13,'Payment','PV-00006','2026-07-20',NULL,80,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,1,1090000.00,5.00,54500.00,1525,NULL,NULL,1171750.00,NULL,'','Posted','S011','2026-10-20 11:57:18',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1450,13,'Payment','PV-00007','2026-07-20',NULL,81,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,1,1140000.00,5.00,57000.00,1525,NULL,NULL,1225500.00,NULL,'','Posted','S011','2026-10-20 11:57:19',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1451,13,'Payment','PV-00008','2026-07-20',NULL,82,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,1,885000.00,5.00,44250.00,1525,NULL,NULL,951375.00,NULL,'','Posted','S011','2026-10-20 11:57:19',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1452,13,'Purchase','PI-00008','2026-08-08',NULL,84,NULL,NULL,NULL,'EXP-92967',NULL,750000.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,32,750000.00,'2026-08-22','Credit','Posted','S011','2026-10-20 11:57:19',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1453,13,'Payment','PV-00009','2026-08-15',NULL,84,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,3,750000.00,10.00,75000.00,1525,NULL,NULL,750000.00,NULL,'','Posted','S011','2026-10-20 11:57:19',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1454,13,'Journal','JV-00007','2026-08-05',NULL,NULL,NULL,NULL,NULL,NULL,'Generator diesel and power bills - August',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,260000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:20',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1455,13,'Journal','JV-00008','2026-08-07',NULL,NULL,NULL,NULL,NULL,NULL,'Starlink + cloud lab credits - August',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,140000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:20',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1456,13,'Purchase','PI-00009','2026-08-06',NULL,80,NULL,NULL,NULL,'INV-ZAR-35787',NULL,1342500.00,0.00,7.50,NULL,100687.50,NULL,0.00,0.00,0.00,NULL,NULL,32,1443187.50,'2026-09-05','Credit','Posted','S011','2026-10-20 11:57:22',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1457,13,'Purchase','PI-00010','2026-08-06',NULL,81,NULL,NULL,NULL,'INV-PI -53289',NULL,2500000.00,0.00,7.50,NULL,187500.00,NULL,0.00,0.00,0.00,NULL,NULL,32,2687500.00,'2026-08-20','Credit','Posted','S011','2026-10-20 11:57:23',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1458,13,'Sales','SI-00009','2026-08-06',139,NULL,NULL,NULL,NULL,NULL,NULL,445000.00,0.00,7.50,15,33375.00,NULL,0.00,0.00,0.00,NULL,NULL,32,478375.00,'2026-09-05','Credit','Posted','S011','2026-10-20 11:57:23',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1459,13,'Sales','SI-00010','2026-08-09',140,NULL,NULL,NULL,NULL,NULL,NULL,477000.00,0.00,7.50,15,35775.00,NULL,0.00,0.00,0.00,NULL,NULL,32,512775.00,'2026-09-08','Credit','Posted','S011','2026-10-20 11:57:24',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1460,13,'Sales','SI-00011','2026-08-13',143,NULL,NULL,NULL,NULL,NULL,NULL,267900.00,0.00,7.50,15,20092.50,NULL,0.00,0.00,0.00,NULL,NULL,32,287992.50,'2026-09-12','Credit','Posted','S011','2026-10-20 11:57:24',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1461,13,'Sales','SI-00012','2026-08-15',139,NULL,NULL,NULL,NULL,NULL,NULL,577800.00,0.00,7.50,15,43335.00,NULL,0.00,0.00,0.00,NULL,NULL,32,621135.00,'2026-09-14','Credit','Posted','S011','2026-10-20 11:57:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1462,13,'Sales','SI-00013','2026-08-19',139,NULL,NULL,NULL,NULL,NULL,NULL,1455300.00,0.00,7.50,15,109147.50,NULL,0.00,0.00,0.00,NULL,NULL,32,1564447.50,'2026-09-18','Credit','Posted','S011','2026-10-20 11:57:25',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1463,13,'Sales','SI-00014','2026-08-20',139,NULL,NULL,NULL,NULL,NULL,NULL,105000.00,0.00,0.00,17,0.00,NULL,0.00,0.00,0.00,NULL,NULL,32,105000.00,'2026-09-19','Credit','Posted','S011','2026-10-20 11:57:26',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1464,13,'Sales','SI-00015','2026-08-24',143,NULL,NULL,NULL,NULL,NULL,NULL,135000.00,0.00,7.50,15,10125.00,NULL,0.00,0.00,0.00,NULL,NULL,32,145125.00,'2026-09-23','Credit','Posted','S011','2026-10-20 11:57:26',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1465,13,'Sales','SI-00016','2026-08-14',140,NULL,90,43,NULL,'SO-00002',NULL,277500.00,0.00,7.50,15,20812.50,NULL,0.00,0.00,0.00,NULL,NULL,32,298312.50,'2026-09-13','Credit','Posted','S011','2026-10-20 11:57:27',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1466,13,'Journal','JV-00009','2026-08-26',NULL,NULL,NULL,NULL,NULL,NULL,'Staff salaries - August',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1650000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:28',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1467,13,'Receipt','RV-00006','2026-08-10',140,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,778837.50,NULL,'Credit','Posted','S011','2026-10-20 11:57:28',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1468,13,'Receipt','RV-00007','2026-08-28',143,NULL,NULL,NULL,NULL,'NIP transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,251550.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:28',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1469,13,'Receipt','RV-00008','2026-08-17',139,NULL,NULL,NULL,NULL,'Cheque 247489',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,478375.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:29',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1470,13,'Receipt','RV-00009','2026-08-21',143,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,287992.50,NULL,'Credit','Posted','S011','2026-10-20 11:57:29',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1471,13,'Receipt','RV-00010','2026-08-20',139,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,621135.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:29',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1472,13,'Payment','PV-00010','2026-08-20',NULL,80,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,1,1342500.00,5.00,67125.00,1525,NULL,NULL,1443187.50,NULL,'','Posted','S011','2026-10-20 11:57:29',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1473,13,'Payment','PV-00011','2026-08-20',NULL,81,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,1,2500000.00,5.00,125000.00,1525,NULL,NULL,2687500.00,NULL,'','Posted','S011','2026-10-20 11:57:29',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1474,13,'Purchase','PI-00011','2026-09-08',NULL,84,NULL,NULL,NULL,'EXP-63209',NULL,750000.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,32,750000.00,'2026-09-22','Credit','Posted','S011','2026-10-20 11:57:30',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1475,13,'Payment','PV-00012','2026-09-15',NULL,84,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,3,750000.00,10.00,75000.00,1525,NULL,NULL,750000.00,NULL,'','Posted','S011','2026-10-20 11:57:30',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1476,13,'Journal','JV-00010','2026-09-05',NULL,NULL,NULL,NULL,NULL,NULL,'Generator diesel and power bills - September',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,260000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:30',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1477,13,'Journal','JV-00011','2026-09-07',NULL,NULL,NULL,NULL,NULL,NULL,'Starlink + cloud lab credits - September',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,140000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:30',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1478,13,'Purchase','PI-00012','2026-09-06',NULL,80,NULL,NULL,NULL,'INV-ZAR-38022',NULL,292500.00,0.00,7.50,NULL,21937.50,NULL,0.00,0.00,0.00,NULL,NULL,32,314437.50,'2026-10-06','Credit','Posted','S011','2026-10-20 11:57:33',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1479,13,'Purchase','PI-00013','2026-09-06',NULL,81,NULL,NULL,NULL,'INV-PI -60808',NULL,912000.00,0.00,7.50,NULL,68400.00,NULL,0.00,0.00,0.00,NULL,NULL,32,980400.00,'2026-09-20','Credit','Posted','S011','2026-10-20 11:57:35',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1480,13,'Sales','SI-00017','2026-09-06',143,NULL,NULL,NULL,NULL,NULL,NULL,140000.00,0.00,0.00,17,0.00,NULL,0.00,0.00,0.00,NULL,NULL,32,140000.00,'2026-10-06','Credit','Posted','S011','2026-10-20 11:57:35',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1481,13,'Sales','SI-00018','2026-09-09',143,NULL,NULL,NULL,NULL,NULL,NULL,505800.00,0.00,7.50,15,37935.00,NULL,0.00,0.00,0.00,NULL,NULL,32,543735.00,'2026-10-09','Credit','Posted','S011','2026-10-20 11:57:35',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1482,13,'Sales','SI-00019','2026-09-11',140,NULL,NULL,NULL,NULL,NULL,NULL,225000.00,0.00,0.00,17,0.00,NULL,0.00,0.00,0.00,NULL,NULL,32,225000.00,'2026-10-11','Credit','Posted','S011','2026-10-20 11:57:36',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1483,13,'Sales','SI-00020','2026-09-15',142,NULL,NULL,NULL,NULL,NULL,NULL,591500.00,0.00,7.50,15,44362.50,NULL,0.00,0.00,0.00,NULL,NULL,32,635862.50,'2026-10-15','Credit','Posted','S011','2026-10-20 11:57:36',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1484,13,'Sales','SI-00021','2026-09-19',139,NULL,NULL,NULL,NULL,NULL,NULL,450000.00,0.00,0.00,17,0.00,NULL,0.00,0.00,0.00,NULL,NULL,32,450000.00,'2026-10-19','Credit','Posted','S011','2026-10-20 11:57:36',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1485,13,'Sales','SI-00022','2026-09-20',139,NULL,NULL,NULL,NULL,NULL,NULL,276800.00,0.00,7.50,15,20760.00,NULL,0.00,0.00,0.00,NULL,NULL,32,297560.00,'2026-09-20','Cash','Posted','S011','2026-10-20 11:57:37',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1486,13,'Receipt','RV-00011','2026-09-20',139,NULL,NULL,NULL,NULL,'SI-00022','Cash sale SI-00022',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,297560.00,NULL,'Cash','Posted','S011','2026-10-20 11:57:38',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1487,13,'Sales','SI-00023','2026-09-26',144,NULL,NULL,NULL,NULL,NULL,NULL,1155000.00,0.00,7.50,15,86625.00,NULL,0.00,0.00,0.00,NULL,NULL,32,1241625.00,'2026-11-10','Credit','Posted','S011','2026-10-20 11:57:38',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1488,13,'Sales','SI-00024','2026-09-14',141,NULL,91,44,NULL,'SO-00003',NULL,210000.00,0.00,7.50,15,15750.00,NULL,0.00,0.00,0.00,NULL,NULL,32,225750.00,'2026-10-14','Credit','Posted','S011','2026-10-20 11:57:40',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1489,13,'CreditNote','CN-00001','2026-09-12',139,NULL,NULL,NULL,1458,'SI-00009','Customer returned one unit (damaged in transit)',9000.00,0.00,7.50,15,675.00,NULL,0.00,0.00,0.00,NULL,NULL,32,9675.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1490,13,'Journal','JV-00012','2026-09-26',NULL,NULL,NULL,NULL,NULL,NULL,'Staff salaries - September',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1650000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1491,13,'Receipt','RV-00012','2026-09-24',140,NULL,NULL,NULL,NULL,'POS',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,778837.50,NULL,'Credit','Posted','S011','2026-10-20 11:57:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1492,13,'Receipt','RV-00013','2026-09-19',138,NULL,NULL,NULL,NULL,'Cheque 200212',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,168560.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1493,13,'Receipt','RV-00014','2026-09-10',139,NULL,NULL,NULL,NULL,'POS',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,105000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1494,13,'Receipt','RV-00015','2026-09-24',143,NULL,NULL,NULL,NULL,'Cheque 719439',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,145125.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1495,13,'Receipt','RV-00016','2026-09-12',140,NULL,NULL,NULL,NULL,'NIP transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,149156.25,NULL,'Credit','Posted','S011','2026-10-20 11:57:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1496,13,'Receipt','RV-00017','2026-09-28',140,NULL,NULL,NULL,NULL,'NIP transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,225000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1497,13,'Receipt','RV-00018','2026-09-20',142,NULL,NULL,NULL,NULL,'Cheque 805200',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,635862.50,NULL,'Credit','Posted','S011','2026-10-20 11:57:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1498,13,'Receipt','RV-00019','2026-09-25',141,NULL,NULL,NULL,NULL,'Transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,225750.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:41',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1499,13,'Payment','PV-00013','2026-09-20',NULL,80,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,1,292500.00,5.00,14625.00,1525,NULL,NULL,314437.50,NULL,'','Posted','S011','2026-10-20 11:57:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1500,13,'Payment','PV-00014','2026-09-20',NULL,81,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,1,912000.00,5.00,45600.00,1525,NULL,NULL,980400.00,NULL,'','Posted','S011','2026-10-20 11:57:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1501,13,'Purchase','PI-00014','2026-10-01',NULL,83,NULL,NULL,NULL,'EXP-43845',NULL,2400000.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2400000.00,'2026-10-01','Credit','Posted','S011','2026-10-20 11:57:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1502,13,'Payment','PV-00015','2026-10-03',NULL,83,NULL,NULL,NULL,NULL,NULL,0.00,0.00,0.00,NULL,0.00,5,2400000.00,10.00,240000.00,NULL,NULL,NULL,2400000.00,NULL,'','Posted','S011','2026-10-20 11:57:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1503,13,'Journal','JV-00013','2026-10-05',NULL,NULL,NULL,NULL,NULL,NULL,'Generator diesel and power bills - October',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,260000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1504,13,'Journal','JV-00014','2026-10-07',NULL,NULL,NULL,NULL,NULL,NULL,'Starlink + cloud lab credits - October',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,140000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:43',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1505,13,'Purchase','PI-00015','2026-10-06',NULL,80,NULL,NULL,NULL,'INV-ZAR-35772',NULL,712500.00,0.00,7.50,NULL,53437.50,NULL,0.00,0.00,0.00,NULL,NULL,NULL,765937.50,'2026-11-05','Credit','Posted','S011','2026-10-20 11:57:44',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1506,13,'Purchase','PI-00016','2026-10-06',NULL,81,NULL,NULL,NULL,'INV-PI -58500',NULL,2500000.00,0.00,7.50,NULL,187500.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2687500.00,'2026-10-20','Credit','Posted','S011','2026-10-20 11:57:45',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1507,13,'Sales','SI-00025','2026-10-04',140,NULL,NULL,NULL,NULL,NULL,NULL,626400.00,0.00,7.50,15,46980.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,673380.00,'2026-11-03','Credit','Posted','S011','2026-10-20 11:57:45',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1508,13,'Sales','SI-00026','2026-10-08',140,NULL,NULL,NULL,NULL,NULL,NULL,586400.00,0.00,7.50,15,43980.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,630380.00,'2026-10-08','Cash','Posted','S011','2026-10-20 11:57:46',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1509,13,'Receipt','RV-00020','2026-10-08',140,NULL,NULL,NULL,NULL,'SI-00026','Cash sale SI-00026',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,630380.00,NULL,'Cash','Posted','S011','2026-10-20 11:57:46',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1510,13,'Sales','SI-00027','2026-10-09',140,NULL,NULL,NULL,NULL,NULL,NULL,559400.00,0.00,7.50,15,41955.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,601355.00,'2026-11-08','Credit','Posted','S011','2026-10-20 11:57:47',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1511,13,'Sales','SI-00028','2026-10-12',138,NULL,NULL,NULL,NULL,NULL,NULL,468000.00,0.00,7.50,15,35100.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,503100.00,'2026-11-11','Credit','Posted','S011','2026-10-20 11:57:47',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1512,13,'Sales','SI-00029','2026-10-12',139,NULL,NULL,NULL,NULL,NULL,NULL,300000.00,0.00,0.00,17,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,300000.00,'2026-10-12','Cash','Posted','S011','2026-10-20 11:57:48',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1513,13,'Receipt','RV-00021','2026-10-12',139,NULL,NULL,NULL,NULL,'SI-00029','Cash sale SI-00029',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,300000.00,NULL,'Cash','Posted','S011','2026-10-20 11:57:48',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1514,13,'Sales','SI-00030','2026-10-15',142,NULL,NULL,NULL,NULL,NULL,NULL,144900.00,0.00,7.50,15,10867.50,NULL,0.00,0.00,0.00,NULL,NULL,NULL,155767.50,'2026-11-14','Credit','Posted','S011','2026-10-20 11:57:48',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1515,13,'Sales','SI-00031','2026-10-16',141,NULL,NULL,NULL,NULL,NULL,NULL,707400.00,0.00,7.50,15,53055.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,760455.00,'2026-11-15','Credit','Posted','S011','2026-10-20 11:57:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1516,13,'Receipt','RV-00022','2026-10-14',138,NULL,NULL,NULL,NULL,'Cheque 407340',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,168560.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1517,13,'Receipt','RV-00023','2026-10-17',139,NULL,NULL,NULL,NULL,'Cheque 428270',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1564447.50,NULL,'Credit','Posted','S011','2026-10-20 11:57:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1518,13,'Receipt','RV-00024','2026-10-10',140,NULL,NULL,NULL,NULL,'NIP transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,74578.13,NULL,'Credit','Posted','S011','2026-10-20 11:57:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1519,13,'Receipt','RV-00025','2026-10-15',143,NULL,NULL,NULL,NULL,'NIP transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,140000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1520,13,'Receipt','RV-00026','2026-10-12',139,NULL,NULL,NULL,NULL,'NIP transfer',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,225000.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1521,13,'Receipt','RV-00027','2026-10-14',144,NULL,NULL,NULL,NULL,'POS',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,1241625.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1522,13,'Receipt','RV-00028','2026-10-17',140,NULL,NULL,NULL,NULL,'POS',NULL,0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,336690.00,NULL,'Credit','Posted','S011','2026-10-20 11:57:49',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1523,13,'VatReturn','VR-00001','2026-09-30',NULL,NULL,NULL,NULL,NULL,NULL,'VAT return 01 Jan 2026 to 30 Sep 2026',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,'VAT',32,547.50,NULL,'Credit','Posted','S011','2026-10-20 11:57:50',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1524,13,'TaxPayment','TP-00001','2026-10-14',NULL,NULL,NULL,NULL,NULL,NULL,'VAT paid for VR-00001 (01 Jan 2026 to 30 Sep 2026)',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,'VAT',32,547.50,NULL,'Cash','Posted','S011','2026-10-20 11:57:50',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1525,13,'TaxPayment','TP-00002','2026-10-15',NULL,NULL,NULL,NULL,NULL,NULL,'WHT remitted to FIRS: 13 deductions',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,'WHT',NULL,972600.00,NULL,'Cash','Posted','S011','2026-10-20 11:57:50',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1526,1,'Journal','JV-00019','2026-07-01',NULL,NULL,NULL,NULL,NULL,NULL,'Bank of Industry Term Loan drawdown',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,15000000.00,NULL,'Credit','Posted','S011','2026-10-20 11:58:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1527,1,'Journal','JV-00020','2026-10-10',NULL,NULL,NULL,NULL,NULL,NULL,'Cash sales banked',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,7000000.00,NULL,'Credit','Posted','S011','2026-10-20 11:58:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1528,13,'Journal','JV-00015','2026-07-01',NULL,NULL,NULL,NULL,NULL,NULL,'Founders\' Loan drawdown',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,10000000.00,NULL,'Credit','Posted','S011','2026-10-20 11:58:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1529,13,'Journal','JV-00016','2026-07-01',NULL,NULL,NULL,NULL,NULL,NULL,'Additional capital from the founders',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,8000000.00,NULL,'Credit','Posted','S011','2026-10-20 11:58:43',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1530,13,'Journal','JV-00017','2026-10-10',NULL,NULL,NULL,NULL,NULL,NULL,'Cash sales banked',0.00,0.00,0.00,NULL,0.00,NULL,0.00,0.00,0.00,NULL,NULL,NULL,2500000.00,NULL,'Credit','Posted','S011','2026-10-20 11:58:43',NULL,NULL,NULL,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `np_voucher` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_voucher_line`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_voucher_line` (
  `line_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `voucher_id` int(10) unsigned NOT NULL,
  `company_id` int(10) unsigned NOT NULL,
  `account_id` int(10) unsigned NOT NULL,
  `debit` decimal(18,2) NOT NULL DEFAULT 0.00,
  `credit` decimal(18,2) NOT NULL DEFAULT 0.00,
  `narration` varchar(255) DEFAULT NULL,
  `vat_return_id` int(10) unsigned DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`line_id`),
  KEY `ix_np_line_voucher` (`voucher_id`),
  KEY `ix_np_line_account` (`company_id`,`account_id`),
  KEY `fk_np_line_account` (`account_id`),
  KEY `ix_np_vline_vat` (`company_id`,`account_id`,`vat_return_id`),
  CONSTRAINT `fk_np_line_account` FOREIGN KEY (`account_id`) REFERENCES `np_account` (`account_id`),
  CONSTRAINT `fk_np_line_voucher` FOREIGN KEY (`voucher_id`) REFERENCES `np_voucher` (`voucher_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3632 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_voucher_line` WRITE;
/*!40000 ALTER TABLE `np_voucher_line` DISABLE KEYS */;
INSERT INTO `np_voucher_line` VALUES (7,3,1,29,178450.00,0.00,'Invoice SI-00001',NULL,1),(8,3,1,5,0.00,166000.00,'Sales SI-00001',NULL,2),(9,3,1,3,0.00,12450.00,'VAT 7.5% on SI-00001',NULL,3),(10,4,1,1,178450.00,0.00,'Cash sale SI-00001',NULL,1),(11,4,1,29,0.00,178450.00,'Receipt RV-00001',NULL,2),(12,5,1,2,100000.00,0.00,'Received from Danjuma Retail Stores',NULL,1),(13,5,1,29,0.00,100000.00,'Receipt RV-00002',NULL,2),(314,132,13,169,10000000.00,0.00,'Payment PV-00001',NULL,1),(315,132,13,126,0.00,10000000.00,'Paid to Unity Wholesale Ltd',NULL,2),(3095,1316,1,2,35000000.00,0.00,NULL,NULL,1),(3096,1316,1,4,0.00,35000000.00,NULL,NULL,2),(3097,1317,1,843,3000000.00,0.00,NULL,NULL,1),(3098,1317,1,2,0.00,3000000.00,NULL,NULL,2),(3099,1318,1,1,500000.00,0.00,NULL,NULL,1),(3100,1318,1,2,0.00,500000.00,NULL,NULL,2),(3101,1319,1,6,12000000.00,0.00,'Bill INV-TEC-92994 (PI-00001)',NULL,1),(3102,1319,1,49,900000.00,0.00,'VAT 7.5% on PI-00001',31,2),(3103,1319,1,856,0.00,12900000.00,'Bill INV-TEC-92994 (PI-00001)',NULL,3),(3104,1320,1,6,1440000.00,0.00,'Bill INV-BRI-53470 (PI-00002)',NULL,1),(3105,1320,1,49,108000.00,0.00,'VAT 7.5% on PI-00002',31,2),(3106,1320,1,858,0.00,1548000.00,'Bill INV-BRI-53470 (PI-00002)',NULL,3),(3107,1321,1,6,3300000.00,0.00,'Bill INV-OFF-77763 (PI-00003)',NULL,1),(3108,1321,1,49,247500.00,0.00,'VAT 7.5% on PI-00003',31,2),(3109,1321,1,859,0.00,3547500.00,'Bill INV-OFF-77763 (PI-00003)',NULL,3),(3110,1322,1,6,9445000.00,0.00,'Bill INV-NET-56392 (PI-00004)',NULL,1),(3111,1322,1,49,708375.00,0.00,'VAT 7.5% on PI-00004',31,2),(3112,1322,1,857,0.00,10153375.00,'Bill INV-NET-56392 (PI-00004)',NULL,3),(3113,1323,1,6,1860000.00,0.00,'Bill INV-TEC-74389 (PI-00005)',NULL,1),(3114,1323,1,49,139500.00,0.00,'VAT 7.5% on PI-00005',31,2),(3115,1323,1,856,0.00,1999500.00,'Bill INV-TEC-74389 (PI-00005)',NULL,3),(3116,1324,1,845,3600000.00,0.00,'Bill EXP-76581 (PI-00006)',NULL,1),(3117,1324,1,860,0.00,3600000.00,'Bill EXP-76581 (PI-00006)',NULL,2),(3118,1325,1,860,3600000.00,0.00,'Payment PV-00001',NULL,1),(3119,1325,1,2,0.00,3240000.00,'Paid to Nassarawa GRA Properties Ltd',NULL,2),(3120,1325,1,272,0.00,360000.00,'WHT RENT 10% on PV-00001',NULL,3),(3121,1326,1,846,420000.00,0.00,NULL,NULL,1),(3122,1326,1,2,0.00,420000.00,NULL,NULL,2),(3123,1327,1,847,185000.00,0.00,NULL,NULL,1),(3124,1327,1,843,0.00,185000.00,NULL,NULL,2),(3125,1328,1,848,95000.00,0.00,NULL,NULL,1),(3126,1328,1,1,0.00,95000.00,NULL,NULL,2),(3127,1329,1,851,511700.00,0.00,'Invoice SI-00002',NULL,1),(3128,1329,1,5,0.00,476000.00,'Sales SI-00002',NULL,2),(3129,1329,1,3,0.00,35700.00,'VAT 7.5% on SI-00002',31,3),(3130,1330,1,854,3419575.00,0.00,'Invoice SI-00003',NULL,1),(3131,1330,1,5,0.00,3181000.00,'Sales SI-00003',NULL,2),(3132,1330,1,3,0.00,238575.00,'VAT 7.5% on SI-00003',31,3),(3133,1331,1,854,1339450.00,0.00,'Invoice SI-00004',NULL,1),(3134,1331,1,5,0.00,1246000.00,'Sales SI-00004',NULL,2),(3135,1331,1,3,0.00,93450.00,'VAT 7.5% on SI-00004',31,3),(3136,1332,1,851,1348050.00,0.00,'Invoice SI-00005',NULL,1),(3137,1332,1,5,0.00,1254000.00,'Sales SI-00005',NULL,2),(3138,1332,1,3,0.00,94050.00,'VAT 7.5% on SI-00005',31,3),(3139,1333,1,851,634250.00,0.00,'Invoice SI-00006',NULL,1),(3140,1333,1,5,0.00,590000.00,'Sales SI-00006',NULL,2),(3141,1333,1,3,0.00,44250.00,'VAT 7.5% on SI-00006',31,3),(3142,1334,1,855,4026950.00,0.00,'Invoice SI-00007',NULL,1),(3143,1334,1,5,0.00,3746000.00,'Sales SI-00007',NULL,2),(3144,1334,1,3,0.00,280950.00,'VAT 7.5% on SI-00007',31,3),(3145,1335,1,851,967500.00,0.00,'Invoice SI-00008',NULL,1),(3146,1335,1,5,0.00,900000.00,'Sales SI-00008',NULL,2),(3147,1335,1,3,0.00,67500.00,'VAT 7.5% on SI-00008',31,3),(3148,1336,1,851,1322250.00,0.00,'Invoice SI-00009',NULL,1),(3149,1336,1,5,0.00,1230000.00,'Sales SI-00009',NULL,2),(3150,1336,1,3,0.00,92250.00,'VAT 7.5% on SI-00009',31,3),(3151,1337,1,844,2850000.00,0.00,NULL,NULL,1),(3152,1337,1,2,0.00,2850000.00,NULL,NULL,2),(3153,1338,1,843,511700.00,0.00,'Received from Amana Microfinance Bank',NULL,1),(3154,1338,1,851,0.00,511700.00,'Receipt RV-00003',NULL,2),(3155,1339,1,2,1709787.50,0.00,'Received from Zuma Agro Processing Ltd',NULL,1),(3156,1339,1,854,0.00,1709787.50,'Receipt RV-00004',NULL,2),(3157,1340,1,2,1339450.00,0.00,'Received from Zuma Agro Processing Ltd',NULL,1),(3158,1340,1,854,0.00,1339450.00,'Receipt RV-00005',NULL,2),(3159,1341,1,2,1348050.00,0.00,'Received from Amana Microfinance Bank',NULL,1),(3160,1341,1,851,0.00,1348050.00,'Receipt RV-00006',NULL,2),(3161,1342,1,2,1322250.00,0.00,'Received from Amana Microfinance Bank',NULL,1),(3162,1342,1,851,0.00,1322250.00,'Receipt RV-00007',NULL,2),(3163,1343,1,856,12900000.00,0.00,'Payment PV-00002',NULL,1),(3164,1343,1,2,0.00,12300000.00,'Paid to Techno Distributors Nigeria Ltd',NULL,2),(3165,1343,1,272,0.00,600000.00,'WHT CON 5% on PV-00002',NULL,3),(3166,1344,1,858,1548000.00,0.00,'Payment PV-00003',NULL,1),(3167,1344,1,2,0.00,1476000.00,'Paid to Bright Power Solutions',NULL,2),(3168,1344,1,272,0.00,72000.00,'WHT CON 5% on PV-00003',NULL,3),(3169,1345,1,859,3547500.00,0.00,'Payment PV-00004',NULL,1),(3170,1345,1,2,0.00,3547500.00,'Paid to Office Plus Stationers',NULL,2),(3171,1346,1,857,10153375.00,0.00,'Payment PV-00005',NULL,1),(3172,1346,1,843,0.00,9681125.00,'Paid to Netlink Supplies Abuja',NULL,2),(3173,1346,1,272,0.00,472250.00,'WHT CON 5% on PV-00005',NULL,3),(3174,1347,1,856,1999500.00,0.00,'Payment PV-00006',NULL,1),(3175,1347,1,2,0.00,1906500.00,'Paid to Techno Distributors Nigeria Ltd',NULL,2),(3176,1347,1,272,0.00,93000.00,'WHT CON 5% on PV-00006',NULL,3),(3177,1348,1,846,420000.00,0.00,NULL,NULL,1),(3178,1348,1,2,0.00,420000.00,NULL,NULL,2),(3179,1349,1,847,185000.00,0.00,NULL,NULL,1),(3180,1349,1,843,0.00,185000.00,NULL,NULL,2),(3181,1350,1,848,95000.00,0.00,NULL,NULL,1),(3182,1350,1,1,0.00,95000.00,NULL,NULL,2),(3183,1351,1,6,7020000.00,0.00,'Bill INV-TEC-97084 (PI-00007)',NULL,1),(3184,1351,1,49,526500.00,0.00,'VAT 7.5% on PI-00007',31,2),(3185,1351,1,856,0.00,7546500.00,'Bill INV-TEC-97084 (PI-00007)',NULL,3),(3186,1352,1,6,2520000.00,0.00,'Bill INV-NET-71890 (PI-00008)',NULL,1),(3187,1352,1,49,189000.00,0.00,'VAT 7.5% on PI-00008',31,2),(3188,1352,1,857,0.00,2709000.00,'Bill INV-NET-71890 (PI-00008)',NULL,3),(3189,1353,1,6,3600000.00,0.00,'Bill INV-BRI-19972 (PI-00009)',NULL,1),(3190,1353,1,49,270000.00,0.00,'VAT 7.5% on PI-00009',31,2),(3191,1353,1,858,0.00,3870000.00,'Bill INV-BRI-19972 (PI-00009)',NULL,3),(3192,1354,1,851,1902750.00,0.00,'Invoice SI-00010',NULL,1),(3193,1354,1,5,0.00,1770000.00,'Sales SI-00010',NULL,2),(3194,1354,1,3,0.00,132750.00,'VAT 7.5% on SI-00010',31,3),(3195,1355,1,1,1902750.00,0.00,'Cash sale SI-00010',NULL,1),(3196,1355,1,851,0.00,1902750.00,'Receipt RV-00008',NULL,2),(3197,1356,1,851,133300.00,0.00,'Invoice SI-00011',NULL,1),(3198,1356,1,5,0.00,124000.00,'Sales SI-00011',NULL,2),(3199,1356,1,3,0.00,9300.00,'VAT 7.5% on SI-00011',31,3),(3200,1357,1,854,361200.00,0.00,'Invoice SI-00012',NULL,1),(3201,1357,1,5,0.00,336000.00,'Sales SI-00012',NULL,2),(3202,1357,1,3,0.00,25200.00,'VAT 7.5% on SI-00012',31,3),(3203,1358,1,850,3368405.00,0.00,'Invoice SI-00013',NULL,1),(3204,1358,1,5,0.00,3133400.00,'Sales SI-00013',NULL,2),(3205,1358,1,3,0.00,235005.00,'VAT 7.5% on SI-00013',31,3),(3206,1359,1,1,3368405.00,0.00,'Cash sale SI-00013',NULL,1),(3207,1359,1,850,0.00,3368405.00,'Receipt RV-00009',NULL,2),(3208,1360,1,852,2933675.00,0.00,'Invoice SI-00014',NULL,1),(3209,1360,1,5,0.00,2729000.00,'Sales SI-00014',NULL,2),(3210,1360,1,3,0.00,204675.00,'VAT 7.5% on SI-00014',31,3),(3211,1361,1,852,4966500.00,0.00,'Invoice SI-00015',NULL,1),(3212,1361,1,5,0.00,4620000.00,'Sales SI-00015',NULL,2),(3213,1361,1,3,0.00,346500.00,'VAT 7.5% on SI-00015',31,3),(3214,1362,1,850,1895655.00,0.00,'Invoice SI-00016',NULL,1),(3215,1362,1,5,0.00,1763400.00,'Sales SI-00016',NULL,2),(3216,1362,1,3,0.00,132255.00,'VAT 7.5% on SI-00016',31,3),(3217,1363,1,852,434300.00,0.00,'Invoice SI-00017',NULL,1),(3218,1363,1,5,0.00,404000.00,'Sales SI-00017',NULL,2),(3219,1363,1,3,0.00,30300.00,'VAT 7.5% on SI-00017',31,3),(3220,1364,1,844,2850000.00,0.00,NULL,NULL,1),(3221,1364,1,2,0.00,2850000.00,NULL,NULL,2),(3222,1365,1,2,1709787.50,0.00,'Received from Zuma Agro Processing Ltd',NULL,1),(3223,1365,1,854,0.00,1709787.50,'Receipt RV-00010',NULL,2),(3224,1366,1,843,634250.00,0.00,'Received from Amana Microfinance Bank',NULL,1),(3225,1366,1,851,0.00,634250.00,'Receipt RV-00011',NULL,2),(3226,1367,1,2,2013475.00,0.00,'Received from Bello & Sons Trading Co',NULL,1),(3227,1367,1,855,0.00,2013475.00,'Receipt RV-00012',NULL,2),(3228,1368,1,843,967500.00,0.00,'Received from Amana Microfinance Bank',NULL,1),(3229,1368,1,851,0.00,967500.00,'Receipt RV-00013',NULL,2),(3230,1369,1,2,133300.00,0.00,'Received from Amana Microfinance Bank',NULL,1),(3231,1369,1,851,0.00,133300.00,'Receipt RV-00014',NULL,2),(3232,1370,1,2,361200.00,0.00,'Received from Zuma Agro Processing Ltd',NULL,1),(3233,1370,1,854,0.00,361200.00,'Receipt RV-00015',NULL,2),(3234,1371,1,2,434300.00,0.00,'Received from Gidan Haske Specialist Hospital',NULL,1),(3235,1371,1,852,0.00,434300.00,'Receipt RV-00016',NULL,2),(3236,1372,1,856,7546500.00,0.00,'Payment PV-00007',NULL,1),(3237,1372,1,2,0.00,7195500.00,'Paid to Techno Distributors Nigeria Ltd',NULL,2),(3238,1372,1,272,0.00,351000.00,'WHT CON 5% on PV-00007',NULL,3),(3239,1373,1,857,2709000.00,0.00,'Payment PV-00008',NULL,1),(3240,1373,1,2,0.00,2583000.00,'Paid to Netlink Supplies Abuja',NULL,2),(3241,1373,1,272,0.00,126000.00,'WHT CON 5% on PV-00008',NULL,3),(3242,1374,1,858,3870000.00,0.00,'Payment PV-00009',NULL,1),(3243,1374,1,2,0.00,3690000.00,'Paid to Bright Power Solutions',NULL,2),(3244,1374,1,272,0.00,180000.00,'WHT CON 5% on PV-00009',NULL,3),(3245,1375,1,846,420000.00,0.00,NULL,NULL,1),(3246,1375,1,2,0.00,420000.00,NULL,NULL,2),(3247,1376,1,847,185000.00,0.00,NULL,NULL,1),(3248,1376,1,843,0.00,185000.00,NULL,NULL,2),(3249,1377,1,848,95000.00,0.00,NULL,NULL,1),(3250,1377,1,1,0.00,95000.00,NULL,NULL,2),(3251,1378,1,6,6480000.00,0.00,'Bill INV-TEC-90803 (PI-00010)',NULL,1),(3252,1378,1,49,486000.00,0.00,'VAT 7.5% on PI-00010',31,2),(3253,1378,1,856,0.00,6966000.00,'Bill INV-TEC-90803 (PI-00010)',NULL,3),(3254,1379,1,6,1700000.00,0.00,'Bill INV-NET-36905 (PI-00011)',NULL,1),(3255,1379,1,49,127500.00,0.00,'VAT 7.5% on PI-00011',31,2),(3256,1379,1,857,0.00,1827500.00,'Bill INV-NET-36905 (PI-00011)',NULL,3),(3257,1380,1,852,4283875.00,0.00,'Invoice SI-00018',NULL,1),(3258,1380,1,5,0.00,3985000.00,'Sales SI-00018',NULL,2),(3259,1380,1,3,0.00,298875.00,'VAT 7.5% on SI-00018',31,3),(3260,1381,1,855,1262050.00,0.00,'Invoice SI-00019',NULL,1),(3261,1381,1,5,0.00,1174000.00,'Sales SI-00019',NULL,2),(3262,1381,1,3,0.00,88050.00,'VAT 7.5% on SI-00019',31,3),(3263,1382,1,1,1262050.00,0.00,'Cash sale SI-00019',NULL,1),(3264,1382,1,855,0.00,1262050.00,'Receipt RV-00017',NULL,2),(3265,1383,1,850,1858245.00,0.00,'Invoice SI-00020',NULL,1),(3266,1383,1,5,0.00,1728600.00,'Sales SI-00020',NULL,2),(3267,1383,1,3,0.00,129645.00,'VAT 7.5% on SI-00020',31,3),(3268,1384,1,852,129000.00,0.00,'Invoice SI-00021',NULL,1),(3269,1384,1,5,0.00,120000.00,'Sales SI-00021',NULL,2),(3270,1384,1,3,0.00,9000.00,'VAT 7.5% on SI-00021',31,3),(3271,1385,1,1,129000.00,0.00,'Cash sale SI-00021',NULL,1),(3272,1385,1,852,0.00,129000.00,'Receipt RV-00018',NULL,2),(3273,1386,1,850,967500.00,0.00,'Invoice SI-00022',NULL,1),(3274,1386,1,5,0.00,900000.00,'Sales SI-00022',NULL,2),(3275,1386,1,3,0.00,67500.00,'VAT 7.5% on SI-00022',31,3),(3276,1387,1,854,866450.00,0.00,'Invoice SI-00023',NULL,1),(3277,1387,1,5,0.00,806000.00,'Sales SI-00023',NULL,2),(3278,1387,1,3,0.00,60450.00,'VAT 7.5% on SI-00023',31,3),(3279,1388,1,854,511700.00,0.00,'Invoice SI-00024',NULL,1),(3280,1388,1,5,0.00,476000.00,'Sales SI-00024',NULL,2),(3281,1388,1,3,0.00,35700.00,'VAT 7.5% on SI-00024',31,3),(3282,1389,1,1,511700.00,0.00,'Cash sale SI-00024',NULL,1),(3283,1389,1,854,0.00,511700.00,'Receipt RV-00019',NULL,2),(3284,1390,1,853,655750.00,0.00,'Invoice SI-00025',NULL,1),(3285,1390,1,5,0.00,610000.00,'Sales SI-00025',NULL,2),(3286,1390,1,3,0.00,45750.00,'VAT 7.5% on SI-00025',31,3),(3287,1391,1,145,62000.00,0.00,'Returns / credit on SI-00011',NULL,1),(3288,1391,1,3,4650.00,0.00,'VAT credited on CN-00001',31,2),(3289,1391,1,851,0.00,66650.00,'Credit note CN-00001',NULL,3),(3290,1392,1,844,2850000.00,0.00,NULL,NULL,1),(3291,1392,1,2,0.00,2850000.00,NULL,NULL,2),(3292,1393,1,2,2013475.00,0.00,'Received from Bello & Sons Trading Co',NULL,1),(3293,1393,1,855,0.00,2013475.00,'Receipt RV-00020',NULL,2),(3294,1394,1,2,2933675.00,0.00,'Received from Gidan Haske Specialist Hospital',NULL,1),(3295,1394,1,852,0.00,2933675.00,'Receipt RV-00021',NULL,2),(3296,1395,1,2,4966500.00,0.00,'Received from Gidan Haske Specialist Hospital',NULL,1),(3297,1395,1,852,0.00,4966500.00,'Receipt RV-00022',NULL,2),(3298,1396,1,843,4283875.00,0.00,'Received from Gidan Haske Specialist Hospital',NULL,1),(3299,1396,1,852,0.00,4283875.00,'Receipt RV-00023',NULL,2),(3300,1397,1,2,1858245.00,0.00,'Received from Sahel Logistics Ltd',NULL,1),(3301,1397,1,850,0.00,1858245.00,'Receipt RV-00024',NULL,2),(3302,1398,1,843,655750.00,0.00,'Received from Northfield International Schools',NULL,1),(3303,1398,1,853,0.00,655750.00,'Receipt RV-00025',NULL,2),(3304,1399,1,856,6966000.00,0.00,'Payment PV-00010',NULL,1),(3305,1399,1,2,0.00,6642000.00,'Paid to Techno Distributors Nigeria Ltd',NULL,2),(3306,1399,1,272,0.00,324000.00,'WHT CON 5% on PV-00010',NULL,3),(3307,1400,1,857,1827500.00,0.00,'Payment PV-00011',NULL,1),(3308,1400,1,2,0.00,1742500.00,'Paid to Netlink Supplies Abuja',NULL,2),(3309,1400,1,272,0.00,85000.00,'WHT CON 5% on PV-00011',NULL,3),(3310,1401,1,845,3600000.00,0.00,'Bill EXP-16112 (PI-00012)',NULL,1),(3311,1401,1,860,0.00,3600000.00,'Bill EXP-16112 (PI-00012)',NULL,2),(3312,1402,1,860,3600000.00,0.00,'Payment PV-00012',NULL,1),(3313,1402,1,2,0.00,3240000.00,'Paid to Nassarawa GRA Properties Ltd',NULL,2),(3314,1402,1,272,0.00,360000.00,'WHT RENT 10% on PV-00012',NULL,3),(3315,1403,1,846,420000.00,0.00,NULL,NULL,1),(3316,1403,1,2,0.00,420000.00,NULL,NULL,2),(3317,1404,1,847,185000.00,0.00,NULL,NULL,1),(3318,1404,1,843,0.00,185000.00,NULL,NULL,2),(3319,1405,1,848,95000.00,0.00,NULL,NULL,1),(3320,1405,1,1,0.00,95000.00,NULL,NULL,2),(3321,1406,1,6,7020000.00,0.00,'Bill INV-TEC-12933 (PI-00013)',NULL,1),(3322,1406,1,49,526500.00,0.00,'VAT 7.5% on PI-00013',NULL,2),(3323,1406,1,856,0.00,7546500.00,'Bill INV-TEC-12933 (PI-00013)',NULL,3),(3324,1407,1,853,663060.00,0.00,'Invoice SI-00026',NULL,1),(3325,1407,1,5,0.00,616800.00,'Sales SI-00026',NULL,2),(3326,1407,1,3,0.00,46260.00,'VAT 7.5% on SI-00026',NULL,3),(3327,1408,1,1,663060.00,0.00,'Cash sale SI-00026',NULL,1),(3328,1408,1,853,0.00,663060.00,'Receipt RV-00026',NULL,2),(3329,1409,1,854,1011575.00,0.00,'Invoice SI-00027',NULL,1),(3330,1409,1,5,0.00,941000.00,'Sales SI-00027',NULL,2),(3331,1409,1,3,0.00,70575.00,'VAT 7.5% on SI-00027',NULL,3),(3332,1410,1,852,2096250.00,0.00,'Invoice SI-00028',NULL,1),(3333,1410,1,5,0.00,1950000.00,'Sales SI-00028',NULL,2),(3334,1410,1,3,0.00,146250.00,'VAT 7.5% on SI-00028',NULL,3),(3335,1411,1,855,2096250.00,0.00,'Invoice SI-00029',NULL,1),(3336,1411,1,5,0.00,1950000.00,'Sales SI-00029',NULL,2),(3337,1411,1,3,0.00,146250.00,'VAT 7.5% on SI-00029',NULL,3),(3338,1412,1,852,2236000.00,0.00,'Invoice SI-00030',NULL,1),(3339,1412,1,5,0.00,2080000.00,'Sales SI-00030',NULL,2),(3340,1412,1,3,0.00,156000.00,'VAT 7.5% on SI-00030',NULL,3),(3341,1413,1,854,3291650.00,0.00,'Invoice SI-00031',NULL,1),(3342,1413,1,5,0.00,3062000.00,'Sales SI-00031',NULL,2),(3343,1413,1,3,0.00,229650.00,'VAT 7.5% on SI-00031',NULL,3),(3344,1414,1,852,335400.00,0.00,'Invoice SI-00032',NULL,1),(3345,1414,1,5,0.00,312000.00,'Sales SI-00032',NULL,2),(3346,1414,1,3,0.00,23400.00,'VAT 7.5% on SI-00032',NULL,3),(3347,1415,1,2,967500.00,0.00,'Received from Sahel Logistics Ltd',NULL,1),(3348,1415,1,850,0.00,967500.00,'Receipt RV-00027',NULL,2),(3349,1416,1,843,433225.00,0.00,'Received from Zuma Agro Processing Ltd',NULL,1),(3350,1416,1,854,0.00,433225.00,'Receipt RV-00028',NULL,2),(3351,1417,1,3,2793030.00,0.00,'Output VAT to VR-00001',31,1),(3352,1417,1,49,0.00,3702375.00,'Input VAT to VR-00001',31,2),(3353,1417,1,275,909345.00,0.00,'VAT credit carried forward from VR-00001',31,3),(3354,1418,1,272,2663250.00,0.00,'WHT remitted, TP-00001',NULL,1),(3355,1418,1,2,0.00,2663250.00,'WHT to FIRS',NULL,2),(3356,1419,13,126,12000000.00,0.00,NULL,NULL,1),(3357,1419,13,129,0.00,12000000.00,NULL,NULL,2),(3358,1420,13,1031,3000000.00,0.00,NULL,NULL,1),(3359,1420,13,126,0.00,3000000.00,NULL,NULL,2),(3360,1421,13,125,500000.00,0.00,NULL,NULL,1),(3361,1421,13,126,0.00,500000.00,NULL,NULL,2),(3362,1422,13,131,990000.00,0.00,'Bill INV-ZAR-92994 (PI-00001)',NULL,1),(3363,1422,13,128,74250.00,0.00,'VAT 7.5% on PI-00001',32,2),(3364,1422,13,1045,0.00,1064250.00,'Bill INV-ZAR-92994 (PI-00001)',NULL,3),(3365,1423,13,131,1000000.00,0.00,'Bill INV-PI -53470 (PI-00002)',NULL,1),(3366,1423,13,128,75000.00,0.00,'VAT 7.5% on PI-00002',32,2),(3367,1423,13,1046,0.00,1075000.00,'Bill INV-PI -53470 (PI-00002)',NULL,3),(3368,1424,13,131,1090000.00,0.00,'Bill INV-ZAR-77763 (PI-00003)',NULL,1),(3369,1424,13,128,81750.00,0.00,'VAT 7.5% on PI-00003',32,2),(3370,1424,13,1045,0.00,1171750.00,'Bill INV-ZAR-77763 (PI-00003)',NULL,3),(3371,1425,13,131,1140000.00,0.00,'Bill INV-PI -56392 (PI-00004)',NULL,1),(3372,1425,13,128,85500.00,0.00,'VAT 7.5% on PI-00004',32,2),(3373,1425,13,1046,0.00,1225500.00,'Bill INV-PI -56392 (PI-00004)',NULL,3),(3374,1426,13,131,885000.00,0.00,'Bill INV-KAN-74389 (PI-00005)',NULL,1),(3375,1426,13,128,66375.00,0.00,'VAT 7.5% on PI-00005',32,2),(3376,1426,13,1047,0.00,951375.00,'Bill INV-KAN-74389 (PI-00005)',NULL,3),(3377,1427,13,1033,2400000.00,0.00,'Bill EXP-76581 (PI-00006)',NULL,1),(3378,1427,13,1048,0.00,2400000.00,'Bill EXP-76581 (PI-00006)',NULL,2),(3379,1428,13,1048,2400000.00,0.00,'Payment PV-00002',NULL,1),(3380,1428,13,126,0.00,2160000.00,'Paid to Alhaji Sani Properties',NULL,2),(3381,1428,13,271,0.00,240000.00,'WHT RENT 10% on PV-00002',NULL,3),(3382,1429,13,1036,750000.00,0.00,'Bill EXP-15357 (PI-00007)',NULL,1),(3383,1429,13,1049,0.00,750000.00,'Bill EXP-15357 (PI-00007)',NULL,2),(3384,1430,13,1049,750000.00,0.00,'Payment PV-00003',NULL,1),(3385,1430,13,126,0.00,675000.00,'Paid to Dr. Fatima Sule Consulting',NULL,2),(3386,1430,13,271,0.00,75000.00,'WHT PROF 10% on PV-00003',NULL,3),(3387,1431,13,1034,260000.00,0.00,NULL,NULL,1),(3388,1431,13,126,0.00,260000.00,NULL,NULL,2),(3389,1432,13,1035,140000.00,0.00,NULL,NULL,1),(3390,1432,13,1031,0.00,140000.00,NULL,NULL,2),(3391,1433,13,1040,121905.00,0.00,'Invoice SI-00001',NULL,1),(3392,1433,13,130,0.00,113400.00,'Sales SI-00001',NULL,2),(3393,1433,13,127,0.00,8505.00,'VAT 7.5% on SI-00001',32,3),(3394,1434,13,1043,35000.00,0.00,'Invoice SI-00002',NULL,1),(3395,1434,13,130,0.00,35000.00,'Sales SI-00002',NULL,2),(3396,1435,13,1040,1557675.00,0.00,'Invoice SI-00003',NULL,1),(3397,1435,13,130,0.00,1449000.00,'Sales SI-00003',NULL,2),(3398,1435,13,127,0.00,108675.00,'VAT 7.5% on SI-00003',32,3),(3399,1436,13,1041,1048340.00,0.00,'Invoice SI-00004',NULL,1),(3400,1436,13,130,0.00,975200.00,'Sales SI-00004',NULL,2),(3401,1436,13,127,0.00,73140.00,'VAT 7.5% on SI-00004',32,3),(3402,1437,13,125,1048340.00,0.00,'Cash sale SI-00004',NULL,1),(3403,1437,13,1041,0.00,1048340.00,'Receipt RV-00001',NULL,2),(3404,1438,13,1042,288637.50,0.00,'Invoice SI-00005',NULL,1),(3405,1438,13,130,0.00,268500.00,'Sales SI-00005',NULL,2),(3406,1438,13,127,0.00,20137.50,'VAT 7.5% on SI-00005',32,3),(3407,1439,13,125,288637.50,0.00,'Cash sale SI-00005',NULL,1),(3408,1439,13,1042,0.00,288637.50,'Receipt RV-00002',NULL,2),(3409,1440,13,1038,337120.00,0.00,'Invoice SI-00006',NULL,1),(3410,1440,13,130,0.00,313600.00,'Sales SI-00006',NULL,2),(3411,1440,13,127,0.00,23520.00,'VAT 7.5% on SI-00006',32,3),(3412,1441,13,1043,251550.00,0.00,'Invoice SI-00007',NULL,1),(3413,1441,13,130,0.00,234000.00,'Sales SI-00007',NULL,2),(3414,1441,13,127,0.00,17550.00,'VAT 7.5% on SI-00007',32,3),(3415,1442,13,1039,473000.00,0.00,'Invoice SI-00008',NULL,1),(3416,1442,13,130,0.00,440000.00,'Sales SI-00008',NULL,2),(3417,1442,13,127,0.00,33000.00,'VAT 7.5% on SI-00008',32,3),(3418,1443,13,1032,1650000.00,0.00,NULL,NULL,1),(3419,1443,13,126,0.00,1650000.00,NULL,NULL,2),(3420,1444,13,126,121905.00,0.00,'Received from Chiamaka Okafor',NULL,1),(3421,1444,13,1040,0.00,121905.00,'Receipt RV-00003',NULL,2),(3422,1445,13,126,35000.00,0.00,'Received from Sahel Logistics Ltd (Staff Training)',NULL,1),(3423,1445,13,1043,0.00,35000.00,'Receipt RV-00004',NULL,2),(3424,1446,13,126,473000.00,0.00,'Received from Ibrahim Musa',NULL,1),(3425,1446,13,1039,0.00,473000.00,'Receipt RV-00005',NULL,2),(3426,1447,13,1045,1064250.00,0.00,'Payment PV-00004',NULL,1),(3427,1447,13,126,0.00,1014750.00,'Paid to Zaria Book Distributors',NULL,2),(3428,1447,13,271,0.00,49500.00,'WHT CON 5% on PV-00004',NULL,3),(3429,1448,13,1046,1075000.00,0.00,'Payment PV-00005',NULL,1),(3430,1448,13,1031,0.00,1025000.00,'Paid to Pi Hub Electronics',NULL,2),(3431,1448,13,271,0.00,50000.00,'WHT CON 5% on PV-00005',NULL,3),(3432,1449,13,1045,1171750.00,0.00,'Payment PV-00006',NULL,1),(3433,1449,13,1031,0.00,1117250.00,'Paid to Zaria Book Distributors',NULL,2),(3434,1449,13,271,0.00,54500.00,'WHT CON 5% on PV-00006',NULL,3),(3435,1450,13,1046,1225500.00,0.00,'Payment PV-00007',NULL,1),(3436,1450,13,126,0.00,1168500.00,'Paid to Pi Hub Electronics',NULL,2),(3437,1450,13,271,0.00,57000.00,'WHT CON 5% on PV-00007',NULL,3),(3438,1451,13,1047,951375.00,0.00,'Payment PV-00008',NULL,1),(3439,1451,13,1031,0.00,907125.00,'Paid to Kano Print & Branding',NULL,2),(3440,1451,13,271,0.00,44250.00,'WHT CON 5% on PV-00008',NULL,3),(3441,1452,13,1036,750000.00,0.00,'Bill EXP-92967 (PI-00008)',NULL,1),(3442,1452,13,1049,0.00,750000.00,'Bill EXP-92967 (PI-00008)',NULL,2),(3443,1453,13,1049,750000.00,0.00,'Payment PV-00009',NULL,1),(3444,1453,13,1031,0.00,675000.00,'Paid to Dr. Fatima Sule Consulting',NULL,2),(3445,1453,13,271,0.00,75000.00,'WHT PROF 10% on PV-00009',NULL,3),(3446,1454,13,1034,260000.00,0.00,NULL,NULL,1),(3447,1454,13,126,0.00,260000.00,NULL,NULL,2),(3448,1455,13,1035,140000.00,0.00,NULL,NULL,1),(3449,1455,13,1031,0.00,140000.00,NULL,NULL,2),(3450,1456,13,131,1342500.00,0.00,'Bill INV-ZAR-35787 (PI-00009)',NULL,1),(3451,1456,13,128,100687.50,0.00,'VAT 7.5% on PI-00009',32,2),(3452,1456,13,1045,0.00,1443187.50,'Bill INV-ZAR-35787 (PI-00009)',NULL,3),(3453,1457,13,131,2500000.00,0.00,'Bill INV-PI -53289 (PI-00010)',NULL,1),(3454,1457,13,128,187500.00,0.00,'VAT 7.5% on PI-00010',32,2),(3455,1457,13,1046,0.00,2687500.00,'Bill INV-PI -53289 (PI-00010)',NULL,3),(3456,1458,13,1039,478375.00,0.00,'Invoice SI-00009',NULL,1),(3457,1458,13,130,0.00,445000.00,'Sales SI-00009',NULL,2),(3458,1458,13,127,0.00,33375.00,'VAT 7.5% on SI-00009',32,3),(3459,1459,13,1040,512775.00,0.00,'Invoice SI-00010',NULL,1),(3460,1459,13,130,0.00,477000.00,'Sales SI-00010',NULL,2),(3461,1459,13,127,0.00,35775.00,'VAT 7.5% on SI-00010',32,3),(3462,1460,13,1043,287992.50,0.00,'Invoice SI-00011',NULL,1),(3463,1460,13,130,0.00,267900.00,'Sales SI-00011',NULL,2),(3464,1460,13,127,0.00,20092.50,'VAT 7.5% on SI-00011',32,3),(3465,1461,13,1039,621135.00,0.00,'Invoice SI-00012',NULL,1),(3466,1461,13,130,0.00,577800.00,'Sales SI-00012',NULL,2),(3467,1461,13,127,0.00,43335.00,'VAT 7.5% on SI-00012',32,3),(3468,1462,13,1039,1564447.50,0.00,'Invoice SI-00013',NULL,1),(3469,1462,13,130,0.00,1455300.00,'Sales SI-00013',NULL,2),(3470,1462,13,127,0.00,109147.50,'VAT 7.5% on SI-00013',32,3),(3471,1463,13,1039,105000.00,0.00,'Invoice SI-00014',NULL,1),(3472,1463,13,130,0.00,105000.00,'Sales SI-00014',NULL,2),(3473,1464,13,1043,145125.00,0.00,'Invoice SI-00015',NULL,1),(3474,1464,13,130,0.00,135000.00,'Sales SI-00015',NULL,2),(3475,1464,13,127,0.00,10125.00,'VAT 7.5% on SI-00015',32,3),(3476,1465,13,1040,298312.50,0.00,'Invoice SI-00016',NULL,1),(3477,1465,13,130,0.00,277500.00,'Sales SI-00016',NULL,2),(3478,1465,13,127,0.00,20812.50,'VAT 7.5% on SI-00016',32,3),(3479,1466,13,1032,1650000.00,0.00,NULL,NULL,1),(3480,1466,13,126,0.00,1650000.00,NULL,NULL,2),(3481,1467,13,126,778837.50,0.00,'Received from Chiamaka Okafor',NULL,1),(3482,1467,13,1040,0.00,778837.50,'Receipt RV-00006',NULL,2),(3483,1468,13,126,251550.00,0.00,'Received from Sahel Logistics Ltd (Staff Training)',NULL,1),(3484,1468,13,1043,0.00,251550.00,'Receipt RV-00007',NULL,2),(3485,1469,13,126,478375.00,0.00,'Received from Ibrahim Musa',NULL,1),(3486,1469,13,1039,0.00,478375.00,'Receipt RV-00008',NULL,2),(3487,1470,13,1031,287992.50,0.00,'Received from Sahel Logistics Ltd (Staff Training)',NULL,1),(3488,1470,13,1043,0.00,287992.50,'Receipt RV-00009',NULL,2),(3489,1471,13,1031,621135.00,0.00,'Received from Ibrahim Musa',NULL,1),(3490,1471,13,1039,0.00,621135.00,'Receipt RV-00010',NULL,2),(3491,1472,13,1045,1443187.50,0.00,'Payment PV-00010',NULL,1),(3492,1472,13,126,0.00,1376062.50,'Paid to Zaria Book Distributors',NULL,2),(3493,1472,13,271,0.00,67125.00,'WHT CON 5% on PV-00010',NULL,3),(3494,1473,13,1046,2687500.00,0.00,'Payment PV-00011',NULL,1),(3495,1473,13,126,0.00,2562500.00,'Paid to Pi Hub Electronics',NULL,2),(3496,1473,13,271,0.00,125000.00,'WHT CON 5% on PV-00011',NULL,3),(3497,1474,13,1036,750000.00,0.00,'Bill EXP-63209 (PI-00011)',NULL,1),(3498,1474,13,1049,0.00,750000.00,'Bill EXP-63209 (PI-00011)',NULL,2),(3499,1475,13,1049,750000.00,0.00,'Payment PV-00012',NULL,1),(3500,1475,13,1031,0.00,675000.00,'Paid to Dr. Fatima Sule Consulting',NULL,2),(3501,1475,13,271,0.00,75000.00,'WHT PROF 10% on PV-00012',NULL,3),(3502,1476,13,1034,260000.00,0.00,NULL,NULL,1),(3503,1476,13,126,0.00,260000.00,NULL,NULL,2),(3504,1477,13,1035,140000.00,0.00,NULL,NULL,1),(3505,1477,13,1031,0.00,140000.00,NULL,NULL,2),(3506,1478,13,131,292500.00,0.00,'Bill INV-ZAR-38022 (PI-00012)',NULL,1),(3507,1478,13,128,21937.50,0.00,'VAT 7.5% on PI-00012',32,2),(3508,1478,13,1045,0.00,314437.50,'Bill INV-ZAR-38022 (PI-00012)',NULL,3),(3509,1479,13,131,912000.00,0.00,'Bill INV-PI -60808 (PI-00013)',NULL,1),(3510,1479,13,128,68400.00,0.00,'VAT 7.5% on PI-00013',32,2),(3511,1479,13,1046,0.00,980400.00,'Bill INV-PI -60808 (PI-00013)',NULL,3),(3512,1480,13,1043,140000.00,0.00,'Invoice SI-00017',NULL,1),(3513,1480,13,130,0.00,140000.00,'Sales SI-00017',NULL,2),(3514,1481,13,1043,543735.00,0.00,'Invoice SI-00018',NULL,1),(3515,1481,13,130,0.00,505800.00,'Sales SI-00018',NULL,2),(3516,1481,13,127,0.00,37935.00,'VAT 7.5% on SI-00018',32,3),(3517,1482,13,1040,225000.00,0.00,'Invoice SI-00019',NULL,1),(3518,1482,13,130,0.00,225000.00,'Sales SI-00019',NULL,2),(3519,1483,13,1042,635862.50,0.00,'Invoice SI-00020',NULL,1),(3520,1483,13,130,0.00,591500.00,'Sales SI-00020',NULL,2),(3521,1483,13,127,0.00,44362.50,'VAT 7.5% on SI-00020',32,3),(3522,1484,13,1039,450000.00,0.00,'Invoice SI-00021',NULL,1),(3523,1484,13,130,0.00,450000.00,'Sales SI-00021',NULL,2),(3524,1485,13,1039,297560.00,0.00,'Invoice SI-00022',NULL,1),(3525,1485,13,130,0.00,276800.00,'Sales SI-00022',NULL,2),(3526,1485,13,127,0.00,20760.00,'VAT 7.5% on SI-00022',32,3),(3527,1486,13,125,297560.00,0.00,'Cash sale SI-00022',NULL,1),(3528,1486,13,1039,0.00,297560.00,'Receipt RV-00011',NULL,2),(3529,1487,13,1044,1241625.00,0.00,'Invoice SI-00023',NULL,1),(3530,1487,13,130,0.00,1155000.00,'Sales SI-00023',NULL,2),(3531,1487,13,127,0.00,86625.00,'VAT 7.5% on SI-00023',32,3),(3532,1488,13,1041,225750.00,0.00,'Invoice SI-00024',NULL,1),(3533,1488,13,130,0.00,210000.00,'Sales SI-00024',NULL,2),(3534,1488,13,127,0.00,15750.00,'VAT 7.5% on SI-00024',32,3),(3535,1489,13,144,9000.00,0.00,'Returns / credit on SI-00009',NULL,1),(3536,1489,13,127,675.00,0.00,'VAT credited on CN-00001',32,2),(3537,1489,13,1039,0.00,9675.00,'Credit note CN-00001',NULL,3),(3538,1490,13,1032,1650000.00,0.00,NULL,NULL,1),(3539,1490,13,126,0.00,1650000.00,NULL,NULL,2),(3540,1491,13,126,778837.50,0.00,'Received from Chiamaka Okafor',NULL,1),(3541,1491,13,1040,0.00,778837.50,'Receipt RV-00012',NULL,2),(3542,1492,13,1031,168560.00,0.00,'Received from Aisha Bello',NULL,1),(3543,1492,13,1038,0.00,168560.00,'Receipt RV-00013',NULL,2),(3544,1493,13,126,105000.00,0.00,'Received from Ibrahim Musa',NULL,1),(3545,1493,13,1039,0.00,105000.00,'Receipt RV-00014',NULL,2),(3546,1494,13,126,145125.00,0.00,'Received from Sahel Logistics Ltd (Staff Training)',NULL,1),(3547,1494,13,1043,0.00,145125.00,'Receipt RV-00015',NULL,2),(3548,1495,13,126,149156.25,0.00,'Received from Chiamaka Okafor',NULL,1),(3549,1495,13,1040,0.00,149156.25,'Receipt RV-00016',NULL,2),(3550,1496,13,126,225000.00,0.00,'Received from Chiamaka Okafor',NULL,1),(3551,1496,13,1040,0.00,225000.00,'Receipt RV-00017',NULL,2),(3552,1497,13,1031,635862.50,0.00,'Received from Maryam Sadiq',NULL,1),(3553,1497,13,1042,0.00,635862.50,'Receipt RV-00018',NULL,2),(3554,1498,13,1031,225750.00,0.00,'Received from Yusuf Abdullahi',NULL,1),(3555,1498,13,1041,0.00,225750.00,'Receipt RV-00019',NULL,2),(3556,1499,13,1045,314437.50,0.00,'Payment PV-00013',NULL,1),(3557,1499,13,126,0.00,299812.50,'Paid to Zaria Book Distributors',NULL,2),(3558,1499,13,271,0.00,14625.00,'WHT CON 5% on PV-00013',NULL,3),(3559,1500,13,1046,980400.00,0.00,'Payment PV-00014',NULL,1),(3560,1500,13,126,0.00,934800.00,'Paid to Pi Hub Electronics',NULL,2),(3561,1500,13,271,0.00,45600.00,'WHT CON 5% on PV-00014',NULL,3),(3562,1501,13,1033,2400000.00,0.00,'Bill EXP-43845 (PI-00014)',NULL,1),(3563,1501,13,1048,0.00,2400000.00,'Bill EXP-43845 (PI-00014)',NULL,2),(3564,1502,13,1048,2400000.00,0.00,'Payment PV-00015',NULL,1),(3565,1502,13,126,0.00,2160000.00,'Paid to Alhaji Sani Properties',NULL,2),(3566,1502,13,271,0.00,240000.00,'WHT RENT 10% on PV-00015',NULL,3),(3567,1503,13,1034,260000.00,0.00,NULL,NULL,1),(3568,1503,13,126,0.00,260000.00,NULL,NULL,2),(3569,1504,13,1035,140000.00,0.00,NULL,NULL,1),(3570,1504,13,1031,0.00,140000.00,NULL,NULL,2),(3571,1505,13,131,712500.00,0.00,'Bill INV-ZAR-35772 (PI-00015)',NULL,1),(3572,1505,13,128,53437.50,0.00,'VAT 7.5% on PI-00015',NULL,2),(3573,1505,13,1045,0.00,765937.50,'Bill INV-ZAR-35772 (PI-00015)',NULL,3),(3574,1506,13,131,2500000.00,0.00,'Bill INV-PI -58500 (PI-00016)',NULL,1),(3575,1506,13,128,187500.00,0.00,'VAT 7.5% on PI-00016',NULL,2),(3576,1506,13,1046,0.00,2687500.00,'Bill INV-PI -58500 (PI-00016)',NULL,3),(3577,1507,13,1040,673380.00,0.00,'Invoice SI-00025',NULL,1),(3578,1507,13,130,0.00,626400.00,'Sales SI-00025',NULL,2),(3579,1507,13,127,0.00,46980.00,'VAT 7.5% on SI-00025',NULL,3),(3580,1508,13,1040,630380.00,0.00,'Invoice SI-00026',NULL,1),(3581,1508,13,130,0.00,586400.00,'Sales SI-00026',NULL,2),(3582,1508,13,127,0.00,43980.00,'VAT 7.5% on SI-00026',NULL,3),(3583,1509,13,125,630380.00,0.00,'Cash sale SI-00026',NULL,1),(3584,1509,13,1040,0.00,630380.00,'Receipt RV-00020',NULL,2),(3585,1510,13,1040,601355.00,0.00,'Invoice SI-00027',NULL,1),(3586,1510,13,130,0.00,559400.00,'Sales SI-00027',NULL,2),(3587,1510,13,127,0.00,41955.00,'VAT 7.5% on SI-00027',NULL,3),(3588,1511,13,1038,503100.00,0.00,'Invoice SI-00028',NULL,1),(3589,1511,13,130,0.00,468000.00,'Sales SI-00028',NULL,2),(3590,1511,13,127,0.00,35100.00,'VAT 7.5% on SI-00028',NULL,3),(3591,1512,13,1039,300000.00,0.00,'Invoice SI-00029',NULL,1),(3592,1512,13,130,0.00,300000.00,'Sales SI-00029',NULL,2),(3593,1513,13,125,300000.00,0.00,'Cash sale SI-00029',NULL,1),(3594,1513,13,1039,0.00,300000.00,'Receipt RV-00021',NULL,2),(3595,1514,13,1042,155767.50,0.00,'Invoice SI-00030',NULL,1),(3596,1514,13,130,0.00,144900.00,'Sales SI-00030',NULL,2),(3597,1514,13,127,0.00,10867.50,'VAT 7.5% on SI-00030',NULL,3),(3598,1515,13,1041,760455.00,0.00,'Invoice SI-00031',NULL,1),(3599,1515,13,130,0.00,707400.00,'Sales SI-00031',NULL,2),(3600,1515,13,127,0.00,53055.00,'VAT 7.5% on SI-00031',NULL,3),(3601,1516,13,126,168560.00,0.00,'Received from Aisha Bello',NULL,1),(3602,1516,13,1038,0.00,168560.00,'Receipt RV-00022',NULL,2),(3603,1517,13,126,1564447.50,0.00,'Received from Ibrahim Musa',NULL,1),(3604,1517,13,1039,0.00,1564447.50,'Receipt RV-00023',NULL,2),(3605,1518,13,1031,74578.13,0.00,'Received from Chiamaka Okafor',NULL,1),(3606,1518,13,1040,0.00,74578.13,'Receipt RV-00024',NULL,2),(3607,1519,13,126,140000.00,0.00,'Received from Sahel Logistics Ltd (Staff Training)',NULL,1),(3608,1519,13,1043,0.00,140000.00,'Receipt RV-00025',NULL,2),(3609,1520,13,126,225000.00,0.00,'Received from Ibrahim Musa',NULL,1),(3610,1520,13,1039,0.00,225000.00,'Receipt RV-00026',NULL,2),(3611,1521,13,126,1241625.00,0.00,'Received from Northern Youth Skills Foundation',NULL,1),(3612,1521,13,1044,0.00,1241625.00,'Receipt RV-00027',NULL,2),(3613,1522,13,1031,336690.00,0.00,'Received from Chiamaka Okafor',NULL,1),(3614,1522,13,1040,0.00,336690.00,'Receipt RV-00028',NULL,2),(3615,1523,13,127,761947.50,0.00,'Output VAT to VR-00001',32,1),(3616,1523,13,128,0.00,761400.00,'Input VAT to VR-00001',32,2),(3617,1523,13,274,0.00,547.50,'VAT due for VR-00001',32,3),(3618,1524,13,274,547.50,0.00,'VAT paid, VR-00001',NULL,1),(3619,1524,13,126,0.00,547.50,'VAT to the tax office, VR-00001',NULL,2),(3620,1525,13,271,972600.00,0.00,'WHT remitted, TP-00002',NULL,1),(3621,1525,13,126,0.00,972600.00,'WHT to FIRS',NULL,2),(3622,1526,1,2,15000000.00,0.00,NULL,NULL,1),(3623,1526,1,1050,0.00,15000000.00,NULL,NULL,2),(3624,1527,1,2,7000000.00,0.00,NULL,NULL,1),(3625,1527,1,1,0.00,7000000.00,NULL,NULL,2),(3626,1528,13,126,10000000.00,0.00,NULL,NULL,1),(3627,1528,13,1051,0.00,10000000.00,NULL,NULL,2),(3628,1529,13,126,8000000.00,0.00,NULL,NULL,1),(3629,1529,13,129,0.00,8000000.00,NULL,NULL,2),(3630,1530,13,126,2500000.00,0.00,NULL,NULL,1),(3631,1530,13,125,0.00,2500000.00,NULL,NULL,2);
/*!40000 ALTER TABLE `np_voucher_line` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_warehouse`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_warehouse` (
  `warehouse_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(120) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`warehouse_id`),
  UNIQUE KEY `uq_np_warehouse_code` (`company_id`,`code`),
  UNIQUE KEY `uq_np_warehouse_name` (`company_id`,`name`),
  CONSTRAINT `fk_np_warehouse_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB AUTO_INCREMENT=122 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_warehouse` WRITE;
/*!40000 ALTER TABLE `np_warehouse` DISABLE KEYS */;
INSERT INTO `np_warehouse` VALUES (1,1,'MAIN','Main Location',NULL,1,'2026-10-17 13:45:14'),(10,1,'KANO-1','Kano Location','Kano',1,'2026-10-17 15:32:28'),(15,13,'MAIN','Main Location',NULL,1,'2026-10-18 08:05:51'),(102,1,'ABJ','Abuja Office Store',NULL,1,'2026-10-20 11:48:48'),(120,13,'BOOK','Bookshop',NULL,1,'2026-10-20 11:56:49'),(121,13,'LAB','Computer Lab Store',NULL,1,'2026-10-20 11:56:49');
/*!40000 ALTER TABLE `np_warehouse` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `np_wht_code`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `np_wht_code` (
  `wht_code_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `company_id` int(10) unsigned NOT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `rate` decimal(5,2) NOT NULL,
  `authority` varchar(60) NOT NULL DEFAULT 'FIRS',
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`wht_code_id`),
  UNIQUE KEY `uq_np_wht_code` (`company_id`,`code`),
  CONSTRAINT `fk_np_wht_company` FOREIGN KEY (`company_id`) REFERENCES `np_company` (`company_id`)
) ENGINE=InnoDB AUTO_INCREMENT=242 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `np_wht_code` WRITE;
/*!40000 ALTER TABLE `np_wht_code` DISABLE KEYS */;
INSERT INTO `np_wht_code` VALUES (1,13,'CON','Contracts & supplies',5.00,'FIRS','Contracts, supply of goods, construction',1,'2026-10-19 12:12:23'),(2,1,'CON','Contracts & supplies',5.00,'FIRS','Contracts, supply of goods, construction',1,'2026-10-19 12:12:23'),(3,13,'PROF','Professional & consultancy',10.00,'FIRS','Professional, consultancy, technical and management fees',1,'2026-10-19 12:12:23'),(4,1,'PROF','Professional & consultancy',10.00,'FIRS','Professional, consultancy, technical and management fees',1,'2026-10-19 12:12:23'),(5,13,'RENT','Rent & hire',10.00,'FIRS','Rent of property and hire of equipment',1,'2026-10-19 12:12:23'),(6,1,'RENT','Rent & hire',10.00,'FIRS','Rent of property and hire of equipment',1,'2026-10-19 12:12:23'),(7,13,'COMM','Commission',10.00,'FIRS','Commission and brokerage',1,'2026-10-19 12:12:23'),(8,1,'COMM','Commission',10.00,'FIRS','Commission and brokerage',1,'2026-10-19 12:12:23'),(9,13,'DIR','Directors\' fees',10.00,'FIRS','Fees paid to directors',1,'2026-10-19 12:12:23'),(10,1,'DIR','Directors\' fees',10.00,'FIRS','Fees paid to directors',1,'2026-10-19 12:12:23');
/*!40000 ALTER TABLE `np_wht_code` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `permission`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permission` (
  `permID` int(11) NOT NULL AUTO_INCREMENT,
  `category` varchar(100) NOT NULL DEFAULT 'General',
  `link` varchar(150) NOT NULL,
  `path` varchar(255) NOT NULL DEFAULT '#',
  `fonts` varchar(100) NOT NULL DEFAULT 'ti ti-circle',
  `permission_key` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `guard_name` varchar(50) NOT NULL DEFAULT 'web',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`permID`),
  UNIQUE KEY `permission_key_unique` (`permission_key`)
) ENGINE=InnoDB AUTO_INCREMENT=614 DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `permission` WRITE;
/*!40000 ALTER TABLE `permission` DISABLE KEYS */;
INSERT INTO `permission` VALUES (495,'Administration & Control','Create Role','administration/roles/createrole.php','solar:shield-user-linear','administration.create_role','Create, edit, and delete roles.','web',110,1,'2026-05-21 18:53:41','2026-10-17 15:01:01'),(496,'Administration & Control','Create Permission','administration/permissions/createpermission.php','solar:shield-user-linear','administration.create_permission','Create, edit, and delete permissions.','web',120,1,'2026-05-21 18:53:41','2026-10-17 15:01:01'),(497,'Administration & Control','Role Assignment','administration/role-assignment/roleassignment.php','solar:shield-user-linear','administration.role_assignment','Assign roles to staff.','web',130,1,'2026-05-21 18:53:41','2026-10-17 15:01:01'),(498,'Administration & Control','Delegated Permissions','administration/delegated-permissions/delegatepermission.php','solar:shield-user-linear','administration.delegate_permission','Grant temporary delegated permissions.','web',140,1,'2026-05-21 18:53:41','2026-10-17 15:01:01'),(500,'Administration & Control','Permission Audit Log','administration/audit/permissionauditlog.php','solar:shield-user-linear','permission.audit.log',NULL,'web',160,1,'2026-05-22 18:30:41','2026-10-17 15:01:01'),(502,'Administration & Control','Password Reset','administration/password/passwordreset.php','solar:shield-user-linear','password.reset',NULL,'web',170,1,'2026-06-19 19:26:06','2026-10-17 15:01:01'),(503,'Administration & Control','System Settings','administration/settings/settings.php','solar:shield-user-linear','settings',NULL,'web',180,1,'2026-06-21 07:54:57','2026-10-17 15:01:01'),(505,'Setup & Master Data','Company','accounting/company.php','solar:widget-5-linear','accounting.company','Create and manage companies (books).','web',1,1,'2026-10-16 12:04:44','2026-10-17 15:01:01'),(506,'Setup & Master Data','Chart of Accounts','accounting/chart_of_accounts.php','solar:widget-5-linear','accounting.chart','Account groups and ledgers.','web',2,1,'2026-10-16 12:04:44','2026-10-17 15:01:01'),(507,'Setup & Master Data','Customers','accounting/customers.php','solar:widget-5-linear','accounting.customers','Customers and their ledgers.','web',3,1,'2026-10-16 12:04:44','2026-10-17 15:01:01'),(508,'Sales & Receivables','Sales Invoice','accounting/sales_invoice.php','solar:hand-money-linear','accounting.sales_invoice','Raise and cancel sales invoices.','web',15,1,'2026-10-16 12:04:44','2026-10-18 21:04:22'),(509,'Finance & Accounting','Journal Vouchers','accounting/journal.php','solar:calculator-linear','accounting.journal','Post journal vouchers; day book.','web',41,1,'2026-10-16 12:04:44','2026-10-17 15:01:01'),(510,'Sales & Receivables','Customer Receipts','accounting/receipts.php','solar:hand-money-linear','accounting.receipts','Receive customer payments against invoices.','web',17,1,'2026-10-16 12:04:44','2026-10-19 09:31:26'),(511,'Finance & Accounting','Trial Balance','accounting/trial_balance.php','solar:calculator-linear','accounting.trial_balance','Trial balance as at any date.','web',43,1,'2026-10-16 12:04:44','2026-10-17 15:01:01'),(512,'User Manual','Getting Started','manual/getting_started.php','solar:book-2-linear','manual.getting_started','Signing in, the workspace and companies.','web',190,1,'2026-10-16 16:04:18','2026-10-17 13:39:10'),(513,'User Manual','Books & Sales Guide','manual/accounting.php','solar:book-2-linear','manual.accounting','Setup, sales, receipts, journals and the trial balance.','web',193,1,'2026-10-16 16:04:18','2026-10-17 15:02:31'),(514,'User Manual','Controls & Security','manual/controls.php','solar:book-2-linear','manual.controls','Reversals, closed periods, edit log, access, company password.','web',197,1,'2026-10-16 16:04:18','2026-10-17 20:26:08'),(515,'User Manual','Administration Guide','manual/administration.php','solar:book-2-linear','manual.administration','Roles, permissions, staff access and settings.','web',198,1,'2026-10-16 16:04:18','2026-10-17 20:26:08'),(516,'User Manual','Accounting Basics','manual/basics.php','solar:book-2-linear','manual.basics','Accounting ideas in plain words.','web',191,1,'2026-10-16 16:32:57','2026-10-17 13:39:10'),(517,'User Manual','First Weeks Walk-through','manual/walkthrough.php','solar:book-2-linear','manual.walkthrough','A worked example from company to buying stock and a balanced trial balance.','web',192,1,'2026-10-16 16:32:57','2026-10-17 15:07:06'),(518,'Setup & Master Data','Company · Create & alter companies','#','solar:widget-5-linear','company.profiles.manage','Create a company and change its settings and company password.','web',260,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(519,'Setup & Master Data','Company · Close or reopen a period','#','solar:widget-5-linear','company.periods.close','Change the \"books closed up to\" date.','web',261,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(520,'Setup & Master Data','Company · Who can open a company','#','solar:widget-5-linear','security.assignments.manage','Grant or remove staff on a company access list.','web',262,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(521,'Setup & Master Data','Chart of Accounts · Manage ledgers & groups','#','solar:widget-5-linear','finance.accounts.manage','Create, edit and deactivate ledgers and sub-groups.','web',263,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(522,'Setup & Master Data','Customers · Add & edit customers','#','solar:widget-5-linear','sales.customers.manage','Create and change customers and their opening balances.','web',264,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(523,'Sales & Receivables','Sales Invoice · Post invoices','#','solar:hand-money-linear','sales.invoices.post','Raise and post sales invoices, credit or cash.','web',265,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(524,'Sales & Receivables','Sales Invoice · Reverse invoices','#','solar:hand-money-linear','sales.invoices.reverse','Reverse a posted sales invoice.','web',266,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(525,'Finance & Accounting','Journal · Post journals','#','solar:calculator-linear','finance.journals.post','Post journal vouchers.','web',267,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(526,'Finance & Accounting','Journal · Reverse journals','#','solar:calculator-linear','finance.journals.reverse','Reverse a posted journal.','web',268,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(527,'Sales & Receivables','Customer Receipt · Post receipts','#','solar:hand-money-linear','sales.receipts.post','Record money received and allocate it to invoices.','web',269,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(528,'Sales & Receivables','Customer Receipt · Reverse receipts','#','solar:hand-money-linear','sales.receipts.reverse','Reverse a posted customer receipt.','web',270,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(529,'Finance & Accounting','Trial Balance · Print & export','#','solar:calculator-linear','finance.reports.export','Print the trial balance and download it as CSV.','web',271,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(530,'Setup & Master Data','Suppliers','procurement/suppliers.php','solar:widget-5-linear','procurement.suppliers.view','Suppliers and their ledgers.','web',4,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(531,'Procurement & Payables','Purchase Orders','procurement/purchase_orders.php','solar:cart-large-2-linear','procurement.purchase_orders.view','Raise, approve and track purchase orders.','web',21,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(532,'Procurement & Payables','Goods Receipts','procurement/goods_receipts.php','solar:cart-large-2-linear','procurement.receipts.view','Goods received notes (GRN) into a warehouse.','web',22,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(533,'Procurement & Payables','Purchase Invoices','procurement/purchase_invoices.php','solar:cart-large-2-linear','procurement.invoices.view','Supplier bills posted to the books.','web',23,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(534,'Procurement & Payables','Supplier Payments','procurement/supplier_payments.php','solar:cart-large-2-linear','procurement.payments.view','Pay suppliers; payables ageing.','web',24,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(535,'Setup & Master Data','Suppliers · Add & edit suppliers','#','solar:widget-5-linear','procurement.suppliers.manage','Create and change suppliers and their bank details.','web',280,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(536,'Procurement & Payables','Purchase Orders · Create, submit & cancel','#','solar:cart-large-2-linear','procurement.purchase_orders.create','Draft, edit, submit and cancel purchase orders.','web',281,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(537,'Procurement & Payables','Purchase Orders · Approve or reject','#','solar:cart-large-2-linear','procurement.purchase_orders.approve','Approve or reject submitted purchase orders (not your own).','web',282,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(538,'Procurement & Payables','Goods Receipts · Receive goods','#','solar:cart-large-2-linear','procurement.receipts.create','Record goods received into stock.','web',283,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(539,'Procurement & Payables','Goods Receipts · Reverse receipts','#','solar:cart-large-2-linear','procurement.receipts.reverse','Reverse an unbilled goods receipt.','web',284,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(540,'Procurement & Payables','Purchase Invoices · Post invoices','#','solar:cart-large-2-linear','procurement.invoices.post','Post supplier bills to the books.','web',285,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(541,'Procurement & Payables','Purchase Invoices · Reverse invoices','#','solar:cart-large-2-linear','procurement.invoices.reverse','Reverse a posted supplier bill.','web',286,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(542,'Procurement & Payables','Supplier Payments · Post payments','#','solar:cart-large-2-linear','procurement.payments.post','Record payments to suppliers.','web',287,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(543,'Procurement & Payables','Supplier Payments · Reverse payments','#','solar:cart-large-2-linear','procurement.payments.reverse','Reverse a posted supplier payment.','web',288,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(544,'Setup & Master Data','Stock Items','inventory/items.php','solar:widget-5-linear','inventory.items.view','Stock items, units and opening stock.','web',5,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(545,'Setup & Master Data','Warehouses','inventory/warehouses.php','solar:widget-5-linear','inventory.warehouses.view','Warehouses and stock locations.','web',7,1,'2026-10-17 13:39:10','2026-10-17 19:58:10'),(546,'Inventory & Warehousing','Stock Transfers','inventory/stock_transfers.php','solar:box-minimalistic-linear','inventory.transfers.view','Move stock between warehouses.','web',32,1,'2026-10-17 13:39:10','2026-10-17 20:23:26'),(547,'Inventory & Warehousing','Stock Adjustments','inventory/stock_adjustments.php','solar:box-minimalistic-linear','inventory.adjustments.view','Stock counts and variance adjustments.','web',33,1,'2026-10-17 13:39:10','2026-10-17 20:23:26'),(548,'Inventory & Warehousing','Stock Summary','inventory/stock_summary.php','solar:box-minimalistic-linear','inventory.valuation.view','Stock on hand, value and reorder alerts.','web',34,1,'2026-10-17 13:39:10','2026-10-17 20:23:26'),(549,'Setup & Master Data','Stock Items · Add & edit items','#','solar:widget-5-linear','inventory.items.manage','Create and change items, units and opening stock.','web',290,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(550,'Setup & Master Data','Warehouses · Add & edit warehouses','#','solar:widget-5-linear','inventory.warehouses.manage','Create and change warehouses.','web',291,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(551,'Inventory & Warehousing','Stock Transfers · Transfer stock','#','solar:box-minimalistic-linear','inventory.transfers.create','Move stock from one warehouse to another.','web',292,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(552,'Inventory & Warehousing','Stock Adjustments · Record counts','#','solar:box-minimalistic-linear','inventory.adjustments.create','Record a stock count for approval.','web',293,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(553,'Inventory & Warehousing','Stock Adjustments · Approve or reject','#','solar:box-minimalistic-linear','inventory.adjustments.approve','Approve or reject stock adjustments (not your own).','web',294,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(554,'Finance & Accounting','Bank Reconciliation','banking/bank_reconciliation.php','solar:calculator-linear','banking.reconciliation.view','Match the books to the bank statement.','web',42,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(555,'Finance & Accounting','Bank Reconciliation · Reconcile','#','solar:calculator-linear','banking.reconciliation.reconcile','Set or clear bank dates on entries.','web',295,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(556,'Finance & Accounting','Bank Reconciliation · Import statements','#','solar:calculator-linear','banking.statements.import','Import a bank statement file and match it.','web',296,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(557,'Administration & Control','Backups','data/backups.php','solar:shield-user-linear','data.backups.view','Backup history and status.','web',175,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(558,'Administration & Control','Backups · Create & manage backups','#','solar:shield-user-linear','data.backups.manage','Run a backup now, set automatic backups and delete old ones.','web',297,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(559,'Administration & Control','Backups · Download backups','#','solar:shield-user-linear','data.backups.export','Download a backup file (contains all NextPrime data).','web',298,1,'2026-10-17 13:39:10','2026-10-17 15:01:01'),(560,'User Manual','Buying & Stock Guide','manual/purchasing.php','solar:book-2-linear','manual.purchasing','Suppliers, purchase orders, goods receipts, bills, payments and stock.','web',194,1,'2026-10-17 15:02:31',NULL),(561,'User Manual','Banking & Backups Guide','manual/banking.php','solar:book-2-linear','manual.banking','Bank reconciliation, statement import and data backups.','web',195,1,'2026-10-17 15:02:31',NULL),(562,'Setup & Master Data','Price Lists','sales/price_lists.php','solar:widget-5-linear','sales.price_lists.view','Special prices per item for groups of customers.','web',6,1,'2026-10-17 19:58:10',NULL),(563,'Setup & Master Data','Tax Configuration','tax/tax_codes.php','solar:widget-5-linear','tax.codes.view','Tax codes and rates (VAT, zero-rated, exempt).','web',8,1,'2026-10-17 19:58:10',NULL),(564,'Setup & Master Data','Price Lists · Add & edit price lists','#','solar:widget-5-linear','sales.price_lists.manage','Create price lists and set their prices.','web',265,1,'2026-10-17 19:58:10',NULL),(565,'Setup & Master Data','Tax Configuration · Add & edit tax codes','#','solar:widget-5-linear','tax.codes.manage','Create and change tax codes and rates.','web',266,1,'2026-10-17 19:58:10',NULL),(566,'Sales & Receivables','Sales Invoice · Override a blocked credit limit','#','solar:hand-money-linear','sales.credit_limit.override','Post a credit invoice for a customer over a blocking credit limit (always logged).','web',267,1,'2026-10-17 19:58:10',NULL),(567,'Sales & Receivables','Customer Management','accounting/customers.php','solar:hand-money-linear','sales.customers.view','Customers, their credit limits, price lists and balances.','web',11,1,'2026-10-17 20:07:11',NULL),(568,'Sales & Receivables','Quotations','sales/quotations.php','solar:hand-money-linear','sales.quotations.view','Price offers to customers, converted to orders.','web',12,1,'2026-10-17 20:07:11',NULL),(569,'Sales & Receivables','Sales Orders','sales/sales_orders.php','solar:hand-money-linear','sales.orders.view','Confirmed customer orders, approval and invoicing.','web',13,1,'2026-10-17 20:07:11',NULL),(570,'Sales & Receivables','Quotations · Create, send & convert','#','solar:hand-money-linear','sales.quotations.create','Draft, send, convert, decline and cancel quotations.','web',268,1,'2026-10-17 20:07:11',NULL),(571,'Sales & Receivables','Sales Orders · Create, submit & cancel','#','solar:hand-money-linear','sales.orders.create','Draft, submit and cancel sales orders.','web',269,1,'2026-10-17 20:07:11',NULL),(572,'Sales & Receivables','Sales Orders · Approve or reject','#','solar:hand-money-linear','sales.orders.approve','Approve or reject submitted sales orders (not your own).','web',270,1,'2026-10-17 20:07:11',NULL),(573,'Setup & Master Data','Master Data Reports','reports/master.php','solar:widget-5-linear','reports.master.view','Customer, supplier, item price and tax code lists.','web',9,1,'2026-10-17 20:22:54',NULL),(574,'Sales & Receivables','Sales Reports','reports/sales.php','solar:hand-money-linear','reports.sales.view','Invoice register, sales by customer and item, receivables ageing, customer ledger, quotations.','web',19,1,'2026-10-17 20:22:54',NULL),(575,'Procurement & Payables','Payables Reports','reports/purchases.php','solar:cart-large-2-linear','reports.purchases.view','Purchase register, purchases by supplier, goods received, payables ageing, open orders.','web',29,1,'2026-10-17 20:22:54',NULL),(576,'Inventory & Warehousing','Stock Reports','reports/stock.php','solar:box-minimalistic-linear','reports.stock.view','Stock movement, stock by warehouse, reorder, slow-moving, item movements.','web',39,1,'2026-10-17 20:22:54',NULL),(577,'Finance & Accounting','Financial Reports','reports/finance.php','solar:calculator-linear','reports.finance.view','Profit & Loss, Balance Sheet, general ledger, VAT summary, cash & bank book.','web',49,1,'2026-10-17 20:22:54',NULL),(578,'Administration & Control','Control Reports','reports/admin.php','solar:shield-user-linear','reports.admin.view','Activity log, users & roles, approvals.','web',185,1,'2026-10-17 20:22:54',NULL),(579,'Inventory & Warehousing','Stock Items','inventory/items.php','solar:box-minimalistic-linear','inventory.items.list','Stock items, units, opening stock and adding many items at once.','web',30,1,'2026-10-17 20:23:26',NULL),(580,'Inventory & Warehousing','Warehouses','inventory/warehouses.php','solar:box-minimalistic-linear','inventory.warehouses.list','Warehouses and what each holds.','web',31,1,'2026-10-17 20:23:26',NULL),(581,'User Manual','Reports & Analytics Guide','manual/reports.php','solar:book-2-linear','manual.reports','Every report, the Business Dashboard, the Analysis pivot and the Report Centre.','web',196,1,'2026-10-17 20:26:08','2026-10-19 12:40:50'),(582,'Sales & Receivables','Delivery Notes','sales/deliveries.php','solar:hand-money-linear','sales.deliveries.view','Goods delivered against sales orders, pick lists.','web',14,1,'2026-10-18 21:04:22',NULL),(583,'Sales & Receivables','Delivery Notes · Deliver goods','#','solar:hand-money-linear','sales.deliveries.create','Post delivery notes (stock leaves the warehouse).','web',271,1,'2026-10-18 21:04:22',NULL),(584,'Sales & Receivables','Delivery Notes · Reverse deliveries','#','solar:hand-money-linear','sales.deliveries.reverse','Reverse a delivery note that has not been invoiced.','web',272,1,'2026-10-18 21:04:22',NULL),(585,'Sales & Receivables','Credit Notes','sales/credit_notes.php','solar:hand-money-linear','sales.credit_notes.view','Sales returns and credits against invoices, refunds.','web',16,1,'2026-10-19 09:31:26',NULL),(586,'Sales & Receivables','Credit Notes · Post credit notes & refunds','#','solar:hand-money-linear','sales.credit_notes.post','Raise credit notes (returns, allowances) and refund customers.','web',273,1,'2026-10-19 09:31:26',NULL),(587,'Sales & Receivables','Credit Notes · Reverse credit notes','#','solar:hand-money-linear','sales.credit_notes.reverse','Reverse a posted credit note or refund.','web',274,1,'2026-10-19 09:31:26',NULL),(588,'Procurement & Payables','Purchase Requisitions','procurement/requisitions.php','solar:cart-large-2-linear','procurement.requisitions.view','Requests for goods, approval, and conversion to purchase orders.','web',20,1,'2026-10-19 09:48:00',NULL),(589,'Procurement & Payables','Purchase Requisitions · Request goods','#','solar:cart-large-2-linear','procurement.requisitions.create','Raise, submit and cancel requisitions.','web',275,1,'2026-10-19 09:48:00',NULL),(590,'Procurement & Payables','Purchase Requisitions · Approve or reject','#','solar:cart-large-2-linear','procurement.requisitions.approve','Approve or reject requisitions (not your own).','web',276,1,'2026-10-19 09:48:00',NULL),(591,'Inventory & Warehousing','Batches & Serials','inventory/lots.php','solar:barcode-linear','inventory.lots.view','Batch and serial numbers in stock, expiry dates and the history of each number.','web',35,1,'2026-10-19 10:51:18',NULL),(592,'Tax & Compliance','Tax Codes','tax/tax_codes.php','solar:bill-list-linear','tax.codes.list','Tax codes and rates used on invoices and bills.','web',50,1,'2026-10-19 12:12:23',NULL),(593,'Tax & Compliance','VAT Returns','tax/vat_returns.php','solar:bill-list-linear','tax.returns.view','Output VAT less input VAT per period, filing and paying the tax office.','web',51,1,'2026-10-19 12:12:23',NULL),(594,'Tax & Compliance','Withholding Tax','tax/withholding.php','solar:bill-list-linear','tax.wht.view','WHT deducted from supplier payments, credit notes and remittance.','web',52,1,'2026-10-19 12:12:23',NULL),(595,'Tax & Compliance','Tax Reports','reports/tax.php','solar:bill-list-linear','reports.tax.view','VAT summary, sales and purchase tax registers, WHT schedule, missing tax IDs.','web',59,1,'2026-10-19 12:12:23',NULL),(596,'Tax & Compliance','VAT Returns ┬À File and reverse returns','#','solar:bill-list-linear','tax.returns.file','Prepare, file and reverse VAT returns.','web',300,1,'2026-10-19 12:12:23',NULL),(597,'Tax & Compliance','Tax payments ┬À Pay VAT and remit WHT','#','solar:bill-list-linear','tax.payments.post','Pay VAT to the tax office and remit withholding tax.','web',301,1,'2026-10-19 12:12:23',NULL),(598,'Tax & Compliance','Withholding Tax ┬À Edit WHT rates','#','solar:bill-list-linear','tax.wht.manage','Add and edit withholding tax classes and rates.','web',302,1,'2026-10-19 12:12:23',NULL),(599,'User Manual','Tax Guide','manual/tax.php','solar:book-2-linear','manual.tax','VAT returns, withholding tax and the tax reports.','web',196,1,'2026-10-19 12:12:23',NULL),(600,'Reports & Analytics','Business Dashboard','analytics/dashboard.php','solar:chart-2-linear','analytics.dashboard.view','Sales, margin, cash, receivables, payables, stock and tax at a glance, compared with an earlier period.','web',60,1,'2026-10-19 12:40:50',NULL),(601,'Reports & Analytics','Sales & Purchase Analysis','analytics/analysis.php','solar:chart-2-linear','analytics.analysis.view','Pivot sales or purchases by customer, item, category, month and more; drill into the documents.','web',61,1,'2026-10-19 12:40:50',NULL),(602,'Reports & Analytics','Report Centre','analytics/report_centre.php','solar:chart-2-linear','analytics.reports.view','Every report of every module in one searchable place, with favourites.','web',62,1,'2026-10-19 12:40:50',NULL),(603,'Administration & Control','Approvals Inbox','control/approvals.php','solar:shield-user-linear','control.approvals.view','Everything waiting for your approval in one place, with the approval limits.','web',104,1,'2026-10-20 09:27:40',NULL),(604,'Administration & Control','Notifications','control/notifications.php','solar:shield-user-linear','control.notifications.view','Your notifications: approvals, decisions and daily reminders.','web',105,1,'2026-10-20 09:27:40',NULL),(605,'Administration & Control','Smart Insights','control/insights.php','solar:shield-user-linear','control.insights.view','Automatic checks for unusual entries, risks and opportunities, with an optional AI summary.','web',106,1,'2026-10-20 09:27:40',NULL),(606,'Administration & Control','Data Import & Export','data/import_export.php','solar:shield-user-linear','data.transfer.view','Bring customers, suppliers, ledgers and items in from Excel; take any list out.','web',174,1,'2026-10-20 09:27:40',NULL),(607,'Administration & Control','Data Import & Export ┬À Import data','#','solar:shield-user-linear','data.import.run','Import customers, suppliers, ledgers and stock items.','web',303,1,'2026-10-20 09:27:40',NULL),(608,'Administration & Control','Data Import & Export ┬À Export data','#','solar:shield-user-linear','data.export.run','Download lists and documents as CSV or a ZIP of everything.','web',304,1,'2026-10-20 09:27:40',NULL),(609,'Administration & Control','Approvals Inbox ┬À Set approval limits','#','solar:shield-user-linear','control.approvals.settings','Change the automatic approval limits.','web',305,1,'2026-10-20 09:27:40',NULL),(610,'Administration & Control','Email Outbox','control/outbox.php','solar:shield-user-linear','control.mail.view','Every email sent: invoices, statements, reminders and staff notices; payment reminders; email settings.','web',107,1,'2026-10-20 09:50:47',NULL),(611,'Administration & Control','Email ┬À Send to customers','#','solar:shield-user-linear','control.mail.send','Email invoices, statements and payment reminders to customers.','web',306,1,'2026-10-20 09:50:47',NULL),(612,'Administration & Control','Email ┬À Reminder settings and test','#','solar:shield-user-linear','control.mail.settings','Automatic payment reminders, sending a test email, retrying failed emails.','web',307,1,'2026-10-20 09:50:47',NULL),(613,'Administration & Control','AI & Automation','control/automation.php','solar:shield-user-linear','control.automation.view','Everything NextPrime does by itself or with AI: status, last run, where to change it.','web',103,1,'2026-10-20 10:19:51',NULL);
/*!40000 ALTER TABLE `permission` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `permission_audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permission_audit_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `actor_userID` varchar(62) DEFAULT NULL,
  `target_userID` varchar(62) DEFAULT NULL,
  `roleID` int(11) DEFAULT NULL,
  `permID` int(11) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `audit_actor` (`actor_userID`),
  KEY `audit_target` (`target_userID`),
  KEY `audit_permission` (`permID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `permission_audit_log` WRITE;
/*!40000 ALTER TABLE `permission_audit_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `permission_audit_log` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `role`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role` (
  `roleID` int(11) NOT NULL AUTO_INCREMENT,
  `roleName` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `guard_name` varchar(50) NOT NULL DEFAULT 'web',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`roleID`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `role` WRITE;
/*!40000 ALTER TABLE `role` DISABLE KEYS */;
INSERT INTO `role` VALUES (1,'admin',NULL,'web','2026-05-21 14:55:42',NULL),(2,'Cashier',NULL,'web','2026-05-21 14:55:42',NULL),(3,'Store Keeper',NULL,'web','2026-05-21 14:55:42',NULL),(4,'Manager',NULL,'web','2026-05-21 14:55:42',NULL),(5,'superadmin',NULL,'web','2026-05-21 14:55:42',NULL);
/*!40000 ALTER TABLE `role` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `roleperm`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roleperm` (
  `roleID` int(11) NOT NULL,
  `permID` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`roleID`,`permID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `roleperm` WRITE;
/*!40000 ALTER TABLE `roleperm` DISABLE KEYS */;
INSERT INTO `roleperm` VALUES (1,495,'2026-07-02 09:30:46'),(1,496,'2026-07-02 09:30:46'),(1,497,'2026-07-02 09:30:46'),(1,498,'2026-07-02 09:30:46'),(1,500,'2026-07-02 09:30:46'),(1,502,'2026-07-02 09:30:46'),(1,503,'2026-07-02 09:30:46'),(1,505,'2026-10-16 12:04:44'),(1,506,'2026-10-16 12:04:44'),(1,507,'2026-10-16 12:04:44'),(1,508,'2026-10-16 12:04:44'),(1,509,'2026-10-16 12:04:44'),(1,510,'2026-10-16 12:04:44'),(1,511,'2026-10-16 12:04:44'),(1,512,'2026-10-16 16:04:18'),(1,513,'2026-10-16 16:04:18'),(1,514,'2026-10-16 16:04:18'),(1,515,'2026-10-16 16:04:18'),(1,516,'2026-10-16 16:32:57'),(1,517,'2026-10-16 16:32:57'),(1,518,'2026-10-17 13:39:10'),(1,519,'2026-10-17 13:39:10'),(1,520,'2026-10-17 13:39:10'),(1,521,'2026-10-17 13:39:10'),(1,522,'2026-10-17 13:39:10'),(1,523,'2026-10-17 13:39:10'),(1,524,'2026-10-17 13:39:10'),(1,525,'2026-10-17 13:39:10'),(1,526,'2026-10-17 13:39:10'),(1,527,'2026-10-17 13:39:10'),(1,528,'2026-10-17 13:39:10'),(1,529,'2026-10-17 13:39:10'),(1,530,'2026-10-17 13:39:10'),(1,531,'2026-10-17 13:39:10'),(1,532,'2026-10-17 13:39:10'),(1,533,'2026-10-17 13:39:10'),(1,534,'2026-10-17 13:39:10'),(1,535,'2026-10-17 13:39:10'),(1,536,'2026-10-17 13:39:10'),(1,537,'2026-10-17 13:39:10'),(1,538,'2026-10-17 13:39:10'),(1,539,'2026-10-17 13:39:10'),(1,540,'2026-10-17 13:39:10'),(1,541,'2026-10-17 13:39:10'),(1,542,'2026-10-17 13:39:10'),(1,543,'2026-10-17 13:39:10'),(1,544,'2026-10-17 13:39:10'),(1,545,'2026-10-17 13:39:10'),(1,546,'2026-10-17 13:39:10'),(1,547,'2026-10-17 13:39:10'),(1,548,'2026-10-17 13:39:10'),(1,549,'2026-10-17 13:39:10'),(1,550,'2026-10-17 13:39:10'),(1,551,'2026-10-17 13:39:10'),(1,552,'2026-10-17 13:39:10'),(1,553,'2026-10-17 13:39:10'),(1,554,'2026-10-17 13:39:10'),(1,555,'2026-10-17 13:39:10'),(1,556,'2026-10-17 13:39:10'),(1,557,'2026-10-17 13:39:10'),(1,558,'2026-10-17 13:39:10'),(1,559,'2026-10-17 13:39:10'),(1,560,'2026-10-17 15:02:31'),(1,561,'2026-10-17 15:02:31'),(1,562,'2026-10-17 19:58:10'),(1,563,'2026-10-17 19:58:10'),(1,564,'2026-10-17 19:58:10'),(1,565,'2026-10-17 19:58:10'),(1,566,'2026-10-17 19:58:10'),(1,567,'2026-10-17 20:07:11'),(1,568,'2026-10-17 20:07:11'),(1,569,'2026-10-17 20:07:11'),(1,570,'2026-10-17 20:07:11'),(1,571,'2026-10-17 20:07:11'),(1,572,'2026-10-17 20:07:11'),(1,573,'2026-10-17 20:22:54'),(1,574,'2026-10-17 20:22:54'),(1,575,'2026-10-17 20:22:54'),(1,576,'2026-10-17 20:22:54'),(1,577,'2026-10-17 20:22:54'),(1,578,'2026-10-17 20:22:54'),(1,579,'2026-10-17 20:23:26'),(1,580,'2026-10-17 20:23:26'),(1,581,'2026-10-17 20:26:08'),(1,582,'2026-10-18 21:04:22'),(1,583,'2026-10-18 21:04:22'),(1,584,'2026-10-18 21:04:22'),(1,585,'2026-10-19 09:31:26'),(1,586,'2026-10-19 09:31:26'),(1,587,'2026-10-19 09:31:26'),(1,588,'2026-10-19 09:48:00'),(1,589,'2026-10-19 09:48:00'),(1,590,'2026-10-19 09:48:00'),(1,591,'2026-10-19 10:51:18'),(1,592,'2026-10-19 12:12:23'),(1,593,'2026-10-19 12:12:23'),(1,594,'2026-10-19 12:12:23'),(1,595,'2026-10-19 12:12:23'),(1,596,'2026-10-19 12:12:23'),(1,597,'2026-10-19 12:12:23'),(1,598,'2026-10-19 12:12:23'),(1,599,'2026-10-19 12:12:23'),(1,600,'2026-10-19 12:40:50'),(1,601,'2026-10-19 12:40:50'),(1,602,'2026-10-19 12:40:50'),(1,603,'2026-10-20 09:27:40'),(1,604,'2026-10-20 09:27:40'),(1,605,'2026-10-20 09:27:40'),(1,606,'2026-10-20 09:27:40'),(1,607,'2026-10-20 09:27:40'),(1,608,'2026-10-20 09:27:40'),(1,609,'2026-10-20 09:27:40'),(1,610,'2026-10-20 09:50:47'),(1,611,'2026-10-20 09:50:47'),(1,612,'2026-10-20 09:50:47'),(1,613,'2026-10-20 10:19:51'),(2,502,'2026-06-20 15:44:57'),(2,508,'2026-12-31 14:13:17'),(2,510,'2026-12-31 14:13:17'),(2,512,'2026-10-16 16:04:18'),(2,513,'2026-10-16 16:04:18'),(2,514,'2026-10-16 16:04:18'),(2,515,'2026-10-16 16:04:18'),(2,516,'2026-10-16 16:32:57'),(2,517,'2026-10-16 16:32:57'),(2,523,'2026-12-31 14:13:17'),(2,527,'2026-12-31 14:13:17'),(2,560,'2026-10-17 15:02:31'),(2,561,'2026-10-17 15:02:31'),(2,566,'2026-12-31 14:13:17'),(2,567,'2026-12-31 14:13:17'),(2,568,'2026-12-31 14:13:17'),(2,570,'2026-12-31 14:13:17'),(2,574,'2026-12-31 14:13:17'),(2,581,'2026-10-17 20:26:08'),(2,599,'2026-10-19 12:12:23'),(2,604,'2026-10-20 09:27:40'),(3,512,'2026-10-16 16:04:18'),(3,513,'2026-10-16 16:04:18'),(3,514,'2026-10-16 16:04:18'),(3,515,'2026-10-16 16:04:18'),(3,516,'2026-10-16 16:32:57'),(3,517,'2026-10-16 16:32:57'),(3,532,'2026-12-31 14:13:17'),(3,538,'2026-12-31 14:13:17'),(3,546,'2026-12-31 14:13:17'),(3,547,'2026-12-31 14:13:17'),(3,548,'2026-12-31 14:13:17'),(3,551,'2026-12-31 14:13:17'),(3,552,'2026-12-31 14:13:17'),(3,553,'2026-12-31 14:13:17'),(3,560,'2026-10-17 15:02:31'),(3,561,'2026-10-17 15:02:31'),(3,576,'2026-12-31 14:13:17'),(3,579,'2026-12-31 14:13:17'),(3,580,'2026-12-31 14:13:17'),(3,581,'2026-10-17 20:26:08'),(3,591,'2026-12-31 14:13:17'),(3,599,'2026-10-19 12:12:23'),(3,604,'2026-10-20 09:27:40'),(4,508,'2026-12-31 14:13:17'),(4,509,'2026-12-31 14:13:17'),(4,510,'2026-12-31 14:13:17'),(4,511,'2026-12-31 14:13:17'),(4,512,'2026-10-16 16:04:18'),(4,513,'2026-10-16 16:04:18'),(4,514,'2026-10-16 16:04:18'),(4,515,'2026-10-16 16:04:18'),(4,516,'2026-10-16 16:32:57'),(4,517,'2026-10-16 16:32:57'),(4,523,'2026-12-31 14:13:17'),(4,524,'2026-12-31 14:13:17'),(4,525,'2026-12-31 14:13:17'),(4,526,'2026-12-31 14:13:17'),(4,527,'2026-12-31 14:13:17'),(4,528,'2026-12-31 14:13:17'),(4,529,'2026-12-31 14:13:17'),(4,531,'2026-12-31 14:13:17'),(4,532,'2026-12-31 14:13:17'),(4,533,'2026-12-31 14:13:17'),(4,534,'2026-12-31 14:13:17'),(4,536,'2026-12-31 14:13:17'),(4,537,'2026-12-31 14:13:17'),(4,538,'2026-12-31 14:13:17'),(4,539,'2026-12-31 14:13:17'),(4,540,'2026-12-31 14:13:17'),(4,541,'2026-12-31 14:13:17'),(4,542,'2026-12-31 14:13:17'),(4,543,'2026-12-31 14:13:17'),(4,546,'2026-12-31 14:13:17'),(4,547,'2026-12-31 14:13:17'),(4,548,'2026-12-31 14:13:17'),(4,551,'2026-12-31 14:13:17'),(4,552,'2026-12-31 14:13:17'),(4,553,'2026-12-31 14:13:17'),(4,554,'2026-12-31 14:13:17'),(4,555,'2026-12-31 14:13:17'),(4,556,'2026-12-31 14:13:17'),(4,560,'2026-10-17 15:02:31'),(4,561,'2026-10-17 15:02:31'),(4,566,'2026-12-31 14:13:17'),(4,567,'2026-12-31 14:13:17'),(4,568,'2026-12-31 14:13:17'),(4,569,'2026-12-31 14:13:17'),(4,570,'2026-12-31 14:13:17'),(4,571,'2026-12-31 14:13:17'),(4,572,'2026-12-31 14:13:17'),(4,574,'2026-12-31 14:13:17'),(4,575,'2026-12-31 14:13:17'),(4,576,'2026-12-31 14:13:17'),(4,577,'2026-12-31 14:13:17'),(4,579,'2026-12-31 14:13:17'),(4,580,'2026-12-31 14:13:17'),(4,581,'2026-10-17 20:26:08'),(4,582,'2026-12-31 14:13:17'),(4,583,'2026-12-31 14:13:17'),(4,584,'2026-12-31 14:13:17'),(4,585,'2026-12-31 14:13:17'),(4,586,'2026-12-31 14:13:17'),(4,587,'2026-12-31 14:13:17'),(4,588,'2026-12-31 14:13:17'),(4,589,'2026-12-31 14:13:17'),(4,590,'2026-12-31 14:13:17'),(4,591,'2026-12-31 14:13:17'),(4,592,'2026-12-31 14:13:17'),(4,593,'2026-12-31 14:13:17'),(4,594,'2026-12-31 14:13:17'),(4,595,'2026-12-31 14:13:17'),(4,596,'2026-12-31 14:13:17'),(4,597,'2026-12-31 14:13:17'),(4,598,'2026-12-31 14:13:17'),(4,599,'2026-10-19 12:12:23'),(4,600,'2026-12-31 14:13:17'),(4,601,'2026-12-31 14:13:17'),(4,602,'2026-12-31 14:13:17'),(4,604,'2026-10-20 09:27:40'),(5,495,'2026-06-27 16:01:29'),(5,496,'2026-06-27 16:01:29'),(5,497,'2026-06-27 16:01:29'),(5,498,'2026-06-27 16:01:29'),(5,500,'2026-06-27 16:01:29'),(5,502,'2026-06-27 16:01:29'),(5,503,'2026-12-31 14:13:17'),(5,505,'2026-12-31 14:13:17'),(5,506,'2026-12-31 14:13:17'),(5,507,'2026-12-31 14:13:17'),(5,508,'2026-12-31 14:13:17'),(5,509,'2026-12-31 14:13:17'),(5,510,'2026-12-31 14:13:17'),(5,511,'2026-12-31 14:13:17'),(5,512,'2026-10-16 16:04:18'),(5,513,'2026-10-16 16:04:18'),(5,514,'2026-10-16 16:04:18'),(5,515,'2026-10-16 16:04:18'),(5,516,'2026-10-16 16:32:57'),(5,517,'2026-10-16 16:32:57'),(5,518,'2026-12-31 14:13:17'),(5,519,'2026-12-31 14:13:17'),(5,520,'2026-12-31 14:13:17'),(5,521,'2026-12-31 14:13:17'),(5,522,'2026-12-31 14:13:17'),(5,523,'2026-12-31 14:13:17'),(5,524,'2026-12-31 14:13:17'),(5,525,'2026-12-31 14:13:17'),(5,526,'2026-12-31 14:13:17'),(5,527,'2026-12-31 14:13:17'),(5,528,'2026-12-31 14:13:17'),(5,529,'2026-12-31 14:13:17'),(5,530,'2026-12-31 14:13:17'),(5,531,'2026-12-31 14:13:17'),(5,532,'2026-12-31 14:13:17'),(5,533,'2026-12-31 14:13:17'),(5,534,'2026-12-31 14:13:17'),(5,535,'2026-12-31 14:13:17'),(5,536,'2026-12-31 14:13:17'),(5,537,'2026-12-31 14:13:17'),(5,538,'2026-12-31 14:13:17'),(5,539,'2026-12-31 14:13:17'),(5,540,'2026-12-31 14:13:17'),(5,541,'2026-12-31 14:13:17'),(5,542,'2026-12-31 14:13:17'),(5,543,'2026-12-31 14:13:17'),(5,544,'2026-12-31 14:13:17'),(5,545,'2026-12-31 14:13:17'),(5,546,'2026-12-31 14:13:17'),(5,547,'2026-12-31 14:13:17'),(5,548,'2026-12-31 14:13:17'),(5,549,'2026-12-31 14:13:17'),(5,550,'2026-12-31 14:13:17'),(5,551,'2026-12-31 14:13:17'),(5,552,'2026-12-31 14:13:17'),(5,553,'2026-12-31 14:13:17'),(5,554,'2026-12-31 14:13:17'),(5,555,'2026-12-31 14:13:17'),(5,556,'2026-12-31 14:13:17'),(5,557,'2026-12-31 14:13:17'),(5,558,'2026-12-31 14:13:17'),(5,559,'2026-12-31 14:13:17'),(5,560,'2026-10-17 15:02:31'),(5,561,'2026-10-17 15:02:31'),(5,562,'2026-12-31 14:13:17'),(5,563,'2026-12-31 14:13:17'),(5,564,'2026-12-31 14:13:17'),(5,565,'2026-12-31 14:13:17'),(5,566,'2026-12-31 14:13:17'),(5,567,'2026-12-31 14:13:17'),(5,568,'2026-12-31 14:13:17'),(5,569,'2026-12-31 14:13:17'),(5,570,'2026-12-31 14:13:17'),(5,571,'2026-12-31 14:13:17'),(5,572,'2026-12-31 14:13:17'),(5,573,'2026-12-31 14:13:17'),(5,574,'2026-12-31 14:13:17'),(5,575,'2026-12-31 14:13:17'),(5,576,'2026-12-31 14:13:17'),(5,577,'2026-12-31 14:13:17'),(5,578,'2026-12-31 14:13:17'),(5,579,'2026-12-31 14:13:17'),(5,580,'2026-12-31 14:13:17'),(5,581,'2026-10-17 20:26:08'),(5,582,'2026-12-31 14:13:17'),(5,583,'2026-12-31 14:13:17'),(5,584,'2026-12-31 14:13:17'),(5,585,'2026-12-31 14:13:17'),(5,586,'2026-12-31 14:13:17'),(5,587,'2026-12-31 14:13:17'),(5,588,'2026-12-31 14:13:17'),(5,589,'2026-12-31 14:13:17'),(5,590,'2026-12-31 14:13:17'),(5,591,'2026-12-31 14:13:17'),(5,592,'2026-12-31 14:13:17'),(5,593,'2026-12-31 14:13:17'),(5,594,'2026-12-31 14:13:17'),(5,595,'2026-12-31 14:13:17'),(5,596,'2026-12-31 14:13:17'),(5,597,'2026-12-31 14:13:17'),(5,598,'2026-12-31 14:13:17'),(5,599,'2026-10-19 12:12:23'),(5,600,'2026-12-31 14:13:17'),(5,601,'2026-12-31 14:13:17'),(5,602,'2026-12-31 14:13:17'),(5,603,'2026-12-31 14:13:17'),(5,604,'2026-10-20 09:27:40'),(5,605,'2026-12-31 14:13:17'),(5,606,'2026-12-31 14:13:17'),(5,607,'2026-12-31 14:13:17'),(5,608,'2026-12-31 14:13:17'),(5,609,'2026-12-31 14:13:17'),(5,610,'2026-12-31 14:13:17'),(5,611,'2026-12-31 14:13:17'),(5,612,'2026-12-31 14:13:17'),(5,613,'2026-12-31 14:13:17');
/*!40000 ALTER TABLE `roleperm` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(150) NOT NULL,
  `setting_value` longtext DEFAULT NULL,
  `setting_group` varchar(100) NOT NULL DEFAULT 'general',
  `is_secret` tinyint(4) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=76 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `settings` WRITE;
/*!40000 ALTER TABLE `settings` DISABLE KEYS */;
INSERT INTO `settings` VALUES (21,'scheduler.enabled','1','scheduler',0,'2026-06-21 08:49:14','2026-06-21 08:49:14'),(22,'scheduler.timezone','Africa/Lagos','scheduler',0,'2026-06-21 08:49:14','2026-06-21 08:49:14'),(23,'scheduler.reports_enabled','1','scheduler',0,'2026-06-21 08:49:14','2026-06-21 08:49:14'),(24,'scheduler.notifications_enabled','1','scheduler',0,'2026-06-21 08:49:14','2026-06-21 08:49:14'),(25,'scheduler.cleanup_enabled','1','scheduler',0,'2026-06-21 08:49:14','2026-06-21 08:49:14'),(26,'scheduler.retry_attempts','2','scheduler',0,'2026-06-21 08:49:14','2026-06-21 08:49:14'),(27,'scheduler.retry_delay_minutes','1','scheduler',0,'2026-06-21 08:49:14','2026-06-21 08:49:14'),(37,'backups.auto_enabled','0','backups',0,'2026-10-17 13:43:02','2026-12-31 14:13:02'),(38,'backups.keep_automatic','14','backups',0,'2026-10-17 13:43:02',NULL),(71,'company.name','Savanna Technologies','company',0,'2026-12-31 14:07:29',NULL),(72,'company.tagline','Limited','company',0,'2026-12-31 14:07:29',NULL),(73,'company.head_office','1 Example Road, Abuja','company',0,'2026-12-31 14:07:29',NULL),(74,'company.phone','0800 000 0001','company',0,'2026-12-31 14:07:29',NULL),(75,'company.email','info@savanna-tech.example','company',0,'2026-12-31 14:07:29',NULL);
/*!40000 ALTER TABLE `settings` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `staff`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff` (
  `staffID` varchar(62) NOT NULL,
  `staffname` varchar(45) DEFAULT NULL,
  `rank` varchar(62) NOT NULL,
  `phone` varchar(45) DEFAULT NULL,
  `address` varchar(128) DEFAULT NULL,
  `sex` varchar(32) NOT NULL,
  `branchID` varchar(45) NOT NULL,
  `createdby` varchar(45) DEFAULT NULL,
  `date` varchar(45) DEFAULT NULL,
  `passcode` varchar(252) NOT NULL,
  `username` varchar(32) NOT NULL,
  `status` varchar(10) NOT NULL,
  PRIMARY KEY (`staffID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `staff` WRITE;
/*!40000 ALTER TABLE `staff` DISABLE KEYS */;
INSERT INTO `staff` VALUES ('S01','Amina Yusuf','1','0800 000 0011','Abuja','Male','B01','admin','14-02-2018','$argon2id$v=19$m=65536,t=4,p=1$Mmp2T0FkYTJJWWJGdHNiRA$ewqXvaS8ApKYhblcr7n0oWPw5cVQ8N3JbmC2ogtDEQw','admin','ACTIVE'),('S011','Demo Owner','1','0800 000 0012','Abuja','Male','B01','admin','05-02-2022','$argon2id$v=19$m=65536,t=4,p=1$Mmp2T0FkYTJJWWJGdHNiRA$ewqXvaS8ApKYhblcr7n0oWPw5cVQ8N3JbmC2ogtDEQw','superadmin','ACTIVE'),('S02','Grace Danjuma','2','0800 000 0013','Abuja','Female','B01','admin','13-09-2023','$argon2id$v=19$m=65536,t=4,p=1$Mmp2T0FkYTJJWWJGdHNiRA$ewqXvaS8ApKYhblcr7n0oWPw5cVQ8N3JbmC2ogtDEQw','cashier','ACTIVE'),('S03','Peter Eze','5','0800 000 0014','Abuja','Male','B01','admin','11-03-2024','$argon2id$v=19$m=65536,t=4,p=1$Mmp2T0FkYTJJWWJGdHNiRA$ewqXvaS8ApKYhblcr7n0oWPw5cVQ8N3JbmC2ogtDEQw','storekeeper','ACTIVE');
/*!40000 ALTER TABLE `staff` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `user_specific_permission`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_specific_permission` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `userID` varchar(62) NOT NULL,
  `permID` int(11) NOT NULL,
  `action` enum('grant','revoke') NOT NULL DEFAULT 'grant',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_permission_action_unique` (`userID`,`permID`,`action`),
  KEY `usp_permission_fk` (`permID`),
  CONSTRAINT `usp_permission_fk` FOREIGN KEY (`permID`) REFERENCES `permission` (`permID`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `user_specific_permission` WRITE;
/*!40000 ALTER TABLE `user_specific_permission` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_specific_permission` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `userrole`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `userrole` (
  `userID` varchar(15) NOT NULL,
  `roleID` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`userID`,`roleID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `userrole` WRITE;
/*!40000 ALTER TABLE `userrole` DISABLE KEYS */;
INSERT INTO `userrole` VALUES ('S01',1,'2026-05-21 14:55:43'),('S011',1,'2026-06-20 15:32:47'),('S011',5,'2026-06-20 15:32:47'),('S02',2,'2026-12-31 14:07:29'),('S03',3,'2026-12-31 14:07:29');
/*!40000 ALTER TABLE `userrole` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `userID` int(11) NOT NULL AUTO_INCREMENT,
  `fullname` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`userID`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

