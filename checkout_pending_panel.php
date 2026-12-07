<div class="instantPay" id="pendingCheckoutPanel" data-order="<?php echo $h($resumeCheckout['instant_id']); ?>">
<div class="instantPayTop">
<div class="instantPayHead">پرداخت در انتظار تأیید</div>
</div>
<?php if($resumeCheckout['plan'] !== ''){ ?>
<p><?php echo $h($resumeCheckout['plan']); ?></p>
<?php } ?>
<?php if($resumeCheckout['amount_text'] !== ''){ ?>
<p>مبلغ ثبت‌شده <?php echo $h($resumeCheckout['amount_text']); ?></p>
<?php } ?>
<p>کد پیگیری <?php echo $h($resumeCheckout['tracking']); ?></p>
<div class="instantStatus" role="status">پرداخت ثبت شده و در حال بررسی است. لطفاً دوباره واریز نکنید.</div>
</div>
