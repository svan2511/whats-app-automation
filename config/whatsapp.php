<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Meta WhatsApp Cloud API
    |--------------------------------------------------------------------------
    |
    | Configuration for the WhatsApp Cloud API integration used by the
    | Amarpali Beauty Studio booking bot.
    |
    */

    'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),

    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),

    'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),

    'access_token' => env('WHATSAPP_ACCESS_TOKEN'),

    'verify_token' => env('WHATSAPP_VERIFY_TOKEN', 'amarpali_secret_token_123'),

    'api_url' => env('WHATSAPP_API_URL', 'https://graph.facebook.com'),

    /*
    |--------------------------------------------------------------------------
    | Message Branding
    |--------------------------------------------------------------------------
    |
    | Interactive button messages show a branded header image whenever the
    | resolved URL is public HTTPS (images are fetched by Meta over HTTPS).
    | Otherwise the studio name is used as a text header. List messages
    | always use a text header because WhatsApp only allows text there.
    |
    */

    'header_image_url' => env('WHATSAPP_HEADER_IMAGE_URL'),

    'header_image_path' => 'images/amarpali-banner.png',

    'message_footer' => env('WHATSAPP_MESSAGE_FOOTER', 'Amarpali Beauty Studio • Raipur'),

    'studio_name' => env('STUDIO_NAME', 'Amarpali Beauty Studio'),

    'studio_address' => env(
        'STUDIO_ADDRESS',
        'Amarpali Beauty Studio, Main Market Road, Raipur, Chhattisgarh 492001',
    ),

    /*
    |--------------------------------------------------------------------------
    | Booking Slots
    |--------------------------------------------------------------------------
    |
    | Slots are generated from the opening time until the closing time
    | (inclusive) using the configured interval in minutes.
    |
    */

    'open_time' => '10:00',

    'close_time' => '19:00',

    'slot_interval_minutes' => 60,

    'booking_code_prefix' => 'ABS-',

    'booking_code_start' => 1001,

];
