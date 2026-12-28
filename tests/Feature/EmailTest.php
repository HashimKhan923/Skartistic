<?php

use App\Models\{Approval, AuditLog, Client, Contract, Document, EmailAccount, EmailBlock, EmailCampaign, EmailClick, EmailContact, EmailGroup, EmailMessage, EmailTemplate, EmailWorkflow, Project, Renewal, Role, Setting, User};
use App\Support\{Bounces, Campaigns, ClientMail, EmailDesign, Mailroom};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Cache, DB, Http, Storage};
use Symfony\Component\Mailer\Exception\{TransportException, UnexpectedResponseException};

uses(RefreshDatabase::class);

/** A mail server that only writes down what it gets. $answer may throw what a real one would say. */
class PostOffice
{
    public array $got = [];

    public ?Closure $answer = null;

    public ?string $closed = null;

    public function start(): void
    {
        if ($this->closed) {
            throw new TransportException($this->closed);
        }
    }

    public function stop(): void {}

    public function send($mail, $envelope): void
    {
        $this->answer && ($this->answer)($envelope->getRecipients()[0]->getAddress());
        $this->got[] = $mail;
    }

    public function to(): array
    {
        return array_map(fn ($m) => $m->getTo()[0]->getAddress(), $this->got);
    }
}

beforeEach(function () {
    Http::fake();
    Storage::fake('local');
    Storage::fake('public');
    $this->post = new PostOffice;
    Mailroom::$transport = fn () => $this->post;
    Mailroom::$dns = fn () => [];
    Bounces::$mailbox = null;
    $this->travelTo(now()->setTime(11, 0));
});
afterEach(function () {
    Mailroom::$transport = Mailroom::$dns = Bounces::$mailbox = null;
});

function mailbox(array $over = []): EmailAccount
{
    $a = new EmailAccount($over + ['name' => 'SK Artistic', 'email' => 'hello@studio.test', 'provider' => 'other', 'host' => 'smtp.studio.test', 'port' => 465, 'username' => 'hello@studio.test', 'password' => 'mail-secret-1', 'hourly_limit' => 500, 'daily_limit' => 1000, 'active' => true]);
    $a->is_default = ! EmailAccount::exists();
    $a->save();

    return $a;
}

function person(string $email, string $status = 'subscribed', array $over = []): EmailContact
{
    return EmailContact::create($over + ['name' => 'Sara Ahmed', 'email' => $email, 'category' => 'client', 'status' => $status, 'consent' => $status === 'subscribed' ? 'Asked by email' : null]);
}

function campaign(array $audience = ['who' => 'all'], array $over = []): EmailCampaign
{
    return EmailCampaign::create($over + ['name' => 'January news', 'template_id' => EmailTemplate::where('category', 'marketing')->value('id') ?? EmailTemplate::value('id'), 'account_id' => EmailAccount::value('id') ?? mailbox()->id, 'subject' => 'Hello {{first_name|there}}', 'audience' => $audience]);
}

function sendNow(EmailCampaign $c): void
{
    Campaigns::launch($c, ['fingerprint' => $c->fresh()->fingerprint]);
    Mailroom::work();
}

function flow(string $key, string $mode = 'auto', array $over = []): EmailWorkflow
{
    mailbox();
    $w = EmailWorkflow::where('key', $key)->first();
    $w->update(['mode' => $mode] + $over);

    return $w;
}

/* ── Contacts and consent ── */

it('adds a contact without subscribing them, and asks for the reason when someone is subscribed', function () {
    $this->actingAs(boss());
    $form = ['name' => 'Ali', 'email' => 'ALI@Shop.test ', 'category' => 'lead', 'status' => 'none', 'tags' => 'Shopify, karachi'];
    $this->post('/admin/email/contacts', $form)->assertSessionHasNoErrors();
    $c = EmailContact::first();
    expect($c->email)->toBe('ali@shop.test')->and($c->status)->toBe('none')->and($c->tag_list)->toBe(['shopify', 'karachi']);
    $this->post('/admin/email/contacts', $form)->assertSessionHasErrors('email');
    $this->put("/admin/email/contacts/$c->id", ['status' => 'subscribed'] + $form)->assertSessionHasErrors('consent');
    $this->put("/admin/email/contacts/$c->id", ['status' => 'subscribed', 'consent' => 'Asked on 3 May'] + $form)->assertSessionHasNoErrors();
    expect($c->fresh()->status)->toBe('subscribed')->and($c->fresh()->consent_at)->not->toBeNull();
});

