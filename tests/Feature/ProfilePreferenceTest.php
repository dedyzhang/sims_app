<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfilePreferenceTest extends TestCase
{
    use RefreshDatabase;

    #[\PHPUnit\Framework\Attributes\DataProvider('dashboardThemes')]
    public function test_user_can_save_dashboard_theme_preference(string $theme): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        $user = User::create([
            'username' => 'theme_admin',
            'password' => Hash::make('password'),
            'access' => 'superadmin',
        ]);

        $this->actingAs($user)->get(route('profile.preference'))
            ->assertOk()
            ->assertSee('Kelas Cerah')
            ->assertSee('Ruang Kreatif')
            ->assertSee('Studio Fokus')
            ->assertSee('Taman Literasi')
            ->assertSee('Perpustakaan Hangat');

        $response = $this->actingAs($user)->putJson(route('profile.preference.update'), [
            'primary_color' => '#2563eb',
            'secondary_color' => '#3b82f6',
            'accent_color' => '#f59e0b',
            'sidebar_style' => 'default',
            'sidebar_bg' => '#ffffff',
            'sidebar_text' => '#475569',
            'theme_mode' => 'light',
            'motif' => 'minimal',
            'ui_style' => 'soft',
            'dashboard_theme' => $theme,
            'font_size' => 'md',
            'compact_mode' => false,
        ]);

        $response->assertOk()->assertJson(['success' => true]);

        $this->actingAs($user->fresh())->get(route('profile.preference'))
            ->assertOk()->assertSee('data-ui-theme="'.$theme.'"', false)
            ->assertSee('Wallpaper pribadi')->assertSee('sims-appearance.js');

        $this->assertDatabaseHas('user_preferences', [
            'user_uuid' => $user->uuid,
            'dashboard_theme' => $theme,
        ]);
    }
    public function test_dashboard_saves_only_its_theme_for_the_signed_in_account(): void
    {
        $user = User::create(['username' => 'tema_dashboard', 'password' => Hash::make('dummy'), 'access' => 'superadmin']);
        $other = User::create(['username' => 'tema_lain', 'password' => Hash::make('dummy'), 'access' => 'superadmin']);
        $user->preference()->create(['dashboard_theme' => 'windows11', 'theme_mode' => 'dark', 'primary_color' => '#123456']);
        $other->preference()->create(['dashboard_theme' => 'fluent']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('data-saved-ui-theme="windows11"', false);
        $this->patchJson('/profile/tampilan', ['dashboard_theme' => 'bento', 'theme_mode' => 'light', 'user_uuid' => $other->uuid])
            ->assertOk()->assertJsonPath('dashboard_theme', 'bento');
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk()->assertSee('data-saved-ui-theme="bento"', false)->assertSee('Tema ruang belajar')
            ->assertSee('<option value="windows11">Kelas Cerah</option>', false)
            ->assertSee('<option value="macos">Ruang Kreatif</option>', false)
            ->assertSee('<option value="fluent">Studio Fokus</option>', false)
            ->assertSee('<option value="macos-minimal">Taman Literasi</option>', false)
            ->assertSee('<option value="bento">Perpustakaan Hangat</option>', false);
        $this->assertDatabaseHas('user_preferences', ['user_uuid' => $user->uuid, 'dashboard_theme' => 'bento', 'theme_mode' => 'dark', 'primary_color' => '#123456']);
        $this->assertDatabaseHas('user_preferences', ['user_uuid' => $other->uuid, 'dashboard_theme' => 'fluent']);
        $this->patchJson('/profile/tampilan', ['dashboard_theme' => 'unknown'])->assertUnprocessable()->assertJsonValidationErrors('dashboard_theme');
    }

    public static function dashboardThemes(): array
    {
        return array_map(fn ($theme) => [$theme], ['windows11', 'macos', 'fluent', 'macos-minimal', 'bento']);
    }

    public function test_unknown_dashboard_theme_is_rejected(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $user = User::create(['username' => 'invalid_theme', 'password' => Hash::make('password'), 'access' => 'superadmin']);
        $this->actingAs($user)->putJson(route('profile.preference.update'), ['dashboard_theme' => 'unknown'])
            ->assertUnprocessable()->assertJsonValidationErrors('dashboard_theme');
    }
}
