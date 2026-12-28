<?php

use App\Models\{Approval, AuditLog, KnowledgeFolder, KnowledgeItem, KnowledgeRule, Role, User};
use App\Support\Library;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Http, Storage};

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    Storage::fake('local');
});

function folderNamed(string $name): KnowledgeFolder
{
    return KnowledgeFolder::where('name', $name)->firstOrFail();
}

function starter(string $role): User
{
    $user = User::factory()->create();
    $user->forceFill(['role_id' => Role::where('name', $role)->value('id'), 'role' => 'staff'])->save();

    return $user->fresh();
}

function entry(string $folder, array $over = [], ?UploadedFile $file = null): KnowledgeItem
{
    return Library::save(new KnowledgeItem(['kind' => $over['kind'] ?? ($file ? 'file' : 'page')]), $over + ['folder_id' => folderNamed($folder)->id, 'title' => 'Entry in '.$folder, 'body' => $file ? null : 'Some text', 'status' => 'official'], $file)->fresh();
}

const NAVY = '#2c2464';

it('starts with the folders and the two brand colours', function () {
    $this->actingAs(boss())->get('/admin/knowledge')->assertOk()->assertSee('Brand Identity')->assertSee('SOPs');
    $this->get('/admin/knowledge?folder='.folderNamed('Colours')->id)->assertSee('#2C2464')->assertSee('#6756E8');
    expect(KnowledgeItem::where('hex', NAVY)->first()->rgb)->toBe('44, 36, 100');
});

it('gives designers and developers exactly what the plan says', function () {
    $may = function (string $role) {
        $l = new Library(starter($role));

        return collect(['Brand Identity', 'Logos', 'Design Resources', 'Development Resources', 'Code Library', 'Company Information', 'Legal and Financial', 'SOPs'])->mapWithKeys(fn ($f) => [$f => implode(',', $l->inFolder(folderNamed($f)->id))])->all();
    };
    expect($may('UI/UX Designer'))->toBe(['Brand Identity' => 'view,download', 'Logos' => 'view,download', 'Design Resources' => 'view,download,upload', 'Development Resources' => '', 'Code Library' => '', 'Company Information' => 'view', 'Legal and Financial' => '', 'SOPs' => 'view'])
        ->and($may('Developer'))->toBe(['Brand Identity' => 'view,download', 'Logos' => 'view,download', 'Design Resources' => 'view', 'Development Resources' => 'view,download', 'Code Library' => 'view,upload', 'Company Information' => 'view', 'Legal and Financial' => '', 'SOPs' => 'view'])
        ->and($may('Finance')['Legal and Financial'])->toBe('')->and($may('Super Admin')['Legal and Financial'])->toBe('view,download,upload,edit,delete');
});

it('hides closed folders everywhere: lists, search, addresses and files', function () {
    $boss = boss();
    $this->actingAs($boss);
    $secret = entry('Legal and Financial', ['title' => 'Registration paper', 'tags' => ',zebra,'], UploadedFile::fake()->image('paper.png'));
    $open = entry('Company Information', ['title' => 'Registration office address']);
    $this->actingAs(starter('UI/UX Designer'));
    $this->get('/admin/knowledge?folder='.folderNamed('Legal and Financial')->id)->assertNotFound();
    $this->get('/admin/knowledge?folder='.folderNamed('Company Information')->id)->assertOk()->assertDontSee('Legal and Financial');
    $this->get('/admin/knowledge?q=registration')->assertSee('Registration office address')->assertDontSee('Registration paper');
    $this->get('/admin/knowledge')->assertDontSee('zebra');
    $this->get("/admin/knowledge/$secret->id")->assertNotFound();
    $this->get("/admin/knowledge/$secret->id/file")->assertNotFound();
    $this->get("/admin/knowledge/$secret->id/file?look=1&v=1")->assertNotFound();
    $this->post("/admin/knowledge/$secret->id/favourite")->assertNotFound();
    $found = $this->getJson('/admin/search?q=registration')->getContent();
    expect($found)->toContain('office address')->not->toContain('Registration paper');
    $this->get("/admin/knowledge/$open->id")->assertOk();
});

