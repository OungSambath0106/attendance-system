<?php
return [
    'initial_network' => env('ATTENDANCE_INITIAL_NETWORK', '45.119.135.61'),
    'admin_email' => env('ATTENDANCE_ADMIN_EMAIL'),
    'admin_password' => env('ATTENDANCE_ADMIN_PASSWORD'),
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('ATTENDANCE_TRUSTED_PROXIES'))))),
    'local_proxy_key' => env('ATTENDANCE_LOCAL_PROXY_KEY'),
    'network_diagnostics' => env('ATTENDANCE_NETWORK_DIAGNOSTICS', false),
    'development_cidr' => env('ATTENDANCE_DEV_LAN_CIDR'),
    'timezone' => 'Asia/Phnom_Penh',
];
