-- What each vendor calls an item on its bills, for "Read a vendor bill" and
-- "Parse image" on the GRN screen (/v2/purchaseBillDetail/index).
--
-- One row per vendor and name: "for this vendor, a bill line printed like
-- this is the item with this barcode". Rows are written when a GRN that was
-- filled from a bill is saved with Update (source 'update'), and when staff
-- pick the right GRN line for a bill line on the result panel ('staff').
-- The next bill of that vendor is matched by these names first.
-- Listed, and removable, at /v2/ai/bill-names.
--
-- name_key is the name in lower case with punctuation taken out, the form
-- the reader compares; bill_name is the name as the bill printed it.
--
-- The code works before this runs: nothing is remembered and the bill
-- reader behaves as it did. Pure addition - no existing table, column or
-- value changes. Safe to run more than once.

CREATE TABLE IF NOT EXISTS `tbl_ai_vendor_item_name` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `vendor_id` INT NOT NULL,
  `name_key` VARCHAR(191) NOT NULL,
  `bill_name` VARCHAR(255) NOT NULL,
  `bar_code` VARCHAR(64) NOT NULL,
  `item_id` INT DEFAULT NULL,
  `pack_size` DECIMAL(10,3) DEFAULT NULL,
  `source` VARCHAR(16) NOT NULL DEFAULT 'update',
  `times_seen` INT NOT NULL DEFAULT 1,
  `purchase_bill_id` INT DEFAULT NULL,
  `create_user_id` INT DEFAULT NULL,
  `create_time` DATETIME NOT NULL,
  `update_time` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vendor_name` (`vendor_id`, `name_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
