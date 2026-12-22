<?php
namespace app\components\ai;

use app\models\PurchaseBillImage;

/**
 * The photos of a GRN taken on the receiving app, as files for BillReader.
 *
 * The app sends them to POST /v2/api/item/grnImage, which keeps them in
 * wdir/uploads/grn/ with a row each in tbl_purchase_bill_image. On the GRN
 * screen they are listed with a tick box each, all ticked, beside "Parse
 * image" (v2/js/grn-bill.js): the ticked ones are read together as one bill
 * and fill the grid exactly as an uploaded bill does (GrnBillFill).
 *
 * A phone photo is 3-8 MB and the upload API keeps up to 15 MB, while Claude
 * takes 5 MB an image and 32 MB a request. So a large photo is made smaller
 * here, in memory, on its way out; the stored file is never changed.
 */
class GrnPhotos
{
    /** As many as one upload request of the app may carry. */
    public const MAX = 10;

    /** Longest side sent, in pixels: what the models read at full detail. */
    private const LONG_SIDE = 2576;

    /** A photo at or under this, and no larger than LONG_SIDE, goes as it is. */
    private const AS_IS_BYTES = 3500000;

    /** Beyond this many pixels a photo is not opened: it would not fit in memory. */
    private const MAX_PIXELS = 64000000;

    /**
     * The GRN's photos for the screen, oldest first: id, url, name, time.
     * Empty when it has none, or the table is not there yet.
     */
    public static function listFor($poid)
    {
        $out = [];
        if ((int) $poid <= 0) {
            return $out;
        }
        foreach (PurchaseBillImage::forBill((int) $poid) as $image) {
            if (is_file($image->getPath())) {
                $out[] = ['id' => (int) $image->id, 'url' => $image->getUrl(), 'name' => (string) $image->original_name, 'pdf' => $image->getIsPdf(),
                          'time' => date('d M H:i', strtotime((string) $image->create_time))];
            }
        }
        return $out;
    }

