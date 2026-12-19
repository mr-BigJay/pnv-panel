#!/usr/bin/env python3
"""PNV #83 (02a5694c). Offline deploy. No order, subscription or database writes."""
import argparse,os,stat,sys,tempfile,subprocess,shutil,hashlib,json,fcntl
from pathlib import Path
DATA={
 "renew_reserve_lib.php": [
  "50151161e7fdd28add0c4fa023705127ce08ad216a89ff81e429ee41f40a6b2c",
  "0c17d86767e348f6d036eb87a90d4d542149dbea5a68b0d8c08ae2e52adcf351",
  [
   [
    "        return true;\n    }\n\n    function renewReserveQueueKey($username, $host, $subId){\n        return hash('sha256', strtolower(trim((string)$username)) . '|' . strtolower(trim((string)$host)) . '|' . trim((string)$subId));\n    }\n\n    function renewReserveMakeId(){\n        return 'rsv_' . bin2hex(random_bytes(8));\n    }\n",
    "        return true;\n    }\n\n    function renewReserveQueueKey($username, $host, $subId){\n        return hash('sha256', strtolower(trim((string)$username)) . '|' . strtolower(trim((string)$host)) . '|' . trim((string)$subId));\n    }\n\n    // A client is shared by the payment and cron paths, independent of order ID.\n    function renewReserveClientLock($host, $subId, $wait = true){\n        $key = renewReserveQueueKey('', $host, $subId);\n        $fp = fopen(xuiLocksDir() . '/renew_client_' . $key . '.lock', 'c');\n        if($fp && flock($fp, LOCK_EX | ($wait ? 0 : LOCK_NB))){\n            return $fp;\n        }\n        if($fp) fclose($fp);\n        return false;\n    }\n\n    function renewReserveForLink($link){\n        $host = strtolower((string)parse_url($link, PHP_URL_HOST));\n        $path = (string)parse_url($link, PHP_URL_PATH);\n        return $host && preg_match('~^/sub/([^/]+)/?$~i', $path, $parts)\n            ? renewReserveQueueKey('', $host, $parts[1]) : '';\n    }\n\n    function renewReserveMakeId(){\n        return 'rsv_' . bin2hex(random_bytes(8));\n    }\n"
   ],
   [
    "        });\n\n        return $pending;\n    }\n\n    function renewReserveQueueWorkItems(){\n        $loaded = renewReserveLoadResult();\n\n        if(empty($loaded['ok']) || !is_array($loaded['items'])){\n            return [];\n        }\n\n",
    "        });\n\n        return $pending;\n    }\n\n    function renewReserveQueueWorkItems($loaded = null){\n        $loaded = $loaded ?? renewReserveLoadResult();\n\n        if(empty($loaded['ok']) || !is_array($loaded['items'])){\n            return [];\n        }\n\n"
   ],
   [
    "\n                break;\n            }\n        }\n\n        usort($work, static function($a, $b){\n            return intval($a['reserved_at'] ?? 0) <=> intval($b['reserved_at'] ?? 0);\n        });\n\n        return $work;\n    }\n\n    function renewReserveRecoverStaleActivating(array $fresh){\n",
    "\n                break;\n            }\n        }\n\n        // Rotate across subscriptions only. A newer purchase cannot pass its own head.\n        $priority = static function($row){\n            $checked = intval($row['last_check_at'] ?? 0);\n            return [$checked ?: intval($row['reserved_at'] ?? 0), $checked ? 1 : 0,\n                    intval($row['due_at'] ?? 0) ?: PHP_INT_MAX, intval($row['reserved_at'] ?? 0)];\n        };\n        usort($work, static fn($a,$b) => $priority($a) <=> $priority($b));\n\n        return $work;\n    }\n\n    function renewReserveRecoverStaleActivating(array $fresh){\n"
   ],
   [
    "                'last_error' => 'وضعیت افزایش حجم قبلی قابل اثبات نیست؛ درخواست تکرار نشد',\n            ]);\n            return ['ok' => false, 'code' => 'ambiguous', 'error' => 'نیاز به بررسی دستی افزایش حجم'];\n        }\n\n        // Without a persisted activated result the reset may have succeeded\n        // before the worker died. Metadata alone does not establish delivery.\n        // Never reopen the reservation for a second reset.\n        renewReserveUpdateById($id, [\n            'status' => 'ambiguous',\n",
    "                'last_error' => 'وضعیت افزایش حجم قبلی قابل اثبات نیست؛ درخواست تکرار نشد',\n            ]);\n            return ['ok' => false, 'code' => 'ambiguous', 'error' => 'نیاز به بررسی دستی افزایش حجم'];\n        }\n\n        // Only a verified reset recorded for this operation can be finalized.\n        // Never repeat a remote write during recovery.\n        if($days > 0 && $opId !== '' && ($fresh['verified_reset_op'] ?? '') === $opId\n            && hash_equals(hash('sha256', $id . '|activate|' . $anchorMs), $opId)\n            && xuiRenewVerifyPlanMetadata($client, $gb, $days, $anchorMs)){\n            $done = renewReserveUpdateById($id, [\n                'status' => 'activated', 'activated_at' => renewReserveNow(),\n                'last_check_at' => renewReserveNow(), 'last_check_note' => 'recovered_verified_reset',\n                'last_error' => '',\n            ]);\n            return ['ok' => is_array($done), 'reserve_id' => $id];\n        }\n\n        // Without a persisted activated result the reset may have succeeded\n        // before the worker died. Metadata alone does not establish delivery.\n        // Never reopen the reservation for a second reset.\n        renewReserveUpdateById($id, [\n            'status' => 'ambiguous',\n"
   ],
   [
    "\n        return ['ok' => false, 'code' => 'ambiguous', 'error' => 'فعال‌سازی نامشخص'];\n    }\n\n    function renewReserveUserMessageReserved(){\n        return 'پرداخت تأیید شد. پلن جدید پس از اتمام حجم یا زمان پلن فعلی به‌صورت خودکار فعال می‌شود.';\n    }\n\n    function renewReserveUserMessageActivated(){\n        return 'پلن جدید شما فعال شد.';\n    }\n\n    function renewReserveCreateFromPayment(array $paymentRow, array $parsed, $server, $gb, $days, $planText){\n        $username = trim((string)($paymentRow[0] ?? ''));\n        $subLink = function_exists('xuiBuildSubLink')\n            ? xuiBuildSubLink($parsed['host'], $parsed['sub_id'], function_exists('xuiLoadConfig') ? xuiLoadConfig() : [])\n            : trim((string)($paymentRow[1] ?? ''));\n\n",
    "\n        return ['ok' => false, 'code' => 'ambiguous', 'error' => 'فعال‌سازی نامشخص'];\n    }\n\n    function renewReserveUserMessageReserved(){\n        return 'پرداخت تایید شد و پلن جدید شما در صف رزرو قرار گرفت. با پایان حجم یا زمان اشتراک فعلی، پلن‌های رزروشده به ترتیب خرید فعال می‌شوند.';\n    }\n\n    function renewReserveUserMessageActivated(){\n        return 'پلن جدید شما فعال شد.';\n    }\n\n    function renewReserveCreateFromPayment(array $paymentRow, array $parsed, $server, $gb, $days, $planText, $queuedBehind = false){\n        $username = trim((string)($paymentRow[0] ?? ''));\n        $subLink = function_exists('xuiBuildSubLink')\n            ? xuiBuildSubLink($parsed['host'], $parsed['sub_id'], function_exists('xuiLoadConfig') ? xuiLoadConfig() : [])\n            : trim((string)($paymentRow[1] ?? ''));\n\n"
   ],
   [
    "            'username' => $username,\n            'sub_id' => trim((string)($parsed['sub_id'] ?? '')),\n            'sub_link' => $subLink,\n            'server_id' => trim((string)($server['id'] ?? '')),\n            'server_host' => trim((string)($parsed['host'] ?? '')),\n            'plan_text' => trim((string)$planText),\n            'plan_gb' => intval($gb),\n            'plan_days' => intval($days),\n            'queue_key' => renewReserveQueueKey($username, $parsed['host'] ?? '', $parsed['sub_id'] ?? ''),\n            'status' => 'reserved',\n",
    "            'username' => $username,\n            'sub_id' => trim((string)($parsed['sub_id'] ?? '')),\n            'sub_link' => $subLink,\n            'server_id' => trim((string)($server['id'] ?? '')),\n            'server_host' => trim((string)($parsed['host'] ?? '')),\n            'queued_behind' => $queuedBehind,\n            'plan_text' => trim((string)$planText),\n            'plan_gb' => intval($gb),\n            'plan_days' => intval($days),\n            'queue_key' => renewReserveQueueKey($username, $parsed['host'] ?? '', $parsed['sub_id'] ?? ''),\n            'status' => 'reserved',\n"
   ],
   [
    "            'activation_op_id' => '',\n        ]);\n    }\n\n    function renewReserveBuildPaymentSuccess(array $reservation, $subLink){\n        return [\n            'ok' => true,\n            'link' => $subLink,\n            'sub_id' => trim((string)($reservation['sub_id'] ?? '')),\n            'server_id' => trim((string)($reservation['server_id'] ?? '')),\n            'gb' => intval($reservation['plan_gb'] ?? 0),\n            'renew_outcome' => 'reserved',\n            'renew_reserve_id' => trim((string)($reservation['id'] ?? '')),\n            'user_renew_message' => renewReserveUserMessageReserved(),\n            'method' => 'renew_reserve',\n        ];\n    }\n\n    /**\n",
    "            'activation_op_id' => '',\n        ]);\n    }\n\n    function renewReserveBuildPaymentSuccess(array $reservation, $subLink){\n        $active = ($reservation['status'] ?? '') === 'activated';\n        return [\n            'ok' => true,\n            'link' => $subLink,\n            'sub_id' => trim((string)($reservation['sub_id'] ?? '')),\n            'server_id' => trim((string)($reservation['server_id'] ?? '')),\n            'gb' => intval($reservation['plan_gb'] ?? 0),\n            'queued_behind' => !empty($reservation['queued_behind']),\n            'renew_outcome' => $active ? 'renewed' : 'reserved',\n            'renew_reserve_id' => trim((string)($reservation['id'] ?? '')),\n            'user_renew_message' => $active ? renewReserveUserMessageActivated() : renewReserveUserMessageReserved(),\n            'method' => 'renew_reserve',\n        ];\n    }\n\n    /**\n"
   ],
   [
    "            }\n\n            return ['ok' => false, 'skipped' => true, 'reason' => 'locked'];\n        }\n\n        try{\n            $fresh = null;\n\n            $allItems = renewReserveLoad();\n\n",
    "            }\n\n            return ['ok' => false, 'skipped' => true, 'reason' => 'locked'];\n        }\n\n        $clientLock = renewReserveClientLock($reservation['server_host'] ?? '', $reservation['sub_id'] ?? '', false);\n        if(!$clientLock){\n            fclose($fp);\n            return ['ok' => false, 'skipped' => true, 'reason' => 'client_locked'];\n        }\n        try{\n            $fresh = null;\n\n            $allItems = renewReserveLoad();\n\n"
   ],
   [
    "            $subLink = trim((string)($fresh['sub_link'] ?? ''));\n            $server = xuiFindServerByHost($host, $config);\n\n            if(!$server){\n                renewReserveUpdateById($id, [\n                    'status' => 'activation_failed',\n                    'last_error' => 'سرور XUI پیدا نشد',\n                    'last_check_at' => renewReserveNow(),\n                ]);\n\n                return ['ok' => false, 'error' => 'سرور پیدا نشد'];\n",
    "            $subLink = trim((string)($fresh['sub_link'] ?? ''));\n            $server = xuiFindServerByHost($host, $config);\n\n            if(!$server){\n                renewReserveUpdateById($id, [\n                    'status' => 'reserved',\n                    'last_check_note' => 'server_missing',\n                    'last_error' => 'سرور XUI پیدا نشد',\n                    'last_check_at' => renewReserveNow(),\n                ]);\n\n                return ['ok' => false, 'error' => 'سرور پیدا نشد'];\n"
   ],
   [
    "\n            $runtime = xuiRenewAnalyzeRuntimeState($server, $client, $subLink);\n\n            if(!empty($runtime['ambiguous'])){\n                renewReserveUpdateById($id, [\n                    'status' => 'ambiguous',\n                    'last_error' => 'وضعیت اشتراک نامشخص است',\n                    'last_check_at' => renewReserveNow(),\n                ]);\n\n                return ['ok' => false, 'code' => 'ambiguous'];\n            }\n\n            if(empty($runtime['should_activate_now'])){\n                renewReserveUpdateById($id, [\n                    'last_check_at' => renewReserveNow(),\n                    'last_check_note' => 'not_due',\n                ]);\n\n                return ['ok' => false, 'skipped' => true, 'reason' => 'not_due'];\n            }\n\n            $gb = intval($fresh['plan_gb'] ?? 0);\n            $days = intval($fresh['plan_days'] ?? 0);\n",
    "\n            $runtime = xuiRenewAnalyzeRuntimeState($server, $client, $subLink);\n\n            if(!empty($runtime['ambiguous'])){\n                renewReserveUpdateById($id, [\n                    'status' => 'reserved',\n                    'last_check_note' => 'runtime_unknown',\n                    'last_error' => 'وضعیت اشتراک نامشخص است',\n                    'last_check_at' => renewReserveNow(),\n                ]);\n\n                return ['ok' => false, 'code' => 'ambiguous'];\n            }\n\n            if(empty($runtime['should_activate_now'])){\n                $savedCheck = renewReserveUpdateById($id, [\n                    'last_check_at' => renewReserveNow(),\n                    'last_check_note' => 'not_due',\n                    'due_at' => empty($runtime['time_remaining_sec']) ? 0 : renewReserveNow() + intval($runtime['time_remaining_sec']),\n                ]);\n\n                if(!$savedCheck) return ['ok' => false, 'code' => 'persist_failed'];\n                return ['ok' => false, 'skipped' => true, 'reason' => 'not_due'];\n            }\n\n            $gb = intval($fresh['plan_gb'] ?? 0);\n            $days = intval($fresh['plan_days'] ?? 0);\n"
   ],
   [
    "                    return array_merge($applied, ['code' => 'ambiguous']);\n                }\n                return $applied;\n            }\n\n            $verifyLookup = xuiRenewLookupClient($server, $subId, $subLink);\n            if(($verifyLookup['status'] ?? '') !== 'found'\n                || !is_array($verifyLookup['client'] ?? null)\n                || !xuiRenewVerifyPlanMetadata($verifyLookup['client'], $gb, $days, $anchorMs)){\n                renewReserveUpdateById($id, [\n                    'status' => 'ambiguous',\n",
    "                    return array_merge($applied, ['code' => 'ambiguous']);\n                }\n                return $applied;\n            }\n\n            if(!empty($applied['traffic_reset_verified'])){\n                $proof = renewReserveUpdateById($id, [\n                    'verified_reset_op' => $opId, 'traffic_reset_verified' => true,\n                    'verified_used_bytes' => $applied['verified_used_bytes'] ?? null,\n                    'last_check_at' => renewReserveNow(),\n                ]);\n                if(!is_array($proof)) return ['ok' => false, 'code' => 'persist_failed'];\n            }\n            $verifyLookup = xuiRenewLookupClient($server, $subId, $subLink);\n            if(($verifyLookup['status'] ?? '') === 'api_error' && !empty($proof)){\n                return ['ok' => false, 'code' => 'api_error'];\n            }\n            if(($verifyLookup['status'] ?? '') !== 'found'\n                || !is_array($verifyLookup['client'] ?? null)\n                || !xuiRenewVerifyPlanMetadata($verifyLookup['client'], $gb, $days, $anchorMs)){\n                renewReserveUpdateById($id, [\n                    'status' => 'ambiguous',\n"
   ],
   [
    "                'reserve_id' => $id,\n                'method' => $applied['method'] ?? '',\n            ];\n        }\n        finally{\n            flock($fp, LOCK_UN);\n            fclose($fp);\n        }\n    }\n\n    function renewReserveProcessQueue($limit = 20){\n        $limit = max(1, intval($limit));\n        $processed = 0;\n        $summary = ['activated' => 0, 'skipped' => 0, 'failed' => 0];\n\n        foreach(renewReserveQueueWorkItems() as $reservation){\n            if($processed >= $limit){\n                break;\n            }\n\n            $processed++;\n            $result = renewReserveActivateOne($reservation);\n\n            if(!empty($result['ok'])){\n                $summary['activated']++;\n            }\n            elseif(!empty($result['skipped'])){\n",
    "                'reserve_id' => $id,\n                'method' => $applied['method'] ?? '',\n            ];\n        }\n        finally{\n            fclose($clientLock);\n            flock($fp, LOCK_UN);\n            fclose($fp);\n        }\n    }\n\n    function renewReserveProcessQueue($limit = 20){\n        $limit = max(1, intval($limit));\n        $processed = 0;\n        $summary = ['activated' => 0, 'skipped' => 0, 'failed' => 0];\n\n        $loaded = renewReserveLoadResult();\n        if(empty($loaded['ok'])) return ['failed' => 1, 'error' => 'queue_corrupt'];\n        $work = renewReserveQueueWorkItems($loaded);\n        $summary += ['eligible' => count($work), 'processed' => 0, 'waiting' => 0,\n                     'manual_review' => 0, 'oldest_check_age' => 0, 'api_errors' => 0];\n        foreach($loaded['items'] as $row){\n            $status = $row['status'] ?? '';\n            if(in_array($status, ['ambiguous','activation_failed'], true)) $summary['manual_review']++;\n            if(in_array($status, ['reserved','activating'], true)) $summary['waiting']++;\n        }\n        foreach($work as $reservation){\n            if($processed >= $limit){\n                break;\n            }\n\n            $processed++;\n            $last = intval($reservation['last_check_at'] ?? 0) ?: intval($reservation['reserved_at'] ?? 0);\n            $summary['oldest_check_age'] = max($summary['oldest_check_age'], renewReserveNow() - $last);\n            try{\n                $result = renewReserveActivateOne($reservation);\n            }catch(Throwable $e){\n                $result = ['ok' => false, 'code' => 'worker_exception'];\n            }\n            if(($result['code'] ?? '') === 'api_error') $summary['api_errors']++;\n            if(empty($result['ok']) && ($result['reason'] ?? '') !== 'not_due'){\n                renewReserveUpdateById($reservation['id'], ['last_check_at' => renewReserveNow()]);\n            }\n\n            if(!empty($result['ok'])){\n                $summary['activated']++;\n            }\n            elseif(!empty($result['skipped'])){\n"
   ],
   [
    "            else{\n                $summary['failed']++;\n            }\n        }\n\n        return $summary;\n    }\n}\n",
    "            else{\n                $summary['failed']++;\n            }\n        }\n\n        $summary['processed'] = $processed;\n        $summary['unchecked'] = count($work) - $processed;\n        return $summary;\n    }\n}\n"
   ]
  ]
 ],
 "xui_lib.php": [
  "1e9734281a96aee51e0706ede9d72187c43d5e83460e330cd846768abfd340b8",
  "1c499eef33dfeae1d35903ade20885d225cfa485dbd6afcf2d5eec8feb6f2b22",
  [
   [
    "                'error' => 'این اشتراک به حساب کاربر تعلق ندارد',\n                'code' => 'ownership_denied',\n            ];\n        }\n\n        $lookup = xuiRenewLookupClient($server, $parsed['sub_id'], $subLink);\n\n        if(($lookup['status'] ?? '') === 'api_error'){\n            return [\n                'ok' => false,\n                'error' => $lookup['error'] ?? 'اتصال به 3x-ui برقرار نیست',\n                'code' => 'api_error',\n",
    "                'error' => 'این اشتراک به حساب کاربر تعلق ندارد',\n                'code' => 'ownership_denied',\n            ];\n        }\n\n        require_once __DIR__ . '/renew_reserve_lib.php';\n        $lock = renewReserveClientLock($parsed['host'], $parsed['sub_id']);\n        if(!$lock){\n            return ['ok' => false, 'code' => 'client_locked', 'error' => 'قفل تمدید در دسترس نیست'];\n        }\n        try{\n            return xuiProvisionRenewLocked($paymentRow, $parsed, $subLink, $server, $config, $planText, $gb, $days);\n        }finally{\n            fclose($lock);\n        }\n    }\n\n    function xuiProvisionRenewLocked($paymentRow, $parsed, $subLink, $server, $config, $planText, $gb, $days){\n        $hasQueue = false;\n        if($days > 0){\n            $items = renewReserveLoad();\n            if(!is_array($items)){\n                return ['ok' => false, 'code' => 'queue_corrupt', 'error' => 'خواندن صف رزرو ناموفق بود'];\n            }\n            $key = xuiPaymentRowProvisionKey($paymentRow);\n            foreach($items as $item){\n                if(strcasecmp($item['server_host'] ?? '', $parsed['host']) !== 0\n                    || ($item['sub_id'] ?? '') !== $parsed['sub_id']) continue;\n                if($key !== '' && ($item['provision_key'] ?? '') === $key){\n                    return renewReserveBuildPaymentSuccess($item, $subLink);\n                }\n                if(($item['status'] ?? '') !== 'activated') $hasQueue = true;\n            }\n        }\n        $lookup = xuiRenewLookupClient($server, $parsed['sub_id'], $subLink);\n\n        if($hasQueue && ($lookup['status'] ?? '') !== 'found'){\n            return ['ok' => false, 'code' => 'queue_pending', 'error' => 'ابتدا وضعیت اشتراک رزروشده باید بررسی شود'];\n        }\n        if(($lookup['status'] ?? '') === 'api_error'){\n            return [\n                'ok' => false,\n                'error' => $lookup['error'] ?? 'اتصال به 3x-ui برقرار نیست',\n                'code' => 'api_error',\n"
   ],
   [
    "            }\n\n            $runtime = xuiRenewAnalyzeRuntimeState($server, $client, $subLink);\n            // The policy depends on the purchased plan, not the current client's duration.\n            $action = renewReserveDecideAction($runtime, $days);\n\n            if($action === 'ambiguous'){\n                return [\n                    'ok' => false,\n                    'error' => 'وضعیت واقعی اشتراک (زمان/حجم) نامشخص است؛ فعال‌سازی خودکار انجام نشد',\n",
    "            }\n\n            $runtime = xuiRenewAnalyzeRuntimeState($server, $client, $subLink);\n            // The policy depends on the purchased plan, not the current client's duration.\n            $action = renewReserveDecideAction($runtime, $days);\n            if($hasQueue) $action = 'reserve';\n\n            if($action === 'ambiguous'){\n                return [\n                    'ok' => false,\n                    'error' => 'وضعیت واقعی اشتراک (زمان/حجم) نامشخص است؛ فعال‌سازی خودکار انجام نشد',\n"
   ],
   [
    "                        'code' => 'persist_failed',\n                        'recoverable' => true,\n                    ];\n                }\n\n                $reservation = renewReserveCreateFromPayment($paymentRow, $parsed, $server, $gb, $days, $planText);\n\n                if(!is_array($reservation)){\n                    return [\n                        'ok' => false,\n                        'error' => 'ثبت رزرو در صف ناموفق بود',\n",
    "                        'code' => 'persist_failed',\n                        'recoverable' => true,\n                    ];\n                }\n\n                $reservation = renewReserveCreateFromPayment($paymentRow, $parsed, $server, $gb, $days, $planText, $hasQueue);\n\n                if(!is_array($reservation)){\n                    return [\n                        'ok' => false,\n                        'error' => 'ثبت رزرو در صف ناموفق بود',\n"
   ]
  ]
 ],
 "instant_pay_lib.php": [
  "8dc8d5da8ae1e580c6c0737be90b386936aa90611cbf9e03893ad5b229e3f8f6",
  "1c9832c4e5039107ae0e5a01d1e29d684e735adef3489468debc9027570ac106",
  [
   [
    "\n        $outcome = trim((string)($result['renew_outcome'] ?? ''));\n\n        if($outcome !== ''){\n            $item['renew_outcome'] = $outcome;\n        }\n\n        $reserveId = trim((string)($result['renew_reserve_id'] ?? ''));\n\n        if($reserveId !== ''){\n",
    "\n        $outcome = trim((string)($result['renew_outcome'] ?? ''));\n\n        if($outcome !== ''){\n            $item['renew_outcome'] = $outcome;\n            $item['queued_behind'] = !empty($result['queued_behind']);\n        }\n\n        $reserveId = trim((string)($result['renew_reserve_id'] ?? ''));\n\n        if($reserveId !== ''){\n"
   ],
   [
    "            'remaining' => $remaining,\n            'link' => $item['link'] ?? '',\n            'message' => $item['message'] ?? '',\n            'user_renew_message' => $item['user_renew_message'] ?? '',\n            'renew_outcome' => $item['renew_outcome'] ?? '',\n            'renew_reserve_id' => $item['renew_reserve_id'] ?? '',\n            'payment_received_at' => intval($item['payment_received_at'] ?? 0),\n            'provision_failed_at' => intval($item['provision_failed_at'] ?? 0),\n            'provision_error' => $item['provision_error'] ?? '',\n            'provision_code' => $item['provision_code'] ?? '',\n",
    "            'remaining' => $remaining,\n            'link' => $item['link'] ?? '',\n            'message' => $item['message'] ?? '',\n            'user_renew_message' => $item['user_renew_message'] ?? '',\n            'renew_outcome' => $item['renew_outcome'] ?? '',\n            'queued_behind' => !empty($item['queued_behind']),\n            'renew_reserve_id' => $item['renew_reserve_id'] ?? '',\n            'payment_received_at' => intval($item['payment_received_at'] ?? 0),\n            'provision_failed_at' => intval($item['provision_failed_at'] ?? 0),\n            'provision_error' => $item['provision_error'] ?? '',\n            'provision_code' => $item['provision_code'] ?? '',\n"
   ]
  ]
 ],
 "renew.php": [
  "b39d9f644d7f528291156f242491e30c2cab74a381219b10df1fed5761009f30",
  "9ef3122a538d1fd79045315c33fdf63338854f576727d5d7d6e1b1cb25adce7a",
  [
   [
    "<div class=\"resultScreen\">\n<div class=\"resultSuccessBanner\">\n<span class=\"resultSuccessTick\" aria-hidden=\"true\">✅</span>\n<div class=\"resultSuccessText\">\n<strong id=\"resultSuccessTitle\">تمدید با موفقیت انجام شد</strong>\n<span id=\"resultSuccessDetail\">لینک و QR آماده است</span>\n</div>\n</div>\n<div class=\"resultPlanSummary planSummary is-visible\">\n<div class=\"planSummaryCard\">\n<div class=\"planSummaryBody\">\n",
    "<div class=\"resultScreen\">\n<div class=\"resultSuccessBanner\">\n<span class=\"resultSuccessTick\" aria-hidden=\"true\">✅</span>\n<div class=\"resultSuccessText\">\n<strong id=\"resultSuccessTitle\">تمدید با موفقیت انجام شد</strong>\n<span id=\"resultSuccessDetail\" style=\"font-size:13px;line-height:1.9;color:#d1fae5\">لینک و QR آماده است</span>\n</div>\n</div>\n<div class=\"resultPlanSummary planSummary is-visible\">\n<div class=\"planSummaryCard\">\n<div class=\"planSummaryBody\">\n"
   ],
   [
    "    showResultQr(link);\n\n    const successTitle = document.getElementById('resultSuccessTitle');\n    const successDetail = document.getElementById('resultSuccessDetail');\n    const renewMsg = String(item.user_renew_message || '').trim();\n    if(successTitle){\n        successTitle.textContent = renewMsg !== '' ? renewMsg : 'تمدید با موفقیت انجام شد';\n    }\n    if(successDetail){\n        successDetail.textContent = renewMsg !== '' ? 'لینک نهایی اشتراک در زیر آماده است' : 'لینک و QR آماده است';\n",
    "    showResultQr(link);\n\n    const successTitle = document.getElementById('resultSuccessTitle');\n    const successDetail = document.getElementById('resultSuccessDetail');\n    const renewMsg = String(item.user_renew_message || '').trim();\n    if(item.renew_outcome === 'reserved'){\n        if(successTitle) successTitle.textContent = 'پرداخت تایید شد و پلن شما رزرو شد';\n        if(successDetail) successDetail.textContent = item.queued_behind\n            ? 'این اشتراک از قبل رزرو دارد. پلن جدید به انتهای صف اضافه شد. پلن‌ها به ترتیب خرید و پس از پایان حجم یا زمان پلن قبلی به‌صورت خودکار فعال می‌شوند.'\n            : 'چون اشتراک شما هنوز فعال است، پلن جدید برایتان رزرو شد. به محض اینکه حجم یا زمان اشتراک فعلی تمام شود، پلن جدید به‌صورت خودکار فعال می‌شود. نیازی به تمدید دوباره نیست.';\n        return;\n    }\n    if(successTitle){\n        successTitle.textContent = renewMsg !== '' ? renewMsg : 'تمدید با موفقیت انجام شد';\n    }\n    if(successDetail){\n        successDetail.textContent = renewMsg !== '' ? 'لینک نهایی اشتراک در زیر آماده است' : 'لینک و QR آماده است';\n"
   ]
  ]
 ],
 "subscriptions_ui.css": [
  "fe33a83c6e59aa11a066b83c56b94ac069549f0a0cfb35fb93b6d6ba451d79a0",
  "df17f374bc4a15cffeb9711fe09877a37fe9858768cd514b685a07af57d65566",
  [
   [
    ".pageTitle{font-size:22px}\n.topBar .brand{font-size:20px}\n.topBar .pageIcon{width:36px;height:36px;border-radius:12px}\n.topBar .pageIcon svg{width:19px;height:19px}\n}\n",
    ".pageTitle{font-size:22px}\n.topBar .brand{font-size:20px}\n.topBar .pageIcon{width:36px;height:36px;border-radius:12px}\n.topBar .pageIcon svg{width:19px;height:19px}\n}\n\n.subMeta .reserveTag{display:inline-block;margin-top:6px;padding:3px 10px;border-radius:12px;background:#133e36;color:#9af7ce;font-size:12px;font-weight:700}\n.subMeta .reserveNext{display:block;color:#cbd5e1;font-size:12px;line-height:1.8;overflow-wrap:anywhere}\n"
   ]
  ]
 ],
 "subscriptions.php": [
  "7d5ee8d58e687ed5b0a8bd9e0b1dc0df4235cea4a8d07f48f7bca6397365aac8",
  "b0596781df7a7878d3b6fa798a57d370e552aaa22a32369dbdf7e4ec7bf4a32f",
  [
   [
    "\n$h = static function($v){\n    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');\n};\n\n$activeSubs = pnvLoadUserActiveSubscriptions($user, false);\n$items = [];\n$i = 0;\n\nforeach($activeSubs as $sub){\n",
    "\n$h = static function($v){\n    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');\n};\n\nrequire_once __DIR__ . '/renew_reserve_lib.php';\n$reservations = [];\nforeach(renewReserveListForUser($user, ['reserved','activating','ambiguous','activation_failed']) as $row){\n    $key = renewReserveForLink($row['sub_link'] ?? '');\n    if($key === '') continue;\n    $reservations[$key][] = $row;\n}\n\n$activeSubs = pnvLoadUserActiveSubscriptions($user, false);\n$items = [];\n$i = 0;\n\nforeach($activeSubs as $sub){\n"
   ],
   [
    "\n    $i++;\n    $qrUrl = 'sub-qr.php?link=' . rawurlencode($link);\n\n    $items[] = [\n        'i' => $i,\n        'name' => trim((string)($sub['name'] ?? '')) !== '' ? trim((string)$sub['name']) : ('اشتراک ' . $i),\n        'plan' => trim((string)($sub['plan_text'] ?? '')),\n        'tracking' => trim((string)($sub['tracking'] ?? '')),\n        'date' => trim((string)($sub['date'] ?? '')),\n",
    "\n    $i++;\n    $qrUrl = 'sub-qr.php?link=' . rawurlencode($link);\n\n    $items[] = [\n        'reserves' => $reservations[renewReserveForLink($link)] ?? [],\n        'i' => $i,\n        'name' => trim((string)($sub['name'] ?? '')) !== '' ? trim((string)$sub['name']) : ('اشتراک ' . $i),\n        'plan' => trim((string)($sub['plan_text'] ?? '')),\n        'tracking' => trim((string)($sub['tracking'] ?? '')),\n        'date' => trim((string)($sub['date'] ?? '')),\n"
   ],
   [
    "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n<title>اشتراک من</title>\n<link rel=\"stylesheet\" href=\"/fonts.css\">\n<link rel=\"stylesheet\" href=\"user_bg.css?v=5\">\n<link rel=\"stylesheet\" href=\"user_nav.css?v=1\">\n<link rel=\"stylesheet\" href=\"subscriptions_ui.css?v=17\">\n</head>\n<body>\n<div class=\"box\">\n\n<div class=\"topBar\">\n",
    "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n<title>اشتراک من</title>\n<link rel=\"stylesheet\" href=\"/fonts.css\">\n<link rel=\"stylesheet\" href=\"user_bg.css?v=5\">\n<link rel=\"stylesheet\" href=\"user_nav.css?v=1\">\n<link rel=\"stylesheet\" href=\"subscriptions_ui.css?v=18\">\n</head>\n<body>\n<div class=\"box\">\n\n<div class=\"topBar\">\n"
   ],
   [
    "        $chipClass .= ' is-expired';\n    }\n\n    $lifeState = $usageExpired ? 'expired' : 'active';\n    $lifeTagHidden = $usageExpired ? '' : ' hidden';\n    $lifeTagText = $usageExpired ? 'منقضی شده — با تمدید فعال می‌شود' : 'منقضی شده';\n    $badgeText = $usageExpired ? '!' : '✓';\n?>\n<article class=\"<?php echo $h($chipClass); ?>\" data-state=\"ok\" data-life=\"<?php echo $h($lifeState); ?>\" data-id=\"<?php echo (int)$item['i']; ?>\" data-link=\"<?php echo $h($item['link']); ?>\">\n<button type=\"button\" class=\"subHead\" aria-expanded=\"<?php echo $open ? 'true' : 'false'; ?>\">\n<span class=\"subBadge\" aria-hidden=\"true\"><?php echo $h($badgeText); ?></span>\n<span class=\"subMeta\">\n<span class=\"subName\"><?php echo $h($item['name']); ?></span>\n<span class=\"subLifeTag\" data-life-tag<?php echo $lifeTagHidden; ?>><?php echo $h($lifeTagText); ?></span>\n</span>\n<svg class=\"subChevron\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\">\n<path d=\"M6 9l6 6 6-6\"/>\n</svg>\n",
    "        $chipClass .= ' is-expired';\n    }\n\n    $lifeState = $usageExpired ? 'expired' : 'active';\n    $lifeTagHidden = $usageExpired ? '' : ' hidden';\n    $countReserved = count($item['reserves']);\n    $review = in_array($item['reserves'][0]['status'] ?? '', ['ambiguous','activation_failed'], true);\n    $lifeTagText = $countReserved ? 'اشتراک فعلی منقضی شده' : ($usageExpired ? 'منقضی شده — با تمدید فعال می‌شود' : 'منقضی شده');\n    $badgeText = $usageExpired ? '!' : '✓';\n?>\n<article class=\"<?php echo $h($chipClass); ?>\" data-state=\"ok\" data-life=\"<?php echo $h($lifeState); ?>\" data-id=\"<?php echo (int)$item['i']; ?>\" data-link=\"<?php echo $h($item['link']); ?>\">\n<button type=\"button\" class=\"subHead\" aria-expanded=\"<?php echo $open ? 'true' : 'false'; ?>\">\n<span class=\"subBadge\" aria-hidden=\"true\"><?php echo $h($badgeText); ?></span>\n<span class=\"subMeta\">\n<span class=\"subName\"><?php echo $h($item['name']); ?></span>\n<?php if($countReserved){ ?>\n<span class=\"reserveTag\">این اشتراک رزرو دارد<?= $countReserved > 1 ? ' · ' . $countReserved . ' پلن' : '' ?></span>\n<span class=\"reserveNext\"><?= $review ? 'وضعیت رزرو در انتظار بررسی است' : 'پلن بعدی ' . $h($item['reserves'][0]['plan_text'] ?? '') ?></span>\n<?php } ?>\n<span class=\"subLifeTag\" data-life-tag<?php echo $lifeTagHidden; ?>><?php echo $h($lifeTagText); ?></span>\n</span>\n<svg class=\"subChevron\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\">\n<path d=\"M6 9l6 6 6-6\"/>\n</svg>\n"
   ],
   [
    "        chip.classList.toggle('is-expired', !!expired);\n        chip.setAttribute('data-life', expired ? 'expired' : 'active');\n        var tag = chip.querySelector('[data-life-tag]');\n        if(tag){\n            tag.hidden = !expired;\n            tag.textContent = expired ? 'منقضی شده — با تمدید فعال می‌شود' : '';\n        }\n        var badge = chip.querySelector('.subBadge');\n        if(badge) badge.textContent = expired ? '!' : '✓';\n    }\n\n",
    "        chip.classList.toggle('is-expired', !!expired);\n        chip.setAttribute('data-life', expired ? 'expired' : 'active');\n        var tag = chip.querySelector('[data-life-tag]');\n        if(tag){\n            tag.hidden = !expired;\n            tag.textContent = expired ? (chip.querySelector('.reserveTag') ? 'اشتراک فعلی منقضی شده' : 'منقضی شده — با تمدید فعال می‌شود') : '';\n        }\n        var badge = chip.querySelector('.subBadge');\n        if(badge) badge.textContent = expired ? '!' : '✓';\n    }\n\n"
   ]
  ]
 ],
 "admin/renews.php": [
  "deaa06d20434822a48937ec034f12f1d1bb5a6e417f9700d3c686eeb75f71a07",
  "8eea1eb19d27206a5406328c5261e35bcbbf577afee24cf5c456b8d01b430d2b",
  [
   [
    "</style>\n\n<div class=\"box renewsPage\">\n\n<h2>لیست تمدید ها</h2>\n\n<div class=\"renewList\">\n\n<?php if($totalItems === 0){ ?>\n<div class=\"renewCard renewCardEmpty\">تمدیدی برای نمایش نیست</div>\n",
    "</style>\n\n<div class=\"box renewsPage\">\n\n<h2>لیست تمدید ها</h2>\n<?php\n$healthPath = xuiLocksDir() . '/renew_health.json';\n$worker = is_file($healthPath) ? json_decode(file_get_contents($healthPath), true) : null;\n$stats = $worker['summary'] ?? [];\n$stale = time() - intval($worker['checked_at'] ?? 0) > 300;\n?>\n<div class=\"renewCard\" dir=\"rtl\">\n<strong><?= !$worker ? 'گزارش صف رزرو هنوز ثبت نشده' : ($stale ? 'بیش از ۵ دقیقه از آخرین اجرای صف گذشته' : (empty($worker['ok']) ? 'صف رزرو نیاز به بررسی دارد' : 'صف رزرو در حال اجراست')) ?></strong>\n<?php if($worker){ ?>\n<div>آخرین اجرای موفق <?= empty($worker['last_success']) ? 'ثبت نشده' : date('Y-m-d H:i:s', $worker['last_success']) ?></div>\n<?php if(isset($stats['error'])){ ?>خواندن صف رزرو ناموفق بود<?php }else{ ?>\n<div>ابتدای اجرا · در انتظار <?= (int)$stats['waiting'] ?> · نیازمند بررسی <?= (int)$stats['manual_review'] ?> · بیشترین فاصله از بررسی قبلی <?= (int)ceil($stats['oldest_check_age']/60) ?> دقیقه</div>\n<div>بررسی شده <?= (int)$stats['processed'] ?> · فعال شده <?= (int)$stats['activated'] ?> · باقی‌مانده این نوبت <?= (int)$stats['unchecked'] ?> · خطا <?= (int)$stats['failed'] ?> · خطای ارتباط <?= (int)$stats['api_errors'] ?></div>\n<?php } } ?>\n</div>\n\n<div class=\"renewList\">\n\n<?php if($totalItems === 0){ ?>\n<div class=\"renewCard renewCardEmpty\">تمدیدی برای نمایش نیست</div>\n"
   ]
  ]
 ],
 "scripts/renew_reserve_cron.php": [
  "0e15479437bfcaf8c23685e2c4b041e487ec17befac9b6474401e15f9f793262",
  "f0aa9ecd921549c47455c1b4e5044d7ce22a7be23dfc54e5a5c688c6e9439660",
  [
   [
    " * * * * * * php /path/to/pnv-panel/scripts/renew_reserve_cron.php >> /var/log/pnv-renew-reserve.log 2>&1\n *\n * Rollback: disable/remove cron entry; reservations remain in db/renew_reservations.json.\n */\n\nrequire_once __DIR__ . '/../xui_lib.php';\nrequire_once __DIR__ . '/../renew_reserve_lib.php';\n\n$lockDir = function_exists('xuiLocksDir') ? xuiLocksDir() : (__DIR__ . '/../db/locks');\n$lockPath = rtrim($lockDir, '/') . '/renew_reserve_cron.lock';\n$fp = fopen($lockPath, 'c');\n\nif($fp === false || !flock($fp, LOCK_EX | LOCK_NB)){\n    if(is_resource($fp)){\n        fclose($fp);\n    }\n\n    fwrite(STDERR, \"renew_reserve_cron: another worker is running\\n\");\n",
    " * * * * * * php /path/to/pnv-panel/scripts/renew_reserve_cron.php >> /var/log/pnv-renew-reserve.log 2>&1\n *\n * Rollback: disable/remove cron entry; reservations remain in db/renew_reservations.json.\n */\n\nif(PHP_SAPI !== 'cli') exit(1);\nrequire_once __DIR__ . '/../xui_lib.php';\nrequire_once __DIR__ . '/../renew_reserve_lib.php';\n\n$lockDir = function_exists('xuiLocksDir') ? xuiLocksDir() : (__DIR__ . '/../db/locks');\n$lockPath = rtrim($lockDir, '/') . '/renew_reserve_cron.lock';\n$fp = fopen($lockPath, 'c');\n\nif(!$fp){\n    fwrite(STDERR, \"Cannot open worker lock\\n\");\n    exit(1);\n}\nif(!flock($fp, LOCK_EX | LOCK_NB)){\n    if(is_resource($fp)){\n        fclose($fp);\n    }\n\n    fwrite(STDERR, \"renew_reserve_cron: another worker is running\\n\");\n"
   ],
   [
    "}\n\ntry{\n    $limit = intval(getenv('PNV_RENEW_RESERVE_BATCH') ?: 20);\n    $summary = renewReserveProcessQueue($limit);\n    echo json_encode([\n        'ok' => true,\n        'at' => date('c'),\n        'summary' => $summary,\n    ], JSON_UNESCAPED_UNICODE) . \"\\n\";\n}\nfinally{\n    flock($fp, LOCK_UN);\n    fclose($fp);\n}\n",
    "}\n\ntry{\n    $limit = intval(getenv('PNV_RENEW_RESERVE_BATCH') ?: 20);\n    $summary = renewReserveProcessQueue($limit);\n    $health = $lockDir . '/renew_health.json';\n    $prev = is_file($health) ? json_decode(file_get_contents($health), true) : [];\n    $ok = !$summary['failed'] && empty($summary['manual_review']);\n    $report = [\n        'ok' => $ok, 'at' => date('c'), 'checked_at' => time(),\n        'last_success' => $ok ? time() : intval($prev['last_success'] ?? 0),\n        'summary' => $summary,\n    ];\n    $json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);\n    if(file_put_contents($health.'.tmp', $json) !== strlen($json) || !rename($health.'.tmp', $health)){\n        throw new RuntimeException('Cannot persist worker health');\n    }\n    echo $json . PHP_EOL;\n}\nfinally{\n    flock($fp, LOCK_UN);\n    fclose($fp);\n}\nexit($ok ? 0 : 1);\n"
   ]
  ]
 ],
 "scripts/renew_health_watch.php": [
  None,
  "002555346243551a5d565539eccfce44f2dc9e7a068b3df139417d03292fba0d",
  "<?php\n// Independent of the renewal worker. Dry-run unless explicitly enabled.\nif(PHP_SAPI !== 'cli') exit(1);\nrequire_once __DIR__.'/../xui_lib.php';\nrequire_once __DIR__.'/../bale_lib.php';\n\n$dir = xuiLocksDir();\n$lock = fopen($dir.'/renew_health_watch.lock','c');\nif(!$lock) exit(1);\nif(!flock($lock, LOCK_EX | LOCK_NB)) exit(0);\n$now = time();\n$issues = [];\n$path = $dir.'/renew_health.json';\n$report = is_file($path) ? json_decode(file_get_contents($path), true) : [];\n$summary = $report['summary'] ?? [];\nif($now - (int)($report['checked_at'] ?? 0) > 300){\n    $issues[] = 'بیش از ۵ دقیقه است که گزارش تازه‌ای از صف رزرو نداریم.';\n}elseif(empty($report['ok'])){\n    $issues[] = 'صف رزرو خطا یا مورد نیازمند بررسی دارد. بخش تمدیدها را ببینید.';\n}\nif(($summary['oldest_check_age'] ?? 0) > 900){\n    $issues[] = 'فاصله بررسی یکی از رزروها از ۱۵ دقیقه گذشته است.';\n}\nif(is_file('/opt/pnv-direct-sms/inbox.php')){\n    require_once '/opt/pnv-direct-sms/inbox.php';\n    try{\n        $phone = dsState(static fn($s) => [\n            'paired'=>isset($s['device']),\n            'contact'=>$s['last_contact'] ?: ($s['device']['issued_at'] ?? 0),\n            'oldest'=>$s['health']['oldest'] ?? 0,\n        ], false);\n        if($phone['paired'] && $now - $phone['contact'] > 2700){\n            $issues[] = 'بیش از ۴۵ دقیقه از آخرین ارتباط گوشی گذشته است.';\n        }elseif($phone['paired'] && $phone['oldest'] && $now - $phone['oldest'] > 1800){\n            $issues[] = 'یک پیامک بیش از ۳۰ دقیقه در صف ارسال گوشی مانده است.';\n        }\n    }catch(Throwable $e){\n        $issues[] = 'خواندن وضعیت اتصال گوشی ناموفق بود.';\n    }\n}\necho json_encode(['issues'=>$issues], JSON_UNESCAPED_UNICODE).PHP_EOL;\nif(getenv('PNV_HEALTH_BALE') !== '1') exit(0);\n$config = baleLoadConfig();\nif(empty($config['enabled']) || !baleAdminChatIds($config)) exit(1);\n$state = $dir.'/renew_alerts.json';\n$sent = is_file($state) ? json_decode(file_get_contents($state),true) : [];\n$next = [];\n$failed = false;\nforeach(baleAdminChatIds($config) as $chat){\n    foreach($issues as $issue){\n        $key = hash('sha256',$chat.'|'.$issue);\n        if($now - ($sent[$key] ?? 0) < 3600){\n            $next[$key] = $sent[$key];\n            continue;\n        }\n        $reply = baleSendMessage($chat, 'هشدار پنل · '.$issue, [], $config);\n        if(!empty($reply['ok'])) $next[$key] = $now;\n        else $failed = true;\n    }\n}\nif(!file_put_contents($state.'.tmp',json_encode($next)) || !rename($state.'.tmp',$state)) exit(1);\nexit($failed ? 1 : 0);\n"
 ],
 "deploy/direct-sms-inbox/inbox.php": [
  "68484daedaf876fb7ff36ea4146fdcdc1476f86d3d252af680ca7a8d7743188f",
  "87224f02cae8eb473f8b549db77f70c33ac8ae65c7126485d2dc19134e781988",
  [
   [
    "        }\n        return $result;\n    }finally{flock($lock,LOCK_UN);fclose($lock);}\n}\nfunction dsPair(array &$s,int $now): string{\n    $key=bin2hex(random_bytes(32));\n    $s['report_since']=(int)($s['report_since']??$s['device']['issued_at']??$now);\n    $s['device']=['hash'=>hash('sha256',$key),'issued_at'=>$now];\n    foreach(['last_contact','last_test','last_sms','rate_minute','rate_count'] as $k)$s[$k]=0;\n    return $key;\n",
    "        }\n        return $result;\n    }finally{flock($lock,LOCK_UN);fclose($lock);}\n}\nfunction dsPair(array &$s,int $now): string{\n    unset($s['health']);\n    $key=bin2hex(random_bytes(32));\n    $s['report_since']=(int)($s['report_since']??$s['device']['issued_at']??$now);\n    $s['device']=['hash'=>hash('sha256',$key),'issued_at'=>$now];\n    foreach(['last_contact','last_test','last_sms','rate_minute','rate_count'] as $k)$s[$k]=0;\n    return $key;\n"
   ],
   [
    "    $s['seen']=array_filter($s['seen'],fn($m)=>(int)$m['saved_at']>=$now-30*86400);\n    $type=$p['type']??'';\n    if($type==='test'||$type==='heartbeat'){\n        $s['last_contact']=$now;\n        if($type==='test')$s['last_test']=$now;\n        return dsReply(200,['ok'=>true,'status'=>$type==='test'?'test_ok':'online','server_time'=>$now,'mode'=>'review_only']);\n    }\n    if(in_array($type,['bank_register','bank_list'],true)){\n        if(!function_exists('dsPayRegisterBank'))return dsReply(503,['ok'=>false,'error'=>'bank_sync_unavailable']);\n        $s['last_contact']=$now;\n",
    "    $s['seen']=array_filter($s['seen'],fn($m)=>(int)$m['saved_at']>=$now-30*86400);\n    $type=$p['type']??'';\n    if($type==='test'||$type==='heartbeat'){\n        $s['last_contact']=$now;\n        if($type==='test')$s['last_test']=$now;\n        if($type==='heartbeat' && is_array($p['health']??null)){\n            $h=$p['health'];\n            $safe=['at'=>$now];\n            foreach(['pending','rejected','oldest','last_sent','last_scan'] as $field){\n                $safe[$field]=is_int($h[$field]??null)?max(0,min($now,$h[$field])):0;\n            }\n            $safe['battery']=is_int($h['battery']??null)?max(-1,min(100,$h['battery'])):-1;\n            $safe['version']=is_string($h['version']??null)&&preg_match('/^[0-9a-zA-Z.-]{1,32}$/D',$h['version'])?$h['version']:'?';\n            foreach(['recovery','auto'] as $field)$safe[$field]=($h[$field]??false)===true;\n            $s['health']=$safe;\n        }\n        return dsReply(200,['ok'=>true,'status'=>$type==='test'?'test_ok':'online','server_time'=>$now,'mode'=>'review_only']);\n    }\n    if(in_array($type,['bank_register','bank_list'],true)){\n        if(!function_exists('dsPayRegisterBank'))return dsReply(503,['ok'=>false,'error'=>'bank_sync_unavailable']);\n        $s['last_contact']=$now;\n"
   ]
  ]
 ],
 "deploy/direct-sms-inbox/admin-sms-inbox.php": [
  "b7f330fc85b5d643326ebfacefdcba33f27946724d9c3b97d9585aec1799182f",
  "a02ae822c34099dab686168d401a7ff6473f049aa3963ccc411ef101d5d7fccf",
  [
   [
    "<?php if(isset($m['execution'])):?><div class=\"candidate\">نتیجه پردازش: <strong><?=dsE($m['execution']['result']??'')?></strong><?php if(!empty($m['execution']['order'])):?> · <?=dsE($m['execution']['order']['user']??'')?> · <?=dsE($m['execution']['order']['tracking']??'')?><?php endif;?></div><?php endif;?>\n<details><summary>متن پیامک و زمان دریافت پنل</summary><pre><?=dsE($m['body'])?></pre><div class=\"muted\">ثبت در پنل: <?=dsE(dsDate($m['saved_at']))?></div></details>\n</article><?php endforeach;?>\n</div><div class=\"pager\"><?php if($page>1):?><a class=\"btn\" href=\"?tab=inbox&amp;p=<?=$page-1?>\">قبلی</a><?php endif;?><span class=\"muted\">صفحه <?=$page?> از <?=$totalPages?></span><?php if($page<$totalPages):?><a class=\"btn\" href=\"?tab=inbox&amp;p=<?=$page+1?>\">بعدی</a><?php endif;?></div>\n<?php elseif($tab==='device'):?>\n<div class=\"grid\"><div class=\"card\"><h2>وضعیت اتصال</h2><div class=\"<?=$online?'good':'warn'?>\"><?=$online?'ارتباط اخیر موفق':($device?'اتصال نیازمند تست':'کلید صادر نشده')?></div><div class=\"muted\">آخرین تماس: <?=dsE(dsDate($snapshot['last_contact']))?></div></div><div class=\"card\"><h2>تست گوشی</h2><div class=\"muted\"><?=dsE(dsDate($snapshot['last_test']))?></div><div class=\"muted\">تست غیرمالی؛ مستقل از پیامک واقعی</div></div><div class=\"card\"><h2>فرستنده‌های مجاز</h2><strong><?=count($allowedSenders)?> فرستنده</strong><div class=\"muted\" style=\"overflow-wrap:anywhere\"><?=dsE(implode(' · ',array_map('strtoupper',$allowedSenders)))?></div></div></div>\n<section class=\"card\" style=\"margin-top:12px\"><h2>اتصال امن BankRelay Direct</h2><p class=\"muted\">نشانی ثابت: <code>https://panel.ticketin.ir/sms-direct-ingest.php</code></p><p class=\"muted\">کلید اختصاصی فقط یک‌بار در زمان ایجاد نمایش داده می‌شود. صدور کلید جدید، کلید قبلی را لغو می‌کند. پیام‌های قبل از صدور کلید پذیرفته نمی‌شوند.</p>\n<?php if($token!==null):?><label for=\"pairKey\">کلید اتصال (محرمانه)</label><input id=\"pairKey\" readonly value=\"<?=dsE($token)?>\" autocomplete=\"off\" spellcheck=\"false\"><p class=\"warn\">کلید را در پیام یا تصویر منتشر نکنید.</p><?php endif;?>\n<form method=\"post\" action=\"?tab=device\" class=\"actions\"><input type=\"hidden\" name=\"csrf\" value=\"<?=dsE($csrf)?>\"><button class=\"primary\" type=\"submit\" name=\"pair\" value=\"1\" onclick=\"return confirm('کلید قبلی لغو شود و کلید جدید صادر شود؟')\">ایجاد کلید اتصال</button><?php if($device):?><button type=\"submit\" name=\"revoke\" value=\"1\" class=\"danger\" onclick=\"return confirm('اتصال فعلی گوشی لغو شود؟')\">لغو اتصال</button><?php endif;?></form></section>\n<section class=\"card\">\n",
    "<?php if(isset($m['execution'])):?><div class=\"candidate\">نتیجه پردازش: <strong><?=dsE($m['execution']['result']??'')?></strong><?php if(!empty($m['execution']['order'])):?> · <?=dsE($m['execution']['order']['user']??'')?> · <?=dsE($m['execution']['order']['tracking']??'')?><?php endif;?></div><?php endif;?>\n<details><summary>متن پیامک و زمان دریافت پنل</summary><pre><?=dsE($m['body'])?></pre><div class=\"muted\">ثبت در پنل: <?=dsE(dsDate($m['saved_at']))?></div></details>\n</article><?php endforeach;?>\n</div><div class=\"pager\"><?php if($page>1):?><a class=\"btn\" href=\"?tab=inbox&amp;p=<?=$page-1?>\">قبلی</a><?php endif;?><span class=\"muted\">صفحه <?=$page?> از <?=$totalPages?></span><?php if($page<$totalPages):?><a class=\"btn\" href=\"?tab=inbox&amp;p=<?=$page+1?>\">بعدی</a><?php endif;?></div>\n<?php elseif($tab==='device'):?>\n<?php if($device && isset($snapshot['health'])){ $health=$snapshot['health']; ?>\n<div class=\"card\" dir=\"rtl\">\n<h2>آخرین گزارش گوشی · <?=dsE($health['version'])?></h2>\n<div>زمان گزارش <?=dsE(dsDate($health['at']))?> · باتری <?=$health['battery']<0?'نامشخص':(int)$health['battery'].'٪'?></div>\n<div>ارسال خودکار <?=$health['auto']?'فعال':'خاموش'?> · بازیابی صندوق <?=$health['recovery']?'فعال':'خاموش'?></div>\n<div>منتظر ارسال <?=(int)$health['pending']?> · ردشده از زمان اتصال <?=(int)$health['rejected']?></div>\n<div>آخرین ارسال موفق <?=dsE(dsDate($health['last_sent']))?> · آخرین بررسی موفق صندوق <?=dsE(dsDate($health['last_scan']))?></div>\n</div>\n<?php } ?>\n<div class=\"grid\"><div class=\"card\"><h2>وضعیت اتصال</h2><div class=\"<?=$online?'good':'warn'?>\"><?=$online?'ارتباط اخیر موفق':($device?'اتصال نیازمند تست':'کلید صادر نشده')?></div><div class=\"muted\">آخرین تماس: <?=dsE(dsDate($snapshot['last_contact']))?></div></div><div class=\"card\"><h2>تست گوشی</h2><div class=\"muted\"><?=dsE(dsDate($snapshot['last_test']))?></div><div class=\"muted\">تست غیرمالی؛ مستقل از پیامک واقعی</div></div><div class=\"card\"><h2>فرستنده‌های مجاز</h2><strong><?=count($allowedSenders)?> فرستنده</strong><div class=\"muted\" style=\"overflow-wrap:anywhere\"><?=dsE(implode(' · ',array_map('strtoupper',$allowedSenders)))?></div></div></div>\n<section class=\"card\" style=\"margin-top:12px\"><h2>اتصال امن BankRelay Direct</h2><p class=\"muted\">نشانی ثابت: <code>https://panel.ticketin.ir/sms-direct-ingest.php</code></p><p class=\"muted\">کلید اختصاصی فقط یک‌بار در زمان ایجاد نمایش داده می‌شود. صدور کلید جدید، کلید قبلی را لغو می‌کند. پیام‌های قبل از صدور کلید پذیرفته نمی‌شوند.</p>\n<?php if($token!==null):?><label for=\"pairKey\">کلید اتصال (محرمانه)</label><input id=\"pairKey\" readonly value=\"<?=dsE($token)?>\" autocomplete=\"off\" spellcheck=\"false\"><p class=\"warn\">کلید را در پیام یا تصویر منتشر نکنید.</p><?php endif;?>\n<form method=\"post\" action=\"?tab=device\" class=\"actions\"><input type=\"hidden\" name=\"csrf\" value=\"<?=dsE($csrf)?>\"><button class=\"primary\" type=\"submit\" name=\"pair\" value=\"1\" onclick=\"return confirm('کلید قبلی لغو شود و کلید جدید صادر شود؟')\">ایجاد کلید اتصال</button><?php if($device):?><button type=\"submit\" name=\"revoke\" value=\"1\" class=\"danger\" onclick=\"return confirm('اتصال فعلی گوشی لغو شود؟')\">لغو اتصال</button><?php endif;?></form></section>\n<section class=\"card\">\n"
   ]
  ]
 ]
}
cli=argparse.ArgumentParser()
mode=cli.add_mutually_exclusive_group()
mode.add_argument('--apply',action='store_true')
mode.add_argument('--rollback',type=Path)
args=cli.parse_args()
root=Path('/')
web=root/'var/www/html'
home=root/'root'
if root==Path('/') and os.geteuid()!=0: sys.exit('Run as root')
os.umask(0o077)
lock=open(home/'.pnv83.lock','a')
fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
def digest(b):return hashlib.sha256(b).hexdigest() if b is not None else None
def check(p):
    if p.resolve()!=p or (p.exists() and not p.is_file()) or not p.parent.is_dir():
        sys.exit('STOP unexpected path '+str(p))
    return p.read_bytes() if p.exists() else None