it('separates looking from downloading', function () {
    $this->actingAs(boss());
    $item = entry('Company Information', ['title' => 'Profile'], UploadedFile::fake()->image('p.png'));
    $this->actingAs(starter('Developer'));
    $this->get("/admin/knowledge/$item->id/file?look=1")->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get("/admin/knowledge/$item->id/file")->assertForbidden();
    $this->get("/admin/knowledge/$item->id/file?v=1")->assertForbidden();
    $this->get("/admin/knowledge/$item->id")->assertOk()->assertDontSee('Download');
    $this->get("/admin/knowledge/$item->id/edit")->assertForbidden();
    $this->actingAs(starter('Finance'))->get("/admin/knowledge/$item->id/file")->assertOk()->assertDownload('p.png');
    expect(AuditLog::where('action', 'downloaded')->count())->toBe(1);
    auth()->logout();
    $this->get("/admin/knowledge/$item->id/file?look=1")->assertRedirect(route('admin.login'));
});

it('lets a designer add to design resources, as a draft that someone else makes official', function () {
    $designer = starter('UI/UX Designer');
    $design = folderNamed('Design Resources');
    $this->actingAs($designer)->get('/admin/knowledge/create?kind=file')->assertOk()->assertSee('Design Resources')->assertDontSee('Brand Identity');
    $this->post('/admin/knowledge', ['kind' => 'file', 'title' => 'Button kit', 'folder_id' => $design->id, 'status' => 'official', 'file' => UploadedFile::fake()->create('kit.fig', 30)])->assertSessionHasNoErrors();
    $item = KnowledgeItem::where('title', 'Button kit')->first();
    expect($item->status)->toBe('draft')->and($item->current->file_name)->toBe('kit.fig');
    $this->post('/admin/knowledge', ['kind' => 'page', 'title' => 'x', 'body' => 'y', 'folder_id' => folderNamed('Logos')->id])->assertSessionHasErrors('folder_id');
    $this->post('/admin/knowledge', ['kind' => 'page', 'title' => 'x', 'body' => 'y', 'folder_id' => folderNamed('Legal and Financial')->id])->assertSessionHasErrors('folder_id');
    // Other readers do not see a draft, its writer does
    $this->get("/admin/knowledge/$item->id")->assertOk();
    $this->put("/admin/knowledge/$item->id", ['title' => 'Button kit 2', 'folder_id' => $design->id, 'version' => 1])->assertSessionHasNoErrors();
    $this->post("/admin/knowledge/$item->id/status", ['to' => 'official'])->assertForbidden();
    $this->actingAs(starter('Developer'))->get("/admin/knowledge/$item->id")->assertNotFound();

    $pm = starter('Project Manager');
    expect($this->actingAs($pm)->getJson('/admin/notifications')->getContent())->toContain('Button kit 2')->toContain('waiting to become official');
    $this->post("/admin/knowledge/$item->id/status", ['to' => 'official'])->assertSessionHasNoErrors();
    $this->actingAs(starter('Developer'))->get("/admin/knowledge/$item->id")->assertOk();
    // Official now, so its writer can no longer change it alone
    $this->actingAs($designer)->get("/admin/knowledge/$item->id/edit")->assertForbidden();
});

