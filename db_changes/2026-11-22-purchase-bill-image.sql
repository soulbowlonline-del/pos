-- Photos of a GRN (purchase bill), uploaded by the receiving app through
-- POST /v2/api/item/grnImage and shown on /v2/purchaseBill/view.
--
-- One row per photo; a GRN can have several. The file itself is in
-- wdir/uploads/grn/ under file_name, a random name the server chose.
-- original_name is what the phone called it, kept for reference only.
--
-- The code works before this runs: the GRN view shows no photos and the
-- upload answers NOK with a message. Pure addition - no existing table,
-- column or value changes. Safe to run more than once.

CREATE TABLE IF NOT EXISTS `tbl_purchase_bill_image` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `purchase_bill_id` INT NOT NULL,
  `file_name` VARCHAR(100) NOT NULL,
  `original_name` VARCHAR(255) DEFAULT NULL,
  `create_time` DATETIME NOT NULL,
  `create_user_id` INT DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_purchase_bill_id` (`purchase_bill_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