def put(p,b):
    if b is None:
        p.unlink()
        return
    with tempfile.NamedTemporaryFile(dir=p.parent,delete=False,suffix='.php') as f:
        tmp=Path(f.name)
        f.write(b)
    try:
        if p.exists():
            st=p.stat()
            os.chown(tmp,st.st_uid,st.st_gid)
            os.chmod(tmp,stat.S_IMODE(st.st_mode))
        else:os.chmod(tmp,0o644)
        os.replace(tmp,p)
    finally:
        if tmp.exists():tmp.unlink()
targets={}
for key in DATA:
    if key.endswith('admin-sms-inbox.php'):p=web/'admin/sms-inbox.php'
    elif key.endswith('/inbox.php'):p=root/'opt/pnv-direct-sms/inbox.php'
    else:p=web/key
    targets[p]=key
    alt=web/'bigjay_controller'/key
    if key in ['xui_lib.php','renew_reserve_lib.php','instant_pay_lib.php'] and alt.is_file() and alt.stat().st_size>5000:
        targets[alt]=key
alt=web/'bigjay_controller/renews.php'
if alt.is_file() and alt.stat().st_size>5000:targets[alt]='admin/renews.php'
changes={}
if args.rollback:
    folder=args.rollback.resolve()
    if folder.parent!=home or not folder.name.startswith('pnv83-'):sys.exit('STOP invalid backup path')
    for name,h in json.loads((folder/'manifest.json').read_text()).items():
        p=Path(name)
        if p not in targets:sys.exit('STOP unexpected target '+name)
        old=check(p)
        src=folder/p.relative_to(root)
        new=src.read_bytes() if src.exists() else None
        if digest(new)!=h[0]:sys.exit('STOP incomplete backup '+name)
        if old==new:continue
        if digest(old)!=h[1]:sys.exit('STOP changed since install '+name)
        changes[p]=(old,new)
