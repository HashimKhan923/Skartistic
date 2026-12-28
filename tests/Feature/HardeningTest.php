<?php

use App\Models\{Page, Setting};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('every page carries the protection headers', function () {
    foreach (['/', '/contact', '/admin/login'] as $u) {
        $r = $this->get('https://localhost'.$u)->assertOk();
        expect($r->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')->and($r->headers->get('X-Content-Type-Options'))->toBe('nosniff')->and($r->headers->get('Strict-Transport-Security'))->toContain('max-age');
    }
    expect($this->actingAs(boss())->get('/admin/dashboard')->headers->get('Cache-Control'))->toContain('no-store');
    expect($this->get('http://localhost/')->headers->has('Strict-Transport-Security'))->toBeFalse();
});

test('the general settings form changes only its own settings', function () {
    $this->actingAs(boss())->post('/admin/settings', ['site_name' => 'New name', 'approval_rules' => '{}', 'assistant_budget' => '900', 'push_keys' => 'x', 'site_logo' => '../.env', 'site_tagline' => ['a']])->assertRedirect();
    expect(Setting::get('site_name'))->toBe('New name')->and(Setting::get('approval_rules'))->toBeNull()->and(Setting::get('assistant_budget'))->toBeNull()->and(Setting::get('push_keys'))->toBeNull()->and(Setting::get('site_logo'))->not->toBe('../.env');
});

test('drawings with hidden scripts are refused everywhere', function (string $bad) {
    Storage::fake('public');
    $svg = fn () => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg" '.$bad.'</svg>');
    $this->actingAs(boss())->postJson('/admin/media/upload', ['files' => [$svg()]])->assertStatus(422);
    $this->postJson('/admin/settings', ['site_logo' => $svg()])->assertStatus(422);
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with(['onload="alert(1)">', '><script>alert(1)</script>', '><a href="javascript:alert(1)">x</a>', '><a href="&#106;avascript:alert(1)">x</a>', '/onload=alert(1)>']);

test('a plain drawing is accepted', function () {
    Storage::fake('public');
    $this->actingAs(boss())->postJson('/admin/media/upload', ['files' => [UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><path d="M1 1h7"/></svg>')]])->assertSuccessful();
});

test('the footer line cannot carry code', function () {
    Setting::set('footer_copyright', '&copy; 2026 Us <script>alert(1)</script>');
    $this->get('/')->assertOk()->assertSee('© 2026 Us', false)->assertDontSee('<script>alert(1)', false);
});

test('the View button of a page opens the page on the website', function () {
    Page::create(['title' => 'Shipping', 'slug' => 'shipping-info', 'content' => 'x', 'is_published' => true]);
    Page::create(['title' => 'Hidden', 'slug' => 'hidden-info', 'content' => 'x', 'is_published' => false]);
    $this->actingAs(boss())->get('/admin/pages')->assertOk()->assertSee(url('shipping-info'))->assertDontSee(url('hidden-info'));
    $this->get('/shipping-info')->assertOk();
});

test('the homepage has one main heading', function () {
    expect(substr_count($this->get('/')->getContent(), '<h1'))->toBe(1);
});