it('never brings people back in bulk', function () {
    $this->actingAs(boss());
    $new = person('new@x.test', 'none');
    $left = person('left@x.test', 'unsubscribed');
    EmailBlock::put('left@x.test', 'unsubscribed');
    $dead = person('dead@x.test', 'none');
    EmailBlock::put('dead@x.test', 'bounced');
    $this->post('/admin/email/contacts/bulk', ['do' => 'subscribe', 'everything' => 1, 'filter' => ''])->assertSessionHasErrors('consent');
    $this->post('/admin/email/contacts/bulk', ['do' => 'subscribe', 'everything' => 1, 'filter' => '', 'consent' => 'Trade fair list'])->assertSessionHasNoErrors();
    expect([$new->fresh()->status, $left->fresh()->status, $dead->fresh()->status])->toBe(['subscribed', 'unsubscribed', 'none']);
});

it('changes only the contacts that match the filter', function () {
    $this->actingAs(boss());
    $a = person('a@x.test', 'none', ['category' => 'lead']);
    $b = person('b@x.test', 'none');
    $g = EmailGroup::create(['name' => 'VIP']);
    $this->post('/admin/email/contacts/bulk', ['do' => 'tag', 'tag' => 'Hot', 'everything' => 1, 'filter' => 'category=lead']);
    $this->post('/admin/email/contacts/bulk', ['do' => 'group', 'group' => $g->id, 'ids' => [$b->id]]);
    expect($a->fresh()->tag_list)->toBe(['hot'])->and($b->fresh()->tag_list)->toBe([])->and($g->contacts()->pluck('email')->all())->toBe(['b@x.test']);
    $this->post('/admin/email/contacts/bulk', ['do' => 'unsubscribe', 'ids' => [$a->id]]);
    $this->post('/admin/email/contacts/bulk', ['do' => 'delete', 'ids' => [$a->id]]);
    expect(EmailContact::count())->toBe(1)->and(EmailBlock::where('email', 'a@x.test')->value('reason'))->toBe('unsubscribed');
});

it('imports a CSV file, with duplicates, bad addresses and known people', function () {
    $this->actingAs(boss());
    person('known@x.test', 'none', ['name' => null, 'company' => 'Old Co']);
    EmailBlock::put('left@x.test', 'unsubscribed');
    $csv = "Email;Name;Company;Phone\nnew@x.test;New One;New Co;0300\nNEW@x.test;Twice;;\nknown@x.test;Known Name;Other Co;\nleft@x.test;Left;;\nnot-an-email;Bad;;\n";
    $this->post('/admin/email/contacts/import', ['file' => UploadedFile::fake()->createWithContent('list.csv', $csv)])->assertRedirect('/admin/email/contacts/import');
    $this->get('/admin/email/contacts/import')->assertOk()->assertSee('list.csv')->assertSee('new@x.test');
    expect(EmailContact::count())->toBe(1);
    $finish = ['map' => ['email' => 0, 'name' => 1, 'company' => 2, 'phone' => 3], 'titles' => 1, 'category' => 'lead', 'known' => 'fill', 'agreed' => 1];
    $this->post('/admin/email/contacts/import/finish', $finish)->assertSessionHasErrors('consent');
    $this->post('/admin/email/contacts/import/finish', $finish + ['consent' => 'Fair in May'])->assertSessionHasNoErrors();
    expect(EmailContact::pluck('status', 'email')->all())->toEqual(['known@x.test' => 'none', 'new@x.test' => 'subscribed', 'left@x.test' => 'unsubscribed']);
    expect(EmailContact::where('email', 'known@x.test')->first())->name->toBe('Known Name')->company->toBe('Old Co');
});

