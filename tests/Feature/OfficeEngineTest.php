<?php

namespace Tests\Feature;

use App\Models\AuditDocument;
use App\Models\User;
use App\Support\OfficeEngine;
use App\Support\OfficeFile;
use App\Support\OfficeFonts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Mesin editor Word/Excel (ONLYOFFICE) menu Documents: pemasangan, huruf pengganti, dan konfigurasi halaman editor. */
class OfficeEngineTest extends TestCase
{
    use RefreshDatabase;

    private function config(string $extension): array
    {
        $document = AuditDocument::storeContents($extension === 'csv' ? "a,b\r\n" : OfficeFile::blank($extension), $extension, ['title' => 'Uji', 'file_name' => 'Uji.'.$extension, 'uploaded_by' => $this->user->id]);
        $html = $this->actingAs($this->user)->get(route('documents.open', $document))->assertOk()->getContent();
        preg_match('/data-config="([^"]*)"/', $html, $match);

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true);
    }

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
    }

    public function test_editor_page_receives_the_engine_address_only_when_installed(): void
    {
        $this->app->usePublicPath($public = sys_get_temp_dir().'/ams-engine-'.uniqid());
        $this->withoutVite();
        $this->assertNull($this->config('docx')['engine']);

        mkdir(OfficeEngine::path(), 0777, true);
        file_put_contents(OfficeEngine::path('terpasang.json'), '{}');
        foreach (['docx', 'xlsx', 'csv'] as $extension) {
            $config = $this->config($extension);
            $this->assertStringEndsWith('/vendor/onlyoffice/'.OfficeEngine::VERSION.'/', $config['engine']);
            $this->assertSame($this->user->id, $config['userId']);
        }
        \Illuminate\Support\Facades\File::deleteDirectory($public);
    }

    public function test_install_refuses_files_whose_checksum_does_not_match(): void
    {
        $this->app->usePublicPath($public = sys_get_temp_dir().'/ams-engine-'.uniqid());
        $from = sys_get_temp_dir().'/ams-engine-dl-'.uniqid();
        Http::fake(['*' => Http::response('berkas palsu')]);

        $this->artisan('office:install', ['--from' => $from])->expectsOutputToContain('Checksum onlyoffice-editor.zip tidak cocok')->assertFailed();
        $this->assertFalse(OfficeEngine::installed());
        \Illuminate\Support\Facades\File::deleteDirectory($public);
        \Illuminate\Support\Facades\File::deleteDirectory($from);
    }

    public function test_licensed_fonts_are_never_installed(): void
    {
        foreach (['arial', 'arialbd', 'ariali', 'arialbi', 'calibri', 'calibrib', 'calibrii', 'calibriz'] as $name) {
            $this->assertTrue(OfficeFonts::isLicensed("fonts/fonts/{$name}.ttf"), $name);
        }
        $this->assertFalse(OfficeFonts::isLicensed('fonts/fonts/Arimo-Regular.ttf'));
    }
}
