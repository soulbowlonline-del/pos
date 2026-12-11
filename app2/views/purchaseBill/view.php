<?php
/**
 * Ported from protected/views/purchaseBill/view.php.
 */

use app\components\Gx;
use app\components\Ui;
use app\models\Bill;
use app\models\Item;
use app\models\ItemDetail;
use app\models\Outlet;
use app\models\PurchaseOrder;
use app\models\Vendor;
use app\widgets\ButtonGroup;
use app\widgets\CheckboxColumn;
use app\widgets\DetailView;
use app\widgets\EditableColumn;
use app\widgets\GridView;
use yii\helpers\Html;
?>
<?php
$this->params['breadcrumbs'] = [
	$model->label(2) => ['index'],
	Gx::str($model),
];


?>

<section class="content">
<div class="page-header">
<h1 class="pull-left"><?php echo isset($model->vendor)?$model->vendor:""; ?></h1>


<?php   echo ButtonGroup::widget([
	'buttons'=>$this->context->menu,
	'type'=>'success',
	'htmlOptions'=>['class'=> 'pull-right'],
	]);

	?>
<div class="clearfix"></div>


</div>
<?php echo DetailView::widget([
	'data' => $model,
	'attributes' => [
'id',
//'code',
			'grn_refrence_no',
			'bill_no',
'start_date',
'end_date',
			'gross_amt',
			'total_discount',
			'tax_amount',
			'bill_amount',
			'bill_other_discount',
			'net_bill_amount',
			[
					'attribute' => 'status',
					'format' => 'raw',
					'value'=>$model->getStatusOptions($model->status),
			],
//'receiving_date',
/* array(
				'attribute' => 'status',
				'format' => 'raw',
				'value'=>$model->getStatusOptions($model->status),
				), */
/* array(
				'attribute' => 'type_id',
				'format' => 'raw',
				'value'=>$model->getTypeOptions($model->type_id),
				), */
//'is_open_po:boolean',
//'is_po_received:boolean',
'remarks:html',
//'payment_terms:html',
//'transport_mode',
//'purchase_order_amount',
//'charges_total_amount',
			/* array(
					'attribute' => 'discount_amount',
					'value' => $model->getBillDiscountAmount()
					
			),
			array(
					'attribute' => 'total_amount',
					'value' => $model->getTotalAmount()
						
			), */
//'frieght_charges',
//'extra_charges',
//'total_amount',
'create_time',
'update_time',
[
			'attribute' => 'createUser',
			'format' => 'raw',
			'value' => $model->createUser !== null ? Html::a(Html::encode(Gx::str($model->createUser)), Gx::url(['user/view', 'id' => Gx::pk($model->createUser)])) : null,
			],
[
			'attribute' => 'updatedBy',
			'format' => 'raw',
			'value' => $model->updatedBy !== null ? Html::a(Html::encode(Gx::str($model->updatedBy)), Gx::url(['user/view', 'id' => Gx::pk($model->updatedBy)])) : null,
			],
[
			'attribute' => 'outlet',
			'format' => 'raw',
			'value' => $model->outlet !== null ? Html::a(Html::encode(Gx::str($model->outlet)), Gx::url(['outlet/view', 'id' => Gx::pk($model->outlet)])) : null,
			],
[
			'attribute' => 'vendor',
			'format' => 'raw',
			'value' => $model->vendor !== null ? Html::a(Html::encode(Gx::str($model->vendor)), Gx::url(['vendor/view', 'id' => Gx::pk($model->vendor)])) : null,
			],
// array(
// 			'attribute' => 'purchaseOrder',
// 			'format' => 'raw',
// 			'value' => $model->purchaseOrder !== null ? Html::a(Html::encode(Gx::str($model->purchaseOrder)), array('purchaseOrder/view', 'id' => Gx::pk($model->purchaseOrder))) : null,
// 			),
[
			'attribute' => 'organization',
			'format' => 'raw',
			'value' => $model->organization !== null ? Html::a(Html::encode(Gx::str($model->organization)), Gx::url(['organization/view', 'id' => Gx::pk($model->organization)])) : null,
			],
	],
]); ?>
<?php
// Photos of this GRN, uploaded by the receiving app (POST /v2/api/item/grnImage).
// Not in Yii 1. Drawn only when there is one, so a GRN without photos is the
// same page it was.
$grnImages = \app\models\PurchaseBillImage::forBill($model->id);
// The files of an approved GRN stay with it: no X to remove them.
$grnImagesRemovable = (int)$model->status !== 1;
if ($grnImages) { ?>
<br>
<h1 class="pull-left">GRN Images</h1>
<div class="clearfix"></div>
<div class="grn-images">
<?php foreach ($grnImages as $grnImage) { ?>
	<span class="grn-image" style="display:inline-block;position:relative;margin:0 10px 10px 0;vertical-align:top;">
<?php if ($grnImagesRemovable) { ?>
	<button type="button" class="grn-image-remove" data-id="<?php echo (int)$grnImage->id; ?>" title="Remove this image"
		style="position:absolute;top:6px;right:6px;z-index:2;width:26px;height:26px;line-height:22px;padding:0;border:1px solid #c9302c;border-radius:50%;background:#fff;color:#c9302c;font-weight:bold;cursor:pointer;">&times;</button>
<?php } ?>
	<a href="<?php echo Html::encode($grnImage->getUrl()); ?>" target="_blank"
		title="<?php echo Html::encode('Uploaded ' . $grnImage->create_time); ?>"
		style="display:inline-block;vertical-align:top;">
<?php if ($grnImage->getIsPdf()) { ?>
		<span style="display:inline-block;height:220px;width:165px;border:1px solid #ddd;border-radius:4px;padding:3px;background:#fff;text-align:center;">
			<i class="fa fa-file-pdf-o" style="font-size:64px;color:#c9302c;margin-top:60px;display:block;"></i>
			<span style="display:block;margin-top:12px;">PDF</span>
		</span>
<?php } else { ?>
		<img src="<?php echo Html::encode($grnImage->getUrl()); ?>" alt="GRN image"
			loading="lazy"
			style="height:220px;max-width:100%;border:1px solid #ddd;border-radius:4px;padding:3px;background:#fff;">
<?php } ?>
	</a>
	</span>
<?php } ?>
</div>
<?php if ($grnImagesRemovable) { ?>
<script>
jQuery(function ($) {
	$('.grn-images').on('click', '.grn-image-remove', function () {
		var $button = $(this);
		if (!window.confirm('Remove this image from the GRN? It cannot be brought back.')) {
			return;
		}
		$button.prop('disabled', true);
		$.ajax({url: '/v2/purchaseBill/imageDelete', type: 'POST', data: {id: $button.data('id')}, dataType: 'json'})
			.done(function (data) {
				if (data && data.ok) {
					$button.closest('.grn-image').remove();
				} else {
					$button.prop('disabled', false);
					window.alert(data && data.error ? data.error : 'The image could not be removed.');
				}
			})
			.fail(function () {
				$button.prop('disabled', false);
				window.alert('The image could not be removed. Reload the page and try again.');
			});
	});
});
</script>
<?php } ?>
<?php } ?>
<br>
<h1 class="pull-left">Bills</h1>
<div class="clearfix"></div>
<?php echo GridView::widget([
	'id' => 'bill-grid',
	'type'=>'striped bordered condensed',
	'dataProvider' => $pobill->search(),
	'filter' => $pobill,
	'columns' => [
		//'id',
		'bill_no',
	
			[
					'attribute' =>'image_file1',
					'value' => function ($data, $key, $index) { return $data->getNewImage($data->image_file1); },
					'format' => 'raw',
			],
			[
					'attribute' =>'image_file2',
					'value' => function ($data, $key, $index) { return $data->getNewImage($data->image_file2); },
					'format' => 'raw',
			],
			//	'image_file1:html',
			
			
		//'image_file3:html',
		/* array(
				'attribute' => 'type_id',
				'value' => function ($data, $key, $index) { return $data->getTypeOptions($data->type_id); },
				'filter'=>Bill::getTypeOptions(),
				), */
		/*
		array(
				'attribute' => 'status',
				'value' => function ($data, $key, $index) { return $data->getStatusOptions($data->status); },
				'filter'=>Bill::getStatusOptions(),
				),
		array(
			'attribute' =>'po_id',
			'value' => function ($data, $key, $index) { return Gx::str($data->po); },
			'filter'=>Gx::listData(PurchaseOrder::class),
			),
		*/
			
	],
]); ?>
<br>
<h1 class="pull-left">Items</h1>
<div class="clearfix"></div>
<input type="button" value="Print Barcode" onclick="act();" />
<br>
 <select id="check_expiry">
  <option value="2">Without Expiry</option>  
  <option value="1">With Expiry</option>
 
