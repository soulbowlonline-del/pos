<?php
namespace app\models;

use Yii;
use yii\db\ActiveRecord;
use yii\web\UploadedFile;

/**
 * A photo of a GRN (purchase bill), or a PDF of its bill:
 * tbl_purchase_bill_image.
 *
 * New with the port - Yii 1 has no counterpart. Uploaded by the receiving app
 * through POST /v2/api/item/grnImage, shown on /v2/purchaseBill/view and
 * served by /v2/purchaseBill/image, which needs a session.
 *
 * The files live in wdir/uploads/grn/ under a random name with an extension
 * taken from what the file is, never from what the client called it.
 *
 * @property int $id
 * @property int $purchase_bill_id
 * @property string $file_name
 * @property string|null $original_name
 * @property string $create_time
 * @property int|null $create_user_id
 */
class PurchaseBillImage extends ActiveRecord
{
    /** Phone photos are 3-8 MB; PHP itself allows 64 MB per request. */
    const MAX_BYTES = 15728640;

    /** A PDF may be this large: what the bill reader can send to Claude (BillReader::MAX_PDF_BYTES). */
    const MAX_PDF_BYTES = 10485760;

    /** What getimagesize() may report, and the extension each is stored under. */
    const TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    public static function tableName()
    {
        return '{{%purchase_bill_image}}';
    }

    public function rules()
    {
        return [
            [['purchase_bill_id', 'file_name', 'create_time'], 'required'],
            [['purchase_bill_id', 'create_user_id'], 'integer'],
            [['file_name'], 'string', 'max' => 100],
            [['original_name'], 'string', 'max' => 255],
        ];
    }

    public static function dir()
    {
        return Yii::getAlias('@legacyroot') . '/wdir/uploads/grn';
    }

    public function getPath()
    {
        // basename(): the column is written only by store(), but a path built
        // from a database value should not be able to leave the directory.
        return self::dir() . '/' . basename($this->file_name);
    }

    public function getMimeType()
    {
        $ext = strtolower(pathinfo($this->file_name, PATHINFO_EXTENSION));
        if ($ext === 'pdf') {
            return 'application/pdf';
        }
        return $ext === 'png' ? 'image/png' : ($ext === 'webp' ? 'image/webp' : 'image/jpeg');
    }

    /** A PDF of the bill rather than a photo. */
    public function getIsPdf()
    {
        return strtolower(pathinfo($this->file_name, PATHINFO_EXTENSION)) === 'pdf';
    }

    /** Where a signed-in browser loads it from. */
    public function getUrl()
    {
        return '/v2/purchaseBill/image?id=' . $this->id;
    }

    /**
     * The photos of one GRN, oldest first.
     *
     * An empty list when the table is not there yet, so the GRN view keeps
     * working on a server where the SQL has not been run.
     *
     * @return self[]
     */
    public static function forBill($billId)
    {
        try {
            return self::find()
                ->where(['purchase_bill_id' => (int)$billId])
                ->orderBy(['id' => SORT_ASC])
                ->all();
        } catch (\yii\db\Exception | \yii\base\InvalidConfigException $e) {
            return [];
        }
    }

    /**
     * Why this upload cannot be kept, or null when it can.
     */
    public static function problem(UploadedFile $file)
    {
        if ($file->error === UPLOAD_ERR_INI_SIZE || $file->error === UPLOAD_ERR_FORM_SIZE
                || $file->size > self::MAX_BYTES) {
            return 'Image is too large (15 MB at most)';
        }
        if ($file->error !== UPLOAD_ERR_OK || !is_uploaded_file($file->tempName)) {
            return 'Image was not received, please send it again';
        }
        $ext = self::extensionOf($file->tempName);
        if ($ext === null) {
            return 'Only JPG, PNG or WEBP images and PDF files are accepted';
        }
        if ($ext === 'pdf' && $file->size > self::MAX_PDF_BYTES) {
            return 'PDF is too large (10 MB at most)';
        }
        return null;
    }

    /** jpg / png / webp / pdf from the file's own bytes; null for anything else. */
    private static function extensionOf($path)
    {
        // A PDF begins with its own signature. The name and the type the
        // client claims are not looked at, as for the images.
        if ((string)@file_get_contents($path, false, null, 0, 5) === '%PDF-') {
            return 'pdf';
        }
        $info = @getimagesize($path);
        if ($info === false || !isset(self::TYPES[$info[2]])) {
            return null;
        }
        return self::TYPES[$info[2]];
    }

    /**
     * Keeps one uploaded photo for a GRN. Call problem() first.
     *
     * @return self|null null when the file or the row could not be written
     */
    public static function store(UploadedFile $file, $billId, $userId)
    {
        $ext = self::extensionOf($file->tempName);
        if ($ext === null) {
            return null;
        }

        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        // No direct links: the photos are served by purchaseBill/image, to
        // signed-in users. The directory is created here and is not in git,
        // so its rule is written here too.
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Require all denied\n");
        }

        // Before any file is written: this throws when the table is missing.
        $image = new self();
        $image->purchase_bill_id = (int)$billId;
        $image->file_name = 'grn-' . (int)$billId . '-' . bin2hex(random_bytes(12)) . '.' . $ext;
        $image->original_name = mb_substr((string)$file->name, 0, 255);
        $image->create_time = date('Y-m-d H:i:s');
        $image->create_user_id = $userId === null ? null : (int)$userId;

        if (!$file->saveAs($image->getPath())) {
            return null;
        }
        try {
            $ok = $image->save();
        } catch (\yii\db\Exception $e) {
            // Keep no file without a row.
            @unlink($image->getPath());
            throw $e;
        }
        if (!$ok) {
            @unlink($image->getPath());
            return null;
        }

        return $image;
    }

    /**
     * Why this file may not be removed, or null when it may: the files of
     * an approved GRN stay with it, as the record of the bill it was
     * approved against.
     */
    public function removeProblem()
    {
        $bill = PurchaseBill::findOne($this->purchase_bill_id);
        if ($bill !== null && (int)$bill->status === 1) {
            return 'This GRN is approved; its images can no longer be removed';
        }
        return null;
    }

    /**
     * Removes the row and its file. Call removeProblem() first.
     *
     * The row goes first: a file left without a row is only wasted space,
     * while a row without its file would be listed and could not be opened.
     */
    public function remove()
    {
        $path = $this->getPath();
        if ($this->delete() === false) {
            return false;
        }
        if (is_file($path)) {
            @unlink($path);
        }
        return true;
    }

    public function toApiArray()
    {
        return [
            'id' => (string)$this->id,
            'purchase_bill_id' => (string)$this->purchase_bill_id,
            'url' => $this->getUrl(),
            'create_time' => $this->create_time,
        ];
    }
}
