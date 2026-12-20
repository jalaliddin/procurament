<?php

return [
    'currency' => 'UZS',

    'attachments' => [
        'max_kb' => (int) env('ATTACHMENT_MAX_KB', 20480),
        'mimes' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'zip'],
        'disk' => 'local',
        'document_types' => [
            'annual_plan_file' => 'Yillik talabnoma fayli',
            'technical_spec' => 'Texnik topshiriq',
            'commercial_offer' => 'Tijorat taklifi',
            'agreement' => 'Kelishuv hujjati',
            'assignment_letter' => 'Rahbar topshiriq xati',
            'edo_letter' => 'EDO (ijro) xati va ilovalari',
            'contract' => 'Shartnoma',
            'invoice_act' => 'Hisob-faktura / dalolatnoma',
            'acceptance' => 'Qabul qilish hujjati',
            'other' => 'Boshqa ilova',
        ],
        // Tizim boshqaradigan hujjatlar (topshiriq xati PDF, «SSCga yuborish» amalidagi EDO xati):
        // umumiy endpoint orqali yuklash, almashtirish va o‘chirish taqiqlangan
        'system_types' => ['assignment_letter', 'edo_letter'],
    ],

    'imports' => [
        'max_kb' => (int) env('IMPORT_MAX_KB', 10240),
        'sync_row_limit' => (int) env('IMPORT_SYNC_ROW_LIMIT', 200),
        'max_rows' => 5000,
    ],

    'telegram' => [
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'username' => env('TELEGRAM_BOT_USERNAME'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        'api_url' => env('TELEGRAM_API_URL', 'https://api.telegram.org'),
        'link_ttl_minutes' => 15,
    ],

    'frontend_url' => rtrim((string) env('FRONTEND_URL', env('APP_URL', 'http://localhost')), '/'),
];