</select> 
<div class="table-responsive customgridwidth">

<?php 
    echo GridView::widget([
    'id'=>'purchase-order-detail-grid',
    'dataProvider'=>$billDetail->purchasesearch(),
    'filter'=>$billDetail,
    'columns'=>[
        // array(
            // 'id'=>'mrsId',
            // 'class' => CheckboxColumn::class,
            // 'selectableRows' => '50',   
        // ),

    		[
    				'class' => CheckboxColumn::class,
    				'selectableRows'  => 100,
    				'value' => function ($data, $key, $index) { return $data["id"]; },
    				'checkBoxHtmlOptions' => ["name" =>"idList[]"],
    					
    		],
    			
        [
			'attribute' =>'item_id',
			'value' => function ($data, $key, $index) { return Gx::str($data->item); },
		//	'filter'=>Gx::listData(Item::class),
	],
			[
					'header'=>'<a>Bar Code</a>',
					'attribute' =>'item_detail_id',
					'value' => function ($data, $key, $index) { return Gx::str($data->itemDetail); },
				//	'filter'=>Gx::listData(ItemDetail::class),
			],
				'hsn_code',
    	//	'order',
    		[
    				'class' => EditableColumn::class,
    				'attribute' => 'expiry_date',
    				//  'data_demanded_quantity' => '$data->demanded_quantity',
    				//  'data-state_id' => '$data->state_id',
    				//  'visible' => function ($data) { return $data->getStateValue($model->id) == 0; },
    				'value' => function () { return date('Y-m-d'); }, // Yii 1 evaluated the string as PHP
    				'headerOptions' => ['style' => 'width: 110px'],
    				'editable' => [
    						//'url'     => Ui::to('demandVoucherItem/updated'),
    						'placement'  => 'left',
    						'inputclass' => 'span3',
    						'attribute' =>'expiry_date',
    						'type'     => 'text',
    						//  'apply' => '$data->getStateValue('.$model->id.') == "0"'
    							
    						/*        'validate' => 'js: function(value) {
    						 if($.trim(value) > "$data->demanded_quantity") return "Approved Quantity can not be greater than Demanded Quantity";
    		}' */
    				]
    					
    		],
    		[
    				'class' => EditableColumn::class,
    				'attribute' => 'packing_date',
    				//  'data_demanded_quantity' => '$data->demanded_quantity',
    				//  'data-state_id' => '$data->state_id',
    				//  'visible' => function ($data) { return $data->getStateValue($model->id) == 0; },
    				'value' => "",
    				'headerOptions' => ['style' => 'width: 110px'],
    				'editable' => [
    						//'url'     => Ui::to('demandVoucherItem/updated'),
    						'placement'  => 'left',
    						'inputclass' => 'span3',
    							
    						'attribute' =>'packing_date',
    						'type'     => 'text',
    						//  'apply' => '$data->getStateValue('.$model->id.') == "0"'
    		
    						/*        'validate' => 'js: function(value) {
    						 if($.trim(value) > "$data->demanded_quantity") return "Approved Quantity can not be greater than Demanded Quantity";
    		}' */
    				]
    		
    		],
			[
					'attribute' =>'outlet_id',
					'value' => function ($data, $key, $index) { return Gx::str($data->outlet); },
					'filter'=>Gx::listData(Outlet::class),
			],
			[
					'header'=>'vendor',
					//'attribute' =>'vendor_id',
					'value' => function ($data, $key, $index) { return Gx::str($data->purchaseBill->vendor); },
					//'filter'=>Gx::listData(Vendor::class),
					
			],
			[
				'attribute' =>'req_qty',
				'value' => function ($data, $key, $index) { return $data->req_qty; },
				'filter'=>false,
			],
    		'approved_qty',
    		'mrp',
    		'price',
    		'sale_rate',
    		'discount',
    		'discount_amt',
    		'discount1',
    		'discount_amt1',
    	//	'vat',
    		[
    				'header'=>'Tax',
    				'value' => function ($data, $key, $index) { return Gx::str($data->tax); },
    					
    		],
    		
    		[
    				'visible'=>$billDetail->getGSTTrue($model->id) == true,
    				'attribute' =>'cgst_per',
    				'value' => function ($data, $key, $index) { return $data->cgst_per; },
    					
    		],
    		[
    				'visible'=>$billDetail->getGSTTrue($model->id) == true,
    				'attribute' =>'sgst_per',
    				'value' => function ($data, $key, $index) { return $data->sgst_per; },
    					
    		],
    		[
    				'visible'=>$billDetail->getGSTTrue($model->id) == true,
    				'attribute' =>'sgst_per',
    				'value' => function ($data, $key, $index) { return $data->cess_per; },
    					
    		],
    		[
    				'visible'=>$billDetail->getGSTTrue($model->id) == false,
    				'attribute' =>'igst_per',
    				'value' => function ($data, $key, $index) { return $data->igst_per; },
    					
    		],
    		[
    				'visible'=>$billDetail->getGSTTrue($model->id) == true,
    				'attribute' =>'sgst_per',
    				'value' => function ($data, $key, $index) { return $data->cgst_amt; },
    					
    		],
    		[
    				'visible'=>$billDetail->getGSTTrue($model->id) == true,
    				'attribute' =>'sgst_amt',
    				'value' => function ($data, $key, $index) { return $data->sgst_amt; },
    					
    		],
    		[
    				'visible'=>$billDetail->getGSTTrue($model->id) == true,
    				'attribute' =>'cess_amt',
    				'value' => function ($data, $key, $index) { return $data->cess_amt; },
    					
    		],
    		[
    				'visible'=>$billDetail->getGSTTrue($model->id) == false,
    				'attribute' =>'igst_amt',
    				'value' => function ($data, $key, $index) { return $data->igst_amt; },
    					
    		],
    		
    		'other_charge',
    		'amount'
    		
        
    ],
]); ?>

