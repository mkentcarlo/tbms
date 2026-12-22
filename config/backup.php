<?php

return [
    // Where database backups are saved.
    'path' => env('BACKUP_PATH', storage_path('app/backups')),

    // Time zone for the daily backup time and backup file names. The app itself stores times in UTC.
    'timezone' => env('BACKUP_TIMEZONE', 'Asia/Manila'),
];