it('follows the closest rule, and a person before their role', function () {
    $this->actingAs(boss());
    $dev = starter('Developer');
    $page = entry('Legal and Financial', ['title' => 'Tax number']);
    $other = entry('Legal and Financial', ['title' => 'Bank letter']);
    $rule = fn ($where, $who, $actions) => $this->actingAs(boss())->post('/admin/knowledge/access', $where + ['who' => $who, 'actions' => $actions])->assertSessionHasNoErrors();
    // One entry in a closed folder
    $rule(['item' => $page->id], "user:$dev->id", ['view']);
    $this->actingAs($dev)->get("/admin/knowledge/$page->id")->assertOk()->assertDontSee('Legal and Financial');
    $this->get("/admin/knowledge/$other->id")->assertNotFound();
    $this->get('/admin/knowledge')->assertSee('Tax number')->assertDontSee('Bank letter');
    // A subfolder opened below a closed one is still reachable
    $sub = KnowledgeFolder::create(['parent_id' => folderNamed('Legal and Financial')->id, 'name' => 'Certificates']);
    $rule(['folder' => $sub->id], "user:$dev->id", ['view', 'download']);
    $this->actingAs($dev)->get('/admin/knowledge?folder='.folderNamed('Company Information')->id)->assertSee('Certificates');
    // One entry closed in an open folder
    $brand = entry('Logos', ['title' => 'Unreleased logo']);
    $rule(['item' => $brand->id], 'role:'.$dev->role_id, []);
    $this->actingAs($dev)->get("/admin/knowledge/$brand->id")->assertNotFound();
    $rule(['item' => $brand->id], "user:$dev->id", ['view']);
    $this->actingAs($dev)->get("/admin/knowledge/$brand->id")->assertOk();
    // The whole library
    $rule([], 'role:'.$dev->role_id, []);
    expect((new Library($dev))->inFolder(folderNamed('Brand Identity')->id))->toBe([])->and((new Library($dev))->inFolder(folderNamed('SOPs')->id))->toBe(['view']);
    KnowledgeRule::whereNull('folder_id')->whereNull('item_id')->delete();
    expect((new Library($dev))->inFolder(folderNamed('Brand Identity')->id))->toBe(['view', 'download']);
});

it('leaves the rules to the Super Admin', function () {
    $pm = starter('Project Manager');
    $manager = member(['knowledge.view', 'knowledge.edit', 'knowledge.delete', 'access.settings', 'access.edit', 'access.view']);
    foreach ([$pm, $manager] as $user) {
        $this->actingAs($user)->get('/admin/knowledge/access')->assertForbidden();
        $this->post('/admin/knowledge/access', ['who' => "user:$user->id", 'actions' => ['view']])->assertForbidden();
        $this->delete('/admin/knowledge/access/'.KnowledgeRule::value('id'))->assertForbidden();
    }
    // Someone who may edit can add folders, but not open a closed one or move one
    $legal = folderNamed('Legal and Financial');
    $company = folderNamed('Company Information');
    $this->actingAs($pm)->put("/admin/knowledge/folders/$legal->id", ['name' => 'Open now'])->assertNotFound();
    $this->post('/admin/knowledge/folders', ['name' => 'Partners', 'parent_id' => $company->id])->assertSessionHasNoErrors();
    $this->post('/admin/knowledge/folders', ['name' => 'partners', 'parent_id' => $company->id])->assertSessionHasErrors('name');
    $this->post('/admin/knowledge/folders', ['name' => 'Top level'])->assertForbidden();
    $this->put('/admin/knowledge/folders/'.folderNamed('Partners')->id, ['name' => 'Partners', 'parent_id' => folderNamed('SOPs')->id, 'restricted' => 1])->assertSessionHasNoErrors();
    expect(folderNamed('Partners'))->parent_id->toBe($company->id)->restricted->toBeFalse();
    $this->actingAs(boss())->put("/admin/knowledge/folders/$company->id", ['name' => 'Company Information', 'parent_id' => $legal->id])->assertSessionHasErrors('parent_id');
    $this->post('/admin/knowledge/access', ['who' => 'user:'.boss()->id, 'actions' => []])->assertSessionHasErrors('who');
    $this->get('/admin/knowledge/access?folder='.$legal->id)->assertOk()->assertSee('No access');
});

