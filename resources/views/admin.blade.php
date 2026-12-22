<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="booking-mode" content="{{ config('whatsapp.booking_mode', 'service') }}">
        <meta name="theme-color" content="#1c1917">
        <title>Amarpali Beauty Studio · Admin</title>
        <link rel="icon" href="/favicon.ico">
        @vite('resources/js/admin/main.jsx')
    </head>
    <body>
        <div id="root"></div>
    </body>
</html>
