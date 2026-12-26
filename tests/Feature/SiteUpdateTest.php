<?php

use App\Models\Career;
use App\Models\Document;
use App\Models\User;
use App\Support\Article;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => Illuminate\Support\Facades\Http::fake());

function documentPayload(array $over = []): array
{
    return array_replace([
        'number' => 'INV-TEST-1', 'client_name' => 'Acme', 'status' => 'draft', 'issue_date' => '2026-01-01', 'due_date' => '2026-01-15', 'currency' => 'PKR',
        'data' => ['items' => [['name' => 'Website', 'qty' => 2, 'price' => 100], ['name' => '', 'details' => '', 'qty' => 1, 'price' => '']]],
    ], $over);
}

it('opens every public page', function (string $path) {
    $this->get($path)->assertOk();
})->with(['/', '/about-us', '/services', '/pricing', '/portfolio', '/portfolio/gallery', '/meet-the-team', '/blog', '/careers', '/contact', '/free-audit']);

it('keeps documents behind the login', function () {
    $this->get('/admin/documents/invoice')->assertRedirect();
});

it('saves a document without its empty rows and copies it as a new draft', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $this->post('/admin/documents/invoice', documentPayload(['status' => 'pending']))->assertSessionHasNoErrors();
    $first = Document::firstOrFail();
    expect($first->data['items'])->toHaveCount(1);

    $this->post("/admin/documents/invoice/{$first->id}/duplicate")->assertRedirect();
    $copy = Document::latest('id')->first();
    expect($copy->id)->not->toBe($first->id)
        ->and($copy->number)->not->toBe($first->number)
        ->and($copy->status)->toBe('draft');
});

it('refuses a document number that is already used', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $this->post('/admin/documents/invoice', documentPayload());
    $this->post('/admin/documents/invoice', documentPayload())->assertSessionHasErrors('number');
});

it('offers no way to apply for a closed job', function () {
    $job = ['department' => 'Design', 'location' => 'Remote', 'type' => 'Full-time', 'summary' => 'Short', 'description' => 'Work', 'is_published' => true];
    $open = Career::create($job + ['title' => 'Open Role', 'apply_url' => 'https://apply.test/open']);
    $closed = Career::create($job + ['title' => 'Closed Role', 'status' => 'closed', 'apply_url' => 'https://apply.test/closed']);

    $this->get('/careers')->assertOk()->assertSee('Closed Role')
        ->assertSee('apply.test/open')->assertDontSee('apply.test/closed');
    $this->get('/contact?role='.$open->id)->assertSee('Open Role');
});

it('turns plain text posts into headings, lists and paragraphs', function () {
    $html = Article::render("Intro text for the reader.\n\n1. First Point\n\nMore words here.\n\n- one\n- two")['html'];
    expect($html)->toContain('<h2')->toContain('<li>one</li>')->toContain('<p>');
});
