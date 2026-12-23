<?php
// Called only by the authenticated checkout endpoint. Never accept prices from the browser.
function checkoutRedeemFree($user, array $input, array $plans){
    $type = trim((string)($input['type'] ?? ''));
    $code = strtoupper(trim((string)($input['coupon_code'] ?? '')));
    $plan = trim((string)($input['plan'] ?? ''));
    $key = (string)($input['request_id'] ?? '');
    $target = trim((string)($input[$type === 'خرید' ? 'subname' : 'sub'] ?? ''));
    if(!in_array($type, ['خرید','تمدید'], true) || $code === '' || $plan === '' || $target === ''
        || !preg_match('/^[a-f0-9]{32}$/D', $key)){
        return ['ok'=>false,'error'=>'اطلاعات سفارش ناقص است.'];
    }

    return instantPayWithStoreLock(static function() use ($user,$type,$code,$plan,$key,$target,$plans){
        $review = ['ok'=>false,'error'=>'تحویل سفارش رایگان هنوز تایید نشده است. مبلغی واریز نکنید و با پشتیبانی تماس بگیرید.'];
        $orders = instantPayLoad();
        foreach($orders as $old){
            if(($old['user'] ?? '') !== $user || ($old['free_request'] ?? '') !== $key) continue;
            if(($old['type'] ?? '') !== $type || ($old['plan_value'] ?? '') !== $plan
                || ($old['coupon_code'] ?? '') !== $code
                || ($old[$type === 'خرید' ? 'subname' : 'sub'] ?? '') !== $target){
                return ['ok'=>false,'error'=>'اطلاعات درخواست تغییر کرده است. صفحه را تازه‌سازی کنید.'];
            }
            return ($old['status'] ?? '') === 'paid'
                ? ['ok'=>true,'item'=>instantPayPublicView($old)] : $review;
        }

        $discount = checkoutCalculateDiscountCode($user,$code,$plan,$plans);
        if(empty($discount['ok'])) return $discount;
        $original = (int)($discount['original'] ?? $discount['original_amount'] ?? 0);
        $final = $discount['final'] ?? $discount['final_amount'] ?? null;
        $admin = ($discount['source'] ?? '') === 'admin_discount';
        $fixed = ($discount['type'] ?? '') === 'fixed';
        if($original <= 0 || $final !== 0 || ($discount['percent'] ?? 0) !== 100
            || ($fixed && (!$admin || $discount['value'] < $original))){
            return ['ok'=>false,'error'=>'این کد تمام مبلغ پلن را پوشش نمی‌دهد. تخفیف را دوباره بررسی کنید.'];
        }
        if(!$admin){
            // A referral code is single-use, even if its first delivery is still uncertain.
            foreach($orders as $old){
                if(($old['user'] ?? '') === $user && !empty($old['free_request'])
                    && ($old['discount_source'] ?? '') === 'referral'
                    && ($old['coupon_code'] ?? '') === $code){
                    return $review;
                }
            }
        }
        $id = instantPayNewId();
        if($admin){
            $reserve = campaignDiscountValidate($user,$code,$plan,$plans,true,$id);
            if(empty($reserve['ok'])) return $reserve;
            if($reserve['final'] !== 0 || $reserve['percent'] !== 100
                || $reserve['discount_code_id'] !== $discount['discount_code_id']){
                campaignDiscountReleaseUsage($id);
                return ['ok'=>false,'error'=>'شرایط کد تغییر کرده است. دوباره بررسی کنید.'];
            }
        }
        $created = instantPayCreateLocked([
            'user'=>$user,'type'=>$type,'plans'=>$plans,'plan'=>$plan,
            'subname'=>$type === 'خرید' ? $target : '',
            'sub'=>$type === 'تمدید' ? $target : '',
            'coupon_code'=>$code,'discount_percent'=>100,
            'discount_source'=>$admin ? 'admin_discount' : 'referral',
            'free_request'=>$key,'free_order_id'=>$id,
        ]);
        if(empty($created['ok'])){
            if($admin) campaignDiscountReleaseUsage($id);
            return $created;
        }
        if($created['item']['id'] !== $id || $created['item']['amount'] !== 0) return $review;
        $result = instantPayMarkPaidLocked($id);
        // Keep the reservation on uncertain provisioning. Do not retry the external operation.
        if(empty($result['ok']) || ($result['item']['status'] ?? '') !== 'paid'){
            $review['error'] .= ' کد پیگیری '.$created['item']['code'];
            return $review;
        }
        return ['ok'=>true,'item'=>$result['item']];
    });
}
