<?php

use App\Mail\NewContactMail;
use App\Models\{AuditLead, Backup, Client, Contact, Integration, Setting};
use App\Support\{CloudStore, Health, Integrations, Notices, Offsite, Spam};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB, Http, Mail, Schema};

uses(RefreshDatabase::class);

function message(string $text, array $over = []): Contact
{
    return new Contact($over + ['name' => 'Visitor', 'email' => uniqid().'@x.test', 'message' => $text]);
}

/** What the visitor's form sends. */
function send(string $text, array $over = []): array
{
    return $over + byHand() + ['name' => 'Visitor', 'email' => 'v@x.test', 'message' => $text];
}

function cloud(array $over = []): Integration
{
    $i = Integration::for('offsite');
    $i->forceFill(['active' => true, 'config' => $over + ['endpoint' => 'https://store.example.com', 'region' => 'auto', 'bucket' => 'copies', 'folder' => 'studio', 'days' => 60, 'key' => 'KEYID12345678', 'secret' => 'very-secret-value']])->save();

    return $i;
}

function copyOf(string $kind = 'database', array $over = []): Backup
{
    $file = uniqid($kind).'.zip';
    file_put_contents(test()->box.'/'.$file, 'content of '.$file);
    $b = Backup::create(['kind' => $kind, 'source' => 'manual', 'started_at' => now(), 'location' => 'server']);
    $b->forceFill($over + ['status' => 'success', 'verified' => true, 'file' => $file, 'size' => filesize(test()->box.'/'.$file), 'sha256' => hash_file('sha256', test()->box.'/'.$file), 'finished_at' => now()])->save();

    return $b;
}

/** A pretend storage that keeps what it gets. */
function storage(): ArrayObject
{
    $kept = new ArrayObject;
    Http::fake(['store.example.com/*' => function ($r) use ($kept) {
        $k = parse_url($r->url(), PHP_URL_PATH);
        if ($r->method() === 'PUT') {
            $kept[$k] = $r->body();
        } elseif ($r->method() === 'DELETE') {
            unset($kept[$k]);
        } elseif (! isset($kept[$k])) {
            return Http::response('', 404);
        }

        return Http::response($r->method() === 'GET' ? $kept[$k] : '', 200, $r->method() === 'HEAD' ? ['Content-Length' => strlen($kept[$k])] : []);
    }]);

    return $kept;
}

beforeEach(function () {
    $this->box = sys_get_temp_dir().'/sk-int-'.uniqid();
    mkdir($this->box);
    config(['ops.backup_path' => $this->box]);
});

afterEach(fn () => Illuminate\Support\Facades\File::deleteDirectory($this->box));

/* ── The filter ── */

it('recognises advertising', function (string $text) {
    expect(Spam::sort($m = message($text)))->toBeTrue()->and($m->spam_why)->not->toBeEmpty();
})->with([
    'qwrtzpsdfghkl', 'METRUIP4471920MAWERTY',
    'Hello http://localhost/contact, your pages could look better.',
    'Look at <a href="https://a.example">this</a>',
    'Best offers at big-win.xyz, unsubscribe any time',
    'Здравствуйте, предлагаем ремонт и обслуживание для вашей компании',
    'Quality backlink packages, and guest post offers for every budget',
    'I wanted to reach out and let you know about our new dog harness, now 40% off.',
    'My escort pictures are here: https://tinyurl.com/abc',
]);

it('lets customers through', function (string $text) {
    [$points, $why] = Spam::weigh(message($text));
    expect($points)->toBeLessThan(5, implode('; ', $why));
})->with([
    'Hi', 'Price?', 'Website', 'Assalamualaikum', 'I need a website for my shop.',
    'Assalam o Alaikum, mujhe apni dukan ke liye website banwani hai. Kitna kharcha aayega?',
    'السلام علیکم، مجھے اپنے کاروبار کے لیے ویب سائٹ چاہیے۔ قیمت بتا دیں۔',
    'مرحبا، أحتاج إلى موقع إلكتروني لشركتي',
    'We want SEO for our shop www.example-shop.pk. Which keywords would you choose and how long until we rank higher?',
    'Please check https://my-store.example and https://other.example, we like both designs.',
    'Our old agency bought backlinks and we lost our place on Google. Can you help? www.my-store.example',
    'We need free shipping and 10% off coupons in our WooCommerce shop. What does it cost?',
    'Please add an unsubscribe link to our newsletter.',
    'Bonjour, je cherche une agence pour créer mon site web.',
]);

