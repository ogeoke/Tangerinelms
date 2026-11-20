<?php echo getContentHeader(Lang::t('_WIRE_INFO', 'cart'), [['label' => 'Courses'], ['label' => Lang::t('_CATALOGUE', 'catalogue'), 'url' => 'index.php?r=lms/catalog/show'], ['label' => Lang::t('_CART', 'cart'), 'url' => 'index.php?r=cart/show'], ['label' => Lang::t('_WIRE_INFO', 'cart')]]); ?>

<div class="std_block">
	<h3><?php echo Lang::t('_ORDER_NUMBER', 'cart') . ' ' . $transaction_info['id_trans']; ?></h3>
	<br/>
	<?php echo Lang::t('_TOTAL', 'cart'); ?> : <?php echo $total_price; ?> <?php echo Tangerine365\lib\Get::sett('currency_symbol') !== '' ? Tangerine365\lib\Get::sett('currency_symbol') : '&eur;'; ?>
	<br/>
	<br/>
	<?php echo Lang::t('_WIRE_PAYMENT_DETAILS', 'cart'); ?>
</div>