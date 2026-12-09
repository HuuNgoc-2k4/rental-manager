<?php

/**
 * Ngân hàng / ví nhận tiền hỗ trợ mã VietQR (NAPAS 247). Mã BIN lấy từ danh sách công khai của VietQR.
 * Ví điện tử dùng số điện thoại làm số tài khoản. Muốn thêm nơi nhận tiền thì thêm một dòng vào đây.
 */
return [
    'providers' => [
        'ICB' => ['name' => 'VietinBank', 'bin' => '970415', 'type' => 'bank'],
        'VCB' => ['name' => 'Vietcombank', 'bin' => '970436', 'type' => 'bank'],
        'BIDV' => ['name' => 'BIDV', 'bin' => '970418', 'type' => 'bank'],
        'VBA' => ['name' => 'Agribank', 'bin' => '970405', 'type' => 'bank'],
        'OCB' => ['name' => 'OCB', 'bin' => '970448', 'type' => 'bank'],
        'MB' => ['name' => 'MBBank', 'bin' => '970422', 'type' => 'bank'],
        'TCB' => ['name' => 'Techcombank', 'bin' => '970407', 'type' => 'bank'],
        'ACB' => ['name' => 'ACB', 'bin' => '970416', 'type' => 'bank'],
        'VPB' => ['name' => 'VPBank', 'bin' => '970432', 'type' => 'bank'],
        'TPB' => ['name' => 'TPBank', 'bin' => '970423', 'type' => 'bank'],
        'STB' => ['name' => 'Sacombank', 'bin' => '970403', 'type' => 'bank'],
        'HDB' => ['name' => 'HDBank', 'bin' => '970437', 'type' => 'bank'],
        'VCCB' => ['name' => 'VietCapitalBank', 'bin' => '970454', 'type' => 'bank'],
        'SCB' => ['name' => 'SCB', 'bin' => '970429', 'type' => 'bank'],
        'VIB' => ['name' => 'VIB', 'bin' => '970441', 'type' => 'bank'],
        'SHB' => ['name' => 'SHB', 'bin' => '970443', 'type' => 'bank'],
        'EIB' => ['name' => 'Eximbank', 'bin' => '970431', 'type' => 'bank'],
        'MSB' => ['name' => 'MSB', 'bin' => '970426', 'type' => 'bank'],
        'CAKE' => ['name' => 'CAKE', 'bin' => '546034', 'type' => 'bank'],
        'Ubank' => ['name' => 'Ubank', 'bin' => '546035', 'type' => 'bank'],
        'SGICB' => ['name' => 'SaigonBank', 'bin' => '970400', 'type' => 'bank'],
        'BAB' => ['name' => 'BacABank', 'bin' => '970409', 'type' => 'bank'],
        'PVCB' => ['name' => 'PVcomBank', 'bin' => '970412', 'type' => 'bank'],
        'PVDB' => ['name' => 'PVcomBank Pay', 'bin' => '971133', 'type' => 'bank'],
        'MOMO' => ['name' => 'MoMo', 'bin' => '971025', 'type' => 'wallet'],
        'MBV' => ['name' => 'MBV', 'bin' => '970414', 'type' => 'bank'],
        'NCB' => ['name' => 'NCB', 'bin' => '970419', 'type' => 'bank'],
        'SHBVN' => ['name' => 'ShinhanBank', 'bin' => '970424', 'type' => 'bank'],
        'ABB' => ['name' => 'ABBANK', 'bin' => '970425', 'type' => 'bank'],
        'VAB' => ['name' => 'VietABank', 'bin' => '970427', 'type' => 'bank'],
        'NAB' => ['name' => 'NamABank', 'bin' => '970428', 'type' => 'bank'],
        'PGB' => ['name' => 'PGBank', 'bin' => '970430', 'type' => 'bank'],
        'VIETBANK' => ['name' => 'VietBank', 'bin' => '970433', 'type' => 'bank'],
        'BVB' => ['name' => 'BaoVietBank', 'bin' => '970438', 'type' => 'bank'],
        'SEAB' => ['name' => 'SeABank', 'bin' => '970440', 'type' => 'bank'],
        'COOPBANK' => ['name' => 'COOPBANK', 'bin' => '970446', 'type' => 'bank'],
        'LPB' => ['name' => 'LPBank', 'bin' => '970449', 'type' => 'bank'],
        'KLB' => ['name' => 'KienLongBank', 'bin' => '970452', 'type' => 'bank'],
        'KBank' => ['name' => 'KBank', 'bin' => '668888', 'type' => 'bank'],
        'ZALOPAY' => ['name' => 'ZaloPay', 'bin' => '971101', 'type' => 'wallet']
    ]
];
