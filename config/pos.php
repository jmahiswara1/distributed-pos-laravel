<?php

use Illuminate\Support\Str;

return [
    'instance_mode' => env('APP_INSTANCE_MODE', 'branch'),
    'instance_id' => env('POS_INSTANCE_ID', Str::slug(env('APP_NAME', 'sistem-pos')).'-'.env('APP_INSTANCE_MODE', 'branch')),
    'branch_code' => env('POS_BRANCH_CODE', 'BR-001'),
    'central_url' => env('POS_CENTRAL_URL'),
    'sync_token_header' => env('POS_SYNC_TOKEN_HEADER', 'X-Sync-Token'),
    'sync_branch_header' => env('POS_SYNC_BRANCH_HEADER', 'X-Branch-Code'),
    'void_limit' => (int) env('POS_VOID_LIMIT', 500000),
    'allow_self_registration' => (bool) env('POS_ALLOW_SELF_REGISTRATION', false),
    'payment_methods' => [
        'cash' => 'Tunai',
        'card' => 'Kartu / Debit',
        'transfer' => 'Transfer',
        'qris' => 'QRIS / E-Wallet',
    ],
    'cash_movement_types' => [
        'opening_float' => 'Saldo Awal',
        'cash_in' => 'Kas Masuk',
        'cash_out' => 'Kas Keluar',
        'closing_drop' => 'Setoran Tutup Kas',
    ],
];
