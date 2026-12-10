<?php

namespace App\Support;

/**
 * Mesin editor Word/Excel (ONLYOFFICE / Euro-Office, AGPL-3.0, rakitan CryptPad) yang berjalan penuh di browser.
 * Berkasnya tidak ikut repository; dipasang dengan `php artisan office:install` ke public/vendor/onlyoffice.
 */
class OfficeEngine
{
    /** Ganti bila isi rakitan berubah: menjadi nama folder sehingga browser boleh menyimpannya selamanya. */
    public const VERSION = '9.3.2-3b';

    public const PACKAGES = [
        'onlyoffice-editor.zip' => [
            'url' => 'https://github.com/cryptpad/onlyoffice-editor/releases/download/v9.3.2%2B3/onlyoffice-editor.zip',
            'sha512' => '181978176e443b9ff9cce127e6aa9668a4ee8e81473cb0c0c4cf0d83dea9b6636c730d40e704ebe8fdf313498a3106bafe5c4021ae937b269d05a07b7be6bbb4',
        ],
        'x2t.zip' => [
            'url' => 'https://github.com/cryptpad/onlyoffice-x2t-wasm/releases/download/v9.3.2%2B4/x2t.zip',
            'sha512' => '8fa965d86ef81c8615f2cc7c67eb0da270f88c573d137dcf82bb5b54d7ffacd66adb0e29f16b46a537279fc1c9ddf13ebc2b6e2f491c08cc4f266e6669763af6',
        ],
    ];

    public static function path(string $file = ''): string
    {
        return public_path('vendor/onlyoffice/'.self::VERSION.($file === '' ? '' : '/'.$file));
    }

    public static function installed(): bool
    {
        return is_file(self::path('terpasang.json'));
    }

    /** Alamat folder mesin untuk editor (null bila belum dipasang: editor ringkas yang dipakai). */
    public static function url(): ?string
    {
        return self::installed() ? asset('vendor/onlyoffice/'.self::VERSION).'/' : null;
    }
}
