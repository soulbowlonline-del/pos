<?php
namespace app\controllers;

use app\components\ai\AiConfig;
use app\components\ai\AiException;
use app\components\ai\AiLog;
use app\components\ai\AiMarkdown;
use app\components\ai\AskDaspos;
use app\components\ai\BillReader;
use app\components\ai\GrnBillFill;
use app\components\ai\GrnPhotos;
use app\components\ai\Insights;
use app\components\ai\InsightSummary;
use app\components\ai\VendorItemNames;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

/**
 * The AI screens, at /v2/ai. New in the port; there is no Yii 1 counterpart,
 * so this controller is deliberately not in Ui::PORTED (the parity sweeps read
 * that list and would look for it on Yii 1). The URL manager's default
 * parsing routes /v2/ai/<action> to it; no rule is needed.
 *
 * Everything here reads. Nothing changes stock, prices, bills or the item
 * master; where a finding needs action, it links to the existing screen.
 *
 * Only the roles in POS_AI_ROLES (default: admin) and the people named in
 * POS_AI_USERS get in. Unlike the rest of
 * the port, POSTs here are CSRF-checked: they spend money on the Anthropic
 * account, so a page elsewhere must not be able to trigger them.
 */
class AiController extends BaseUiController
{
    public $enableCsrfValidation = true;

