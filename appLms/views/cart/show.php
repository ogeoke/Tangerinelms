<?php echo getContentHeader(Lang::t('_CART', 'cart'), [['label' => 'Courses'], ['label' => Lang::t('_CATALOGUE', 'catalogue'), 'url' => 'index.php?r=lms/catalog/show'], ['label' => Lang::t('_CART', 'cart')]]); ?>

<div class="std_block">

<?php

$empty_cart = '<a class="ico-action subs_cancel" href="javascript:;" onclick="emptyCart();"><i data-lucide="rotate-ccw" aria-hidden="true"></i><span>' . Lang::t('_EMPTY_CART', 'cart') . '</span></a>';
$del_sel = '<a class="ico-action subs_del" href="javascript:;" onclick="delSelectedElement();"><i data-lucide="trash-2" aria-hidden="true"></i><span>' . Lang::t('_DEL_SELECTED_ELEMENT', 'cart') . '</span></a>';

$rel_action = $empty_cart . ' ' . $del_sel;

$this->widget('table', [
    'id' => 'cart_table',
    'ajaxUrl' => 'ajax.server.php?r=cart/getCartList',
    'rowsPerPage' => 0,
    'startIndex' => 0,
    'results' => 0,
    'sort' => 'name',
    'dir' => 'asc',
    'columns' => [
        ['key' => 'code', 'label' => Lang::t('_CODE', 'cart'), 'sortable' => true],
        ['key' => 'name', 'label' => Lang::t('_NAME', 'cart'), 'sortable' => true],
        ['key' => 'type', 'label' => Lang::t('_COURSE_TYPE', 'cart'), 'sortable' => true],
        ['key' => 'date_begin', 'label' => Lang::t('_DATE_BEGIN', 'cart'), 'sortable' => true],
        ['key' => 'date_end', 'label' => Lang::t('_DATE_END', 'cart'), 'sortable' => true],
        ['key' => 'price', 'label' => Lang::t('_COURSE_PRIZE', 'cart'), 'sortable' => true],
    ],
    'fields' => ['id', 'code', 'name', 'type', 'date_begin', 'date_end', 'price', 'action'],
    'show' => 'table',
    'use_paginator' => false,
    'print_table_below' => false,
    'rel_actions' => $rel_action,
    'stdSelection' => true,
]);

?>

<div class="total_container">
	<p class="total_price cart_right"><?php echo Lang::t('_TOTAL', 'cart'); ?> : <span id="price"><?php echo $total_price; ?></span> <?php echo Tangerine365\lib\Get::sett('currency_symbol') !== '' ? Tangerine365\lib\Get::sett('currency_symbol') : '&eur;'; ?></p>
	<div class="nofloat"></div>
	<a class="ico-action subs_categorize cart_right" href="javascript:;" onclick="makeOrderPopup();"><i data-lucide="folder-tree" aria-hidden="true"></i><span class="order_now"><?php echo Lang::t('_ORDER_NOW', 'cart'); ?></span></a>
</div>
<div style="clear: both;"></div>

<script type="text/javascript">
	function emptyCart()
	{
		YAHOO.util.Connect.asyncRequest("POST", 'ajax.server.php?r=cart/emptyCart&',
										{
											success: function(o)
											{
												var res = YAHOO.lang.JSON.parse(o.responseText);
												if (res.success)
												{
													var cart_element = YAHOO.util.Dom.get('cart_element');

													cart_element.innerHTML = '0';

													var price = YAHOO.util.Dom.get('price');

													price.innerHTML = '0';

													//DataTable_cart_table.refresh();
                                                    setTimeout(function(){ location.reload(); }, 100);
                                                    
												}
												else
												{

												}
											},
											failure: function()
											{

											}
										});
	}

	function delSelectedElement()
	{
		var extra = 'elements=' + DataTableSelector_cart_table.toString();

		YAHOO.util.Connect.asyncRequest("POST", 'ajax.server.php?r=cart/delSelectedElement&',
										{
											success: function(o)
											{
												var res = YAHOO.lang.JSON.parse(o.responseText);
												if (res.success)
												{
													var cart_element = YAHOO.util.Dom.get('cart_element');

													cart_element.innerHTML = res.cart_element;

													var price = YAHOO.util.Dom.get('price');

													price.innerHTML = res.price;

													//DataTable_cart_table.refresh();
                                                    setTimeout(function(){ location.reload(); }, 100);
												}
												else
												{

												}
											},
											failure: function()
											{

											}
										}, extra);
	}

	var dialog;

	function initialize()
	{
		dialog = new YAHOO.widget.Dialog('pop_up_container',
					{
						width : "600px",
						fixedcenter : true,
						visible : true,
						dragdrop: true,
						modal: true,
						close: true,
						visible: false,
						constraintoviewport : true,
						buttons : [{ text:'<?php echo Lang::t('_UNDO', 'standard'); ?>', handler:function(){this.hide();} } ]
					 });
		dialog.render(document.body);
	}

	YAHOO.util.Event.onDOMReady(function() {initialize("<?php echo Lang::t('_UNDO', 'standard'); ?>");});

	function makeOrderPopup()
	{
		var title = '<?php echo Lang::t('_PAYMENT_SELECT', 'cart'); ?>';
		var body = '<?php	$body = '<a href="index.php?r=cart/makeOrder&amp;wire=1">' . Tangerine365\lib\Get::img('standard/wire_payment.png') . ' ' . Lang::t('_WIRE_PAYMENT', 'cart') . '</a>';
                            echo $body;
                    ?>';

		dialog.setHeader(title);
		dialog.setBody(body);
		dialog.show();
	}

	function hideDialog()
	{
		dialog.hide();
	}

	function makeOrder()
	{
		var div_feedback = YAHOO.util.Dom.get('feedback');
		if(!div_feedback)
		{
			div_feedback = document.createElement('feedback');

			div_feedback.id = 'feedback';
			div_feedback.className = 'container-feedback';

			document.body.appendChild(div_feedback);
		}

		YAHOO.util.Connect.asyncRequest("POST", 'ajax.server.php?r=cart/makeOrder&',
										{
											success: function(o)
											{
												var res = YAHOO.lang.JSON.parse(o.responseText);
												if (res.success)
												{
													var cart_element = YAHOO.util.Dom.get('cart_element');

													cart_element.innerHTML = '(0)';

													var price = YAHOO.util.Dom.get('price');

													price.innerHTML = '0';

													div_feedback.innerHTML = res.message;

													DataTable_cart_table.refresh();
												}
												else
												{
													div_feedback.innerHTML = res.message;
												}
											},
											failure: function()
											{

											}
										});
	}
</script>

</div>