</div>
</section>
<script>
function act()
{
	
	var idList = [];
	var date_list = [];
	var packing_date_list = [];
	var expiry_val = 1;
	$('input[type=checkbox]:checked').each(function() {
		idList.push(this.value); 
		date_list.push($('#PurchaseBillDetail_expiry_date_'+this.value).text()); 
		packing_date_list.push($('#PurchaseBillDetail_packing_date_'+this.value).text()); 
		
	});
	

        if($('#purchase-order-detail-grid_c0_all').prop("checked") == true){

            var all_check = $('#purchase-order-detail-grid_c0_all').val();
            var all_check_arr = jQuery.makeArray( all_check );
            var idList = $(idList).not(all_check_arr).get();
            var all_checkk = $('#PurchaseBillDetail_expiry_date_'+all_check).text();
            var all_checkk_arr = jQuery.makeArray( all_checkk );
            var date_list = $(date_list).not(all_checkk_arr).get();
            var all_checkkk = $('#PurchaseBillDetail_packing_date_'+all_check).text();
            var all_checkkk_arr = jQuery.makeArray( all_checkkk );
            var packing_date_list = $(packing_date_list).not(all_checkkk_arr).get();
        }

        expiry_val = $('#check_expiry').val();
        console.log(idList);
    	console.log(date_list);
    	console.log(packing_date_list);
	//var selected = item-detail-grid_c0_all
//var idList    = $("input[type=checkbox]:checked").serialize();
var url = "<?php echo Ui::to('purchaseBill/printBarcode') ?>";
jQuery.ajax({
    'type': 'POST',
    'url': '<?php echo Ui::to('purchaseBill/print') ?>',
  //  'dataType':"json",
    'data': {'billidList': idList,'bill_date_list':date_list,'bill_expiry_val':expiry_val,'packing_date_list':packing_date_list},
    'success': function (data) {
    	   console.log(data);
           console.log(url);
        if(data == 'success'){
        	window.open(url,'_blank');
     
        }else{
        	alert('Select Items');
        }
  
    },
    'cache': false
 }
 );	
console.log(idList);
}
</script>