    /**
     * The summary spends money, so it answers POST only: CSRF is checked on
     * POST, and a GET would let any link or image on another page start a
     * paid call in an admin's browser.
     */
    public function behaviors()
    {
        return [
            'verbs' => [
                'class' => \yii\filters\VerbFilter::class,
                'actions' => ['summary' => ['POST'], 'bill-csv' => ['GET'], 'check' => ['GET'],
                              'bill-grn' => ['POST'], 'bill-grn-last' => ['GET'], 'bill-grn-photos' => ['POST'],
                              'bill-name' => ['POST'], 'bill-learn' => ['POST'], 'bill-name-delete' => ['POST']],
            ],
        ];
    }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        if (!AiConfig::userAllowed()) {
            // parent opened an output buffer; close it before the error page renders
            ob_end_clean();
            throw new ForbiddenHttpException('You are not allowed to access this page.');
        }
        // The layout's theme scripts need jQuery in the head. Other pages get
        // it from a grid or form widget; these may have none.
        \yii\web\YiiAsset::register($this->view);
        return true;
    }

    public function actionIndex()
    {
        $this->view->title = 'DASPOS - AI Assistant';
        return $this->render('index', [
            'reason' => AiConfig::unavailableReason(),
            'spent' => AiLog::spentThisMonth(),
            'budget' => AiConfig::monthlyBudget(),
        ]);
    }

    public function actionInsights()
    {
        $this->view->title = 'DASPOS - Insights';
        return $this->render('insights', ['checks' => Insights::checks(), 'reason' => AiConfig::unavailableReason()]);
    }

    /** One check, as an HTML fragment for the insights page. */
    public function actionCheck($key, $refresh = 0)
    {
        if (!isset(Insights::checks()[$key])) {
            throw new \yii\web\NotFoundHttpException('Unknown check.');
        }
        // The cards load in parallel; without this they queue on the session lock.
        $this->releaseSession();
        if ($refresh) {
            Insights::forget($key);
        }
        try {
            $result = Insights::run($key);
            $error = null;
        } catch (\Throwable $e) {
            Yii::warning('Insight ' . $key . ' failed: ' . $e->getMessage(), __METHOD__);
            $result = null;
            $error = 'This check could not be worked out just now (the database took too long or answered with an error). Try Refresh in a minute.';
        }
        return $this->renderPartial('_check', ['key' => $key, 'check' => Insights::checks()[$key], 'result' => $result, 'error' => $error]);
    }

    public function actionSummary()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $this->releaseSession();
        try {
            $text = InsightSummary::write((string) Yii::$app->request->post('lang', 'en'));
            return ['ok' => true, 'html' => AiMarkdown::toHtml($text)];
        } catch (AiException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function actionAsk()
    {
        $request = Yii::$app->request;
        if (!$request->isPost) {
            $this->view->title = 'DASPOS - Ask DASPOS';
            return $this->render('ask', ['reason' => AiConfig::unavailableReason()]);
        }
        Yii::$app->response->format = Response::FORMAT_JSON;
        $history = json_decode((string) $request->post('history', '[]'), true);
        $this->releaseSession();
        try {
            $r = AskDaspos::answer((string) $request->post('question', ''), is_array($history) ? $history : []);
        } catch (AiException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        $calls = [];
        foreach ($r['calls'] as list($name, $input, $summary)) {
            $calls[] = ['tool' => $name, 'input' => $input, 'result' => $summary];
        }
        return ['ok' => true, 'answer' => $r['answer'], 'html' => AiMarkdown::toHtml($r['answer']), 'calls' => $calls];
    }

    public function actionBill()
    {
        $this->view->title = 'DASPOS - Read a vendor bill';
        $vendors = Yii::$app->db->createCommand('SELECT id, name FROM tbl_vendor WHERE status = 0 OR status IS NULL ORDER BY name')->queryAll();
        $result = null;
        $error = null;
        $vendorId = (int) Yii::$app->request->post('vendor_id', 0);
        if (Yii::$app->request->isPost) {
            try {
                list($mime, $bytes) = BillReader::validateUpload($_FILES['bill'] ?? []);
                $name = basename((string) ($_FILES['bill']['name'] ?? 'bill'));
                $this->releaseSession();
                $result = BillReader::read($mime, $bytes, $name, $vendorId ?: null);
                $result['file'] = $name;
                Yii::$app->session->open();
                Yii::$app->session['ai_bill_last'] = $result;
            } catch (AiException $e) {
                $error = $e->getMessage();
            }
        }
        return $this->render('bill', ['vendors' => $vendors, 'vendorId' => $vendorId, 'result' => $result,
            'error' => $error, 'reason' => AiConfig::unavailableReason()]);
    }

    /**
     * Reads a vendor's bill for the GRN that is open on the GRN screen and
     * answers with what to fill into its grid (GrnBillFill). Called by
     * v2/js/grn-bill.js from under the Merge button. Saves nothing: the
     * javascript types the values into the grid and the storekeeper presses
     * Update, as always. The reading is kept in the session so the grid can
     * be filled again after a reload without a second, paid, reading.
     */
    public function actionBillGrn()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $poid = (int) Yii::$app->request->post('poid', 0);
        try {
            $grn = GrnBillFill::grn($poid);
            list($mime, $bytes) = BillReader::validateUpload($_FILES['bill'] ?? []);
            $name = basename((string) ($_FILES['bill']['name'] ?? 'bill'));
            // The bill itself is kept with the GRN, as the receiving app's
            // photos are (api item/grnImage): before the reading, so that a
            // reading that fails can be tried again with Parse image.
            $kept = GrnPhotos::keep($poid, $bytes, Yii::$app->user->id);
            $this->releaseSession();
            $result = BillReader::read($mime, $bytes, $name, (int) $grn['vendor_id']);
            $result['file'] = $name;
            Yii::$app->session->open();
            Yii::$app->session['ai_bill_last'] = $result;
            Yii::$app->session['ai_bill_grn'] = ['poid' => $poid, 'time' => time(), 'result' => $result];
            return ['ok' => true, 'kept' => $kept] + GrnBillFill::plan($result, $grn, GrnBillFill::rows($poid));
        } catch (AiException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * actionBillGrn() for a bill that is already on the server: the photos
     * the receiving app sent for this GRN (api item/grnImage). "Parse image"
     * on the GRN screen posts the ids of the photos left ticked; they are
     * read together as one bill. Saves nothing, like actionBillGrn().
     */
    public function actionBillGrnPhotos()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $poid = (int) Yii::$app->request->post('poid', 0);
        try {
            $grn = GrnBillFill::grn($poid);
            $files = GrnPhotos::files($poid, (array) Yii::$app->request->post('ids', []));
            $word = array_filter($files, function ($f) { return $f[0] === 'application/pdf'; }) ? 'file' : 'photo';
            $name = count($files) . ' ' . $word . (count($files) === 1 ? '' : 's') . ' from the app';
            $this->releaseSession();
            $result = BillReader::readFiles($files, $name, (int) $grn['vendor_id']);
            $result['file'] = $name;
            Yii::$app->session->open();
            Yii::$app->session['ai_bill_last'] = $result;
            Yii::$app->session['ai_bill_grn'] = ['poid' => $poid, 'time' => time(), 'result' => $result];
            return ['ok' => true] + GrnBillFill::plan($result, $grn, GrnBillFill::rows($poid));
        } catch (AiException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** The same answer from the bill last read for this GRN in this session; no Claude call. */
    public function actionBillGrnLast($poid)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $last = Yii::$app->session['ai_bill_grn'];
        if (!$last || (int) $last['poid'] !== (int) $poid) {
            return ['ok' => false, 'error' => 'No bill has been read for this GRN since you signed in. Read the bill again.'];
        }
        try {
            $grn = GrnBillFill::grn((int) $poid);
            // The same reading, matched afresh: an item created or linked to
            // the vendor since it was read is found now. No call to Claude.
            try {
                $result = BillReader::review($last['result']['bill'], (int) $grn['vendor_id']) + $last['result'];
                Yii::$app->session['ai_bill_last'] = $result;
                Yii::$app->session['ai_bill_grn'] = ['poid' => (int) $poid, 'time' => $last['time'], 'result' => $result];
            } catch (\Throwable $e) {
                Yii::warning('Bill could not be matched afresh: ' . $e->getMessage(), __METHOD__);
                $result = $last['result'];
            }
            return ['ok' => true] + GrnBillFill::plan($result, $grn, GrnBillFill::rows((int) $poid));
        } catch (AiException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * The bill read for this GRN in this session, its lines by their number,
     * and the GRN - or null when there is none to speak of.
     */
    private function readingFor($poid)
    {
        $last = Yii::$app->session['ai_bill_grn'];
        if ((int) $poid <= 0 || !$last || (int) $last['poid'] !== (int) $poid) {
            return null;
        }
        $grn = \app\components\ai\AiData::rows('SELECT id, vendor_id FROM tbl_purchase_bill WHERE id = :id', [':id' => (int) $poid]);
        if (!$grn || (int) $grn[0]['vendor_id'] <= 0) {
            return null;
        }
        $names = [];
        $close = [];
        foreach ($last['result']['lines'] ?? [] as $l) {
            $names[(int) $l['n']] = (string) ($l['line']['description'] ?? '');
            $close[(int) $l['n']] = array_values($l['alternatives'] ?? []);
        }
        $lines = [];
        foreach (GrnBillFill::rows((int) $poid) as $r) {
            $lines[(int) $r['id']] = $r;
        }
        return ['vendor_id' => (int) $grn[0]['vendor_id'], 'names' => $names, 'close' => $close, 'lines' => $lines];
    }

    /**
     * "It is this line": the storekeeper picks the GRN line for a line of
     * the bill, or confirms the one it was paired with. Remembered as this
     * vendor's name for the item; the panel then fills again.
     *
     * The name comes from the reading kept in the session and the item from
     * this GRN's own line - the page only says which two belong together.
     */
    public function actionBillName()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $request = Yii::$app->request;
        $poid = (int) $request->post('poid', 0);
        $about = $this->readingFor($poid);
        if ($about === null) {
            return ['ok' => false, 'error' => 'No bill has been read for this GRN since you signed in. Read the bill again.'];
        }
        if (!VendorItemNames::available()) {
            return ['ok' => false, 'error' => 'Names cannot be saved yet: the table for them has not been created on this server.'];
        }
        $name = $about['names'][(int) $request->post('n', 0)] ?? '';
        if ($request->post('alt') !== null) {
            // "This is the item": one of the closest items shown for the bill
            // line, which is not on this GRN. Only what the reading itself
            // offered can be chosen, and only while it is still an active item.
            $alt = $about['close'][(int) $request->post('n', 0)][(int) $request->post('alt')] ?? null;
            $item = $alt ? (GrnBillFill::itemsByBarcode([(string) $alt['barcode']])[(string) $alt['barcode']] ?? null) : null;
            if ($item === null) {
                return ['ok' => false, 'error' => 'That item is not active in the item master any more. Read the bill again.'];
            }
            if (VendorItemNames::learn($about['vendor_id'], $name, $item['bar_code'], $item['item_id'], null, 'staff', $poid) !== 'saved') {
                return ['ok' => false, 'error' => 'The name on this bill line is too short or too long to be saved.'];
            }
            return ['ok' => true, 'name' => $name, 'item' => (string) $item['title']];
        }
        $line = $about['lines'][(int) $request->post('detail_id', 0)] ?? null;
        if ($line === null || (string) $line['bar_code'] === '') {
            return ['ok' => false, 'error' => 'That line is not on this GRN any more. Reload the page and try again.'];
        }
        if (VendorItemNames::learn($about['vendor_id'], $name, $line['bar_code'], $line['item_id'], null, 'staff', $poid) !== 'saved') {
            return ['ok' => false, 'error' => 'The name on this bill line is too short or too long to be saved.'];
        }
        return ['ok' => true, 'name' => $name, 'item' => (string) $line['title']];
    }

    /**
     * After Update on a GRN that was filled from a bill: the pairs of bill
     * line and GRN line that were filled and saved are remembered as the
     * vendor's names. Sent by the page as it reloads (a beacon), so it
     * answers nothing the page waits for.
     *
     * pairs: JSON, [{"n": [bill line numbers], "detail_id": .., "pack": ..}]
     */
    public function actionBillLearn()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $request = Yii::$app->request;
        $poid = (int) $request->post('poid', 0);
        $about = $this->readingFor($poid);
        $pairs = json_decode((string) $request->post('pairs', '[]'), true);
        if ($about === null || !is_array($pairs) || !VendorItemNames::available()) {
            return ['ok' => false, 'saved' => 0];
        }
        $saved = 0;
        foreach (array_slice($pairs, 0, 300) as $p) {
            $line = is_array($p) ? ($about['lines'][(int) ($p['detail_id'] ?? 0)] ?? null) : null;
            if ($line === null || (string) $line['bar_code'] === '' || (float) $line['approved_qty'] <= 0) {
                continue;   // not this GRN's line, or saved with nothing received
            }
            $numbers = array_slice((array) ($p['n'] ?? []), 0, 10);
            foreach ($numbers as $n) {
                $name = $about['names'][(int) $n] ?? '';
                $pack = count($numbers) === 1 ? ($p['pack'] ?? null) : null;
                if ($name !== '' && VendorItemNames::learn($about['vendor_id'], $name, $line['bar_code'], $line['item_id'], $pack, 'update', $poid) === 'saved') {
                    $saved++;
                }
            }
        }
        return ['ok' => true, 'saved' => $saved];
    }

    /** The names remembered for each vendor, and a way to take a wrong one out. */
    public function actionBillNames($vendor = 0)
    {
        $this->view->title = 'DASPOS - Vendor item names';
        return $this->render('bill-names', [
            'available' => VendorItemNames::available(),
            'vendors' => VendorItemNames::vendors(),
            'vendor' => (int) $vendor,
            'names' => (int) $vendor > 0 ? VendorItemNames::listFor((int) $vendor) : [],
        ]);
    }

    public function actionBillNameDelete()
    {
        $request = Yii::$app->request;
        VendorItemNames::remove((int) $request->post('id', 0));
        return $this->redirect(['/ai/bill-names', 'vendor' => (int) $request->post('vendor', 0)]);
    }

    /** The last bill read in this session, as CSV. */
    public function actionBillCsv()
    {
        $result = Yii::$app->session['ai_bill_last'];
        if (!$result) {
            return $this->redirect(['/ai/bill']);
        }
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the ₹ signs as UTF-8
        fputcsv($out, ['#', 'On bill', 'Barcode on bill', 'HSN', 'Qty', 'Free', 'Rate', 'MRP', 'Disc %', 'Disc Amt', 'GST %', 'Batch', 'Expiry', 'Amount',
                       'Matched barcode', 'Matched item', 'Matched by', 'Checks']);
        foreach ($result['lines'] as $l) {
            $x = $l['line'];
            fputcsv($out, array_map([$this, 'csvCell'], [$l['n'], $x['description'] ?? '', $x['barcode'] ?? '', $x['hsn'] ?? '',
                $x['qty'] ?? '', $x['free_qty'] ?? '', $x['rate'] ?? '', $x['mrp'] ?? '', $x['discount_percent'] ?? '', $x['discount_amount'] ?? '', $x['gst_percent'] ?? '', $x['batch'] ?? '',
                $x['expiry'] ?? '', $x['amount'] ?? '', $l['match']['bar_code'] ?? '', $l['match']['title'] ?? '', $l['how'] ?? '',
                implode('; ', array_map(function ($f) { return $f[1]; }, $l['flags']))]));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        return Yii::$app->response->sendContentAsFile($csv, 'bill-' . date('Ymd-His') . '.csv', ['mimeType' => 'text/csv']);
    }

    /**
     * Text read off a vendor's bill goes into a spreadsheet; a cell starting
     * = + - @ would be run by Excel as a formula. Numbers are left alone.
     */
    private function csvCell($v)
    {
        if (is_string($v) && $v !== '' && !is_numeric($v) && strpos("=+-@\t\r", $v[0]) !== false) {
            return "'" . $v;
        }
        return $v;
    }

    /**
     * A Claude call can take a minute. PHP holds the session file locked for
     * the whole request, which would freeze every other tab of the same user
     * (and the layout's order poll) until the answer came back. Everything
     * this request needs from the session - the user, the CSRF check - has
     * been read by now.
     */
    private function releaseSession()
    {
        Yii::$app->session->close();
    }

    public function actionUsage()
    {
        $this->view->title = 'DASPOS - AI usage';
        return $this->render('usage', [
            'report' => AiLog::report(),
            'spent' => AiLog::spentThisMonth(),
            'budget' => AiConfig::monthlyBudget(),
            'model' => AiConfig::model(),
            'reason' => AiConfig::unavailableReason(),
        ]);
    }
}
