<div class="instantPay" id="pendingCheckoutPanel" data-checkout="<?php echo $h(json_encode($resumeCheckout['checkout_view'] ?? null, JSON_INVALID_UTF8_SUBSTITUTE)); ?>" data-order="<?php echo $h($resumeCheckout['instant_id']); ?>">
<div class="instantPayTop">
<div class="instantPayHead"><?php echo $resumeCheckout['awaiting_payment'] ? 'در انتظار پرداخت' : 'پرداخت در انتظار تأیید'; ?></div>
</div>
<?php if($resumeCheckout['plan'] !== ''){ ?>
<p><?php echo $h($resumeCheckout['plan']); ?></p>
<?php } ?>
<?php if($resumeCheckout['amount_text'] !== ''){ ?>
<p>مبلغ <?php echo $h($resumeCheckout['amount_text']); ?></p>
<?php } ?>
<p>کد پیگیری <?php echo $h($resumeCheckout['tracking']); ?></p>
<?php if($resumeCheckout['awaiting_payment']){ ?>
<div id="pendingPaymentDetails" data-remaining="<?php echo (int)$resumeCheckout['remaining']; ?>">
<p>کارت مقصد <bdi><?php echo $h($resumeCheckout['card']); ?></bdi></p>
<?php if($resumeCheckout['card_name'] !== ''){ ?>
<p>صاحب کارت <?php echo $h($resumeCheckout['card_name']); ?></p>
<?php } ?>
<p>مهلت باقی‌مانده <bdi id="pendingPaymentTimer"><?php echo gmdate('i:s', $resumeCheckout['remaining']); ?></bdi></p>
</div>
<?php } ?>
<div class="instantStatus" role="status"><?php echo $resumeCheckout['awaiting_payment']
    ? 'در صورت واریز، منتظر تأیید بمانید و دوباره پرداخت نکنید.'
    : 'پرداخت ثبت شده و در حال بررسی است. لطفاً دوباره واریز نکنید.'; ?></div>
</div>
