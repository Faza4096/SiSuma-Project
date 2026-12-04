<?php

return [

    /*
    | Cadangan harian basis data + berkas surat (php artisan sisuma:cadangkan).
    | Folder cadangan sengaja di luar storage/app agar tidak mencadangkan
    | dirinya sendiri.
    */

    'cadangan' => [
        'folder' => env('SISUMA_CADANGAN_FOLDER') ?: storage_path('backups'),
        'sumber' => env('SISUMA_CADANGAN_SUMBER') ?: storage_path('app'),
        'simpan' => (int) env('SISUMA_CADANGAN_SIMPAN', 7),
        // Kosongkan bila mysqldump tidak tersedia; dump akan dibuat lewat PDO.
        'mysqldump' => env('SISUMA_MYSQLDUMP_PATH') ?: 'mysqldump',
    ],

];
