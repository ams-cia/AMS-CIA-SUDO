<?php

namespace App\Console\Commands;

use App\Support\OfficeEngine;
use App\Support\OfficeFonts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use ZipArchive;

/**
 * Memasang mesin editor Word/Excel menu Documents. Unduhan dicocokkan dengan checksum yang dipatok di OfficeEngine;
 * hanya bagian yang dipakai yang diekstrak (tanpa bantuan, bahasa lain, makro, dan presentasi).
 */
class InstallOfficeEngine extends Command
{
    protected $signature = 'office:install {--from= : Folder berisi onlyoffice-editor.zip dan x2t.zip yang sudah diunduh} {--force : Pasang ulang}';

    protected $description = 'Pasang mesin editor Word & Excel (ONLYOFFICE) untuk menu Documents';

    public function handle(): int
    {
        if (OfficeEngine::installed() && ! $this->option('force')) {
            $this->info('Mesin editor '.OfficeEngine::VERSION.' sudah terpasang.');

            return self::SUCCESS;
        }

        $from = $this->option('from') ?: storage_path('app/office-engine');
        File::ensureDirectoryExists($from);
        foreach (OfficeEngine::PACKAGES as $name => $package) {
            if (! $this->obtain($from.'/'.$name, $package)) {
                return self::FAILURE;
            }
        }

        $target = OfficeEngine::path();
        File::deleteDirectory($target);
        File::ensureDirectoryExists($target);
        $this->info('Mengekstrak…');
        $count = $this->extract($from.'/onlyoffice-editor.zip', $target, fn (string $file) => $this->keep($file) ? $file : null)
            + $this->extract($from.'/x2t.zip', $target.'/x2t', fn (string $file) => in_array($file, ['x2t.js', 'x2t.wasm'], true) ? $file : null);

        OfficeFonts::install($target);
        File::put($target.'/themes.json', '{"themes":[]}');
        File::put($target.'/document_editor_service_worker.js', "// Sengaja kosong: penyimpanan berkas mesin diatur header cache.\n");
        File::copy(resource_path('onlyoffice/htaccess'), $target.'/.htaccess');
        $this->info('Memampatkan…');
        $this->compress($target);
        File::put($target.'/terpasang.json', json_encode(['version' => OfficeEngine::VERSION, 'files' => $count, 'at' => now()->toIso8601String()]));

        // Versi lama tidak dipakai lagi
        foreach (File::directories(dirname($target)) as $directory) {
            if (basename($directory) !== OfficeEngine::VERSION) {
                File::deleteDirectory($directory);
            }
        }
        $size = collect(File::allFiles($target))->sum(fn ($file) => $file->getSize());
        $this->info("Selesai: {$count} berkas, ".round($size / 1048576).' MB di '.$target);
        if (! $this->option('from')) {
            File::deleteDirectory($from);
        }

        return self::SUCCESS;
    }

    private function obtain(string $path, array $package): bool
    {
        if (! is_file($path) || hash_file('sha512', $path) !== $package['sha512']) {
            $this->info('Mengunduh '.basename($path).'…');
            $response = Http::timeout(3600)->connectTimeout(30)->sink($path)->get($package['url']);
            if ($response->failed()) {
                $this->error('Unduhan gagal (HTTP '.$response->status().').');

                return false;
            }
        }
        if (hash_file('sha512', $path) !== $package['sha512']) {
            $this->error('Checksum '.basename($path).' tidak cocok — berkas tidak dipasang.');
            File::delete($path);

            return false;
        }

        return true;
    }

    private function keep(string $file): bool
    {
        if (str_ends_with($file, '/') || preg_match('/\.(br|map|ejs)$/', $file)) {
            return false;
        }
        if (preg_match('#^web-apps/apps/(documenteditor|spreadsheeteditor)/main/#', $file)) {
            if (preg_match('#/main/(ie|resources/help)/#', $file)) {
                return false;
            }

            return ! preg_match('#/(locale|formula-lang)/#', $file) || preg_match('#/(en|id)(_desc)?\.json$#', $file);
        }
        if (preg_match('#^dictionaries/(id_ID|en_US|en_GB)/#', $file)) {
            return ! preg_match('/\.(dat|idx)$/', $file);
        }
        if (str_starts_with($file, 'fonts/fonts/')) {
            return ! OfficeFonts::isLicensed($file);
        }

        return (bool) preg_match('#^(web-apps/apps/(common|api/documents)/|web-apps/vendor/(?!monaco)|sdkjs/(word|cell|common|vendor)/)#', $file);
    }

    private function extract(string $zipPath, string $target, callable $name): int
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('Arsip tidak dapat dibuka: '.$zipPath);
        }
        $count = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $file = $name((string) $zip->getNameIndex($i));
            if ($file === null || str_contains($file, '..') || str_starts_with($file, '/')) {
                continue;
            }
            $path = $target.'/'.$file;
            File::ensureDirectoryExists(dirname($path));
            $input = $zip->getStream((string) $zip->getNameIndex($i));
            $output = fopen($path, 'wb');
            stream_copy_to_stream($input, $output);
            fclose($input);
            fclose($output);
            $count++;
        }
        $zip->close();

        return $count;
    }

    /** Salinan .gz di samping berkas besar: dilayani server.php / .htaccess sehingga buka pertama jauh lebih ringan. */
    private function compress(string $target): void
    {
        foreach (File::allFiles($target) as $file) {
            if ($file->getSize() > 8192 && in_array($file->getExtension(), ['js', 'css', 'json', 'html', 'svg', 'wasm', 'ttf', 'otf', 'dic', 'aff', 'bin'], true)) {
                File::put($file->getPathname().'.gz', gzencode((string) file_get_contents($file->getPathname()), 6));
            }
        }
    }
}
