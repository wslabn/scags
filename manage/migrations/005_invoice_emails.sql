-- Email log for invoices, so each invoice shows whether it was emailed and whether that worked.
-- Run once, after 004:
--   mysql -u USER -p DBNAME < manage/migrations/005_invoice_emails.sql
-- Safe to run twice. New installs get this from install.sql and do not need it.

-- One row per attempt to email an invoice to a customer. The newest row is the invoice's
-- email status (sent or failed). An invoice with no rows has not been emailed.
CREATE TABLE IF NOT EXISTS `invoice_emails` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `to_email` varchar(150) NOT NULL,
  `status` enum('sent','failed') NOT NULL,
  `error` varchar(255) DEFAULT NULL,
  `sent_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `invoice_id` (`invoice_id`),
  CONSTRAINT `invoice_emails_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `invoice_emails_user` FOREIGN KEY (`sent_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
