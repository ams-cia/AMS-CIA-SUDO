<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UploadLoadingStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_app_page_has_the_upload_loading_overlay(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="ams-upload-overlay"', false)
            ->assertSee('Mengunggah file…');
    }

    public function test_auto_submitting_file_inputs_use_request_submit_so_the_loading_state_runs(): void
    {
        // form.submit() tidak memicu event submit → loading state tidak tampil; harus requestSubmit()
        $offenders = collect(glob(resource_path('views/**/*.blade.php')) ?: [])
            ->merge(glob(resource_path('views/*/*/*.blade.php')) ?: [])
            ->unique()
            ->filter(fn ($path) => preg_match('/type="file"[^>]*this\.form\.submit\(\)/', file_get_contents($path)));

        $this->assertSame([], $offenders->values()->all());
    }
}
