<?php

/*
|--------------------------------------------------------------------------
| Çek cashback-i
|--------------------------------------------------------------------------
| Qonaq restoranda ödədiyi hesabın çekinin şəklini Hesabım səhifəsində yükləyir,
| admin (Admin panel → Çeklər) şəkli yoxlayıb məbləği təsdiqləyir — məbləğin faizi xal kimi balansa yazılır.
| Məs. 5%: 100 AZN hesab → 5 xal.
*/

return [
    'percent' => (float) env('RECEIPT_CASHBACK_PERCENT', 5),
    'min_amount' => (float) env('RECEIPT_MIN_AMOUNT', 10),    // bundan az hesaba xal verilmir (AZN)
    'max_amount' => (float) env('RECEIPT_MAX_AMOUNT', 500),   // bir çekin ən çox məbləği — səhv yazılmış rəqəmə qarşı (AZN)
    'daily_limit' => (int) env('RECEIPT_DAILY_LIMIT', 3),     // bir istifadəçi gündə neçə çek yükləyə bilər
    'max_kb' => (int) env('RECEIPT_MAX_KB', 10240),           // şəklin ən çox ölçüsü (KB)
];