it('keeps every version and brings an old one back', function () {
    $this->actingAs(boss());
    $item = entry('Logos', ['title' => 'Main logo'], UploadedFile::fake()->image('one.png'));
    $first = $item->current->path;
    $put = fn ($o) => $this->put("/admin/knowledge/$item->id", $o + ['title' => 'Main logo', 'folder_id' => $item->folder_id, 'status' => 'official', 'version' => $item->fresh()->version]);
    $put(['file' => UploadedFile::fake()->image('two.png'), 'note' => 'Brighter'])->assertSessionHasNoErrors();
    $put(['tags' => 'Logo, web , logo'])->assertSessionHasNoErrors();
    $item->refresh();
    // Tags do not make a version
    expect($item)->version->toBe(2)->tag_list->toBe(['logo', 'web'])->and($item->current->file_name)->toBe('two.png');
    $put(['version' => 1])->assertSessionHasErrors('version');
    $this->post("/admin/knowledge/$item->id/restore", ['version' => 1])->assertSessionHasNoErrors();
    $item = $item->fresh();
    expect($item->version)->toBe(3)->and($item->current->path)->toBe($first)->and($item->versions()->count())->toBe(3);
    $this->get("/admin/knowledge/$item->id/file?v=2")->assertDownload('two.png');
    $this->get("/admin/knowledge/$item->id")->assertSee('Brighter')->assertSee('Version 1 brought back');

    // Delete: only archived, and then with its files
    $this->delete("/admin/knowledge/$item->id")->assertSessionHas('error');
    $this->post("/admin/knowledge/$item->id/status", ['to' => 'archived']);
    $this->get('/admin/profile');
    $this->get('/admin/knowledge?folder='.$item->folder_id)->assertDontSee('Main logo');
    $this->get('/admin/knowledge?show=archived')->assertSee('Main logo');
    expect($this->getJson('/admin/search?q=main logo')->getContent())->not->toContain('Main logo');
    $this->delete('/admin/knowledge/folders/'.$item->folder_id)->assertSessionHas('error');
    $this->delete("/admin/knowledge/$item->id")->assertRedirect();
    expect(KnowledgeItem::find($item->id))->toBeNull()->and(Storage::disk('local')->allFiles('knowledge'))->toBe([]);
});

it('waits for approval before someone else deletes for good', function () {
    $this->actingAs(boss());
    $item = entry('SOPs', ['kind' => 'sop', 'title' => 'Old way']);
    Library::save($item, ['status' => 'archived']);
    $who = member(['knowledge.view', 'knowledge.edit', 'knowledge.delete']);
    $this->actingAs($who)->delete("/admin/knowledge/$item->id")->assertSessionMissing('error');
    expect(KnowledgeItem::find($item->id))->not->toBeNull();
    $this->actingAs(boss())->post('/admin/approvals/'.Approval::first()->id.'/decide', ['decision' => 'approve'])->assertSessionHasNoErrors();
    expect(KnowledgeItem::find($item->id))->toBeNull();
});

it('tells the roles an SOP is meant for, and nobody without access', function () {
    $dev = starter('Developer');
    $designer = starter('UI/UX Designer');
    $this->actingAs(boss())->post('/admin/knowledge', ['kind' => 'sop', 'title' => 'Code review steps', 'folder_id' => folderNamed('SOPs')->id, 'status' => 'official', 'body' => "1. Open the change\n2. Read it", 'department' => 'Website development', 'owner_id' => $dev->id, 'roles' => [$dev->role_id]])->assertSessionHasNoErrors();
    $this->post('/admin/knowledge', ['kind' => 'sop', 'title' => 'Closed steps', 'folder_id' => folderNamed('Legal and Financial')->id, 'status' => 'official', 'body' => 'x', 'roles' => [$dev->role_id]])->assertSessionHasNoErrors();
    $sop = KnowledgeItem::where('title', 'Code review steps')->first();
    $this->get("/admin/knowledge/$sop->id")->assertOk()->assertSee('Website development')->assertSee('<li>Open the change</li>', false)->assertSee('Developer');
    expect($this->actingAs($dev)->getJson('/admin/notifications')->getContent())->toContain('Code review steps')->not->toContain('Closed steps');
    expect($this->actingAs($designer)->getJson('/admin/notifications')->getContent())->not->toContain('Code review steps');
});