it('looks at how the form was filled in, without blaming one sign alone', function () {
    $try = fn (array $form) => Spam::weigh(message('I need a website for my shop.'), Illuminate\Http\Request::create('/contact', 'POST', $form))[0];
    expect($try(byHand()))->toBe(0)
        ->and($try(byHand(1)))->toBe(4)
        ->and($try(['form_hand' => ''] + byHand()))->toBe(2)
        ->and($try(['form_hand' => ''] + byHand(1)))->toBe(6)
        ->and($try([]))->toBe(5)
        ->and($try(['company_site' => 'x'] + byHand()))->toBe(5);
});

it('keeps spam quietly and announces real messages', function () {
    Mail::fake();
    Setting::set('site_email', 'office@studio.test');
    $boss = boss();
    $before = DB::table('audit_logs')->count() + DB::table('activities')->count();
    $this->post('/contact', send('qwrtzpsdfghkl'))->assertSessionHas('success');
    $m = Contact::sole();
    expect($m->is_spam)->toBeTrue()->and(DB::table('audit_logs')->count() + DB::table('activities')->count())->toBe($before);
    Mail::assertNothingSent();
    Notices::sync($boss);
    expect(DB::table('notices')->where('type', 'like', '%message%')->count())->toBe(0);
    $this->actingAs($boss)->get('/admin/contacts')->assertOk()->assertDontSee('qwrtzpsdfghkl');
    $this->get('/admin/contacts?show=spam')->assertOk()->assertSee('qwrtzpsdfghkl')->assertSee('Random letters');
    $this->get("/admin/contacts/$m->id")->assertOk()->assertSee('Random letters');
    auth()->logout();

    $this->post('/contact', send('I need a website for my shop.', ['email' => 'real@x.test']))->assertSessionHas('success');
    expect(Contact::genuine()->sole()->email)->toBe('real@x.test');
    Mail::assertSent(NewContactMail::class, 1);
});

it('keeps the same spam once a day and never drops a real message', function () {
    foreach (range(1, 3) as $i) {
        $this->post('/contact', send('qwrtzpsdfghkl', ['email' => "a$i@x.test"]));
        $this->post('/contact', send('I need a website for my shop.', ['email' => "b$i@x.test"]));
    }
    expect(Contact::spam()->count())->toBe(1)->and(Contact::genuine()->count())->toBe(3);
    $this->travel(25)->hours();
    $this->post('/contact', send('qwrtzpsdfghkl'));
    expect(Contact::spam()->count())->toBe(2);
});

it('puts robots on the audit form aside too', function () {
    $this->post('/free-audit', ['name' => 'Bot', 'email' => 'b@x.test', 'website_url' => 'https://a.test', 'goals' => 'qwrtzpsdfghkl']);
    $this->post('/free-audit', byHand() + ['name' => 'Sara', 'email' => 's@x.test', 'website_url' => 'https://b.test']);
    expect(AuditLead::spam()->sole()->name)->toBe('Bot')->and(AuditLead::genuine()->sole()->name)->toBe('Sara');
    $this->actingAs(boss())->get('/admin/audit-leads?show=spam')->assertOk()->assertSee('Bot')->assertDontSee('Sara');
});

it('learns from what a person decides', function () {
    $this->actingAs(boss());
    $wrong = message('qwrtzpsdfghkl', ['email' => 'friend@x.test']);
    $bad = message('We sell nice bags.', ['email' => 'bags@x.test']);
    foreach ([$wrong, $bad] as $m) {
        Spam::sort($m);
        $m->save();
    }
    expect([$wrong->is_spam, $bad->is_spam])->toBe([true, false]);
    $this->put('/admin/contacts/move', ['do' => 'ok', 'ids' => [$wrong->id]])->assertSessionHas('success');
    $this->put('/admin/contacts/move', ['do' => 'spam', 'ids' => [$bad->id]])->assertSessionHas('success');
    expect(Spam::sort(message('Backlink and guest post', ['email' => 'friend@x.test'])))->toBeFalse()
        ->and(Spam::sort(message('Hello again', ['email' => 'bags@x.test'])))->toBeTrue();
    Client::create(['name' => 'Known', 'email' => 'known@x.test', 'status' => 'active']);
    expect(Spam::sort(message('Backlink and guest post', ['email' => 'known@x.test'])))->toBeFalse();
});

