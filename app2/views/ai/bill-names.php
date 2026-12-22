<?php
/**
 * What each vendor calls an item on its bills (tbl_ai_vendor_item_name).
 *
 * @var yii\web\View $this
 * @var bool $available
 * @var array $vendors
 * @var int $vendor
 * @var array $names
 */
use yii\helpers\Html;
use yii\helpers\Url;

$this->registerCssFile('/v2/css/ai.css?v=20261222b');
$request = Yii::$app->request;
?>
<div class="ai-page">
	<div class="ai-head">
		<div>
			<h1><i class="fa fa-tags"></i> Vendor item names</h1>
			<p class="ai-sub">
				A vendor's bill prints its own name for an item. When a Goods Received Note is filled from a bill and saved with Update, the name on each
				bill line is remembered here for that vendor, so the next bill is matched by it. Picking the line yourself on the GRN screen saves it too.
				Remove a name that points to the wrong item; the next bill is then matched afresh.
			</p>
		</div>
		<div><a class="btn btn-default btn-sm" href="<?php echo Url::to(['/ai/index']); ?>">AI Assistant</a></div>
	</div>
<?php if (!$available) { ?>
	<div class="ai-warn">Names are not being remembered yet: the table for them has not been created on this server (db_changes/2026-12-22-ai-vendor-item-name.sql).</div>
<?php } elseif (!$vendors) { ?>
	<div class="ai-note">No names yet. They appear here after the first GRN filled from a bill is saved with Update.</div>
<?php } else { ?>
	<div class="row">
		<div class="col-md-3">
			<div class="box"><div class="box-header"><h3 class="box-title">Vendors</h3></div><div class="box-body">
				<table class="table table-condensed ai-table">
					<tbody>
					<?php foreach ($vendors as $v) { ?>
						<tr<?php echo (int) $v['vendor_id'] === $vendor ? ' class="info"' : ''; ?>>
							<td><a href="<?php echo Url::to(['/ai/bill-names', 'vendor' => (int) $v['vendor_id']]); ?>"><?php echo Html::encode($v['vendor'] ?: 'Vendor ' . $v['vendor_id']); ?></a></td>
							<td class="text-right"><?php echo (int) $v['names']; ?></td>
						</tr>
					<?php } ?>
					</tbody>
				</table>
			</div></div>
		</div>
		<div class="col-md-9">
			<div class="box"><div class="box-header"><h3 class="box-title"><?php echo $vendor > 0 ? count($names) . ' name' . (count($names) === 1 ? '' : 's') : 'Choose a vendor'; ?></h3></div><div class="box-body">
			<?php if ($vendor > 0) { ?>
				<div class="ai-scroll"><table class="table table-bordered table-condensed ai-table">
					<thead><tr><th>On the vendor's bill</th><th>Item in DASPOS</th><th>Bar Code</th><th>Pieces in its unit</th><th>Saved</th><th>Bills</th><th></th></tr></thead>
					<tbody>
					<?php foreach ($names as $n) { ?>
						<tr>
							<td><?php echo Html::encode($n['bill_name']); ?></td>
							<td><?php echo $n['item'] !== null ? Html::encode($n['item']) : '<span class="ai-flag danger">no item has this barcode now</span>'; ?></td>
							<td><?php echo Html::encode($n['bar_code']); ?></td>
							<td><?php echo $n['pack_size'] !== null ? Html::encode(rtrim(rtrim($n['pack_size'], '0'), '.')) : ''; ?></td>
							<td class="ai-nowrap"><?php echo $n['source'] === 'staff' ? 'chosen' : 'on Update'; ?><?php echo $n['saved_by'] ? ' by ' . Html::encode($n['saved_by']) : ''; ?>
								<div class="ai-alt"><?php echo Html::encode($n['update_time']); ?><?php echo $n['purchase_bill_id'] ? ' &middot; GRN ' . (int) $n['purchase_bill_id'] : ''; ?></div></td>
							<td><?php echo (int) $n['times_seen']; ?></td>
							<td>
								<form method="post" action="<?php echo Url::to(['/ai/bill-name-delete']); ?>" onsubmit="return confirm('Remove this name? The next bill of this vendor is then matched afresh.');">
									<input type="hidden" name="<?php echo Html::encode($request->csrfParam); ?>" value="<?php echo Html::encode($request->getCsrfToken()); ?>">
									<input type="hidden" name="id" value="<?php echo (int) $n['id']; ?>">
									<input type="hidden" name="vendor" value="<?php echo $vendor; ?>">
									<button type="submit" class="btn btn-default btn-xs"><i class="fa fa-trash-o"></i> Remove</button>
								</form>
							</td>
						</tr>
					<?php } ?>
					</tbody>
				</table></div>
			<?php } ?>
			</div></div>
		</div>
	</div>
<?php } ?>
</div>