it('reads an Excel file', function () {
    $this->actingAs(boss());
    $path = tempnam(sys_get_temp_dir(), 'x');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
    $zip->addFromString('xl/workbook.xml', "<workbook $ns xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets><sheet name=\"A\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="t" Target="worksheets/sheet1.xml"/></Relationships>');
    $zip->addFromString('xl/sharedStrings.xml', "<sst $ns><si><t>E-mail</t></si><si><t>Full name</t></si><si><r><t>Zoe </t></r><r><t>Khan</t></r></si></sst>");
    $zip->addFromString('xl/worksheets/sheet1.xml', "<worksheet $ns><sheetData><row r=\"1\"><c r=\"A1\" t=\"s\"><v>1</v></c><c r=\"C1\" t=\"s\"><v>0</v></c></row><row r=\"2\"><c r=\"A2\" t=\"s\"><v>2</v></c><c r=\"C2\" t=\"inlineStr\"><is><t>zoe@x.test</t></is></c></row></sheetData></worksheet>");
    $zip->close();
    $this->post('/admin/email/contacts/import', ['file' => new UploadedFile($path, 'people.xlsx', null, null, true)])->assertSessionHasNoErrors();
    $this->get('/admin/email/contacts/import')->assertOk()->assertSee('zoe@x.test')->assertSee('Zoe Khan');
});

it('exports without letting a cell run as a formula, and only for people who may export', function () {
    person('a@x.test', 'none', ['name' => '=HYPERLINK("http://evil")']);
    $this->actingAs(starter2('Marketing'))->get('/admin/email/contacts/export')->assertForbidden();
    $csv = $this->actingAs(boss())->get('/admin/email/contacts/export')->assertOk()->streamedContent();
    expect($csv)->toContain("'=HYPERLINK")->toContain('a@x.test');
});

it('brings in clients without subscribing them', function () {
    $c = Client::create(['name' => 'Hassan', 'email' => 'Hassan@Client.test', 'status' => 'active']);
    $this->actingAs(boss())->post('/admin/email/contacts/gather', ['from' => 'clients'])->assertSessionHasNoErrors();
    $this->post('/admin/email/contacts/gather', ['from' => 'clients']);
    expect(EmailContact::count())->toBe(1)->and(EmailContact::first())->status->toBe('none')->client_id->toBe($c->id);
});

/* ── Campaigns ── */

it('sends only to people who agreed, one email each, with an unsubscribe link', function () {
    mailbox();
    person('yes@x.test');
    person('no@x.test', 'none');
    person('left@x.test', 'unsubscribed');
    person('dead@x.test');
    EmailBlock::put('dead@x.test', 'bounced');
    $c = campaign();
    expect(Campaigns::count($c->audience))->toMatchArray(['go' => 1, 'chosen' => 4, 'none' => 1, 'unsubscribed' => 1, 'blocked' => 1]);
    sendNow($c);
    Mailroom::work();
    expect($this->post->to())->toBe(['yes@x.test'])->and($c->fresh()->status)->toBe('sent');
    $mail = $this->post->got[0];
    expect($mail->getSubject())->toBe('Hello Sara')->and($mail->getHeaders()->get('List-Unsubscribe')->getBodyAsString())->toContain('/e/u/')->and($mail->getHtmlBody())->toContain('/e/u/')->toContain('/e/o/')->and($mail->getTextBody())->toContain('/e/u/');
    expect(fn () => sendNow($c->fresh()))->toThrow(DomainException::class);
});

it('chooses by category, group, tag and single address, and leaves people out', function () {
    $g = EmailGroup::create(['name' => 'VIP']);
    person('cat@x.test', 'subscribed', ['category' => 'partner']);
    $g->contacts()->attach(person('group@x.test')->id);
    person('tag@x.test', 'subscribed', ['tags' => ',hot,']);
    person('one@x.test');
    person('other@x.test');
    $who = ['who' => 'pick', 'categories' => ['partner'], 'groups' => [$g->id], 'tags' => ['hot'], 'emails' => ['one@x.test', 'nobody@x.test']];
    expect(Campaigns::chosen($who)->pluck('email')->sort()->values()->all())->toBe(['cat@x.test', 'group@x.test', 'one@x.test', 'tag@x.test'])
        ->and(Campaigns::count($who)['unknown'])->toBe(['nobody@x.test'])
        ->and(Campaigns::count($who + ['not_groups' => [$g->id], 'not_emails' => ['cat@x.test']])['go'])->toBe(2)
        ->and(Campaigns::count(['who' => 'pick'])['go'])->toBe(0);
});

it('waits for approval, and asks again when the content changed', function () {
    mailbox();
    person('yes@x.test');
    $marketing = starter2('Marketing');
    $c = campaign([], ['audience' => ['who' => 'all'], 'created_by' => $marketing->id]);
    $this->actingAs($marketing)->post("/admin/email/campaigns/$c->id/launch", ['when' => 'now', 'sure' => 1])->assertSessionHasNoErrors();
    $a = Approval::firstOrFail();
    expect($c->fresh()->status)->toBe('draft')->and($a->status)->toBe('pending')->and($this->post->got)->toBe([]);
    $c->fresh()->update(['subject' => 'Something else']);
    $boss = boss();
    $this->actingAs($boss)->put("/admin/approvals/$a->id", ['decision' => 'approve']);
    $this->actingAs($boss)->post("/admin/approvals/$a->id", ['decision' => 'approve']);
    expect($c->fresh()->status)->toBe('draft')->and($this->post->got)->toBe([]);
});

it('starts a scheduled campaign at its time with the people of that moment', function () {
    mailbox();
    person('one@x.test');
    $c = campaign();
    $this->actingAs(boss())->post("/admin/email/campaigns/$c->id/launch", ['when' => 'later', 'at' => now()->addHours(3)->format('Y-m-d\TH:i'), 'sure' => 1])->assertSessionHasNoErrors();
    expect($c->fresh()->status)->toBe('scheduled');
    EmailContact::first()->update(['status' => 'unsubscribed']);
    person('two@x.test');
    Mailroom::work();
    expect($this->post->got)->toBe([]);
    $this->travel(4)->hours();
    Mailroom::work();
    expect($this->post->to())->toBe(['two@x.test']);
});

it('pauses, goes on and cancels', function () {
    mailbox(['hourly_limit' => 1]);
    foreach (['a', 'b', 'c'] as $n) {
        person("$n@x.test");
    }
    $c = campaign();
    sendNow($c);
    expect($this->post->got)->toHaveCount(1);
    Campaigns::change($c, 'pause');
    $this->travel(2)->hours();
    Mailroom::work();
    expect($this->post->got)->toHaveCount(1);
    Campaigns::change($c, 'resume');
    Mailroom::work();
    expect($this->post->got)->toHaveCount(2);
    Campaigns::change($c, 'cancel');
    $this->travel(2)->hours();
    Mailroom::work();
    expect($this->post->got)->toHaveCount(2)->and($c->fresh()->status)->toBe('cancelled');
});

it('keeps a tenth of the day free for client emails', function () {
    mailbox(['daily_limit' => 10]);
    foreach (range(1, 12) as $n) {
        person("p$n@x.test");
    }
    sendNow(campaign());
    expect($this->post->got)->toHaveCount(9);
    Mailroom::queue(['kind' => 'client', 'to_email' => 'client@x.test', 'title' => 'Invoice', 'html' => '<p>Hi</p>', 'event_key' => 'k1']);
    Mailroom::work();
    expect($this->post->to())->toHaveCount(10)->toContain('client@x.test');
});

/* ── What the mail server says ── */

it('tries again later when the server says so, and gives up on a refusal', function () {
    mailbox();
    person('busy@x.test');
    person('gone@x.test');
    person('fine@x.test');
    $this->post->answer = fn ($to) => match ($to) {
        'busy@x.test' => throw new UnexpectedResponseException('Expected response code "250" but got code "451", with message "451 4.3.0 try later".', 451),
        'gone@x.test' => throw new UnexpectedResponseException('Expected response code "250" but got code "550", with message "550 5.1.1 User unknown".', 550), default => null,
    };
    $c = campaign();
    sendNow($c);
    $m = fn ($to) => EmailMessage::where('to_email', $to)->first();
    expect($m('busy@x.test')->status)->toBe('queued')->and($m('gone@x.test')->status)->toBe('bounced')->and($m('fine@x.test')->status)->toBe('sent')
        ->and(EmailBlock::where('email', 'gone@x.test')->value('reason'))->toBe('bounced')->and($c->fresh()->status)->toBe('sending');
    $this->post->answer = null;
    $this->travel(1)->days();
    Mailroom::work();
    expect($m('busy@x.test')->status)->toBe('sent')->and($c->fresh()->status)->toBe('sent')->and($this->post->to())->toBe(['fine@x.test', 'busy@x.test']);
});

it('does not repeat an email when the connection broke in the middle', function () {
    mailbox();
    $m = Mailroom::queue(['kind' => 'client', 'to_email' => 'a@x.test', 'title' => 'T', 'html' => '<p>x</p>', 'event_key' => 'k']);
    $this->post->answer = fn () => throw new TransportException('Connection timed out');
    Mailroom::work();
    $this->post->answer = null;
    $this->travel(1)->days();
    Mailroom::work();
    expect($m->fresh()->status)->toBe('failed')->and($this->post->got)->toBe([]);
});

it('keeps emails waiting while the mailbox cannot sign in', function () {
    $a = mailbox();
    $m = Mailroom::queue(['kind' => 'client', 'to_email' => 'a@x.test', 'title' => 'T', 'html' => '<p>x</p>', 'event_key' => 'k']);
    $this->post->closed = 'Authentication failed';
    Mailroom::work();
    expect($m->fresh()->status)->toBe('queued')->and($a->fresh()->badge[0])->toBe('Not working');
    $this->post->closed = null;
    $this->travel(11)->minutes();
    Mailroom::work();
    expect($m->fresh()->status)->toBe('sent')->and($a->fresh()->badge[0])->toBe('Connected');
});

it('finds a returned email through its secret number only', function () {
    mailbox();
    person('gone@x.test');
    sendNow(campaign());
    $m = EmailMessage::first();
    $notice = fn ($token, $action = 'failed') => "Content-Type: multipart/report\r\n\r\nFinal-Recipient: rfc822; gone@x.test\r\nAction: $action\r\nStatus: 5.1.1\r\nDiagnostic-Code: smtp; 550 No such user\r\n\r\nMessage-ID: <sk.$token@studio.test>\r\n";
    expect(Bounces::note($notice(str_repeat('a', 40))))->toBeFalse()->and(Bounces::note($notice($m->token, 'delayed')))->toBeFalse()->and($m->fresh()->status)->toBe('sent');
    expect(Bounces::note($notice($m->token)))->toBeTrue()->and($m->fresh()->status)->toBe('bounced')->and(EmailBlock::where('email', 'gone@x.test')->exists())->toBeTrue();
});

/* ── Links in the emails ── */

it('unsubscribes with the button, not when a link is only opened', function () {
    mailbox();
    person('a@x.test');
    sendNow(campaign());
    $m = EmailMessage::first();
    $this->get("/e/u/$m->token")->assertOk()->assertSee('Unsubscribe');
    expect(EmailContact::first()->status)->toBe('subscribed');
    $this->post("/e/u/$m->token")->assertRedirect();
    expect(EmailContact::first()->status)->toBe('unsubscribed')->and(EmailBlock::first()->reason)->toBe('unsubscribed')->and(Campaigns::count(['who' => 'all'])['go'])->toBe(0);
    $this->post('/e/u/'.str_repeat('b', 40))->assertNotFound();
    EmailContact::first()->delete();
    expect(fn () => EmailContact::create(['email' => 'a@x.test', 'category' => 'other', 'status' => 'subscribed']))->not->toThrow(Throwable::class);
    expect(EmailContact::reachable()->count())->toBe(0);
});

it('counts opens and clicks, and cannot be used to send people elsewhere', function () {
    mailbox();
    person('a@x.test');
    sendNow(campaign());
    $m = EmailMessage::first();
    $this->get("/e/o/$m->token")->assertOk()->assertHeader('Content-Type', 'image/gif');
    expect($m->fresh()->opened_at)->not->toBeNull();
    $this->get("/e/c/$m->token?".http_build_query(['u' => 'https://evil.test', 's' => str_repeat('0', 24)]))->assertNotFound();
    $this->get(Mailroom::clickUrl($m->token, 'https://skartistic.test/x?a=1&b=2'))->assertRedirect('https://skartistic.test/x?a=1&b=2');
    expect(EmailClick::count())->toBe(1)->and(Campaigns::results(EmailCampaign::first()))->toMatchArray(['accepted' => 1, 'opened' => 1, 'clicked' => 1]);
    $this->get("/e/v/$m->token")->assertOk()->assertDontSee('/e/o/', false);
});

/* ── Designs ── */

it('draws every kind of block safely', function () {
    $all = [];
    foreach (config('email.blocks') as $type => [, , $fields]) {
        $all[] = ['id' => substr(md5($type), 0, 8), 'type' => $type] + array_map(fn ($f) => $f[2], $fields);
    }
    $all[] = ['type' => 'heading', 'text' => '<script>alert(1)</script>'];
    $all[] = ['type' => 'button', 'text' => 'Go', 'label' => 'Go', 'url' => 'javascript:alert(1)'];
    $all[] = ['type' => 'html', 'html' => '<p onclick="x()">Own</p><script>bad()</script><a href="javascript:bad()">x</a>', 'code' => '<p onclick="x()">Own</p><script>bad()</script>'];
    $all[] = ['type' => 'nonsense'];
    $html = EmailDesign::html(['style' => ['width' => 99999], 'sections' => [['layout' => '1-1', 'columns' => [$all, []]]]], 'Short text');
    expect($html)->not->toMatch('~<script|javascript:|onclick~i')->toContain('&lt;script&gt;')->toContain('{{unsubscribe}}')->toContain('Short text');
    expect(EmailDesign::ownHtml('<html><body><p>Hi</p><img src=x onerror=alert(1)></body></html>', 'Short text'))->not->toContain('onerror')->toContain('{{unsubscribe}}')->toContain('Short text');
});

it('fills fields with the words of a person, never with their code', function () {
    expect(EmailDesign::fill('Hi {{first_name|there}} {{company}}', ['first_name' => '', 'company' => '<b>x</b>']))->toBe('Hi there &lt;b&gt;x&lt;/b&gt;');
});

it('saves a template, and warns when someone else saved it first', function () {
    $this->actingAs(boss())->get('/admin/email/templates/create')->assertOk();
    $data = ['name' => 'Offer', 'category' => array_key_first(config('email.template_categories')), 'mode' => 'blocks', 'subject' => 'Hi', 'design' => json_encode(EmailDesign::starter(['head' => 'Hello', 'text' => 'Text']))];
    $id = $this->postJson('/admin/email/templates', $data)->assertOk()->json('url');
    $t = EmailTemplate::where('name', 'Offer')->first();
    expect($id)->toEndWith("/$t->id/edit");
    $this->putJson("/admin/email/templates/$t->id", ['version' => 1, 'name' => 'Offer 2'] + $data)->assertOk()->assertJson(['version' => 2]);
    $this->putJson("/admin/email/templates/$t->id", ['version' => 1, 'name' => 'Offer 3'] + $data)->assertStatus(422);
    $this->get("/admin/email/templates/$t->id/edit")->assertOk()->assertSee('Offer 2');
    $this->post("/admin/email/templates/$t->id/duplicate");
    $this->delete("/admin/email/templates/$t->id");
    expect(EmailTemplate::where('name', 'Offer 2')->exists())->toBeFalse()->and(EmailTemplate::where('name', 'Offer 2 (copy)')->exists())->toBeTrue();
    $used = EmailWorkflow::whereNotNull('template_id')->first();
    $this->delete("/admin/email/templates/$used->template_id");
    expect(EmailTemplate::find($used->template_id))->not->toBeNull();
});

it('does not start a campaign with a button that leads nowhere', function () {
    mailbox();
    person('a@x.test');
    $t = EmailTemplate::create(['name' => 'T', 'category' => 'offer', 'mode' => 'blocks', 'subject' => 'S', 'design' => EmailDesign::clean(['sections' => [['layout' => '1', 'columns' => [[['type' => 'button', 'label' => 'Order now', 'url' => 'https://']]]]]])]);
    $c = campaign(['who' => 'all'], ['template_id' => $t->id]);
    expect(Campaigns::missing($c))->toHaveCount(1)->and(Campaigns::missing($c)[0])->toContain('Order now');
});

/* ── Automatic emails ── */

it('sends nothing by itself until it is switched on', function () {
    mailbox();
    $doc = invoiceFor();
    $doc->update(['status' => 'sent']);
    expect(EmailMessage::count())->toBe(0)->and(EmailWorkflow::where('mode', '!=', 'off')->count())->toBe(0);
});

it('welcomes a new client once, after the pause, or waits for a check', function () {
    flow('onboarding');
    $c = Client::create(['name' => 'Hassan Ali', 'email' => 'h@client.test', 'status' => 'active']);
    Mailroom::work();
    expect($this->post->got)->toBe([]);
    $c->update(['email' => 'right@client.test']);
    $this->travel(11)->minutes();
    Mailroom::work();
    Mailroom::work();
    expect($this->post->to())->toBe(['right@client.test'])->and($this->post->got[0]->getHtmlBody())->not->toContain('/e/o/')->not->toContain('/e/u/')->not->toContain('{{');
    EmailWorkflow::where('key', 'onboarding')->first()->update(['mode' => 'check']);
    Client::create(['name' => 'Two', 'email' => 'two@client.test', 'status' => 'active']);
    $this->travel(1)->hours();
    Mailroom::work();
    $m = EmailMessage::where('status', 'review')->firstOrFail();
    expect($this->post->got)->toHaveCount(1);
    $this->actingAs(boss())->put("/admin/client-mail/$m->id", ['to' => 'send'])->assertRedirect();
    Mailroom::work();
    expect($this->post->to())->toBe(['right@client.test', 'two@client.test']);
});

it('sends an invoice with its amounts, but not when it was paid or went back to draft in the meantime', function () {
    flow('invoice');
    $client = Client::create(['name' => 'Hassan', 'email' => 'h@client.test', 'status' => 'active']);
    $a = invoiceFor(null, ['client_id' => $client->id, 'status' => 'draft', 'issue_date' => today()]);
    expect(EmailMessage::count())->toBe(0);
    $a->update(['status' => 'sent']);
    $b = invoiceFor(null, ['client_id' => $client->id, 'status' => 'draft', 'issue_date' => today()]);
    $b->update(['status' => 'sent']);
    $b->update(['status' => 'draft']);
    $this->travel(11)->minutes();
    Mailroom::work();
    expect($this->post->got)->toHaveCount(1)->and($this->post->got[0]->getHtmlBody())->toContain($a->number)->toContain(number_format($a->fresh()->total, 2))
        ->and(EmailMessage::where('subject_id', $b->id)->value('status'))->toBe('skipped');
});

it('reminds of a renewal once per step, and stops when it was renewed', function () {
    flow('renewal', 'auto', ['days' => [30, 7]]);
    $client = Client::create(['name' => 'Hassan', 'email' => 'h@client.test', 'status' => 'active']);
    $r = Renewal::create(['name' => 'shop.test', 'kind' => array_key_first(config('desk.renewal_kinds', ['domain' => 1])), 'client_id' => $client->id, 'expires_on' => today()->addDays(20), 'status' => 'active', 'currency' => 'PKR']);
    ClientMail::reminders();
    ClientMail::reminders();
    expect(EmailMessage::count())->toBe(1);
    $r->update(['expires_on' => today()->addYear()]);
    $this->travel(11)->minutes();
    Mailroom::work();
    expect($this->post->got)->toBe([])->and(EmailMessage::first()->status)->toBe('skipped');
});

it('tells the office about a website message and answers go to the writer', function () {
    Setting::set('site_email', 'office@studio.test');
    flow('enquiry');
    $this->post('/contact', byHand() + ['name' => 'Visitor', 'email' => 'v@x.test', 'phone' => '0300', 'subject' => 'Website', 'message' => 'I need <b>a shop</b> for my business, please.'])->assertSessionHasNoErrors();
    Mailroom::work();
    expect($this->post->to())->toBe(['office@studio.test'])->and($this->post->got[0]->getReplyTo()[0]->getAddress())->toBe('v@x.test')->and($this->post->got[0]->getHtmlBody())->toContain('&lt;b&gt;a shop');
});

/* ── Personal messages ── */

it('writes to a client with a file, once', function () {
    mailbox();
    $client = Client::create(['name' => 'Hassan Ali', 'email' => 'h@client.test', 'status' => 'active']);
    $this->actingAs(boss())->get("/admin/client-mail/create?client=$client->id")->assertOk()->assertSee('h@client.test');
    $form = ['client' => $client->id, 'to' => 'h@client.test', 'subject' => 'Hi {{first_name}}', 'message' => "Hello **you**\n\n- one\n- two <script>x</script>", 'nonce' => str_repeat('n', 24), 'files' => [UploadedFile::fake()->create('plan.pdf', 20, 'application/pdf')]];
    $this->postJson('/admin/client-mail/preview', array_diff_key($form, ['files' => 1]))->assertOk()->assertJson(['subject' => 'Hi Hassan']);
    $this->post('/admin/client-mail', $form)->assertSessionHasNoErrors();
    $this->post('/admin/client-mail', $form);
    Mailroom::work();
    expect($this->post->got)->toHaveCount(1)->and($this->post->got[0]->getAttachments())->toHaveCount(1)->and($this->post->got[0]->getHtmlBody())->toContain('<strong>you</strong>')->not->toContain('<script');
    $m = EmailMessage::first();
    $this->get("/admin/client-mail/$m->id")->assertOk()->assertSee('plan.pdf');
    $this->get("/admin/client-mail/$m->id/files/0")->assertOk();
    $this->post('/admin/client-mail', ['nonce' => str_repeat('z', 24), 'files' => [UploadedFile::fake()->create('virus.exe', 2)]] + $form)->assertSessionHasErrors();
});

it('emails an invoice with the PDF from the editor', function () {
    mailbox();
    $doc = invoiceFor(null, ['client_id' => Client::create(['name' => 'Hassan', 'email' => 'h@client.test', 'status' => 'active'])->id]);
    $this->actingAs(boss());
    $url = $this->post('/admin/client-mail/attach', ['document' => $doc->id, 'name' => 'Invoice '.$doc->number, 'pdf' => UploadedFile::fake()->createWithContent('d.pdf', "%PDF-1.4\n%%EOF")], ['Accept' => 'application/json'])->assertOk()->json('url');
    $this->get($url)->assertOk()->assertSee('is attached');
    parse_str(parse_url($url, PHP_URL_QUERY), $q);
    $this->post('/admin/client-mail', ['document' => $doc->id, 'file' => $q['file'], 'to' => 'h@client.test', 'subject' => 'Invoice', 'message' => 'Hello', 'nonce' => str_repeat('n', 24)])->assertSessionHasNoErrors();
    Mailroom::work();
    expect($this->post->got[0]->getAttachments()[0]->getFilename())->toContain($doc->number)->and($this->post->got[0]->getHtmlBody())->toContain($doc->number);
});

/* ── Mailboxes ── */

it('keeps the mailbox password secret and asks for it again when the server changes', function () {
    $this->actingAs(boss());
    $form = ['name' => 'SK', 'email' => 'info@studio.test', 'provider' => 'other', 'host' => 'smtp.studio.test', 'port' => 465, 'hourly_limit' => 5, 'daily_limit' => 9, 'active' => 1];
    $this->post('/admin/email/mailboxes', $form)->assertSessionHasErrors('password');
    $this->post('/admin/email/mailboxes', $form + ['password' => 'Very-Secret-9'])->assertSessionHasNoErrors();
    $a = EmailAccount::first();
    expect(DB::table('email_accounts')->value('password'))->not->toContain('Very-Secret-9')->and($a->password)->toBe('Very-Secret-9')->and(json_encode($a))->not->toContain('Very-Secret-9')
        ->and(AuditLog::all()->toJson())->not->toContain('Very-Secret-9');
    $this->get("/admin/email/mailboxes/$a->id/edit")->assertOk()->assertDontSee('Very-Secret-9');
    $this->put("/admin/email/mailboxes/$a->id", ['host' => 'smtp.evil.test'] + $form)->assertSessionHasErrors('password');
    $this->put("/admin/email/mailboxes/$a->id", ['daily_limit' => 20] + $form)->assertSessionHasNoErrors();
    expect($a->fresh())->password->toBe('Very-Secret-9')->daily_limit->toBe(20);
    $this->get('/admin/email/mailboxes')->assertOk()->assertSee('Not found');
});

/* ── Who may do what ── */

function starter2(string $role): User
{
    $user = User::factory()->create();
    $user->forceFill(['role_id' => Role::where('name', $role)->value('id'), 'role' => 'staff'])->save();

    return $user->fresh();
}

it('shows each role only its part, also at direct addresses', function () {
    $box = mailbox();
    $c = campaign();
    $marketing = starter2('Marketing');
    $this->actingAs($marketing);
    foreach (['contacts', 'templates', 'campaigns', "campaigns/$c->id", 'campaigns/create', 'contacts/create', 'templates/create'] as $p) {
        $this->get("/admin/email/$p")->assertOk();
    }
    foreach (['mailboxes', "mailboxes/$box->id/edit", 'mailboxes/create'] as $p) {
        $this->get("/admin/email/$p")->assertForbidden();
    }
    $this->get('/admin/client-mail')->assertForbidden();
    $this->delete("/admin/email/campaigns/$c->id")->assertForbidden();
    $this->post('/admin/email/contacts/gather', ['from' => 'clients'])->assertForbidden();
    $this->post('/admin/email/contacts/bulk', ['do' => 'delete', 'ids' => [person('a@x.test')->id]])->assertForbidden();
    foreach (['UI/UX Designer', 'Developer'] as $role) {
        $user = Role::where('name', $role)->exists() ? starter2($role) : member([]);
        $this->actingAs($user);
        foreach (['email/contacts', 'email/templates', 'email/campaigns', "email/campaigns/$c->id", 'email/mailboxes', 'client-mail', 'client-mail/create'] as $p) {
            $this->get("/admin/$p")->assertForbidden();
        }
    }
});

it('shows a project manager only emails of their clients, and no amounts', function () {
    $mine = Client::create(['name' => 'Mine', 'email' => 'm@client.test', 'status' => 'active']);
    $other = Client::create(['name' => 'Other', 'email' => 'o@client.test', 'status' => 'active']);
    $pm = starter2('Project Manager');
    $make = fn ($client, $key, $money = false) => Mailroom::queue(['kind' => 'client', 'client_id' => $client->id, 'to_email' => $client->email, 'title' => "About $key", 'html' => 'x', 'event_key' => $key, 'money' => $money, 'created_by' => null]);
    Project::create(['name' => 'P', 'client_id' => $mine->id, 'status' => 'active', 'manager_id' => $pm->id]);
    $a = $make($mine, 'mine');
    $b = $make($other, 'other');
    $m = $make($mine, 'money', true);
    $sees = EmailMessage::readableBy($pm)->pluck('id')->all();
    $this->actingAs($pm)->get('/admin/client-mail')->assertOk()->assertDontSee('About money');
    $this->get("/admin/client-mail/$m->id")->assertNotFound();
    if (! Client::visibleTo($pm)->whereKey($other->id)->exists()) {
        expect($sees)->toBe([$a->id]);
        $this->get("/admin/client-mail/$b->id")->assertNotFound();
        $this->get("/admin/client-mail/create?client=$other->id")->assertNotFound();
    }
});

it('puts what needs attention in the notifications and finds emails in the search', function () {
    $boss = boss();
    mailbox();
    campaign([], ['name' => 'Spring offer']);
    Mailroom::queue(['kind' => 'client', 'to_email' => 'a@x.test', 'to_name' => 'Ali', 'title' => 'Welcome', 'workflow' => 'onboarding', 'status' => 'review', 'event_key' => 'k']);
    $this->actingAs($boss);
    expect($this->getJson('/admin/notifications')->assertOk()->getContent())->toContain('waits for your check');
    expect($this->getJson('/admin/search?q=Spring')->assertOk()->getContent())->toContain('Spring offer');
});
