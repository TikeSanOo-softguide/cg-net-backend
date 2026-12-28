<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppVersionValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_app_version_accepts_5000_character_release_notes(): void
    {
        $this->actingAs(Admin::factory()->create(), 'web')
            ->post('/settings/app-version', $this->payload([
                'release_notes_en' => str_repeat('a', 5000),
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/app-version');

        $this->assertDatabaseHas('app_versions', [
            'release_notes_en' => str_repeat('a', 5000),
        ]);
    }

    public function test_create_app_version_rejects_release_notes_over_5000_characters(): void
    {
        $this->actingAs(Admin::factory()->create(), 'web')
            ->from('/settings/app-version')
            ->post('/settings/app-version', $this->payload([
                'release_notes_en' => str_repeat('a', 5001),
            ]))
            ->assertRedirect('/settings/app-version')
            ->assertSessionHasErrors(['release_notes_en']);

        $this->assertDatabaseCount('app_versions', 0);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'platform' => 'android',
            'version' => '1.0.0',
            'minimum_version' => '1.0.0',
            'download_url' => 'https://example.com/app.apk',
            'release_notes_en' => 'English notes',
            'release_notes_zh' => 'Chinese notes',
            'release_notes_my' => 'Myanmar notes',
            'force_update' => false,
            'status' => 'active',
            ...$overrides,
        ];
    }
}
