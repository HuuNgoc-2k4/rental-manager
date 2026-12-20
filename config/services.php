<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'telegram' => [
        // Tạo bot với @BotFather rồi đặt TELEGRAM_BOT_TOKEN trong .env, để trống thì tắt nhắc qua Telegram.
        'bot_token' => env('TELEGRAM_BOT_TOKEN')
    ],

    'meter_reader' => [
        // Địa chỉ service nhận dạng chỉ số trong thư mục meter-reader/, để trống thì tắt tính năng đọc từ ảnh.
        'url' => env('METER_READER_URL'),
        'timeout' => (int) env('METER_READER_TIMEOUT', 30),
        // Chữ số có độ tin cậy thấp hơn ngưỡng này thì từ chối cả chuỗi. Chọn theo đường cong ngưỡng khi đánh giá.
        'min_confidence' => (float) env('METER_READER_MIN_CONFIDENCE', 0.6)
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
