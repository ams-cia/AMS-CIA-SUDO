<?php

/*
 * Router `php artisan serve`. Sama dengan bawaan Laravel, ditambah: berkas mesin editor Word/Excel dan hasil build
 * dikirim dengan header cache (nama folder/berkasnya sudah berversi) dan salinan .gz, agar ringan di jaringan kantor.
 * Di Apache/Nginx berkas ini tidak dipakai.
 */
$publicPath = getcwd();

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');

if (preg_match('#^/(?:vendor/onlyoffice|build/assets)/#', $uri) && ! str_contains($uri, '..') && is_file($publicPath.$uri)) {
    $types = [
        'js' => 'text/javascript', 'css' => 'text/css', 'json' => 'application/json', 'html' => 'text/html', 'svg' => 'image/svg+xml',
        'wasm' => 'application/wasm', 'png' => 'image/png', 'gif' => 'image/gif', 'jpg' => 'image/jpeg', 'ico' => 'image/x-icon', 'cur' => 'image/x-icon',
        'ttf' => 'font/ttf', 'otf' => 'font/otf', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
    ];
    $extension = strtolower(pathinfo($uri, PATHINFO_EXTENSION));
    if ($extension !== 'php') {
        $file = $publicPath.$uri;
        $etag = '"'.dechex(filemtime($file)).'-'.dechex(filesize($file)).'"';
        header('Content-Type: '.($types[$extension] ?? 'application/octet-stream').(in_array($extension, ['js', 'css', 'json', 'html', 'svg'], true) ? '; charset=utf-8' : ''));
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        header('ETag: '.$etag);
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);

            return true;
        }
        if (is_file($file.'.gz') && str_contains($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip')) {
            header('Content-Encoding: gzip');
            header('Vary: Accept-Encoding');
            $file .= '.gz';
        }
        header('Content-Length: '.filesize($file));
        if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
            readfile($file);
        }

        return true;
    }
}

if ($uri !== '/' && file_exists($publicPath.$uri)) {
    return false;
}

$formattedDateTime = date('D M j H:i:s Y');

$requestMethod = $_SERVER['REQUEST_METHOD'];
$remoteAddress = $_SERVER['REMOTE_ADDR'].':'.$_SERVER['REMOTE_PORT'];

file_put_contents('php://stdout', "[$formattedDateTime] $remoteAddress [$requestMethod] URI: $uri\n");

require_once $publicPath.'/index.php';