it('refuses passwords, keys, wrong files and unsafe text', function () {
    $this->actingAs(boss());
    $dev = folderNamed('Development Resources')->id;
    $post = fn ($o) => $this->post('/admin/knowledge', $o + ['kind' => 'page', 'title' => 'Setup', 'folder_id' => $dev, 'status' => 'official']);
    $key = 'sk_li'.'ve_'.str_repeat('a1', 12);
    foreach (["DB_PASSWORD=Hunter2Hunter2", "-----BEGIN RSA PRIVATE KEY-----\nabc", "use $key here", 'mysql://root:hunter22@db.example/app'] as $text) {
        $post(['body' => $text])->assertSessionHasErrors('body');
    }
    foreach (["DB_PASSWORD=your-password\nDB_PASSWORD=\nAPP_KEY=\${KEY}", '$password = $request->password;', 'The password policy: 12 letters'] as $text) {
        $post(['body' => $text])->assertSessionHasNoErrors();
    }
    $post(['kind' => 'file', 'file' => UploadedFile::fake()->create('shell.php', 1)])->assertSessionHasErrors('file');
    $post(['kind' => 'file', 'file' => UploadedFile::fake()->createWithContent('notes.txt', 'MAIL_PASSWORD=RealOne99')])->assertSessionHasErrors('file');
    $post(['kind' => 'link', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
    $post(['kind' => 'color', 'hex' => 'red;x'])->assertSessionHasErrors('hex');
    $post(['title' => 'Unsafe', 'body' => "<script>alert(1)</script>\n\n[x](javascript:alert(2))"])->assertSessionHasNoErrors();
    $this->get('/admin/knowledge/'.KnowledgeItem::where('title', 'Unsafe')->value('id'))->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('href="javascript', false);
    $post(['kind' => 'file', 'title' => 'Icon', 'file' => UploadedFile::fake()->createWithContent('i.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')])->assertSessionHasNoErrors();
    $svg = $this->get('/admin/knowledge/'.KnowledgeItem::where('title', 'Icon')->value('id').'/file?look=1');
    $svg->assertOk();
    expect($svg->headers->get('Content-Security-Policy'))->toContain('sandbox');
});

it('remembers favourites per person', function () {
    $this->actingAs($boss = boss());
    $item = entry('Logos', ['title' => 'Loved logo']);
    entry('Logos', ['title' => 'Plain logo']);
    $this->postJson("/admin/knowledge/$item->id/favourite")->assertJson(['on' => true]);
    $this->get('/admin/knowledge?show=favourites')->assertSee('Loved logo')->assertDontSee('Plain logo');
    $this->actingAs(starter('Developer'))->get('/admin/knowledge?show=favourites')->assertDontSee('Loved logo');
    $this->actingAs($boss)->postJson("/admin/knowledge/$item->id/favourite")->assertJson(['on' => false]);
});

it('opens every page and refuses people without the section', function () {
    $this->actingAs(boss());
    $item = entry('SOPs', ['kind' => 'sop']);
    $pages = ['/admin/knowledge', '/admin/knowledge?folder='.$item->folder_id, "/admin/knowledge/$item->id", "/admin/knowledge/$item->id/edit", '/admin/knowledge/access', "/admin/knowledge/access?item=$item->id"];
    foreach (array_keys(config('knowledge.kinds')) as $kind) {
        $pages[] = "/admin/knowledge/create?kind=$kind";
    }
    foreach ($pages as $page) {
        $this->get($page)->assertOk();
    }
    KnowledgeRule::create(['user_id' => ($none = member(['tasks.view']))->id, 'actions' => Library::ACTIONS]);
    $this->actingAs($none);
    foreach ($pages as $page) {
        $this->get($page)->assertForbidden();
    }
    expect($item->isVisibleTo($none))->toBeFalse();
});