it('sorts old messages on request, deletes nothing and leaves decided ones alone', function () {
    $this->actingAs(boss());
    message('qwrtzpsdfghkl')->save();
    message('I need a website for my shop.')->save();
    $kept = message('zxcvbnmasdfgh');
    $kept->forceFill(['spam_checked_at' => now()])->save();
    $this->post('/admin/contacts/sift')->assertSessionHas('success');
    expect(Contact::count())->toBe(3)->and(Contact::spam()->count())->toBe(1)->and($kept->fresh()->is_spam)->toBeFalse();
    $this->put('/admin/contacts/move', ['do' => 'empty'])->assertSessionHas('success');
    expect(Contact::count())->toBe(2);
});

it('lets only those delete who may', function () {
    message('qwrtzpsdfghkl')->forceFill(['is_spam' => true])->save();
    $id = Contact::sole()->id;
    $this->actingAs(member(['messages.view']));
    $this->get('/admin/contacts?show=spam')->assertOk();
    foreach (['empty', 'delete'] as $do) {
        $this->put('/admin/contacts/move', ['do' => $do, 'ids' => [$id]])->assertForbidden();
    }
    $this->put('/admin/contacts/move', ['do' => 'read', 'ids' => [$id]])->assertSessionHas('success');
    $this->actingAs(member(['tasks.view']))->put('/admin/contacts/move', ['do' => 'ok', 'ids' => [$id]])->assertForbidden();
    $this->post('/admin/contacts/sift')->assertForbidden();
    expect(Contact::sole()->is_spam)->toBeTrue();
});

/* ── Leads from other tools ── */

it('takes leads only at the secret address', function () {
    $this->postJson('/hooks/leads/'.str_repeat('a', 48), ['name' => 'A', 'email' => 'a@x.test'])->assertNotFound();
    $this->actingAs(boss())->put('/admin/integrations/leads')->assertSessionHas('address');
    $url = session('address');
    $this->get('/admin/integrations/leads')->assertOk()->assertSee($url);
    $this->get('/admin/integrations/leads')->assertOk()->assertDontSee(basename($url));
    auth()->logout();
    $this->postJson($url, ['name' => 'Ali'])->assertStatus(422);
    $lead = ['id' => 77, 'name' => 'Ali', 'phone' => '0300 1234567', 'source' => 'Landing page', 'message' => 'Please call me', 'is_spam' => 1];
    $this->postJson($url, $lead)->assertOk();
    $this->postJson($url, $lead)->assertOk()->assertJson(['repeated' => true]);
    $m = Contact::sole();
    expect($m->source)->toBe('Landing page')->and($m->is_spam)->toBeFalse();
    $this->postJson($url, ['name' => 'Bot', 'email' => 'b@x.test', 'message' => 'qwrtzpsdfghkl'])->assertOk();
    expect(Contact::spam()->count())->toBe(1);
    $this->actingAs(boss())->get("/admin/contacts/$m->id")->assertOk()->assertSee('Landing page');
    $this->get('/admin/integrations/leads')->assertSee('Received from Landing page')->assertSee('Refused');

    $this->put('/admin/integrations/leads');
    $new = session('address');
    $this->postJson($url, ['name' => 'Late', 'email' => 'l@x.test'])->assertNotFound();
    $this->postJson($new, ['name' => 'New', 'email' => 'n@x.test'])->assertOk();
    $this->delete('/admin/integrations/leads')->assertSessionHas('success');
    $this->postJson($new, ['name' => 'Off', 'email' => 'o@x.test'])->assertNotFound();
    expect(Contact::whereIn('name', ['Late', 'Off'])->count())->toBe(0);
});

/* ── Cloud storage ── */