else:
    for p,key in targets.items():
        old=check(p)
        base,final,edits=DATA[key]
        if digest(old)==final:continue
        if not base:
            if old is not None:sys.exit('STOP existing custom file '+str(p))
            new=edits.encode()
        else:
            if old is None:sys.exit('STOP missing '+str(p))
            new=old
            for before,after in edits:
                a,b=before.encode(),after.encode()
                if new.count(b)==1 and (a in b or a not in new):continue
                if new.count(a)!=1:sys.exit('STOP incompatible section '+str(p)+' near '+before.strip()[:55])
                new=new.replace(a,b,1)
            if digest(old)==base and digest(new)!=final:sys.exit('STOP mismatch '+str(p))
        if new!=old:changes[p]=(old,new)
for p,(old,new) in changes.items():
    if p.suffix=='.php' and new is not None:
        subprocess.run(['php','-l'],input=new,check=True,stdout=subprocess.DEVNULL)
    print('READY',p)
if not changes:print('Already up to date.');sys.exit(0)
if not (args.apply or args.rollback):
    print('PRECHECK OK. No production files changed.')
    sys.exit(0)
backup=Path(tempfile.mkdtemp(prefix='pnv83-',dir=home))
manifest={}
for p,(old,new) in changes.items():
    if check(p)!=old:sys.exit('STOP changed during check '+str(p))
    if old is not None:
        save=backup/p.relative_to(root)
        save.parent.mkdir(parents=True,exist_ok=True)
        save.write_bytes(old)
    manifest[str(p)]=[digest(old),digest(new)]
(backup/'manifest.json').write_text(json.dumps(manifest))
print('BACKUP='+str(backup),flush=True)
done=[]
try:
    for p,(old,new) in changes.items():
        if check(p)!=old:raise RuntimeError('Concurrent change '+str(p))
        put(p,new)
        done.append(p)
        if check(p)!=new:raise RuntimeError('Verification failed '+str(p))
except BaseException:
    for p in reversed(done):put(p,changes[p][0])
    raise
print('ROLLBACK OK' if args.rollback else 'DEPLOY OK')
