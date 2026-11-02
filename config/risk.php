<?php

/*
|--------------------------------------------------------------------------
| Modul Risk Assessment
|--------------------------------------------------------------------------
|
| Hak akses modul diatur per kelompok. Setiap kelompok berisi daftar role
| (Spatie) dan daftar kemampuan. Untuk mengubah siapa boleh melakukan apa,
| cukup ubah file ini — tidak perlu mengubah controller atau view.
|
| Kemampuan yang tersedia:
|   view, create, edit, delete, import, template, export, dashboard,
|   audit_trail, settings
|
| 'own_division_only' => true berarti user hanya melihat dan mengelola
| risiko milik unit kerjanya sendiri (users.department_id).
|
| Tambah, ubah, hapus, dan import data hanya oleh Administrator
| (aturan yang sama dengan Gate manage-data di seluruh fitur tabel).
|
*/

return [

    'access' => [
        'admin' => [
            'roles' => ['Super Admin', 'Admin'], // Administrator
            'abilities' => ['view', 'create', 'edit', 'delete', 'import', 'template', 'export', 'dashboard', 'audit_trail', 'settings'],
            'own_division_only' => false,
        ],
        // User tidak terikat role audit (peran ditetapkan per audit): '*' = seluruh user login
        'user' => [
            'roles' => ['*'],
            'abilities' => ['view', 'dashboard', 'export', 'audit_trail', 'template'],
            'own_division_only' => false,
        ],
    ],

    /*
    | Aturan duplikasi: dua risiko dianggap sama bila kombinasi
    | Tahun + Divisi + Aktivitas/Proses + Risiko sama (tanpa membedakan huruf besar/kecil).
    */

    'import' => [
        'max_rows' => 2000,
        'max_file_kb' => 5120,
        'preview_rows' => 200,
    ],

    'per_page' => 10,
];