it('saves the storage only after it really worked, and never shows the keys', function () {
    $form = ['endpoint' => 'https://store.example.com', 'region' => 'auto', 'bucket' => 'copies', 'days' => 60, 'access' => 'KEYID12345678', 'hidden' => 'very-secret-value'];
    $kept = storage();
    $this->actingAs(boss())->put('/admin/integrations/offsite', $form)->assertSessionHas('success');
    expect($kept)->toHaveCount(0);
    Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_starts_with($r->url(), 'https://store.example.com/copies/') && str_contains($r->header('Authorization')[0], 'Credential=KEYID12345678/') && ! str_contains($r->header('Authorization')[0], 'very-secret'));
    $page = $this->get('/admin/integrations/offsite')->assertOk()->assertSee('ends in 5678')->getContent();
    expect($page)->not->toContain('KEYID1234')->not->toContain('very-secret-value');
    expect(DB::table('integrations')->where('key', 'offsite')->value('config'))->not->toContain('KEYID')
        ->and(json_encode([DB::table('audit_logs')->get(), DB::table('activities')->get()]))->not->toContain('very-secret-value')->not->toContain('KEYID1234');

    // Keys stay when left empty, but do not travel to another address
    $this->put('/admin/integrations/offsite', ['days' => 90, 'access' => '', 'hidden' => ''] + $form)->assertSessionHas('success');
    expect(Integration::for('offsite')->get('secret'))->toBe('very-secret-value');
    $this->put('/admin/integrations/offsite', ['endpoint' => 'https://thief.example.com', 'access' => '', 'hidden' => ''] + $form)->assertSessionHasErrors('access');
    $this->delete('/admin/integrations/offsite')->assertSessionHas('success');
    expect(Integration::for('offsite')->config)->toBeNull();
});

it('refuses unsafe addresses', function (string $url) {
    Http::fake();
    $this->actingAs(boss())->put('/admin/integrations/offsite', ['endpoint' => $url, 'region' => 'auto', 'bucket' => 'copies', 'days' => 60, 'access' => 'a', 'hidden' => 'b'])->assertSessionHasErrors('endpoint');
    Http::assertNothingSent();
})->with(['http://store.example.com', 'https://127.0.0.1', 'https://localhost', 'https://user@store.example.com', 'https://store.example.com:8443', 'https://store.example.com/bucket', 'https://x.internal']);

it('says plainly why the storage refused', function (int $status, string $code, string $say) {
    Http::fake(['*' => Http::response("<Error><Code>$code</Code></Error>", $status)]);
    $this->actingAs(boss())->put('/admin/integrations/offsite', ['endpoint' => 'https://store.example.com', 'region' => 'auto', 'bucket' => 'copies', 'days' => 60, 'access' => 'a', 'hidden' => 'b'])->assertSessionHas('error');
    expect(session('error'))->toContain($say)->and(Integration::for('offsite')->active)->toBeFalse();
})->with([[403, 'SignatureDoesNotMatch', 'does not accept'], [404, 'NoSuchBucket', 'no bucket'], [403, 'AccessDenied', 'may not'], [503, 'SlowDown', '503'], [301, 'PermanentRedirect', '301']]);

it('copies the newest checked backup of each kind', function () {
    $kept = storage();
    cloud();
    $old = copyOf();
    $new = copyOf();
    $docs = copyOf('documents');
    copyOf('media', ['verified' => false]);
    while (Offsite::run()) {
    }
    expect($old->fresh()->offsite_at)->toBeNull()->and($new->fresh()->offsite_at)->not->toBeNull()->and($docs->fresh()->offsite_at)->not->toBeNull()
        ->and($kept)->toHaveCount(2)->and($kept["/copies/studio/database/$new->file"])->toBe('content of '.$new->file);
    $this->actingAs(boss())->get('/admin/backups')->assertOk()->assertSee('In the cloud storage');
    $this->get("/admin/backups/$new->id")->assertOk()->assertSee('cloud');
});

it('notices failure, stops trying, tells the office, and recovers', function () {
    Http::fake(['*' => Http::sequence()->push('', 500)->push('', 500)->push('', 500)->push('', 500)->push('', 500)->whenEmpty(Http::response('', 500))]);
    cloud();
    $b = copyOf();
    foreach (range(1, 7) as $i) {
        try {
            Offsite::run();
        } catch (DomainException) {
        }
    }
    Http::assertSentCount(5);
    expect($b->fresh())->offsite_at->toBeNull()->offsite_tries->toBe(5)->and(DB::table('integration_logs')->count())->toBe(1);
    expect(collect(Integrations::checks())->firstWhere(0, 'Cloud storage for backups')[1])->toBeFalse();
    $this->actingAs($boss = boss());
    Notices::sync($boss);
    expect(DB::table('notices')->where('type', 'integration.failed')->whereNull('closed_at')->value('title'))->toContain('Cloud storage for backups is not working');
    $this->get('/admin/integrations')->assertOk()->assertSee('Not working');
    $this->get('/admin/automation/health')->assertOk()->assertSee('Cloud storage for backups');
    Integrations::note('offsite', true, 'Works again');
    Notices::sync($boss);
    expect(DB::table('notices')->where('type', 'integration.failed')->whereNull('closed_at')->count())->toBe(0);
});

