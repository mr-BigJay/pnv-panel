<?php

require_once __DIR__ . '/bale_lib.php';
require_once __DIR__ . '/xui_lib.php';
require_once __DIR__ . '/plan_ui_lib.php';
require_once __DIR__ . '/pnv_date_bootstrap.php';

if(!function_exists('instantPayPath')){

    function instantPayPath(){
        $override = getenv('PNV_INSTANT_PAYMENTS_PATH');

        if(is_string($override) && trim($override) !== ''){
            return trim($override);
        }

        return __DIR__ . '/db/instant_payments.json';
    }

    function instantPayLoad(){
        $path = instantPayPath();

        if(!file_exists($path)){
            return [];
        }

        $data = json_decode(file_get_contents($path), true);
        if(!is_array($data)) throw new RuntimeException('Invalid payment store');
        return $data;
    }

    function instantPaySave($items){
        if(
            !empty($GLOBALS['instantPayTestSaveInterceptor'])
            && is_callable($GLOBALS['instantPayTestSaveInterceptor'])
        ){
            $decision = $GLOBALS['instantPayTestSaveInterceptor']($items);

            if($decision === false){
                return false;
            }
        }

        if(!is_dir(__DIR__ . '/db')){
            @mkdir(__DIR__ . '/db', 0755, true);
        }

        $json = json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        if($json === false){
            return false;
        }

        $path = instantPayPath();
        $tmp = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
        try{
            if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)) return false;
            if(!chmod($tmp,0600)) return false;
            return rename($tmp,$path);
        }finally{
            if(is_file($tmp)) @unlink($tmp);
        }
    }

    function instantPayStoreLockPath(){
        $override = getenv('PNV_LOCKS_DIR');

        if(is_string($override) && trim($override) !== ''){
            return rtrim(trim($override), '/') . '/instant_pay_store.lock';
        }

        $base = dirname(instantPayPath());

        if($base === '' || $base === '.'){
            $base = __DIR__ . '/db';
        }

        return rtrim($base, '/') . '/instant_pay_store.lock';
    }

    function instantPayWithStoreLock(callable $work){
        static $depth = 0;

        if($depth > 0){
            return $work();
        }

        $lockPath = instantPayStoreLockPath();
        $dir = dirname($lockPath);

        if(!is_dir($dir)){
            @mkdir($dir, 0755, true);
        }

        $fp = fopen($lockPath, 'c');

        if($fp === false){
            return [
                'ok' => false,
                'code' => 'persist_failed',
                'error' => 'قفل ذخیره سفارش Instant Pay در دسترس نیست',
            ];
        }

        if(!flock($fp, LOCK_EX)){
            fclose($fp);

            return [
                'ok' => false,
                'code' => 'persist_failed',
                'error' => 'ذخیره سفارش Instant Pay در حال انجام است',
            ];
        }

        $depth++;

        try{
            return $work();
        }
        finally{
            $depth--;
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    function instantPayItemStatusRank($status){
        $status = trim((string)$status);

        switch($status){
            case 'paid':
                return 100;
            case 'processing':
                return 80;
            case 'payment_received':
                return 70;
            case 'payment_received_provision_failed':
                return 60;
            case 'waiting':
                return 20;
            case 'expired':
            case 'failed':
                return 10;
            case 'cancelled':
                return 0;
            default:
                return 0;
        }
    }

    function instantPayShouldApplyStatus($currentStatus, $nextStatus){
        $currentStatus = trim((string)$currentStatus);
        $nextStatus = trim((string)$nextStatus);

        if($currentStatus === $nextStatus){
            return true;
        }

        if($currentStatus === 'paid'){
            return false;
        }

        if(
            $currentStatus === 'payment_received_provision_failed'
            && $nextStatus !== 'payment_received_provision_failed'
        ){
            return false;
        }

        return instantPayItemStatusRank($nextStatus) >= instantPayItemStatusRank($currentStatus);
    }

    function instantPayWindowSeconds($config = null){
        if($config === null){
            $config = baleLoadConfig();
        }

        $n = intval($config['pay_window_seconds'] ?? 1800);
        return $n > 60 ? $n : 1800;
    }

    /**
     * پس از پایان مهلت پرداخت، چند ثانیه هنوز واریز را مچ کنیم.
     */
    function instantPayMatchGraceSeconds($config = null){
        if($config === null){
            $config = baleLoadConfig();
        }

        $n = intval($config['match_grace_seconds'] ?? 0);

        if($n > 0){
            return $n;
        }

        return max(1800, instantPayWindowSeconds($config) * 2);
    }

    function instantPayMaxOrderAgeSeconds($config = null){
        return instantPayWindowSeconds($config) + instantPayMatchGraceSeconds($config);
    }

    /**
     * مدت نمایش سفارش AUTO در لیست ادمین: مهلت پرداخت + ۱۰ دقیقه.
     */
    function instantPayAdminVisibilitySeconds($config = null){
        return instantPayWindowSeconds($config) + 600;
    }

    function instantPayNormalizeTracking($tracking){
        $tracking = trim((string)$tracking);

        if(preg_match('/^AUTO-(\d+)$/i', $tracking, $m)){
            return 'AUTO-' . str_pad((string)intval($m[1]), 4, '0', STR_PAD_LEFT);
        }

        return $tracking;
    }

    function instantPayCsvRowPending($row){
        if(!is_array($row)){
            return false;
        }

        $tracking = trim((string)($row[3] ?? ''));

        if(strpos($tracking, 'AUTO-') !== 0){
            return false;
        }

        $status = trim((string)($row[6] ?? ''));

        return in_array($status, ['', 'درحال بررسی', 'در حال بررسی'], true);
    }

    /** ردیف CSV در انتظار تأیید دستی ادمین (شامل پرداخت کارت‌به‌کارت بدون AUTO). */
    function instantPayCsvRowAdminAwaitingApproval($row){
        if(!is_array($row)){
            return false;
        }

        $status = trim((string)($row[6] ?? ''));

        return in_array($status, ['', 'درحال بررسی', 'در حال بررسی'], true);
    }

    function instantPayCsvRowAmountRial($row){
        if(!is_array($row)){
            return 0;
        }

        return intval($row[12] ?? 0);
    }

    function instantPayFindJsonByTracking($user, $tracking, $items = null){
        $userKey = strtolower(trim((string)$user));
        $tracking = instantPayNormalizeTracking($tracking);

        if($userKey === '' || $tracking === ''){
            return null;
        }

        if($items === null){
            $items = instantPayLoad();
        }

        foreach($items as $item){
            if(strtolower(trim((string)($item['user'] ?? ''))) !== $userKey){
                continue;
            }

            if(instantPayNormalizeTracking(instantPayTrackingCode($item)) !== $tracking){
                continue;
            }

            return $item;
        }

        return null;
    }

    function instantPayFindCsvMatchByAmount($amountRial){
        $amountRial = intval($amountRial);

        if($amountRial <= 0 || !function_exists('xuiLoadPayments')){
            return null;
        }

        $payments = xuiLoadPayments();
        $now = time();
        $maxAge = instantPayMaxOrderAgeSeconds();
        $matches = [];

        foreach($payments as $i => $row){
            if(!instantPayCsvRowPending($row)){
                continue;
            }

            $rowAmount = instantPayCsvRowAmountRial($row);

            if($rowAmount <= 0){
                continue;
            }

            if($rowAmount !== $amountRial && intdiv($rowAmount, 10) !== $amountRial){
                continue;
            }

            $created = intval($row[8] ?? 0);

            if($created > 0 && ($now - $created) > $maxAge){
                continue;
            }

            $matches[] = [
                'csv_index' => $i,
                'row' => $row,
            ];
        }

        if(count($matches) === 1){
            return $matches[0];
        }

        if(count($matches) > 1){
            usort($matches, static function($a, $b){
                return intval($b['row'][8] ?? 0) <=> intval($a['row'][8] ?? 0);
            });

            return $matches[0];
        }

        return null;
    }

    function instantPayWithinMatchGrace($item, $now = null){
        $now = $now ?? time();
        $expires = intval($item['expires_at'] ?? 0);

        if($expires <= 0){
            return false;
        }

        return ($now - $expires) <= instantPayMatchGraceSeconds();
    }

    function instantPayItemMatchable($item, $now = null){
        $now = $now ?? time();
        $status = (string)($item['status'] ?? '');

        if($status === 'waiting'){
            if(intval($item['expires_at'] ?? 0) >= $now){
                return true;
            }

            return instantPayWithinMatchGrace($item, $now);
        }

        if($status === 'expired'){
            return instantPayWithinMatchGrace($item, $now);
        }

        if($status === 'failed'){
            return instantPayWithinMatchGrace($item, $now);
        }

        if($status === 'payment_received_provision_failed'){
            return false;
        }

        return false;
    }

    function instantPayDepositConfirmedStatuses(){
        return ['payment_received', 'processing', 'payment_received_provision_failed', 'paid'];
    }

    function instantPayResolveCsvIndex($item){
        $csvIndex = intval($item['csv_index'] ?? -1);

        if($csvIndex >= 0){
            return $csvIndex;
        }

        if(!function_exists('xuiLoadPayments')){
            return -1;
        }

        instantPayRebuildCsvIndexes();
        $tracking = instantPayTrackingCode($item);
        $user = strtolower(trim((string)($item['user'] ?? '')));
        $payments = xuiLoadPayments();

        foreach($payments as $i => $row){
            if(!is_array($row)){
                continue;
            }

            if(trim((string)($row[3] ?? '')) !== $tracking){
                continue;
            }

            if($user !== '' && strtolower(trim((string)($row[0] ?? ''))) !== $user){
                continue;
            }

            return $i;
        }

        return -1;
    }

    function instantPayNewId(){
        try{
            return bin2hex(random_bytes(8));
        }catch(Throwable $e){
            return uniqid('pay_', true);
        }
    }

    function instantPayBaseToman($planPriceThousands){
        return intval($planPriceThousands) * 1000;
    }

    function instantPayBaseRial($planPriceThousands){
        // قیمت پلن در UI تومان است؛ مبلغ واریز بانکی به ریال است (×۱۰)
        return instantPayBaseToman($planPriceThousands) * 10;
    }

    function instantPayActiveCodes($items = null){
        if($items === null){
            $items = instantPayLoad();
        }

        $now = time();
        $codes = [];

        foreach($items as $item){
            if(($item['status'] ?? '') !== 'waiting'){
                continue;
            }

            if(intval($item['expires_at'] ?? 0) < $now){
                continue;
            }

            $codes[] = str_pad((string)intval($item['code'] ?? 0), 4, '0', STR_PAD_LEFT);
        }

        return $codes;
    }

    function instantPayAllocateCode($items = null){
        $used = instantPayActiveCodes($items);
        $usedMap = array_fill_keys($used, true);

        // فقط کدهای مضرب ۱۰ (۱۰۰۰، ۱۰۱۰، …، ۹۹۹۰)
        // تا مبلغ ریالی همیشه تومان صحیح باشد و اپ بانک رند نکند.
        for($i = 0; $i < 4000; $i++){
            $code = (string)(random_int(100, 999) * 10);

            if(!isset($usedMap[$code])){
                return $code;
            }
        }

        return null;
    }

    /**
     * مبلغ واریز به ریال، همیشه کمتر از مبلغ اعلامی پلن و مضرب ۱۰ (تومان صحیح).
     * بازه: [baseRial-9000 .. baseRial-10] و ۴ رقم آخر = کد
     * مثال: پلن ۱۵۰ هزار تومان = ۱٬۵۰۰٬۰۰۰ ریال → کد ۹۲۸۰ ⇒ ۱٬۴۹۹٬۲۸۰ ریال (= ۱۴۹٬۹۲۸ تومان)
     */
    function instantPayBuildAmountRial($baseRial, $code){
        $baseRial = intval($baseRial);
        if($baseRial === 0) return 0;
        $code = intval($code);

        // تضمین تومان صحیح
        if($code % 10 !== 0){
            $code = $code - ($code % 10);
        }

        if($code < 1000){
            $code = 1000;
        }

        if($baseRial < 10000){
            $amount = max(1000, $baseRial - max(10, $code % 1000));
            $amount = $amount - ($amount % 10);
            return ($amount > 0 && $amount < $baseRial) ? $amount : max(10, $baseRial - 10);
        }

        $amount = ($baseRial - 10000) + $code;

        if($amount >= $baseRial){
            $amount = $baseRial - 10;
        }

        if($amount <= 0){
            $amount = max(10, $baseRial - 10);
        }

        // همیشه مضرب ۱۰
        $amount = $amount - ($amount % 10);

        return $amount;
    }

    // سازگاری با نام قدیمی
    function instantPayBuildAmount($baseToman, $code){
        return instantPayBuildAmountRial(intval($baseToman) * 10, $code);
    }

    function instantPayFindPlan($planValue, $plans){
        if(function_exists('pnvFindPlanByValue')){
            $plan = pnvFindPlanByValue($planValue, $plans);

            if($plan){
                return $plan;
            }
        }

        foreach($plans as $plan){
            if(!is_array($plan)){
                continue;
            }

            if(pnvPlanOptionValue($plan) === $planValue){
                return $plan;
            }
        }

        return null;
    }

    function instantPayTrackingCode($itemOrCode){
        if(is_array($itemOrCode)){
            $code = $itemOrCode['code'] ?? '';
        }
        else{
            $code = $itemOrCode;
        }

        return 'AUTO-' . str_pad((string)intval($code), 4, '0', STR_PAD_LEFT);
    }

    function instantPayRebuildCsvIndexes($items = null){
        if($items === null){
            $items = instantPayLoad();
        }

        if(!function_exists('xuiLoadPayments')){
            return $items;
        }

        $payments = xuiLoadPayments();
        $map = [];

        foreach($payments as $i => $row){
            if(!is_array($row)){
                continue;
            }

            $tracking = trim((string)($row[3] ?? ''));

            if(strpos($tracking, 'AUTO-') !== 0){
                continue;
            }

            $user = strtolower(trim((string)($row[0] ?? '')));
            $map[$user . '|' . $tracking] = $i;
        }

        $changed = false;

        foreach($items as $i => $item){
            $tracking = instantPayTrackingCode($item);
            $key = strtolower(trim((string)($item['user'] ?? ''))) . '|' . $tracking;
            $newIndex = array_key_exists($key, $map) ? intval($map[$key]) : -1;

            if(intval($item['csv_index'] ?? -1) !== $newIndex){
                $items[$i]['csv_index'] = $newIndex;
                $changed = true;
            }
        }

        if($changed){
            instantPaySave($items);
        }

        return $items;
    }

    function instantPayDeleteAbandonedCsv($item){
        if(!is_array($item) || !function_exists('xuiLoadPayments') || !function_exists('xuiDeletePaymentIndexes')){
            return 0;
        }

        $tracking = instantPayTrackingCode($item);
        $user = trim((string)($item['user'] ?? ''));
        $payments = xuiLoadPayments();
        $toDelete = [];

        foreach($payments as $i => $row){
            if(!is_array($row)){
                continue;
            }

            if(trim((string)($row[3] ?? '')) !== $tracking){
                continue;
            }

            if($user !== '' && strcasecmp(trim((string)($row[0] ?? '')), $user) !== 0){
                continue;
            }

            $st = trim((string)($row[6] ?? ''));

            if(in_array($st, ['', 'درحال بررسی', 'در حال بررسی', 'رد شد'], true)){
                $toDelete[] = $i;
            }
        }

        if(!$toDelete){
            return 0;
        }

        $result = xuiDeletePaymentIndexes($toDelete);
        instantPayRebuildCsvIndexes();

        return intval($result['deleted'] ?? 0);
    }

    /**
     * ردیف‌های پرداخت آنیِ رها‌شده را از CSV حذف و لیست ادمین را تمیز می‌کند.
     */
    function instantPayPurgeStaleAdminRows($items = null){
        return instantPayWithStoreLock(static function() use ($items){
            return instantPayPurgeStaleAdminRowsLocked($items);
        });
    }

    function instantPayPurgeStaleAdminRowsLocked($items = null){
        if($items === null){
            $items = instantPayExpireDue();
        }

        $now = time();
        $grace = instantPayMatchGraceSeconds();
        $changed = false;

        foreach($items as $i => $item){
            $status = (string)($item['status'] ?? '');
            $expires = intval($item['expires_at'] ?? 0);
            $shouldDelete = false;

            if(in_array($status, ['cancelled', 'failed'], true)){
                if($status === 'failed' && instantPayWithinMatchGrace($item, $now)){
                    $shouldDelete = false;
                }
                elseif($status === 'cancelled' && instantPayWithinMatchGrace($item, $now)){
                    $shouldDelete = false;
                }
                else{
                    $shouldDelete = true;
                }
            }

            if($status === 'expired' && $expires > 0 && !instantPayWithinMatchGrace($item, $now)){
                $shouldDelete = true;
            }

            if($status === 'waiting' && $expires > 0 && $expires < $now){
                $items[$i]['status'] = 'expired';
                $changed = true;

                if(!instantPayWithinMatchGrace($items[$i], $now)){
                    $shouldDelete = true;
                }
            }

            if($shouldDelete && empty($items[$i]['csv_purged'])){
                instantPayDeleteAbandonedCsv($items[$i]);
                $items[$i]['csv_purged'] = true;
                $items[$i]['csv_index'] = -1;
                $changed = true;
            }
        }

        if($changed){
            instantPaySave($items);
            $items = instantPayRebuildCsvIndexes(instantPayLoad());
        }

        if(!function_exists('xuiLoadPayments') || !function_exists('xuiDeletePaymentIndexes')){
            return $items;
        }

        $payments = xuiLoadPayments();
        $activeKeys = [];

        foreach($items as $item){
            $st = (string)($item['status'] ?? '');

            if(!in_array($st, ['waiting', 'processing', 'paid', 'expired', 'failed', 'payment_received', 'payment_received_provision_failed'], true)){
                continue;
            }

            if(empty($item['csv_purged']) && in_array($st, ['expired', 'failed'], true) && !instantPayWithinMatchGrace($item, $now)){
                continue;
            }

            if(empty($item['csv_purged'])){
                $activeKeys[strtolower(trim((string)($item['user'] ?? ''))) . '|' . instantPayTrackingCode($item)] = true;
            }
        }

        $orphanDelete = [];
        $window = instantPayMaxOrderAgeSeconds();

        foreach($payments as $pi => $row){
            if(!is_array($row)){
                continue;
            }

            $tracking = trim((string)($row[3] ?? ''));

            if(strpos($tracking, 'AUTO-') !== 0){
                continue;
            }

            $st = trim((string)($row[6] ?? ''));

            if(!in_array($st, ['', 'درحال بررسی', 'در حال بررسی', 'رد شد'], true)){
                continue;
            }

            $created = intval($row[8] ?? 0);
            $key = strtolower(trim((string)($row[0] ?? ''))) . '|' . instantPayNormalizeTracking($tracking);

            if(function_exists('instantPayAdminRowIsInProgress') && instantPayAdminRowIsInProgress($row)){
                continue;
            }

            if($created > 0 && ($now - $created) < $window && isset($activeKeys[$key])){
                continue;
            }

            $orphanDelete[] = $pi;
        }

        if($orphanDelete){
            xuiDeletePaymentIndexes($orphanDelete);
            instantPayRebuildCsvIndexes();
        }

        return $items;
    }

    function instantPayNormalizeType($type){
        return trim((string)$type) === 'تمدید' ? 'تمدید' : 'خرید';
    }

    function instantPayAdminRowIsInProgress($row){
        if(!is_array($row)){
            return false;
        }

        if(!instantPayCsvRowPending($row)){
            return false;
        }

        $tracking = trim((string)($row[3] ?? ''));

        if(strpos($tracking, 'AUTO-') !== 0){
            return true;
        }

        $created = intval($row[8] ?? 0);
        $now = time();
        $maxAge = instantPayAdminVisibilitySeconds();

        if($created <= 0 || ($now - $created) > $maxAge){
            return false;
        }

        $user = trim((string)($row[0] ?? ''));
        $item = instantPayFindJsonByTracking($user, $tracking);

        if(is_array($item) && in_array((string)($item['status'] ?? ''), ['cancelled', 'failed'], true)){
            return false;
        }

        return true;
    }

    function instantPayAdminRowStatusMeta($row){
        $status = trim((string)($row[6] ?? ''));
        $tracking = trim((string)($row[3] ?? ''));

        if(strpos($tracking, 'AUTO-') === 0){
            $item = instantPayFindJsonByTracking($row[0] ?? '', $tracking);

            if(is_array($item) && ($item['status'] ?? '') === 'payment_received_provision_failed'){
                return [
                    'title' => 'واریز تأیید شد — فعال‌سازی ناموفق',
                    'class' => 'statusDot--red',
                    'detail' => instantPayAdminProvisionFailureDetail($row, $item),
                ];
            }

            if(is_array($item) && ($item['status'] ?? '') === 'payment_received'){
                return ['title' => 'واریز تأیید شد', 'class' => 'statusDot--blue'];
            }
        }

        if($status === 'تایید شد'){
            return ['title' => 'تایید شد', 'class' => 'statusDot--green'];
        }

        if($status === 'رد شد'){
            return ['title' => 'رد شد', 'class' => 'statusDot--red'];
        }

        if(instantPayAdminRowIsInProgress($row)){
            if(strpos($tracking, 'AUTO-') === 0){
                $item = instantPayFindJsonByTracking($row[0] ?? '', $tracking);

                if(is_array($item) && ($item['status'] ?? '') === 'processing'){
                    return ['title' => 'در حال صدور', 'class' => 'statusDot--yellow'];
                }

                return ['title' => 'در حال بررسی', 'class' => 'statusDot--yellow'];
            }
        }

        return ['title' => 'در حال بررسی', 'class' => 'statusDot--yellow'];
    }

    function instantPayAdminProvisionFailureDetail($row, $item = null){
        if(!is_array($row)){
            return '';
        }

        $tracking = trim((string)($row[3] ?? ''));

        if(strpos($tracking, 'AUTO-') !== 0){
            return '';
        }

        if(!is_array($item)){
            $item = instantPayFindJsonByTracking($row[0] ?? '', $tracking);
        }

        if(!is_array($item) || ($item['status'] ?? '') !== 'payment_received_provision_failed'){
            return '';
        }

        $user = trim((string)($row[0] ?? ($item['user'] ?? '')));
        $sub = trim((string)($item['sub'] ?? ($row[1] ?? '')));
        $amountRial = intval($item['matched_amount'] ?? ($row[12] ?? 0));
        $amountText = $amountRial > 0 ? (number_format($amountRial) . ' ریال') : '—';
        $error = trim((string)($item['provision_error'] ?? ($item['message'] ?? '')));

        if($error === ''){
            $error = 'خطای نامشخص فعال‌سازی';
        }

        return 'کاربر: ' . ($user !== '' ? $user : '—')
            . ' | اشتراک: ' . ($sub !== '' ? $sub : '—')
            . ' | مبلغ: ' . $amountText
            . ' | خطا: ' . $error;
    }

    /**
     * آیا این ردیف CSV در لیست ادمین نمایش داده شود؟
     * سفارش AUTOِ درحال‌انجام تا پایان مهلت پرداخت + ۱۰ دقیقه دیده می‌شود.
     */
    function instantPayAdminRowVisible($row){
        if(!is_array($row)){
            return false;
        }

        $tracking = trim((string)($row[3] ?? ''));

        if(strpos($tracking, 'AUTO-') !== 0){
            return true;
        }

        $status = trim((string)($row[6] ?? ''));

        if($status === 'تایید شد'){
            return true;
        }

        if(in_array($status, ['', 'درحال بررسی', 'در حال بررسی'], true)){
            $item = instantPayFindJsonByTracking($row[0] ?? '', $tracking);

            if(is_array($item) && ($item['status'] ?? '') === 'payment_received_provision_failed'){
                return true;
            }

            return instantPayAdminRowIsInProgress($row);
        }

        if($status === 'رد شد'){
            $reason = trim((string)($row[7] ?? ''));

            if(in_array($reason, ['لغو شد', 'منقضی شد', 'لغو به‌خاطر مبلغ جدید', 'لغو به‌خاطر درخواست جدید'], true)){
                return false;
            }
        }

        return true;
    }

    function instantPayOptsSignature($opts){
        return implode('|', [
            trim((string)($opts['type'] ?? 'خرید')),
            trim((string)($opts['plan'] ?? '')),
            trim((string)($opts['subname'] ?? '')),
            trim((string)($opts['sub'] ?? '')),
            trim((string)($opts['card'] ?? '')),
            strtoupper(trim((string)($opts['coupon_code'] ?? ''))),
            (string)intval($opts['discount_percent'] ?? 0),
        ]);
    }

    function instantPayItemSignature($item){
        return instantPayOptsSignature([
            'type' => $item['type'] ?? 'خرید',
            'plan' => $item['plan_value'] ?? ($item['plan'] ?? ''),
            'subname' => $item['subname'] ?? '',
            'sub' => $item['sub'] ?? '',
            'card' => $item['card'] ?? '',
            'coupon_code' => $item['coupon_code'] ?? '',
            'discount_percent' => $item['discount_percent'] ?? 0,
        ]);
    }

    function instantPayFindReusableWaiting($username, $opts, $items = null){
        $username = trim((string)$username);

        if($username === ''){
            return null;
        }

        if($items === null){
            $items = instantPayExpireDue();
        }

        $sig = instantPayOptsSignature($opts);
        $now = time();

        foreach($items as $item){
            if(trim((string)($item['user'] ?? '')) !== $username){
                continue;
            }

            if(($item['status'] ?? '') !== 'waiting'){
                continue;
            }

            if(intval($item['expires_at'] ?? 0) < $now){
                continue;
            }

            if(instantPayItemSignature($item) !== $sig){
                continue;
            }

            return $item;
        }

        return null;
    }

    function instantPaySupersedeUserWaiting($username, $type, $exceptId = null, $items = null){
        $username = trim((string)$username);
        $type = instantPayNormalizeType($type);
        $exceptId = $exceptId !== null ? trim((string)$exceptId) : null;

        if($items === null){
            $items = instantPayExpireDue();
        }

        $changed = false;
        $now = time();

        if(!function_exists('checkoutReleaseDiscountOrder')){
            require_once __DIR__ . '/campaign_lib.php';
        }

        foreach($items as $i => $item){
            if(trim((string)($item['user'] ?? '')) !== $username){
                continue;
            }

            if(instantPayNormalizeType($item['type'] ?? 'خرید') !== $type){
                continue;
            }

            $id = (string)($item['id'] ?? '');

            if($exceptId !== null && $exceptId !== '' && $id === $exceptId){
                continue;
            }

            if(($item['status'] ?? '') !== 'waiting'){
                continue;
            }

            $items[$i]['status'] = 'cancelled';
            $items[$i]['message'] = 'لغو به‌خاطر درخواست جدید';
            $items[$i]['cancelled_at'] = $now;
            $changed = true;

            checkoutReleaseDiscountOrder($items[$i]['id'] ?? '');
            instantPayDeleteAbandonedCsv($items[$i]);
            $items[$i]['csv_purged'] = true;
            $items[$i]['csv_index'] = -1;
        }

        if($changed){
            instantPaySave($items);
            $items = instantPayRebuildCsvIndexes(instantPayLoad());
        }

        return $items;
    }

    function instantPayCloseUserMatchable($username, $exceptId = null, $items = null, $type = null){
        if($type !== null){
            return instantPaySupersedeUserWaiting($username, $type, $exceptId, $items);
        }

        $username = trim((string)$username);
        $exceptId = $exceptId !== null ? trim((string)$exceptId) : null;

        if($items === null){
            $items = instantPayExpireDue();
        }

        $changed = false;
        $now = time();

        foreach($items as $i => $item){
            if(($item['user'] ?? '') !== $username){
                continue;
            }

            $id = (string)($item['id'] ?? '');

            if($exceptId !== null && $exceptId !== '' && $id === $exceptId){
                continue;
            }

            $status = (string)($item['status'] ?? '');

            if($status !== 'waiting'){
                continue;
            }

            $items[$i]['status'] = 'cancelled';
            $items[$i]['message'] = 'لغو به‌خاطر مبلغ جدید';
            $items[$i]['cancelled_at'] = $now;
            $changed = true;
        }

        if($changed){
            instantPaySave($items);
            $items = instantPayRebuildCsvIndexes(instantPayLoad());
        }

        return $items;
    }

    function instantPayExpireDue($items = null){
        return instantPayWithStoreLock(static function() use ($items){
            return instantPayExpireDueLocked($items);
        });
    }

    function instantPayExpireDueLocked($items = null){
        if($items === null){
            $items = instantPayLoad();
        }

        $now = time();
        $changed = false;

        foreach($items as $i => $item){
            $st = $item['status'] ?? '';
            if($st !== 'waiting'){
                continue;
            }

            if(intval($item['expires_at'] ?? 0) >= $now){
                continue;
            }

            $items[$i]['status'] = 'expired';
            $changed = true;
        }

        if($changed){
            instantPaySave($items);
        }

        return $items;
    }

    /**
     * لغو سفارش‌های waiting کاربر (انصراف / بازگشت).
     */
    function instantPayCancelUserWaiting($username, $id = null, $items = null){
        return instantPayWithStoreLock(static function() use ($username, $id, $items){
            return instantPayCancelUserWaitingLocked($username, $id, $items);
        });
    }

    function instantPayCancelUserWaitingLocked($username, $id = null, $items = null){
        $username = trim((string)$username);
        $id = $id !== null ? trim((string)$id) : null;

        if($items === null){
            $items = instantPayExpireDue();
        }

        $changed = false;

        foreach($items as $i => $item){
            if(($item['user'] ?? '') !== $username){
                continue;
            }

            if(($item['status'] ?? '') !== 'waiting'){
                continue;
            }

            if($id !== null && $id !== '' && ($item['id'] ?? '') !== $id){
                continue;
            }

            $items[$i]['status'] = 'cancelled';
            $items[$i]['message'] = 'لغو توسط کاربر';
            $items[$i]['cancelled_at'] = time();
            $changed = true;

            if(!function_exists('checkoutReleaseDiscountOrder')){
                require_once __DIR__ . '/pnv_campaign_bootstrap.php';
            }

            checkoutReleaseDiscountOrder($items[$i]['id'] ?? '');

            instantPayDeleteAbandonedCsv($items[$i]);
            $items[$i]['csv_purged'] = true;
            $items[$i]['csv_index'] = -1;
        }

        if($changed){
            instantPaySave($items);
            $items = instantPayRebuildCsvIndexes(instantPayLoad());
        }

        return $items;
    }

    function instantPayLooksLikeSubscriptionLink($link){
        $link = trim((string)$link);

        if($link === '' || !filter_var($link, FILTER_VALIDATE_URL)){
            return false;
        }

        return preg_match('#^https?://#i', $link) === 1;
    }

    function instantPayInstantOrderMatchesCsvRow(array $item, array $row){
        $userItem = strtolower(trim((string)($item['user'] ?? '')));
        $userRow = strtolower(trim((string)($row[0] ?? '')));

        if($userItem === '' || $userRow === '' || $userItem !== $userRow){
            return false;
        }

        $trackingRow = instantPayNormalizeTracking(trim((string)($row[3] ?? '')));
        $trackingItem = instantPayNormalizeTracking(instantPayTrackingCode($item));

        if($trackingRow === '' || $trackingItem === '' || $trackingRow !== $trackingItem){
            return false;
        }

        $typeRow = trim((string)($row[9] ?? ''));
        $typeItem = trim((string)($item['type'] ?? ''));

        if($typeRow !== '' && $typeItem !== '' && $typeRow !== $typeItem){
            return false;
        }

        $codeRow = intval($row[13] ?? 0);
        $codeItem = intval($item['code'] ?? 0);

        if($codeRow > 0 && $codeItem > 0 && $codeRow !== $codeItem){
            return false;
        }

        $amountRow = function_exists('instantPayCsvRowAmountRial') ? instantPayCsvRowAmountRial($row) : intval($row[12] ?? 0);
        $amountItem = intval($item['amount'] ?? 0);

        if($amountRow > 0 && $amountItem > 0 && $amountRow !== $amountItem){
            return false;
        }

        return true;
    }

    /**
     * Exact binding between one Instant Pay renewal order and one CSV row.
     * The same user may receive the same 4-digit payment code on different days:
     * tracking alone must never confirm a different/newer order.
     */
    function instantPayRenewOrderBindsCsv(array $item, array $row){
        return ($item['type']??'')==='تمدید' && instantPayOrderBindsCsv($item,$row);
    }

    function instantPayOrderBindsCsv(array $item, array $row){
        if(!in_array($item['type']??'', ['خرید','تمدید'], true)
            || ($row[9]??'') !== $item['type']
            || ($item['type']==='خرید' && trim($row[1]??'')!==trim($item['subname']??''))
            || ($item['type']==='تمدید' && rtrim(trim($row[1]??''),'/')!==rtrim(trim($item['sub']??''),'/'))
            || !instantPayInstantOrderMatchesCsvRow($item, $row)){
            return false;
        }

        $created = intval($item['created_at'] ?? 0);
        $csvCreated = intval($row[8] ?? 0);
        $code = intval($item['code'] ?? 0);
        $csvCode = intval($row[13] ?? 0);
        $amount = intval($item['amount'] ?? 0);
        $csvAmount = instantPayCsvRowAmountRial($row);

        if($created <= 0 || $csvCreated !== $created
            || $code <= 0 || $csvCode !== $code
            || $csvAmount !== $amount || $amount < 0
            || ($amount === 0 && (empty($item['free_request']) || (string)($row[12] ?? '') !== '0'
                || intval($row[11] ?? 0) !== 100 || empty($item['coupon_code'])
                || strtoupper(trim($row[10] ?? '')) !== $item['coupon_code']))){
            return false;
        }

        $plan = trim((string)($item['plan'] ?? ''));
        $csvPlan = trim((string)($row[2] ?? ''));

        if($plan !== '' && $csvPlan !== '' && $plan !== $csvPlan){
            return false;
        }

        return true;
    }

    /**
     * Restore a previously confirmed renewal for the authenticated status poll.
     * Reads existing CSV + provision evidence; never calls a mutating XUI API.
     * Returns a public paid item only when the order match is unique and verified.
     */
    function instantPayRecoverConfirmedRenewStatus(array $item, &$needsReview = null){
        $needsReview = false;
        $status = trim((string)($item['status'] ?? ''));

        if($status === 'paid' || $status === 'payment_received_provision_failed'
            || !in_array($item['type']??'', ['خرید','تمدید'],true)
            || !function_exists('xuiLoadPayments')){
            return null;
        }

        $payments = xuiLoadPayments();
        $matches = [];

        foreach($payments as $index => $row){
            if(!is_array($row) || trim((string)($row[6] ?? '')) !== 'تایید شد'){
                continue;
            }

            if(instantPayOrderBindsCsv($item, $row)){
                $matches[] = $index;

                if(count($matches) > 1){
                    return null;
                }
            }
        }

        if(count($matches) !== 1){
            return null;
        }

        $needsReview = true;
        $sync = instantPaySyncPaidFromConfirmedCsv($matches[0]);

        if(!empty($sync['ok'])
            && is_array($sync['item'] ?? null)
            && ($sync['item']['id'] ?? '') === ($item['id'] ?? '')){
            $needsReview = false;
            return $sync['item'];
        }

        return null;
    }

    function instantPayRenewProvisionEvidence(array $row, array $item){
        if(!in_array($row[9]??'', ['خرید','تمدید'],true)){
            return [
                'ok' => false,
                'code' => 'provision_not_verified',
                'error' => 'این مسیر فقط برای سفارش تمدید است',
            ];
        }

        if(!instantPayInstantOrderMatchesCsvRow($item, $row)){
            return [
                'ok' => false,
                'code' => 'order_binding_mismatch',
                'error' => 'شناسه سفارش Instant Pay با ردیف CSV تطابق ندارد',
            ];
        }

        if(trim((string)($row[6] ?? '')) !== 'تایید شد'){
            return [
                'ok' => false,
                'code' => 'provision_not_verified',
                'error' => 'رد CSV هنوز تأیید نهایی نشده است',
            ];
        }

        $csvLink = trim((string)($row[7] ?? ''));

        if(!instantPayLooksLikeSubscriptionLink($csvLink)){
            return [
                'ok' => false,
                'code' => 'provision_not_verified',
                'error' => 'لینک معتبر پس از تمدید در CSV موجود نیست',
            ];
        }

        if(!function_exists('xuiPaymentRowProvisionKey') || !function_exists('xuiRenewProvisionStoreRead')){
            return [
                'ok' => false,
                'code' => 'provision_not_verified',
                'error' => 'شواهد فعال‌سازی تمدید قابل بررسی نیست',
            ];
        }

        $provisionKey = xuiPaymentRowProvisionKey($row);
        $stored = xuiRenewProvisionStoreRead($provisionKey);

        if(!is_array($stored)){
            return [
                'ok' => false,
                'code' => 'provision_not_verified',
                'error' => 'شواهد موفقیت تمدید برای این سفارش یافت نشد',
            ];
        }

        $storedTxn = trim((string)($stored['transaction_id'] ?? ''));

        if($storedTxn !== '' && function_exists('xuiPaymentRowTransactionId')){
            $rowTxn = xuiPaymentRowTransactionId($row);

            if($storedTxn !== $rowTxn){
                return [
                    'ok' => false,
                    'code' => 'order_binding_mismatch',
                    'error' => 'شناسه تراکنش provision با سفارش CSV یکی نیست',
                ];
            }
        }

        $state = trim((string)($stored['state'] ?? ''));
        $result = is_array($stored['result'] ?? null) ? $stored['result'] : null;

        if($state === 'ambiguous_provision' || ($result !== null && empty($result['ok']))){
            return [
                'ok' => false,
                'code' => 'provision_failed',
                'error' => trim((string)($stored['error'] ?? ($result['error'] ?? 'تمدید اشتراک ناموفق بود'))),
            ];
        }

        if($state === 'processing'){
            return [
                'ok' => false,
                'code' => 'provision_in_progress',
                'error' => 'تمدید این سفارش هنوز در حال انجام است',
            ];
        }

        $verified = $state === 'done' && is_array($result) && !empty($result['ok']);

        if(!$verified){
            return [
                'ok' => false,
                'code' => 'provision_not_verified',
                'error' => 'موفقیت نهایی تمدید برای این سفارش تأیید نشده است',
            ];
        }

        $resultLink = trim((string)($result['link'] ?? ''));

        if(($row[9]==='خرید' && ($resultLink==='' || $storedTxn==='')) || ($resultLink !== '' && $resultLink !== $csvLink)){
            return [
                'ok' => false,
                'code' => 'order_binding_mismatch',
                'error' => 'لینک نتیجه تمدید با ردیف CSV سازگار نیست',
            ];
        }

        return [
            'ok' => true,
            'link' => $resultLink !== '' ? $resultLink : $csvLink,
            'result' => $result,
            'provision_key' => $provisionKey,
        ];
    }

    function instantPaySyncPaidFromConfirmedCsv($csvIndex){
        return instantPayWithStoreLock(static function() use ($csvIndex){
            return instantPaySyncPaidFromConfirmedCsvLocked($csvIndex);
        });
    }

    function instantPaySyncPaidFromConfirmedCsvLocked($csvIndex){
        if(!function_exists('xuiLoadPayments')){
            return ['ok' => false, 'error' => 'سیستم پرداخت در دسترس نیست'];
        }

        $csvIndex = intval($csvIndex);
        $payments = xuiLoadPayments();

        if(!isset($payments[$csvIndex]) || !is_array($payments[$csvIndex])){
            return ['ok' => false, 'error' => 'رد CSV پیدا نشد'];
        }

        $row = $payments[$csvIndex];
        $items = instantPayLoad();
        $matches = [];

        foreach($items as $i => $item){
            if(is_array($item) && instantPayOrderBindsCsv($item, $row)){
                $matches[] = $i;
            }
        }

        // Legacy/manual CSV rows may have no Instant Pay order. Never invent one.
        if(count($matches) === 0){
            return ['ok' => true, 'skipped' => true];
        }

        if(count($matches) !== 1){
            return [
                'ok' => false,
                'code' => 'order_binding_mismatch',
                'error' => 'بیش از یک سفارش مطابق با این پرداخت پیدا شد',
            ];
        }

        $idx = $matches[0];
        $orderId = trim((string)($items[$idx]['id'] ?? ''));

        if($orderId === ''){
            return ['ok' => false, 'code' => 'order_binding_mismatch', 'error' => 'شناسه سفارش معتبر نیست'];
        }

        $currentStatus = trim((string)($items[$idx]['status'] ?? ''));

        if($currentStatus === 'paid'){
            return [
                'ok' => true,
                'already' => true,
                'item' => instantPayPublicView($items[$idx]),
            ];
        }

        if($currentStatus === 'payment_received_provision_failed'){
            return [
                'ok' => false,
                'code' => 'provision_failed',
                'error' => trim((string)($items[$idx]['provision_error'] ?? 'تمدید اشتراک ناموفق بود')),
                'item' => instantPayPublicView($items[$idx]),
            ];
        }

        $evidence = instantPayRenewProvisionEvidence($row, $items[$idx]);

        if(empty($evidence['ok'])){
            $code = trim((string)($evidence['code'] ?? 'provision_not_verified'));

            if($code === 'provision_in_progress' && instantPayShouldApplyStatus($currentStatus, 'processing')){
                $items[$idx]['status'] = 'processing';
                $items[$idx]['message'] = 'در حال تمدید اشتراک…';
                $items[$idx]['csv_index'] = $csvIndex;
                $items[$idx]['csv_purged'] = false;

                if(!instantPaySave($items)){
                    return [
                        'ok' => false,
                        'code' => 'persist_failed',
                        'error' => 'ذخیره وضعیت processing ناموفق بود',
                    ];
                }

                return [
                    'ok' => true,
                    'processing' => true,
                    'item' => instantPayPublicView($items[$idx]),
                ];
            }

            return $evidence;
        }

        if(!instantPayShouldApplyStatus($currentStatus, 'paid')){
            return [
                'ok' => true,
                'already' => true,
                'item' => instantPayPublicView($items[$idx]),
            ];
        }

        $link = trim((string)($evidence['link'] ?? ''));
        $items[$idx]['status'] = 'paid';
        $items[$idx]['paid_at'] = intval($items[$idx]['paid_at'] ?? time());
        $items[$idx]['csv_index'] = $csvIndex;
        $items[$idx]['csv_purged'] = false;
        $items[$idx]['link'] = $link;
        $items[$idx]['message'] = !empty($items[$idx]['free_request']) ? 'تخفیف کامل اعمال شد' : 'پرداخت تأیید شد';
        $items[$idx]['provision_synced_at'] = time();
        instantPayApplyRenewProvisionMeta($items[$idx], is_array($evidence['result'] ?? null) ? $evidence['result'] : []);

        if(!instantPaySave($items)){
            return [
                'ok' => false,
                'code' => 'persist_failed',
                'error' => 'ذخیره وضعیت paid پس از تأیید تمدید ناموفق بود',
            ];
        }

        $items = instantPayLoad();

        foreach($items as $i => $item){
            if(($item['id'] ?? '') === $orderId){
                $idx = $i;
                break;
            }
        }

        if($idx < 0 || !isset($items[$idx])){
            return [
                'ok' => false,
                'code' => 'persist_failed',
                'error' => 'سفارش پس از ذخیره paid یافت نشد',
            ];
        }

        return [
            'ok' => true,
            'item' => instantPayPublicView($items[$idx]),
            'synced' => true,
        ];
    }

    function instantPayApplyRenewProvisionMeta(array &$item, array $result){
        if(trim((string)($item['type'] ?? '')) !== 'تمدید'){
            return;
        }

        $message = trim((string)($result['user_renew_message'] ?? ''));

        if($message !== ''){
            $item['user_renew_message'] = $message;
        }

        $outcome = trim((string)($result['renew_outcome'] ?? ''));

        if($outcome !== ''){
            $item['renew_outcome'] = $outcome;
            $item['queued_behind'] = !empty($result['queued_behind']);
        }

        $reserveId = trim((string)($result['renew_reserve_id'] ?? ''));

        if($reserveId !== ''){
            $item['renew_reserve_id'] = $reserveId;
        }
    }

    function instantPayPublicView($item){
        if(!is_array($item)){
            return null;
        }

        $expires = intval($item['expires_at'] ?? 0);
        $now = time();
        $remaining = max(0, $expires - $now);
        $amount = intval($item['amount'] ?? 0); // ریال
        $baseRial = intval($item['base_amount'] ?? 0); // ریال
        $planToman = intval($item['plan_toman'] ?? 0);

        // سازگاری با سفارش‌های قدیمی تومان‌محور
        $currency = strtolower(trim((string)($item['currency'] ?? 'rial')));
        if($currency !== 'rial' && $amount > 0 && $amount < 1000000){
            $amount = $amount * 10;
            if($baseRial > 0 && $baseRial < 1000000){
                $baseRial = $baseRial * 10;
            }
        }

        if($baseRial <= 0){
            $baseRial = $amount > 0 ? (intdiv($amount, 10000) * 10000 + 10000) : 0;
        }

        if($planToman <= 0 && $baseRial > 0){
            $planToman = intdiv($baseRial, 10);
        }

        $saved = max(0, $baseRial - $amount);
        $ready = (($item['status'] ?? '') === 'paid');
        // Older manual confirmations sometimes lost the reservation metadata.
        if($ready && ($item['type']??'')==='تمدید' && empty($item['renew_outcome'])){
            foreach(xuiLoadPayments() as $row){
                if(!instantPayRenewOrderBindsCsv($item,$row)) continue;
                $ev=instantPayRenewProvisionEvidence($row,$item);
                if(!empty($ev['ok'])) instantPayApplyRenewProvisionMeta($item,$ev['result']);
                break;
            }
        }

        return [
            'id' => $item['id'] ?? '',
            'status' => $item['status'] ?? '',
            'ready' => $ready,
            'currency' => 'rial',
            'amount' => $amount,
            'amount_toman' => intdiv($amount, 10),
            'amount_text' => number_format($amount) . ' ریال',
            'amount_toman_text' => number_format(intdiv($amount, 10)) . ' تومان',
            'base_amount' => $baseRial,
            'base_text' => $baseRial > 0 ? (number_format($baseRial) . ' ریال') : '',
            'plan_toman' => $planToman,
            'plan_toman_text' => $planToman > 0 ? (number_format($planToman) . ' تومان') : '',
            'saved' => $saved,
            'saved_text' => $saved > 0 ? (number_format($saved) . ' ریال') : '',
            'code' => str_pad((string)intval($item['code'] ?? 0), 4, '0', STR_PAD_LEFT),
            'card' => $item['card'] ?? '',
            'card_name' => $item['card_name'] ?? '',
            'plan' => $item['plan'] ?? '',
            'subname' => $item['subname'] ?? '',
            'sub' => $item['sub'] ?? '',
            'type' => $item['type'] ?? 'خرید',
            'expires_at' => $expires,
            'remaining' => $remaining,
            'link' => $item['link'] ?? '',
            'message' => $item['message'] ?? '',
            'user_renew_message' => $item['user_renew_message'] ?? '',
            'renew_outcome' => $item['renew_outcome'] ?? '',
            'queued_behind' => !empty($item['queued_behind']),
            'renew_reserve_id' => $item['renew_reserve_id'] ?? '',
            'payment_received_at' => intval($item['payment_received_at'] ?? 0),
            'provision_failed_at' => intval($item['provision_failed_at'] ?? 0),
            'provision_error' => $item['provision_error'] ?? '',
            'provision_code' => $item['provision_code'] ?? '',
            'matched_amount' => intval($item['matched_amount'] ?? 0),
        ];
    }

    function instantPayGet($id){
        // Poll an atomic snapshot without waiting for a slow provisioning request.
        $id = trim((string)$id);
        foreach(instantPayLoad() as $item){
            if(($item['id'] ?? '') === $id){
                if(($item['status']??'')==='waiting' && intval($item['expires_at']??0)<time()){
                    $item['status']='expired';
                }
                return $item;
            }
        }

        return null;
    }

    function instantPayCreate($opts){
        return instantPayWithStoreLock(static function() use ($opts){
            return instantPayCreateLocked($opts);
        });
    }

    function instantPayCreateLocked($opts){
        $username = trim((string)($opts['user'] ?? ''));
        $type = trim((string)($opts['type'] ?? 'خرید'));
        $planValue = trim((string)($opts['plan'] ?? ''));
        $subname = trim((string)($opts['subname'] ?? ''));
        $sub = trim((string)($opts['sub'] ?? ''));
        $card = trim((string)($opts['card'] ?? ''));
        $cardName = trim((string)($opts['card_name'] ?? ''));
        $plans = $opts['plans'] ?? [];
        $couponCode = trim((string)($opts['coupon_code'] ?? ''));
        $discountPercent = intval($opts['discount_percent'] ?? 0);
        $discountSource = trim((string)($opts['discount_source'] ?? ''));
        $discountFinalThousands = intval($opts['discount_final_thousands'] ?? 0);

        $free = !empty($opts['free_order_id']) && !empty($opts['free_request'])
            && $couponCode !== '' && $discountPercent === 100;
        if($username === '' || $planValue === '' || (!$free && $card === '')){
            return ['ok' => false, 'error' => 'اطلاعات سفارش ناقص است'];
        }

        if($type === 'خرید'){
            if(strlen($subname) < 5 || strlen($subname) > 20){
                return ['ok' => false, 'error' => 'نام کانفیگ باید بین ۵ تا ۲۰ کاراکتر باشد'];
            }

            if(!preg_match('/^[a-zA-Z0-9._-]+$/', $subname)){
                return ['ok' => false, 'error' => 'نام کانفیگ فقط حروف لاتین، عدد و . _ -'];
            }
        }
        else{
            if($sub === ''){
                return ['ok' => false, 'error' => 'لینک اشتراک الزامی است'];
            }

            $validDomains = [
                'vip.boozhaan.ir',
                'vip2.boozhaan.ir',
                'vip3.boozhaan.ir',
                'vip4.boozhaan.ir'
            ];
            $okDomain = false;

            foreach($validDomains as $domain){
                if(stripos($sub, $domain) !== false){
                    $okDomain = true;
                    break;
                }
            }

            if(!$okDomain && !preg_match('/^[A-Za-z0-9]{8,32}$/', $sub)){
                return ['ok' => false, 'error' => 'لینک اشتراک صحیح نیست'];
            }
        }

        $plan = instantPayFindPlan($planValue, $plans);

        if(!$plan){
            return ['ok' => false, 'error' => 'پلن انتخاب‌شده معتبر نیست'];
        }

        if($type === 'تمدید' && function_exists('pnvValidateRenewPlanCategory')){
            $categoryCheck = pnvValidateRenewPlanCategory($username, $sub, $planValue, $plans);

            if(empty($categoryCheck['ok'])){
                return $categoryCheck;
            }
        }

        $priceThousands = intval($plan['price'] ?? 0);

        if($discountFinalThousands > 0 && $discountSource === 'admin_discount'){
            $priceThousands = max(0, $discountFinalThousands);
        }
        elseif($discountPercent > 0 && $discountPercent <= 100 && function_exists('couponApplyDiscountThousands')){
            $priceThousands = couponApplyDiscountThousands($priceThousands, $discountPercent);
        }

        if($priceThousands < 0 || ($priceThousands === 0) !== $free){
            return ['ok'=>false,'error'=>'مبلغ سفارش معتبر نیست. صفحه را تازه‌سازی و کد را دوباره بررسی کنید.'];
        }

        $items = instantPayExpireDue();

        $createOpts = [
            'user' => $username,
            'type' => $type,
            'plan' => $planValue,
            'subname' => $subname,
            'sub' => $sub,
            'card' => $card,
            'coupon_code' => $couponCode,
            'discount_percent' => $discountPercent,
            'discount_source' => $discountSource,
            'discount_final_thousands' => $discountFinalThousands,
        ];

        $reusable = $free ? null : instantPayFindReusableWaiting($username, $createOpts, $items);

        if(is_array($reusable)){
            return [
                'ok' => true,
                'item' => instantPayPublicView($reusable),
                'reused' => true,
            ];
        }

        // فقط یک درخواست درحال‌انجام برای هر نوع (خرید/تمدید)
        if(!$free) $items = instantPaySupersedeUserWaiting($username, $type, null, $items);

        $code = instantPayAllocateCode($items);

        if($code === null){
            return ['ok' => false, 'error' => 'کد یکتا در دسترس نیست؛ کمی بعد دوباره تلاش کنید'];
        }

        $baseToman = instantPayBaseToman($priceThousands);
        $baseRial = instantPayBaseRial($priceThousands);
        $amount = $free ? 0 : instantPayBuildAmountRial($baseRial, $code);
        $now = time();
        $expires = $now + instantPayWindowSeconds();

        $target = ($type === 'تمدید') ? $sub : $subname;
        $planLabel = $planValue;

        if($discountPercent > 0 && function_exists('couponBuildPlanLabel')){
            $planLabel = couponBuildPlanLabel($plan, $discountPercent);
        }

        // ردیف CSV برای تأیید خودکار بعدی
        $row = [
            $username,
            $target,
            $planLabel,
            'AUTO-' . $code,
            '',
            '',
            'درحال بررسی',
            '',
            $now,
            $type,
            $couponCode !== '' ? strtoupper($couponCode) : '',
            $discountPercent,
            $amount,
            $code
        ];

        $payments = xuiLoadPayments();
        $payments[] = $row;
        $csvIndex = count($payments) - 1;
        if(!xuiSavePayments($payments)){
            return ['ok'=>false,'error'=>'ثبت فاکتور ناموفق بود. مبلغی واریز نکنید.'];
        }

        $item = [
            'id' => $free ? $opts['free_order_id'] : instantPayNewId(),
            'user' => $username,
            'type' => $type,
            'subname' => $subname,
            'sub' => $sub,
            'plan' => $planLabel,
            'plan_value' => $planValue,
            'card' => $card,
            'card_name' => $cardName,
            'amount' => $amount,
            'base_amount' => $baseRial,
            'plan_toman' => $baseToman,
            'currency' => 'rial',
            'code' => $code,
            'status' => 'waiting',
            'created_at' => $now,
            'expires_at' => $expires,
            'csv_index' => $csvIndex,
            'coupon_code' => $couponCode,
            'discount_percent' => $discountPercent,
            'discount_source' => $discountSource,
            'discount_final_thousands' => $discountFinalThousands,
            'link' => '',
            'message' => ''
        ];

        if($free) $item['free_request'] = $opts['free_request'];
        $items[] = $item;
        if(!instantPaySave($items)){
            if($free){
                // Under the store lock, remove only our uncommitted invoice.
                $saved = xuiLoadPayments();
                if(isset($saved[$csvIndex]) && instantPayOrderBindsCsv($item,$saved[$csvIndex])){
                    array_splice($saved,$csvIndex,1);
                    xuiSavePayments($saved);
                }
            }
            return ['ok'=>false,'error'=>'ثبت سفارش ناموفق بود. مبلغی واریز نکنید.'];
        }

        // اطلاع تلگرام فقط بعد از تأیید پرداخت ارسال می‌شود (نه در شروع مهلت)

        return [
            'ok' => true,
            'item' => instantPayPublicView($item)
        ];
    }

    function instantPayMarkPaid($id, $meta = [], $opts = []){
        return instantPayWithStoreLock(static function() use ($id, $meta, $opts){
            return instantPayMarkPaidLocked($id, $meta, $opts);
        });
    }

    function instantPayMarkPaidLocked($id, $meta = [], $opts = []){
        $force = !empty($opts['force']);
        $items = instantPayExpireDue();
        $id = trim((string)$id);
        $found = null;
        $idx = -1;

        foreach($items as $i => $item){
            if(($item['id'] ?? '') === $id){
                $found = $item;
                $idx = $i;
                break;
            }
        }

        if(!$found){
            return ['ok' => false, 'error' => 'سفارش پیدا نشد'];
        }

        if(($found['status'] ?? '') === 'paid'){
            return ['ok' => true, 'already' => true, 'item' => instantPayPublicView($found)];
        }

        $csvIndexPrecheck = instantPayResolveCsvIndex($found);

        if($csvIndexPrecheck >= 0 && function_exists('xuiLoadPayments')){
            $paymentsPrecheck = xuiLoadPayments();

            if(isset($paymentsPrecheck[$csvIndexPrecheck]) && trim((string)($paymentsPrecheck[$csvIndexPrecheck][6] ?? '')) === 'تایید شد'){
                $syncPrecheck = instantPaySyncPaidFromConfirmedCsv($csvIndexPrecheck);

                if(!empty($syncPrecheck['ok']) && !empty($syncPrecheck['item']) && ($syncPrecheck['item']['status'] ?? '') === 'paid'){
                    return [
                        'ok' => true,
                        'already' => true,
                        'item' => $syncPrecheck['item'],
                        'synced' => !empty($syncPrecheck['synced']),
                    ];
                }

                if(!empty($syncPrecheck['processing']) && ($syncPrecheck['item']['status'] ?? '') === 'processing'){
                    return [
                        'ok' => false,
                        'code' => 'provision_in_progress',
                        'error' => $syncPrecheck['error'] ?? 'تمدید این سفارش هنوز در حال انجام است',
                        'item' => $syncPrecheck['item'],
                    ];
                }
            }
        }

        if(($found['status'] ?? '') === 'processing' || ($found['status'] ?? '') === 'payment_received'){
            if(!$force){
                return [
                    'ok' => false,
                    'code' => 'provision_in_progress',
                    'error' => 'تمدید این سفارش در حال انجام است',
                    'item' => instantPayPublicView($found),
                ];
            }

            if($csvIndexPrecheck >= 0){
                $syncActive = instantPaySyncPaidFromConfirmedCsv($csvIndexPrecheck);

                if(!empty($syncActive['ok']) && !empty($syncActive['item'])){
                    if(($syncActive['item']['status'] ?? '') === 'paid'){
                        return [
                            'ok' => true,
                            'already' => true,
                            'item' => $syncActive['item'],
                            'synced' => !empty($syncActive['synced']),
                        ];
                    }

                    if(!empty($syncActive['processing'])){
                        return [
                            'ok' => false,
                            'code' => 'provision_in_progress',
                            'error' => $syncActive['error'] ?? 'تمدید این سفارش هنوز در حال انجام است',
                            'item' => $syncActive['item'],
                        ];
                    }
                }

                if(($syncActive['code'] ?? '') === 'provision_failed'){
                    return $syncActive;
                }
            }

            return [
                'ok' => false,
                'code' => 'provision_in_progress',
                'error' => 'تمدید این سفارش در حال انجام است؛ اجرای مجدد متوقف شد',
                'item' => instantPayPublicView($found),
            ];
        }

        if(($found['status'] ?? '') === 'payment_received_provision_failed'){
            if(!$force){
                return [
                    'ok' => false,
                    'error' => 'واریز ثبت شده است؛ برای تلاش مجدد فعال‌سازی از مسیر پشتیبانی/ادمین استفاده کنید',
                    'code' => 'provision_retry_required',
                ];
            }
        }

        if(!$force && !instantPayItemMatchable($found)){
            return ['ok' => false, 'error' => 'سفارش قابل تأیید نیست (' . ($found['status'] ?? '') . ')'];
        }

        if($force && ($found['status'] ?? '') === 'cancelled'){
            $csvIndexCheck = instantPayResolveCsvIndex($found);

            if($csvIndexCheck < 0){
                return ['ok' => false, 'error' => 'سفارش لغو شده است'];
            }

            $items[$idx]['status'] = 'expired';
            $items[$idx]['message'] = 'بازیابی برای تأیید واریز';
            $items[$idx]['csv_index'] = $csvIndexCheck;
            $items[$idx]['csv_purged'] = false;

            if(!instantPaySave($items)){
                return [
                    'ok' => false,
                    'code' => 'persist_failed',
                    'error' => 'ذخیره بازیابی سفارش لغوشده ناموفق بود',
                ];
            }

            $found = $items[$idx];
        }

        $csvIndex = instantPayResolveCsvIndex($found);

        if($csvIndex < 0){
            return ['ok' => false, 'error' => 'ایندکس پرداخت نامعتبر است'];
        }

        // تاریخ/ساعت را برای لاگ پر می‌کنیم
        $payments = xuiLoadPayments();

        if(!empty($found['free_request']) && (!isset($payments[$csvIndex])
            || !instantPayOrderBindsCsv($found, $payments[$csvIndex]))){
            return ['ok'=>false,'error'=>'تطبیق فاکتور رایگان ناموفق بود'];
        }

        if(isset($payments[$csvIndex])){
            $nowParts = pnvNowParts();
            $payments[$csvIndex][4] = $meta['date'] ?? $nowParts['date'];
            $payments[$csvIndex][5] = $meta['time'] ?? $nowParts['time'];
            xuiSavePayments($payments);
        }

        $matchedAmount = intval($meta['amount'] ?? 0);
        $items[$idx]['status'] = 'payment_received';
        $items[$idx]['payment_received_at'] = time();
        $items[$idx]['matched_amount'] = $matchedAmount;
        $items[$idx]['matched_text'] = mb_strcut((string)($meta['text'] ?? ''), 0, 500, 'UTF-8');
        $items[$idx]['message'] = 'واریز تأیید شد؛ در حال فعال‌سازی اشتراک…';

        if(!instantPaySave($items)){
            return [
                'ok' => false,
                'code' => 'persist_failed',
                'error' => 'ذخیره وضعیت payment_received ناموفق بود',
            ];
        }

        $items[$idx]['status'] = 'processing';
        $items[$idx]['message'] = 'در حال صدور اشتراک…';

        if(!instantPaySave($items)){
            return [
                'ok' => false,
                'code' => 'persist_failed',
                'error' => 'ذخیره وضعیت processing ناموفق بود',
            ];
        }

        $result = xuiApprovePaymentIndex($csvIndex, $found['type'] ?? 'خرید');

        // دوباره بخوان (ممکن است همزمان تغییر کرده باشد)
        $items = instantPayLoad();
        $idx = -1;
        foreach($items as $i => $item){
            if(($item['id'] ?? '') === $id){
                $idx = $i;
                break;
            }
        }
        if($idx < 0){
            return ['ok' => false, 'error' => 'سفارش بعد از پردازش پیدا نشد'];
        }

        if(empty($result['ok'])){
            $provisionCode = trim((string)($result['code'] ?? ''));

            if($provisionCode === 'persist_failed' && !empty($result['recoverable'])){
                $items[$idx]['status'] = 'payment_received';
                $items[$idx]['message'] = 'واریز ثبت شد؛ ذخیره نهایی سفارش ناقص بود و با تلاش مجدد تکمیل می‌شود';
                $items[$idx]['provision_code'] = $provisionCode;
                $items[$idx]['provision_error'] = $result['error'] ?? '';

                if(!instantPaySave($items)){
                    return [
                        'ok' => false,
                        'code' => 'persist_failed',
                        'error' => 'ذخیره وضعیت recoverable ناموفق بود',
                    ];
                }

                return $result;
            }

            $items[$idx]['status'] = 'payment_received_provision_failed';
            $items[$idx]['provision_failed_at'] = time();
            $items[$idx]['provision_error'] = $result['error'] ?? 'فعال‌سازی اشتراک ناموفق بود';
            $items[$idx]['provision_code'] = $provisionCode;
            $items[$idx]['message'] = 'واریز شما ثبت شد اما فعال‌سازی اشتراک انجام نشد. نیازی به پرداخت مجدد نیست.';
            if($matchedAmount <= 0){
                $items[$idx]['matched_amount'] = intval($items[$idx]['matched_amount'] ?? 0);
            }

            if(!instantPaySave($items)){
                return [
                    'ok' => false,
                    'code' => 'persist_failed',
                    'error' => 'ذخیره خطای provision ناموفق بود',
                ];
            }

            return array_merge($result, [
                'item' => instantPayPublicView($items[$idx]),
            ]);
        }

        // فقط وقتی کانفیگ آماده است «paid» می‌شود
        if(($items[$idx]['status'] ?? '') === 'paid'){
            return [
                'ok' => true,
                'already' => true,
                'item' => instantPayPublicView($items[$idx]),
                'provision' => $result,
            ];
        }

        $items[$idx]['status'] = 'paid';
        $items[$idx]['paid_at'] = time();
        $items[$idx]['link'] = $result['link'] ?? ($found['sub'] ?? '');
        $items[$idx]['message'] = !empty($items[$idx]['free_request']) ? 'تخفیف کامل اعمال شد' : 'پرداخت تأیید شد';
        instantPayApplyRenewProvisionMeta($items[$idx], is_array($result) ? $result : []);
        $items[$idx]['matched_amount'] = intval($meta['amount'] ?? 0);
        $items[$idx]['matched_text'] = mb_strcut((string)($meta['text'] ?? ''), 0, 500, 'UTF-8');

        if(!instantPaySave($items)){
            return [
                'ok' => false,
                'code' => 'persist_failed',
                'error' => 'ذخیره وضعیت paid ناموفق بود',
                'provision' => $result,
            ];
        }

        if(!empty($found['coupon_code']) || !empty($found['discount_source'])){
            if(!function_exists('checkoutMarkDiscountPaid')){
                require_once __DIR__ . '/pnv_campaign_bootstrap.php';
            }

            checkoutMarkDiscountPaid($found);
        }

        // اطلاع‌رسانی تلگرام فقط بعد از تأیید نهایی
        if(function_exists('telegramNotifyNewPayment')){
            try{
                $payments = xuiLoadPayments();
                $notifyRow = $payments[$csvIndex] ?? null;

                if(!is_array($notifyRow)){
                    $nowParts = pnvNowParts();
                    $notifyRow = [
                        $found['user'] ?? '',
                        ($found['type'] ?? '') === 'تمدید' ? ($found['sub'] ?? '') : ($found['subname'] ?? ''),
                        $found['plan'] ?? '',
                        'AUTO-' . ($found['code'] ?? ''),
                        $meta['date'] ?? $nowParts['date'],
                        $meta['time'] ?? $nowParts['time'],
                        'تایید شد',
                        $items[$idx]['link'] ?? '',
                        intval($found['created_at'] ?? time()),
                        $found['type'] ?? 'خرید',
                        $found['coupon_code'] ?? '',
                        intval($found['discount_percent'] ?? 0),
                        intval($found['amount'] ?? 0),
                        $found['code'] ?? ''
                    ];
                }

                telegramNotifyNewPayment($found['type'] ?? 'خرید', $notifyRow, ['confirmed' => true]);
            }catch(Throwable $e){
                error_log('instant pay telegram confirm notify failed: ' . $e->getMessage());
            }
        }

        return [
            'ok' => true,
            'item' => instantPayPublicView($items[$idx]),
            'provision' => $result
        ];
    }

    function instantPayMarkPaidFromCsv($csvIndex, $meta = []){
        if(!function_exists('xuiLoadPayments')){
            return ['ok' => false, 'error' => 'سیستم پرداخت در دسترس نیست'];
        }

        $csvIndex = intval($csvIndex);
        $payments = xuiLoadPayments();

        if(!isset($payments[$csvIndex]) || !is_array($payments[$csvIndex])){
            return ['ok' => false, 'error' => 'رد CSV پیدا نشد'];
        }

        $row = $payments[$csvIndex];

        if(!instantPayCsvRowPending($row)){
            $status = trim((string)($row[6] ?? ''));

            if($status === 'تایید شد'){
                $sync = instantPaySyncPaidFromConfirmedCsv($csvIndex);

                if(!empty($sync['ok'])){
                    return array_merge($sync, ['already' => true]);
                }

                return [
                    'ok' => false,
                    'error' => $sync['error'] ?? 'همگام‌سازی سفارش Instant Pay با تأیید CSV ناموفق بود',
                    'code' => $sync['code'] ?? 'provision_not_verified',
                ];
            }

            if(instantPayCsvRowAdminAwaitingApproval($row) && function_exists('xuiApprovePaymentIndex')){
                if(isset($payments[$csvIndex])){
                    $nowParts = pnvNowParts();
                    $payments[$csvIndex][4] = $meta['date'] ?? $nowParts['date'];
                    $payments[$csvIndex][5] = $meta['time'] ?? $nowParts['time'];
                    xuiSavePayments($payments);
                }

                $result = xuiApprovePaymentIndex($csvIndex, trim((string)($row[9] ?? 'خرید')));

                if(empty($result['ok'])){
                    return $result;
                }

                return [
                    'ok' => true,
                    'provision' => $result,
                    'link' => $result['link'] ?? '',
                ];
            }

            return ['ok' => false, 'error' => 'رد CSV قابل تأیید نیست (' . $status . ')'];
        }

        $user = trim((string)($row[0] ?? ''));
        $tracking = trim((string)($row[3] ?? ''));
        $jsonItem = instantPayFindJsonByTracking($user, $tracking);

        if(is_array($jsonItem) && !empty($jsonItem['id'])){
            $items = instantPayLoad();

            foreach($items as $i => $item){
                if(($item['id'] ?? '') !== ($jsonItem['id'] ?? '')){
                    continue;
                }

                $items[$i]['csv_index'] = $csvIndex;
                $items[$i]['csv_purged'] = false;

                if(($items[$i]['status'] ?? '') === 'failed'){
                    $items[$i]['status'] = 'expired';
                    $items[$i]['message'] = 'تلاش مجدد تأیید خودکار';
                }

                instantPaySave($items);
                break;
            }

            return instantPayMarkPaid($jsonItem['id'], $meta, ['force' => true]);
        }

        if(isset($payments[$csvIndex])){
            $nowParts = pnvNowParts();
            $payments[$csvIndex][4] = $meta['date'] ?? $nowParts['date'];
            $payments[$csvIndex][5] = $meta['time'] ?? $nowParts['time'];
            xuiSavePayments($payments);
        }

        $result = xuiApprovePaymentIndex($csvIndex, trim((string)($row[9] ?? 'خرید')));

        if(empty($result['ok'])){
            return $result;
        }

        $paidItem = [
            'id' => instantPayNewId(),
            'user' => $user,
            'type' => trim((string)($row[9] ?? 'خرید')),
            'subname' => (trim((string)($row[9] ?? '')) === 'تمدید') ? '' : trim((string)($row[1] ?? '')),
            'sub' => (trim((string)($row[9] ?? '')) === 'تمدید') ? trim((string)($row[1] ?? '')) : '',
            'plan' => trim((string)($row[2] ?? '')),
            'amount' => instantPayCsvRowAmountRial($row),
            'currency' => 'rial',
            'code' => intval($row[13] ?? 0),
            'status' => 'paid',
            'created_at' => intval($row[8] ?? time()),
            'expires_at' => intval($row[8] ?? time()),
            'paid_at' => time(),
            'csv_index' => $csvIndex,
            'link' => $result['link'] ?? '',
            'message' => 'پرداخت تأیید شد (CSV)',
            'matched_amount' => intval($meta['amount'] ?? instantPayCsvRowAmountRial($row)),
        ];

        $items = instantPayLoad();
        $items[] = $paidItem;
        instantPaySave($items);

        if(function_exists('telegramNotifyNewPayment')){
            try{
                $payments = xuiLoadPayments();
                $notifyRow = $payments[$csvIndex] ?? $row;
                telegramNotifyNewPayment($paidItem['type'], $notifyRow, ['confirmed' => true]);
            }catch(Throwable $e){
                error_log('instant pay csv telegram notify failed: ' . $e->getMessage());
            }
        }

        return [
            'ok' => true,
            'item' => instantPayPublicView($paidItem),
            'provision' => $result,
            'matched_via' => 'csv',
        ];
    }

    function instantPayTryDepositAmount($amount, $text, $meta = []){
        $amount = intval($amount);

        if($amount <= 0){
            return null;
        }

        $payload = [
            'amount' => $amount,
            'text' => $text,
            'date' => $meta['date'] ?? '',
            'time' => $meta['time'] ?? '',
        ];

        $item = instantPayMatchAmountExact($amount);

        if(!$item){
            $item = instantPayMatchAmount($amount);
        }

        if(is_array($item) && !empty($item['id'])){
            $result = instantPayMarkPaid($item['id'], $payload);
            $result['matched_amount'] = $amount;
            $result['matched_via'] = 'json';

            if(!empty($result['ok'])){
                return $result;
            }
        }

        $csvMatch = instantPayFindCsvMatchByAmount($amount);

        if(!is_array($csvMatch)){
            return null;
        }

        $result = instantPayMarkPaidFromCsv($csvMatch['csv_index'], $payload);
        $result['matched_amount'] = $amount;
        if(empty($result['matched_via'])){
            $result['matched_via'] = 'csv';
        }

        return $result;
    }

    function instantPayMatchDebugSnapshot($amounts = []){
        $items = instantPayLoad();
        $now = time();
        $waiting = 0;
        $grace = 0;
        $csvPending = 0;

        foreach($items as $item){
            $st = (string)($item['status'] ?? '');

            if($st === 'waiting' && intval($item['expires_at'] ?? 0) >= $now){
                $waiting++;
            }

            if(in_array($st, ['waiting', 'expired', 'failed'], true) && instantPayItemMatchable($item, $now)){
                $grace++;
            }
        }

        if(function_exists('xuiLoadPayments')){
            foreach(xuiLoadPayments() as $row){
                if(instantPayCsvRowPending($row)){
                    $csvPending++;
                }
            }
        }

        return [
            'waiting' => $waiting,
            'matchable' => $grace,
            'csv_pending' => $csvPending,
            'amounts' => array_values(array_map('intval', (array)$amounts)),
        ];
    }

    function instantPayNormalizeItemAmountRial($item){
        $itemAmount = intval($item['amount'] ?? 0);
        $currency = strtolower(trim((string)($item['currency'] ?? 'rial')));

        // سفارش‌های قدیمی تومان‌محور
        if($currency !== 'rial' && $itemAmount > 0 && $itemAmount < 1000000){
            $itemAmount *= 10;
        }

        return $itemAmount;
    }

    function instantPayMatchAmount($amountRial){
        $amountRial = intval($amountRial);

        if($amountRial <= 0){
            return null;
        }

        $items = instantPayExpireDue();
        $code = str_pad((string)($amountRial % 10000), 4, '0', STR_PAD_LEFT);
        $now = time();
        $candidates = [];

        foreach($items as $item){
            if(!empty($item['free_request']) || !instantPayItemMatchable($item, $now)){
                continue;
            }

            $itemAmount = instantPayNormalizeItemAmountRial($item);

            if($itemAmount === $amountRial){
                return $item;
            }

            // اگر پیام مبلغ را به تومان آورده (بدون تبدیل)
            if($itemAmount > 0 && intdiv($itemAmount, 10) === $amountRial){
                return $item;
            }

            if(str_pad((string)intval($item['code'] ?? 0), 4, '0', STR_PAD_LEFT) === $code){
                $candidates[] = $item;
            }
        }

        if(count($candidates) === 1){
            return $candidates[0];
        }

        return null;
    }

    /**
     * مبالغ استخراج‌شده را به کاندیدهای ریالی گسترش می‌دهد
     * (عدد بدون واحد ممکن است تومان باشد).
     * برای پیام پست‌بانک گسترش ×۱۰ انجام نمی‌شود.
     */
    function instantPayExpandAmountCandidates($amounts, $opts = []){
        $allowTomanGuess = empty($opts['rial_only']);
        $out = [];

        foreach($amounts as $amount){
            $amount = intval($amount);

            if($amount <= 0){
                continue;
            }

            $out[$amount] = true;

            if($allowTomanGuess && $amount <= 50000000){
                $asRial = $amount * 10;

                if($asRial > $amount){
                    $out[$asRial] = true;
                }
            }
        }

        $list = array_map('intval', array_keys($out));
        rsort($list, SORT_NUMERIC);
        return $list;
    }

    function instantPayHandleDepositText($text, $meta = []){
        $text = trim((string)$text);

        if($text === ''){
            return ['ok' => false, 'error' => 'متن خالی'];
        }

        if(!baleLooksLikeDeposit($text)){
            return ['ok' => false, 'error' => 'شبیه پیام واریز نیست', 'ignored' => true];
        }

        $amounts = baleExtractRialAmounts($text);

        if(count($amounts) === 0){
            return ['ok' => false, 'error' => 'مبلغی در پیام پیدا نشد'];
        }

        // پیام پست‌بانک: مبالغ ریال‌اند؛ «مانده» را از قبل حذف کرده‌ایم
        $rialOnly = function_exists('baleLooksLikePostBankNotice') && baleLooksLikePostBankNotice($text);
        $candidates = instantPayExpandAmountCandidates($amounts, ['rial_only' => $rialOnly]);

        foreach($candidates as $amount){
            $result = instantPayTryDepositAmount($amount, $text, [
                'date' => $meta['date'] ?? '',
                'time' => $meta['time'] ?? '',
            ]);

            if(!is_array($result)){
                continue;
            }

            $result['parsed_amounts'] = $amounts;
            return $result;
        }

        return [
            'ok' => false,
            'error' => instantPayDepositNoMatchError($amounts, $candidates),
            'amounts' => $amounts,
            'candidates' => $candidates,
            'debug' => instantPayMatchDebugSnapshot($amounts),
        ];
    }

    function instantPayDepositNoMatchError($amounts, $candidates = []){
        $items = instantPayLoad();
        $now = time();

        foreach((array)$amounts as $amount){
            $amount = intval($amount);

            if($amount <= 0){
                continue;
            }

            $csvMatch = instantPayFindCsvMatchByAmount($amount);

            if(is_array($csvMatch)){
                return 'رد CSV پیدا شد ولی تأیید خودکار ناموفق بود؛ دوباره فوروارد کنید یا از ادمین تأیید کنید.';
            }

            foreach($items as $item){
                $itemAmount = instantPayNormalizeItemAmountRial($item);

                if($itemAmount !== $amount){
                    continue;
                }

                $status = (string)($item['status'] ?? '');

                if($status === 'cancelled'){
                    if(is_array(instantPayFindCsvMatchByAmount($amount))){
                        return 'سفارش در سیستم لغو شده ولی ردیف پرداخت هنوز فعال است؛ دوباره فوروارد کنید.';
                    }

                    return 'سفارش لغو شده است (احتمالاً مبلغ جدید ساخته شده). کاربر باید دقیقاً مبلغ فعلی صفحه را واریز کند.';
                }

                if($status === 'expired' || ($status === 'waiting' && intval($item['expires_at'] ?? 0) < $now)){
                    if(!instantPayWithinMatchGrace($item, $now)){
                        return 'سفارش این مبلغ منقضی شده است. از ادمین تأیید کنید یا مبلغ جدید بسازید.';
                    }
                }
            }
        }

        return 'سفارش بازی با این مبلغ پیدا نشد';
    }

    function instantPayMatchAmountExact($amountRial){
        $amountRial = intval($amountRial);

        if($amountRial <= 0){
            return null;
        }

        $items = instantPayExpireDue();
        $now = time();

        foreach($items as $item){
            if(!empty($item['free_request']) || !instantPayItemMatchable($item, $now)){
                continue;
            }

            $itemAmount = instantPayNormalizeItemAmountRial($item);

            if($itemAmount === $amountRial){
                return $item;
            }

            if($itemAmount > 0 && intdiv($itemAmount, 10) === $amountRial){
                return $item;
            }
        }

        return null;
    }
}