    /**
     * The chosen photos of this GRN as [[mime, bytes], ...] for
     * BillReader::readFiles(), oldest first. An id that is not a photo of
     * this GRN is refused, not skipped: the screen only offers its own.
     *
     * @param int[] $ids
     */
    public static function files($poid, array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            throw new AiException('Tick at least one photo to read.');
        }
        if (count($ids) > self::MAX) {
            throw new AiException('At most ' . self::MAX . ' photos can be read as one bill. Untick the ones that are not pages of the bill.');
        }
        $files = [];
        $found = 0;
        foreach (PurchaseBillImage::forBill((int) $poid) as $image) {
            if (!in_array((int) $image->id, $ids, true)) {
                continue;
            }
            $found++;
            if (!is_file($image->getPath())) {
                throw new AiException('One of the photos is no longer on the server. Reload the page and try again.');
            }
            $files[] = self::forClaude((string) file_get_contents($image->getPath()));
        }
        if ($found !== count($ids)) {
            throw new AiException('The photos of this GRN have changed. Reload the page and try again.');
        }
        return $files;
    }

    /**
     * One photo or PDF as [mime, bytes], small enough to send. Public so it can be
     * tested without a database.
     */
    public static function forClaude($bytes)
    {
        if (strncmp($bytes, '%PDF-', 5) === 0) {
            // A PDF of the bill, sent by the app in place of photos: as it is.
            if (strlen($bytes) > BillReader::MAX_PDF_BYTES) {
                throw new AiException('One of the PDFs is larger than 10 MB and cannot be read.');
            }
            return ['application/pdf', $bytes];
        }
        $info = @getimagesizefromstring($bytes);
        $mime = $info ? (string) $info['mime'] : '';
        if (!in_array($mime, BillReader::IMAGE_TYPES, true)) {
            throw new AiException('One of the files is not a JPEG, PNG or WebP image or a PDF and cannot be read.');
        }
        list($w, $h) = $info;
        if (strlen($bytes) <= self::AS_IS_BYTES && max($w, $h) <= self::LONG_SIDE) {
            return [$mime, $bytes];
        }
        $small = self::shrink($bytes, $mime, (int) $w, (int) $h);
        if ($small !== null) {
            return ['image/jpeg', $small];
        }
        if (strlen($bytes) > BillReader::MAX_IMAGE_BYTES) {
            throw new AiException('One of the photos is larger than 5 MB and could not be made smaller on the server. Upload the bill with "Read a vendor bill" instead.');
        }
        return [$mime, $bytes];
    }

    /** The photo as a JPEG no longer than LONG_SIDE, upright; null when this server cannot do it. */
    private static function shrink($bytes, $mime, $w, $h)
    {
        $open = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'][$mime] ?? null;
        if ($open === null || !function_exists($open) || !function_exists('imagejpeg') || $w < 1 || $h < 1 || $w * $h > self::MAX_PIXELS) {
            return null;
        }
        $src = @imagecreatefromstring($bytes);
        if (!$src) {
            return null;
        }
        $scale = min(1.0, self::LONG_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);
        // Re-encoding drops the camera's "which way is up" note, so the
        // pixels are turned to match it first: a phone held upright stores
        // the picture on its side.
        $turn = [3 => 180, 6 => -90, 8 => 90][$mime === 'image/jpeg' ? self::orientation($bytes) : 1] ?? 0;
        if ($turn !== 0 && ($turned = imagerotate($dst, $turn, 0))) {
            imagedestroy($dst);
            $dst = $turned;
        }
        ob_start();
        $ok = imagejpeg($dst, null, 85);
        $out = (string) ob_get_clean();
        imagedestroy($dst);
        return ($ok && $out !== '' && strlen($out) <= BillReader::MAX_IMAGE_BYTES) ? $out : null;
    }

    /**
     * The EXIF orientation of a JPEG, 1 to 8 (1: as stored). Read from the
     * bytes: the exif extension is not in the server's PHP.
     */
    public static function orientation($bytes)
    {
        $len = strlen($bytes);
        if ($len < 4 || substr($bytes, 0, 2) !== "\xFF\xD8") {
            return 1;
        }
        $pos = 2;
        while ($pos + 4 <= $len && $bytes[$pos] === "\xFF") {
            $marker = ord($bytes[$pos + 1]);
            if ($marker === 0xDA || $marker === 0xD9) {
                break;
            }
            $size = unpack('n', substr($bytes, $pos + 2, 2))[1];
            if ($marker === 0xE1 && substr($bytes, $pos + 4, 6) === "Exif\0\0") {
                $tiff = substr($bytes, $pos + 10, max(0, $size - 8));
                if (strlen($tiff) < 8) {
                    return 1;
                }
                $little = substr($tiff, 0, 2) === 'II';
                $u16 = $little ? 'v' : 'n';
                $ifd = unpack($little ? 'V' : 'N', substr($tiff, 4, 4))[1];
                if ($ifd + 2 > strlen($tiff)) {
                    return 1;
                }
                $count = unpack($u16, substr($tiff, $ifd, 2))[1];
                for ($i = 0; $i < $count; $i++) {
                    $entry = $ifd + 2 + 12 * $i;
                    if ($entry + 12 > strlen($tiff)) {
                        break;
                    }
                    if (unpack($u16, substr($tiff, $entry, 2))[1] === 0x0112) {
                        $v = unpack($u16, substr($tiff, $entry + 8, 2))[1];
                        return ($v >= 1 && $v <= 8) ? $v : 1;
                    }
                }
                return 1;
            }
            $pos += 2 + $size;
        }
        return 1;
    }

    /**
     * Keeps a bill uploaded on the GRN screen ("Read a vendor bill") with the
     * GRN, where the receiving app's photos are (tbl_purchase_bill_image), so
     * it is listed, shown and removed like them. The same file twice is kept
     * once. Never stands in the way of the reading: any failure - the table
     * missing, the folder not writable, a GIF, which that table does not
     * take - is logged and answered with null.
     *
     * @return string|null what to tell the storekeeper, or null when not kept
     */
    public static function keep($poid, $bytes, $userId)
    {
        try {
            $file = \yii\web\UploadedFile::getInstanceByName('bill');
            if ($file === null || PurchaseBillImage::problem($file) !== null) {
                return null;
            }
            $hash = sha1($bytes);
            foreach (PurchaseBillImage::forBill((int) $poid) as $have) {
                $path = $have->getPath();
                if (is_file($path) && filesize($path) === strlen($bytes) && sha1_file($path) === $hash) {
                    return 'This file was already kept with this GRN.';
                }
            }
            return PurchaseBillImage::store($file, (int) $poid, $userId) !== null ? 'The uploaded file is kept with this GRN.' : null;
        } catch (\Throwable $e) {
            \Yii::error('bill upload not kept: ' . $e->getMessage(), __METHOD__);
            return null;
        }
    }
}