it('clears old copies but keeps the newest of each kind', function () {
    $kept = storage();
    cloud(['days' => 10]);
    $a = copyOf();
    Offsite::run();
    $this->travel(1)->day();
    $b = copyOf();
    Offsite::run();
    $this->travel(30)->days();
    Offsite::run();
    expect($a->fresh()->offsite_key)->toBeNull()->and($b->fresh()->offsite_key)->not->toBeNull()->and($kept)->toHaveCount(1);
});

it('starts again when the bucket changes', function () {
    $kept = storage();
    cloud();
    $b = copyOf();
    Offsite::run();
    $this->actingAs(boss())->put('/admin/integrations/offsite', ['endpoint' => 'https://store.example.com', 'region' => 'auto', 'bucket' => 'second', 'folder' => '', 'days' => 60])->assertSessionHas('success');
    expect($b->fresh()->offsite_at)->toBeNull();
    $this->post('/admin/integrations/offsite/copy')->assertSessionHas('success');
    expect($kept)->toHaveKey("/second/database/$b->file");
});

/* ── Instagram, by hand, permissions ── */

it('keeps the Instagram token encrypted and forgets it on request', function () {
    Http::fake(['graph.instagram.com/me/media*' => Http::response(['data' => [['media_type' => 'IMAGE', 'media_url' => 'https://i.example/1.jpg', 'permalink' => 'https://instagram.com/p/1']]]), '*' => Http::response(['access_token' => 'fresh-token'])]);
    $this->actingAs(boss())->put('/admin/integrations/instagram', ['token' => 'first-token'])->assertSessionHas('success');
    expect(Integration::for('instagram')->get('token'))->toBe('fresh-token')->and(Setting::get('instagram_access_token'))->toBeNull();
    $this->get('/admin/integrations/instagram')->assertOk()->assertDontSee('fresh-token')->assertSee('Saved');
    $this->get('/admin/settings')->assertOk()->assertDontSee('fresh-token');
    $this->delete('/admin/integrations/instagram');
    expect(Integration::for('instagram')->get('token'))->toBeNull();
});

it('moves an old token over and back', function () {
    $m = require database_path('migrations/2027_01_05_000000_create_integration_tables.php');
    $m->down();
    expect(Schema::hasTable('integrations'))->toBeFalse()->and(Schema::hasColumn('contacts', 'is_spam'))->toBeFalse();
    Setting::set('instagram_access_token', 'old-token');
    $m->up();
    expect(Integration::for('instagram')->get('token'))->toBe('old-token')->and(DB::table('settings')->where('key', 'instagram_access_token')->exists())->toBeFalse();
    $m->down();
    expect(DB::table('settings')->where('key', 'instagram_access_token')->value('value'))->toBe('old-token');
    $m->up();
});

it('says honestly what is done by hand', function () {
    Client::create(['name' => 'Hassan', 'email' => 'h@x.test', 'phone' => '0300 1234567', 'status' => 'active']);
    $this->actingAs(boss());
    $this->get('/admin/integrations')->assertOk()->assertSee('By hand')->assertSee('Not connected');
    $this->get('/admin/integrations/whatsapp')->assertOk()->assertSee('923001234567');
    $this->get('/admin/integrations/payments')->assertOk()->assertSee('No payment company is connected');
    $this->get('/admin/integrations/hosting')->assertOk();
    $this->get('/admin/integrations/nothing')->assertNotFound();
    $this->post('/admin/integrations/payments/check')->assertNotFound();
});

it('asks for the right permission everywhere', function () {
    cloud();
    Http::fake();
    $all = [['get', ''], ['get', '/offsite'], ['put', '/offsite'], ['post', '/offsite/check'], ['post', '/offsite/copy'], ['delete', '/offsite']];
    foreach ($all as [$do, $path]) {
        $this->$do('/admin/integrations'.$path)->assertRedirect();
    }
    $this->actingAs(member(['tasks.view']));
    foreach ($all as [$do, $path]) {
        $this->$do('/admin/integrations'.$path)->assertForbidden();
    }
    $this->actingAs(member(['integrations.view']));
    $this->get('/admin/integrations')->assertOk();
    $this->get('/admin/integrations/offsite')->assertOk()->assertDontSee('name="hidden"', false)->assertDontSee('Disconnect');
    foreach (array_slice($all, 2) as [$do, $path]) {
        $this->$do('/admin/integrations'.$path)->assertForbidden();
    }
    Http::assertNothingSent();
    expect(Integration::for('offsite')->active)->toBeTrue();
});
