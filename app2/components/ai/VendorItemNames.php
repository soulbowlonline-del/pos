<?php
namespace app\components\ai;

use Yii;

/**
 * What each vendor calls an item on its bills: tbl_ai_vendor_item_name.
 *
 * The names a vendor prints are not the item master's ("KW VANILLA IC PP
 * 700 ML CLD Q3"), and they differ from vendor to vendor. The item master
 * keeps one item; this keeps, per vendor, "a bill line printed like this is
 * that item". It is filled in two ways, both from the GRN screen:
 *
 *  - 'update': a GRN filled from a bill was saved with Update, so the pairs
 *    of bill line and GRN line the storekeeper saw and saved are remembered;
 *  - 'staff': the storekeeper picked the GRN line for a bill line, or
 *    confirmed a pair that rested on its place alone. What a person chose is
 *    never replaced by what an Update implied.
 *
 * The owner's own instructions for a vendor (app2/config/ai-bill-names.php)
 * are separate and stay as they are.
 *
 * This is the one thing the bill reader writes, and it writes only its own
 * table. Every method answers quietly when the table is not there yet (the
 * SQL in db_changes/2026-12-22-ai-vendor-item-name.sql has not run): nothing
 * is remembered and the reader works as before.
 */
class VendorItemNames
{
    public const TABLE = 'tbl_ai_vendor_item_name';

    /** Is the table there? Asked once a request. */
    public static function available()
    {
        static $there = null;
        if ($there === null) {
            try {
                $there = Yii::$app->db->getTableSchema(self::TABLE, true) !== null;
            } catch (\Throwable $e) {
                $there = false;
            }
        }
        return $there;
    }

    /** The form names are compared in, or '' for one too short or too long to keep. */
    public static function key($name)
    {
        $key = BillReader::normalise((string) $name);
        return (mb_strlen($key) < 3 || mb_strlen($key) > 191) ? '' : $key;
    }

    /**
     * A vendor's names: key => ['bar_code', 'pack_size', 'bill_name'].
     */
    public static function forVendor($vendorId)
    {
        $out = [];
        if ((int) $vendorId <= 0 || !self::available()) {
            return $out;
        }
        try {
            foreach (Yii::$app->db->createCommand(
                'SELECT name_key, bill_name, bar_code, pack_size FROM ' . self::TABLE . ' WHERE vendor_id = :v', [':v' => (int) $vendorId])->queryAll() as $r) {
                $out[(string) $r['name_key']] = $r;
            }
        } catch (\Throwable $e) {
            Yii::error('vendor item names: ' . $e->getMessage(), __METHOD__);
        }
        return $out;
    }

    /**
     * Remembers one name. Returns 'saved', 'kept' (a person's choice stands
     * against an Update's) or 'skipped'.
     *
     * @param string     $source 'update' or 'staff'
     * @param float|null $pack   pieces in the unit the bill counts in, when more than one
     */
    public static function learn($vendorId, $name, $barcode, $itemId, $pack, $source, $poid = null)
    {
        $key = self::key($name);
        $barcode = trim((string) $barcode);
        if ((int) $vendorId <= 0 || $key === '' || $barcode === '' || strlen($barcode) > 64 || !self::available()) {
            return 'skipped';
        }
        $pack = ($pack !== null && (float) $pack > 1 && (float) $pack <= 10000) ? round((float) $pack, 3) : null;
        $source = $source === 'staff' ? 'staff' : 'update';
        $db = Yii::$app->db;
        $now = date('Y-m-d H:i:s');
        try {
            $old = $db->createCommand('SELECT id, bar_code, source FROM ' . self::TABLE . ' WHERE vendor_id = :v AND name_key = :k',
                [':v' => (int) $vendorId, ':k' => $key])->queryOne();
            if ($old) {
                if ($source === 'update' && $old['source'] === 'staff' && (string) $old['bar_code'] !== $barcode) {
                    return 'kept';
                }
                $same = (string) $old['bar_code'] === $barcode;
                $db->createCommand()->update(self::TABLE, [
                    'bill_name' => mb_substr(trim((string) $name), 0, 255), 'bar_code' => $barcode, 'item_id' => $itemId ? (int) $itemId : null,
                    'source' => ($source === 'staff' || $old['source'] === 'staff') && ($same || $source === 'staff') ? 'staff' : 'update',
                    'times_seen' => new \yii\db\Expression($same ? 'times_seen + 1' : '1'),
                    'purchase_bill_id' => $poid ? (int) $poid : null, 'update_time' => $now,
                ] + ($pack !== null || !$same ? ['pack_size' => $pack] : []), ['id' => (int) $old['id']])->execute();
                return 'saved';
            }
            $db->createCommand()->insert(self::TABLE, [
                'vendor_id' => (int) $vendorId, 'name_key' => $key, 'bill_name' => mb_substr(trim((string) $name), 0, 255),
                'bar_code' => $barcode, 'item_id' => $itemId ? (int) $itemId : null, 'pack_size' => $pack, 'source' => $source,
                'purchase_bill_id' => $poid ? (int) $poid : null, 'create_user_id' => Yii::$app->user->id ? (int) Yii::$app->user->id : null,
                'create_time' => $now, 'update_time' => $now,
            ])->execute();
            return 'saved';
        } catch (\Throwable $e) {
            Yii::error('vendor item names: ' . $e->getMessage(), __METHOD__);
            return 'skipped';
        }
    }

    /** Vendors that have names, with how many. */
    public static function vendors()
    {
        if (!self::available()) {
            return [];
        }
        return Yii::$app->db->createCommand(
            'SELECT n.vendor_id, v.name vendor, COUNT(*) names FROM ' . self::TABLE . ' n LEFT JOIN tbl_vendor v ON v.id = n.vendor_id'
            . ' GROUP BY n.vendor_id, v.name ORDER BY v.name')->queryAll();
    }

    /** One vendor's names, for the page that lists them. */
    public static function listFor($vendorId)
    {
        if (!self::available()) {
            return [];
        }
        return Yii::$app->db->createCommand(
            'SELECT n.id, n.bill_name, n.bar_code, n.pack_size, n.source, n.times_seen, n.purchase_bill_id, n.update_time,'
            . ' (SELECT i.title FROM tbl_item_detail d JOIN tbl_item i ON i.id = d.item_id WHERE d.bar_code = n.bar_code ORDER BY d.status, d.id DESC LIMIT 1) item,'
            . ' u.username saved_by'
            . ' FROM ' . self::TABLE . ' n LEFT JOIN tbl_user u ON u.id = n.create_user_id WHERE n.vendor_id = :v ORDER BY n.bill_name',
            [':v' => (int) $vendorId])->queryAll();
    }

    public static function remove($id)
    {
        return self::available() && Yii::$app->db->createCommand()->delete(self::TABLE, ['id' => (int) $id])->execute() > 0;
    }
}
