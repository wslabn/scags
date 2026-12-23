-- Draft invoices: an invoice can be created and held, and issued (billed) later.
-- A draft has its invoice number but is not owed yet: its jobs stay "complete", it does not count
-- as outstanding, and it has no due date until it is issued. Run once, after 005:
--   mysql -u USER -p DBNAME < manage/migrations/006_invoice_drafts.sql
-- Safe to run twice. Existing invoices keep their current status. New installs get this from
-- install.sql and do not need it.

ALTER TABLE `invoices` MODIFY `status` enum('draft','open','paid','void') NOT NULL DEFAULT 'open';
