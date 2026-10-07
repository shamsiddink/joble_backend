<?php

/*
| Web Push. Ключи VAPID генерируются один раз:
|   openssl ecparam -name prime256v1 -genkey -noout -out vapid.pem
|   публичный — из openssl ec -in vapid.pem -pubout, в формате base64url
| Пока PUSH_VAPID_PRIVATE_KEY пуст, пуши не отправляются,
| а уведомления всё равно копятся в колокольчике (/me/notifications).
*/

return [
    'vapid' => [
        'subject' => env('PUSH_VAPID_SUBJECT', 'mailto:support@gostaff.uz'),
        'public_key' => env('PUSH_VAPID_PUBLIC_KEY'),
        'private_key' => env('PUSH_VAPID_PRIVATE_KEY'),
    ],
];
