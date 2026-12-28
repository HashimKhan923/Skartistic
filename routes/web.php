<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\Admin\Email;
use App\Http\Controllers\Admin\Finance;
use App\Http\Controllers\Admin\Services;
use App\Http\Controllers\Admin\Team;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\CareerController;
use App\Http\Controllers\Admin\ContactController;
use App\Http\Controllers\Admin\PortfolioController;
use App\Http\Controllers\Admin\ClientLogoController;
use App\Http\Controllers\Admin\GalleryController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AuditLeadController;
use App\Http\Controllers\Admin\SeoController;
use App\Http\Controllers\Admin\AboutController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\HeadingController;
use App\Http\Controllers\Admin\PlanToolsController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\TechnologyController;
use App\Http\Controllers\Admin\TrustController;
use App\Http\Controllers\Admin\WorkController;
use App\Http\Controllers\Admin\AccessController;
use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\FileController;

/*
|--------------------------------------------------------------------------
| Frontend Routes
|--------------------------------------------------------------------------
*/
Route::get('/robots.txt', [FrontendController::class, 'robots'])->name('robots');
Route::get('/', [FrontendController::class, 'home'])->name('home');
Route::get('/services', [FrontendController::class, 'services'])->name('services');
Route::get('/services/{slug}', [FrontendController::class, 'serviceDetail'])->name('service.detail');
Route::get('/pricing', [FrontendController::class, 'pricing'])->name('pricing');
Route::get('/about-us', [FrontendController::class, 'about'])->name('about');
Route::get('/meet-the-team', [FrontendController::class, 'team'])->name('team');
Route::get('/meet-the-team/{slug}', [FrontendController::class, 'teamMember'])->name('team.member');
Route::get('/portfolio', [FrontendController::class, 'portfolio'])->name('portfolio');
Route::get('/portfolio/gallery', [FrontendController::class, 'gallery'])->name('gallery');
Route::get('/portfolio/{slug}', [FrontendController::class, 'portfolioDetail'])->name('portfolio.detail');
Route::get('/blog', [FrontendController::class, 'blog'])->name('blog');
Route::get('/blog/{slug}', [FrontendController::class, 'blogPost'])->name('blog.post');
Route::get('/careers', [FrontendController::class, 'careers'])->name('careers');
Route::get('/contact', [FrontendController::class, 'contact'])->name('contact');
Route::post('/contact', [FrontendController::class, 'submitContact'])->middleware('throttle:10,1')->name('contact.submit');
Route::post('/hooks/leads/{token}', \App\Http\Controllers\LeadHookController::class)->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \App\Http\Middleware\TrackPageView::class])->middleware('throttle:60,1,leads')->where('token', '[A-Za-z0-9]{48}')->name('hooks.leads');
Route::get('/free-audit', [FrontendController::class, 'freeAudit'])->name('free-audit');
Route::post('/free-audit', [FrontendController::class, 'submitAudit'])->middleware('throttle:10,1')->name('audit.submit');

// Language switcher
Route::get('/lang/{locale}', function ($locale) {
    if (in_array($locale, ['en', 'ur'])) {
        session(['locale' => $locale]);
    }
    return redirect()->back();
})->name('lang.switch');

// Bare /admin would otherwise fall through to the page catch-all and 404
Route::redirect('/admin', '/admin/dashboard');

// Links inside campaign emails
Route::prefix('e')->name('email.')->controller(\App\Http\Controllers\EmailLinkController::class)->withoutMiddleware([\App\Http\Middleware\TrackPageView::class])->where(['token' => '[a-z0-9]{40}'])->group(function () {
    Route::get('/o/{token}', 'open')->name('open');
    Route::get('/c/{token}', 'click')->name('click');
    Route::get('/v/{token}', 'view')->name('view');
    Route::get('/u/{token}', 'ask')->name('unsubscribe');
    // Gmail and other programs call this themselves, so it cannot carry a form token; the secret number in the address stands for it
    Route::post('/u/{token}', 'leave')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->middleware('throttle:60,1,leave');
});

// Static pages — MUST be last frontend route (catch-all)
Route::get('/{slug}', [FrontendController::class, 'page'])->name('page');

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->group(function () {

    // ── Public admin routes (no auth required) ────────────────────────
    Route::get('/login',  [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.post');
    Route::get('/set-password/{token}',  [AuthController::class, 'showSetup'])->name('setup');
    Route::post('/set-password/{token}', [AuthController::class, 'setup'])->middleware('throttle:10,1')->name('setup.store');

    // ── Protected admin routes (requires admin middleware) ────────────
    Route::middleware(['admin'])->group(function () {

        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

        // Dashboard
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');
        Route::get('/notifications', [DashboardController::class, 'notifications'])->name('notifications');
        Route::prefix('notices')->name('notices.')->controller(\App\Http\Controllers\Admin\NoticeController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/latest', 'latest')->name('latest');
            Route::post('/read', 'readAll')->name('read');
            Route::put('/settings', 'settings')->name('settings');
            Route::post('/device', 'device')->middleware('throttle:20,1,device')->name('device');
            Route::delete('/device', 'dropDevice')->name('device.drop');
            Route::post('/device/test', 'testDevice')->middleware('throttle:6,1,device-test')->name('device.test');
            Route::put('/{notice}', 'change')->whereNumber('notice')->name('change');
        });
        Route::prefix('automation')->name('automation.')->controller(\App\Http\Controllers\Admin\AutomationController::class)->group(function () {
            Route::get('/rules', 'index')->name('rules.index');
            Route::get('/rules/create', 'create')->name('rules.create');
            Route::post('/rules', 'store')->name('rules.store');
            Route::get('/rules/{rule}/edit', 'edit')->whereNumber('rule')->name('rules.edit');
            Route::put('/rules/{rule}', 'update')->whereNumber('rule')->name('rules.update');
            Route::put('/rules/{rule}/toggle', 'toggle')->whereNumber('rule')->name('rules.toggle');
            Route::delete('/rules/{rule}', 'destroy')->whereNumber('rule')->name('rules.destroy');
            Route::get('/health', 'health')->name('health');
            Route::post('/jobs/{job}', 'runJob')->middleware('throttle:10,1,jobs')->name('jobs.run');
            Route::put('/sends/{send}/retry', 'retry')->whereNumber('send')->name('sends.retry');
        });
        Route::get('/search', [DashboardController::class, 'search'])->name('search');

        // Profile
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::get('/password', [AuthController::class, 'showChange'])->name('password.change');
        Route::put('/password', [AuthController::class, 'change'])->middleware('throttle:10,1')->name('password.update');

        // Team access and roles
        Route::prefix('access')->name('access.')->controller(AccessController::class)->group(function () {
            Route::get('/roles/create', 'editRole')->name('roles.create');
            Route::post('/roles', 'storeRole')->name('roles.store');
            Route::get('/roles/{role}', 'editRole')->whereNumber('role')->name('roles.edit');
            Route::put('/roles/{role}', 'updateRole')->whereNumber('role')->name('roles.update');
            Route::delete('/roles/{role}', 'destroyRole')->whereNumber('role')->name('roles.destroy');
            Route::get('/', 'index')->name('users.index');
            Route::get('/people/create', 'create')->name('users.create');
            Route::post('/people', 'store')->name('users.store');
            Route::prefix('people/{user}')->whereNumber('user')->group(function () {
                Route::get('/', 'show')->name('users.show');
                Route::put('/', 'update')->name('users.update');
                Route::put('/role', 'role')->name('users.role');
                Route::patch('/status', 'status')->name('users.status');
                Route::post('/setup-link', 'link')->middleware('throttle:10,1')->name('users.link');
                Route::delete('/sessions', 'endSessions')->name('users.sessions');
                Route::delete('/sessions/{session}', 'endSession')->where('session', '[a-f0-9]{16}')->name('users.session');
                Route::post('/grants', 'grant')->name('users.grant');
                Route::delete('/grants/{grant}', 'revoke')->name('users.revoke');
            });
        });

        // Approvals and audit log
        Route::prefix('approvals')->name('approvals.')->controller(ApprovalController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/rules', 'rules')->name('rules');
            Route::get('/{approval}', 'show')->whereNumber('approval')->name('show');
            Route::post('/{approval}/decide', 'decide')->whereNumber('approval')->name('decide');
            Route::post('/{approval}/comments', 'comment')->whereNumber('approval')->name('comment');
            Route::delete('/{approval}', 'cancel')->whereNumber('approval')->name('cancel');
        });
        Route::get('/audit-log', [AuditController::class, 'index'])->name('audit.index');
        Route::get('/audit-log/export', [AuditController::class, 'export'])->name('audit.export');

        // Live activity: every open page reports here
        Route::post('/pulse', [Team\MonitorController::class, 'pulse'])->middleware('throttle:60,1,pulse')->name('pulse');
        Route::get('/live-activity', [Team\MonitorController::class, 'index'])->name('monitoring.index');
        Route::get('/live-activity/data', [Team\MonitorController::class, 'data'])->name('monitoring.data');

        // Knowledge Base. Every step asks App\Support\Library about the folder or entry.
        // Email: contacts, templates, campaigns, mailboxes
        Route::prefix('email')->name('email.')->group(function () {
            Route::prefix('contacts')->name('contacts.')->controller(Email\ContactController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/export', 'export')->name('export');
                Route::get('/import', 'import')->name('import');
                Route::post('/import', 'upload')->name('upload');
                Route::post('/import/finish', 'finish')->name('finish');
                Route::post('/gather', 'gather')->name('gather');
                Route::post('/bulk', 'bulk')->name('bulk');
                Route::post('/groups', 'group')->name('groups.store');
                Route::put('/groups/{group}', 'group')->whereNumber('group')->name('groups.update');
                Route::delete('/groups/{group}', 'dropGroup')->whereNumber('group')->name('groups.destroy');
                Route::get('/{contact}/edit', 'edit')->whereNumber('contact')->name('edit');
                Route::put('/{contact}', 'update')->whereNumber('contact')->name('update');
                Route::put('/{contact}/block', 'block')->whereNumber('contact')->name('block');
                Route::delete('/{contact}', 'destroy')->whereNumber('contact')->name('destroy');
            });
            Route::prefix('templates')->name('templates.')->controller(Email\TemplateController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::post('/draw', 'draw')->name('draw');
                Route::post('/test', 'test')->middleware('throttle:10,1,mailtest')->name('test');
                Route::post('/picture', 'picture')->name('picture');
                Route::get('/{template}/edit', 'edit')->whereNumber('template')->name('edit');
                Route::get('/{template}/look', 'look')->whereNumber('template')->name('look');
                Route::put('/{template}', 'update')->whereNumber('template')->name('update');
                Route::post('/{template}/duplicate', 'duplicate')->whereNumber('template')->name('duplicate');
                Route::delete('/{template}', 'destroy')->whereNumber('template')->name('destroy');
            });
            Route::prefix('campaigns')->name('campaigns.')->controller(Email\CampaignController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::post('/count', 'audienceCount')->name('count');
                Route::get('/{campaign}', 'show')->whereNumber('campaign')->name('show');
                Route::get('/{campaign}/edit', 'edit')->whereNumber('campaign')->name('edit');
                Route::get('/{campaign}/look', 'look')->whereNumber('campaign')->name('look');
                Route::get('/{campaign}/progress', 'progress')->whereNumber('campaign')->name('progress');
                Route::put('/{campaign}', 'update')->whereNumber('campaign')->name('update');
                Route::post('/{campaign}/test', 'test')->whereNumber('campaign')->middleware('throttle:10,1,mailtest')->name('test');
                Route::post('/{campaign}/launch', 'launch')->whereNumber('campaign')->name('launch');
                Route::put('/{campaign}/change', 'change')->whereNumber('campaign')->name('change');
                Route::put('/{campaign}/retry', 'retry')->whereNumber('campaign')->name('retry');
                Route::post('/{campaign}/duplicate', 'duplicate')->whereNumber('campaign')->name('duplicate');
                Route::delete('/{campaign}', 'destroy')->whereNumber('campaign')->name('destroy');
            });
            Route::prefix('mailboxes')->name('mailboxes.')->controller(Email\MailboxController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::put('/automatic/{key}', 'workflow')->name('workflow');
                Route::get('/{account}/edit', 'edit')->whereNumber('account')->name('edit');
                Route::put('/{account}', 'update')->whereNumber('account')->name('update');
                Route::post('/{account}/check', 'check')->whereNumber('account')->middleware('throttle:10,1,mailtest')->name('check');
                Route::post('/{account}/test', 'test')->whereNumber('account')->middleware('throttle:10,1,mailtest')->name('test');
                Route::put('/{account}/main', 'main')->whereNumber('account')->name('main');
                Route::delete('/{account}', 'destroy')->whereNumber('account')->name('destroy');
            });
        });
        Route::prefix('client-mail')->name('clientmail.')->controller(Email\ClientMailController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/preview', 'preview')->name('preview');
            Route::post('/attach', 'attach')->name('attach');
            Route::get('/{message}', 'show')->whereNumber('message')->name('show');
            Route::get('/{message}/look', 'look')->whereNumber('message')->name('look');
            Route::get('/{message}/files/{file}', 'download')->whereNumber(['message', 'file'])->name('download');
            Route::put('/{message}', 'decide')->whereNumber('message')->name('decide');
        });

        Route::prefix('knowledge')->name('knowledge.')->controller(Team\KnowledgeController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('/folders', 'folder')->name('folders.store');
            Route::put('/folders/{folder}', 'folder')->whereNumber('folder')->name('folders.update');
            Route::delete('/folders/{folder}', 'dropFolder')->whereNumber('folder')->name('folders.destroy');
            Route::get('/access', 'access')->name('access');
            Route::post('/access', 'rule')->name('access.store');
            Route::delete('/access/{rule}', 'dropRule')->whereNumber('rule')->name('access.destroy');
            Route::get('/{item}', 'show')->whereNumber('item')->name('show');
            Route::get('/{item}/edit', 'edit')->whereNumber('item')->name('edit');
            Route::put('/{item}', 'update')->whereNumber('item')->name('update');
            Route::delete('/{item}', 'destroy')->whereNumber('item')->name('destroy');
            Route::get('/{item}/file', 'file')->whereNumber('item')->name('file');
            Route::post('/{item}/favourite', 'favourite')->whereNumber('item')->name('favourite');
            Route::post('/{item}/status', 'status')->whereNumber('item')->name('status');
            Route::post('/{item}/restore', 'restore')->whereNumber('item')->name('restore');
        });

        // Bugs, releases and backups
        Route::prefix('bugs')->name('bugs.')->controller(Team\BugController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{bug}', 'show')->whereNumber('bug')->name('show');
            Route::get('/{bug}/edit', 'edit')->whereNumber('bug')->name('edit');
            Route::put('/{bug}', 'update')->whereNumber('bug')->name('update');
            Route::delete('/{bug}', 'destroy')->whereNumber('bug')->name('destroy');
            Route::post('/{bug}/move', 'move')->whereNumber('bug')->name('move');
            Route::post('/{bug}/assign', 'assign')->whereNumber('bug')->name('assign');
            Route::post('/{bug}/comment', 'comment')->whereNumber('bug')->name('comment');
            Route::post('/{bug}/repeat', 'repeat')->whereNumber('bug')->name('repeat');
        });
        Route::prefix('releases')->name('releases.')->controller(Team\ReleaseController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{release}', 'show')->whereNumber('release')->name('show');
            Route::get('/{release}/edit', 'edit')->whereNumber('release')->name('edit');
            Route::put('/{release}', 'update')->whereNumber('release')->name('update');
            Route::delete('/{release}', 'destroy')->whereNumber('release')->name('destroy');
            Route::post('/{release}/move', 'move')->whereNumber('release')->name('move');
            Route::post('/{release}/link', 'attach')->whereNumber('release')->name('link');
            Route::post('/{release}/deploy', 'deploy')->whereNumber('release')->name('deploy');
            Route::post('/{release}/deployments/{deployment}/start', 'start')->whereNumber(['release', 'deployment'])->name('start');
            Route::post('/{release}/deployments/{deployment}/finish', 'finish')->whereNumber(['release', 'deployment'])->name('finish');
            Route::post('/{release}/deployments/{deployment}/cancel', 'cancel')->whereNumber(['release', 'deployment'])->name('cancel');
            Route::post('/{release}/deployments/{deployment}/roll-back', 'back')->whereNumber(['release', 'deployment'])->name('back');
        });
        Route::prefix('backups')->name('backups.')->controller(Team\BackupController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/plans', 'plan')->name('plans.store');
            Route::put('/plans/{plan}', 'plan')->whereNumber('plan')->name('plans.update');
            Route::put('/limit', 'limit')->name('plans.limit');
            Route::post('/plans/{plan}/run', 'run')->whereNumber('plan')->name('run');
            Route::post('/plans/{plan}/record', 'record')->whereNumber('plan')->name('record');
            Route::get('/{backup}', 'show')->whereNumber('backup')->name('show');
            Route::get('/{backup}/download', 'download')->whereNumber('backup')->name('download');
            Route::post('/{backup}/check', 'check')->whereNumber('backup')->name('check');
            Route::post('/{backup}/restore', 'restore')->whereNumber('backup')->name('restore');
            Route::post('/restores/{restore}/run', 'execute')->whereNumber('restore')->middleware('throttle:10,1,restore')->name('execute');
        });

        // Private files
        Route::post('/files/{type}/{id}', [FileController::class, 'store'])->whereIn('type', ['client', 'project', 'expense', 'compliance', 'vendor', 'contract', 'renewal', 'engagement', 'bug'])->whereNumber('id')->name('files.store');
        Route::get('/files/{file:uuid}', [FileController::class, 'download'])->name('files.download');
        Route::delete('/files/{file:uuid}', [FileController::class, 'destroy'])->name('files.destroy');

        // Maintenance contracts, renewals and outsourced work
        Route::prefix('maintenance')->name('contracts.')->controller(Services\ContractController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{contract}', 'show')->whereNumber('contract')->name('show');
            Route::get('/{contract}/edit', 'edit')->whereNumber('contract')->name('edit');
            Route::put('/{contract}', 'update')->whereNumber('contract')->name('update');
            Route::delete('/{contract}', 'destroy')->whereNumber('contract')->name('destroy');
            Route::post('/{contract}/status', 'status')->whereNumber('contract')->name('status');
            Route::post('/{contract}/periods/{period}', 'bill')->whereNumber(['contract', 'period'])->name('bill');
        });
        Route::prefix('renewals')->name('renewals.')->controller(Services\RenewalController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::put('/reminders', 'reminders')->name('reminders');
            Route::get('/{renewal}', 'show')->whereNumber('renewal')->name('show');
            Route::get('/{renewal}/edit', 'edit')->whereNumber('renewal')->name('edit');
            Route::put('/{renewal}', 'update')->whereNumber('renewal')->name('update');
            Route::delete('/{renewal}', 'destroy')->whereNumber('renewal')->name('destroy');
            Route::post('/{renewal}/confirm', 'confirm')->whereNumber('renewal')->name('confirm');
            Route::post('/{renewal}/undo', 'undo')->whereNumber('renewal')->name('undo');
        });
        Route::prefix('outsourcing')->name('engagements.')->controller(Services\EngagementController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{engagement}', 'show')->whereNumber('engagement')->name('show');
            Route::get('/{engagement}/edit', 'edit')->whereNumber('engagement')->name('edit');
            Route::put('/{engagement}', 'update')->whereNumber('engagement')->name('update');
            Route::delete('/{engagement}', 'destroy')->whereNumber('engagement')->name('destroy');
            Route::post('/{engagement}/move', 'move')->whereNumber('engagement')->name('move');
            Route::post('/{engagement}/approve', 'approve')->whereNumber('engagement')->name('approve');
            Route::post('/{engagement}/progress', 'progress')->whereNumber('engagement')->name('progress');
            Route::post('/{engagement}/deliverable', 'deliverable')->whereNumber('engagement')->name('deliverable');
            Route::post('/{engagement}/cancel', 'cancel')->whereNumber('engagement')->name('cancel');
        });

        // Finance
        Route::prefix('finance')->name('finance.')->group(function () {
            Route::get('/', [Finance\OverviewController::class, 'index'])->name('home');
            Route::controller(Finance\AccountController::class)->group(function () {
                Route::get('/accounts', 'index')->name('accounts.index');
                Route::post('/accounts', 'store')->name('accounts.store');
                Route::get('/accounts/{account}', 'show')->whereNumber('account')->name('accounts.show');
                Route::put('/accounts/{account}', 'update')->whereNumber('account')->name('accounts.update');
                Route::get('/accounts/{account}/reconcile', 'reconcile')->whereNumber('account')->name('accounts.reconcile');
                Route::post('/accounts/{account}/reconcile', 'saveReconciliation')->whereNumber('account')->name('accounts.reconcile.store');
                Route::delete('/accounts/reconciliations/{reconciliation}', 'undoReconciliation')->name('accounts.unreconcile');
                Route::post('/categories', 'storeCategory')->name('categories.store');
                Route::put('/categories/{account}', 'updateCategory')->whereNumber('account')->name('categories.update');
                Route::get('/ledger', 'ledger')->name('ledger.index');
                Route::get('/ledger/{entry}', 'entry')->whereNumber('entry')->name('ledger.show');
                Route::post('/ledger/{entry}/reverse', 'reverse')->whereNumber('entry')->name('ledger.reverse');
                Route::get('/transfer', 'transferForm')->name('transfer.create');
                Route::post('/transfer', 'transfer')->name('transfer.store');
                Route::get('/manual-entry', 'journalForm')->name('journal.create');
                Route::post('/manual-entry', 'journal')->name('journal.store');
            });
            Route::controller(Finance\IncomeController::class)->group(function () {
                Route::get('/receivables', 'receivables')->name('receivables');
                Route::get('/income', 'index')->name('income.index');
                Route::get('/income/create', 'create')->name('income.create');
                Route::post('/income', 'store')->name('income.store');
                Route::get('/income/{payment}', 'show')->whereNumber('payment')->name('income.show');
                Route::post('/income/{payment}/use', 'allocate')->whereNumber('payment')->name('income.allocate');
                Route::delete('/income/used/{allocation}', 'release')->whereNumber('allocation')->name('income.release');
                Route::post('/income/{payment}/refund', 'refundPayment')->whereNumber('payment')->name('income.refund');
                Route::delete('/income/{payment}', 'void')->whereNumber('payment')->name('income.void');
                Route::get('/invoices/{document}', 'invoice')->whereNumber('document')->name('income.invoice');
                Route::post('/invoices/{document}/refund', 'refundInvoice')->whereNumber('document')->name('income.invoice.refund');
                Route::post('/invoices/{document}/notes', 'note')->whereNumber('document')->name('income.note');
                Route::delete('/invoices/notes/{note}', 'voidNote')->whereNumber('note')->name('income.note.void');
            });
            foreach (['expenses' => 'expense', 'team' => 'team'] as $path => $kind) {
                Route::prefix($path)->name("$path.")->controller(Finance\ExpenseController::class)->group(function () use ($kind) {
                    Route::get('/', 'index')->defaults('kind', $kind)->name('index');
                    Route::get('/create', 'create')->defaults('kind', $kind)->name('create');
                    Route::post('/', 'store')->defaults('kind', $kind)->name('store');
                    Route::get('/{expense}', 'show')->whereNumber('expense')->defaults('kind', $kind)->name('show');
                    Route::get('/{expense}/edit', 'edit')->whereNumber('expense')->defaults('kind', $kind)->name('edit');
                    Route::put('/{expense}', 'update')->whereNumber('expense')->defaults('kind', $kind)->name('update');
                    Route::delete('/{expense}', 'destroy')->whereNumber('expense')->defaults('kind', $kind)->name('destroy');
                    Route::post('/{expense}/pay', 'pay')->whereNumber('expense')->defaults('kind', $kind)->name('pay');
                    Route::post('/{expense}/void', 'void')->whereNumber('expense')->defaults('kind', $kind)->name('void');
                });
            }
            Route::get('/payables', [Finance\ExpenseController::class, 'payables'])->name('payables');
            Route::resource('vendors', Finance\VendorController::class)->except(['show']);
            Route::post('/budgets/copy', [Finance\PlanningController::class, 'copyBudgets'])->name('budgets.copy');
            Route::controller(Finance\PlanningController::class)->group(function () {
                Route::get('/budgets', 'budgets')->name('budgets.index');
                Route::post('/budgets', 'saveBudget')->name('budgets.store');
                Route::put('/budgets/{budget}', 'saveBudget')->name('budgets.update');
                Route::delete('/budgets/{budget}', 'deleteBudget')->name('budgets.destroy');
                Route::get('/assets', 'assets')->name('assets.index');
                Route::get('/assets/create', 'assetForm')->name('assets.create');
                Route::post('/assets', 'storeAsset')->name('assets.store');
                Route::get('/assets/{asset}', 'asset')->whereNumber('asset')->name('assets.show');
                Route::put('/assets/{asset}', 'updateAsset')->whereNumber('asset')->name('assets.update');
                Route::put('/assets/{asset}/log', 'logAsset')->whereNumber('asset')->name('assets.log');
                Route::put('/assets/{asset}/dispose', 'disposeAsset')->whereNumber('asset')->name('assets.dispose');
                Route::delete('/assets/{asset}', 'removeAsset')->whereNumber('asset')->name('assets.destroy');
            });
            Route::resource('compliance', Finance\ComplianceController::class)->parameters(['compliance' => 'item']);
            Route::get('/reports', [Finance\ReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/{report}', [Finance\ReportController::class, 'show'])->name('reports.show');
            Route::get('/reports/{report}/{format}', [Finance\ReportController::class, 'export'])->whereIn('format', ['pdf', 'xlsx'])->name('reports.export');
        });

        // Announcement bar
        Route::post('/announcements/enable', [AnnouncementController::class, 'enable'])->name('announcements.enable');
        Route::post('/announcements/{announcement}/toggle', [AnnouncementController::class, 'toggle'])->name('announcements.toggle');
        Route::resource('announcements', AnnouncementController::class)->only(['index', 'store', 'update', 'destroy']);

        // Section headings
        Route::get('/headings', [HeadingController::class, 'index'])->name('headings.index');
        Route::put('/headings/{key}', [HeadingController::class, 'update'])->name('headings.update');
        Route::delete('/headings/{key}', [HeadingController::class, 'destroy'])->name('headings.destroy');

        // Verified & partners
        Route::get('/trust', [TrustController::class, 'index'])->name('trust.index');
        Route::post('/trust/groups', [TrustController::class, 'storeGroup'])->name('trust.groups.store');
        Route::put('/trust/groups/{group}', [TrustController::class, 'updateGroup'])->name('trust.groups.update');
        Route::delete('/trust/groups/{group}', [TrustController::class, 'destroyGroup'])->name('trust.groups.destroy');
        Route::post('/trust/items', [TrustController::class, 'storeItem'])->name('trust.items.store');
        Route::put('/trust/items/{item}', [TrustController::class, 'updateItem'])->name('trust.items.update');
        Route::delete('/trust/items/{item}', [TrustController::class, 'destroyItem'])->name('trust.items.destroy');

        // Technology logos
        Route::resource('technologies', TechnologyController::class)->only(['index', 'store', 'update', 'destroy']);

        // Compare Plans table and quote builder (before the pricing resource, which owns /pricing/{id})
        Route::get('/pricing/compare', [PlanToolsController::class, 'compare'])->name('compare');
        Route::put('/pricing/compare', [PlanToolsController::class, 'saveCompare'])->name('compare.update');
        Route::delete('/pricing/compare', [PlanToolsController::class, 'resetCompare'])->name('compare.reset');
        Route::get('/pricing/quote-builder', [PlanToolsController::class, 'quote'])->name('quote');
        Route::put('/pricing/quote-builder', [PlanToolsController::class, 'saveQuote'])->name('quote.update');

        // Documents
        Route::get('/documents/designs', [DocumentController::class, 'designs'])->name('documents.designs');
        Route::put('/documents/designs/{slot}', [DocumentController::class, 'saveDesign'])->name('documents.designs.update');
        Route::get('/documents', [DocumentController::class, 'first'])->name('documents.first');
        Route::prefix('documents/{type}')->name('documents.')->controller(DocumentController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{document}/edit', 'edit')->whereNumber('document')->name('edit');
            Route::put('/{document}', 'update')->whereNumber('document')->name('update');
            Route::patch('/{document}/status', 'status')->whereNumber('document')->name('status');
            Route::post('/{document}/exported', 'exported')->whereNumber('document')->name('exported');
            Route::post('/{document}/duplicate', 'duplicate')->whereNumber('document')->name('duplicate');
            Route::delete('/{document}', 'destroy')->whereNumber('document')->name('destroy');
        });

        // Clients, projects and tasks
        Route::prefix('work/{module}')->where(['module' => 'clients|projects|tasks', 'id' => '[0-9]+'])->name('work.')->controller(WorkController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}/edit', 'edit')->name('edit');
            Route::put('/{id}', 'update')->name('update');
            Route::patch('/{id}/status', 'status')->name('status');
            Route::delete('/{id}', 'destroy')->name('destroy');
        });

        // AI assistant
        Route::prefix('assistant')->name('assistant.')->controller(\App\Http\Controllers\Admin\AssistantController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/settings', 'settings')->name('settings');
            Route::put('/settings', 'save')->middleware('throttle:15,1,assistant-set')->name('settings.save');
            Route::delete('/settings', 'disconnect')->name('settings.disconnect');
            Route::post('/ask', 'ask')->middleware('throttle:12,1,assistant-ask')->name('ask');
            Route::put('/drafts/{draft}', 'draft')->name('draft')->whereNumber('draft');
            Route::get('/{chat}', 'index')->name('show')->whereNumber('chat');
            Route::post('/{chat}/step', 'step')->middleware('throttle:60,1,assistant-step')->name('step')->whereNumber('chat');
            Route::delete('/{chat}', 'destroy')->name('destroy')->whereNumber('chat');
        });

        // Outside services
        Route::prefix('integrations')->name('integrations.')->controller(\App\Http\Controllers\Admin\IntegrationController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/offsite/copy', 'copy')->middleware('throttle:10,1,integration')->name('copy');
            Route::get('/{service}', 'show')->name('show');
            Route::put('/{service}', 'update')->middleware('throttle:10,1,integration')->name('update');
            Route::post('/{service}/check', 'check')->middleware('throttle:10,1,integration')->name('check');
            Route::delete('/{service}', 'destroy')->name('destroy');
        });

        // Settings
        Route::get('/settings',  [SettingsController::class, 'index'])->name('settings');
        Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');

        // SEO Manager
        Route::get('/seo',  [SeoController::class, 'index'])->name('seo.index');
        Route::post('/seo', [SeoController::class, 'update'])->name('seo.update');

        // Analytics
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');

        // Media Library
        Route::get('/media',                     [MediaController::class, 'index'])->name('media.index');
        Route::post('/media/upload',             [MediaController::class, 'upload'])->name('media.upload');
        Route::delete('/media/{media}',          [MediaController::class, 'destroy'])->name('media.destroy');
        Route::post('/media/{media}/alt',        [MediaController::class, 'updateAlt'])->name('media.alt');

        // Audit Leads
        Route::put('/audit-leads/move', [AuditLeadController::class, 'move'])->name('audit-leads.move');
        Route::post('/audit-leads/sift', [AuditLeadController::class, 'sift'])->middleware('throttle:6,1,sift')->name('audit-leads.sift');
        Route::get('/audit-leads',               [AuditLeadController::class, 'index'])->name('audit-leads.index');
        Route::get('/audit-leads/{lead}',        [AuditLeadController::class, 'show'])->name('audit-leads.show');
        Route::delete('/audit-leads/{lead}',     [AuditLeadController::class, 'destroy'])->name('audit-leads.destroy');

        // Portfolio
        Route::resource('portfolio', PortfolioController::class)->except(['show']);
        Route::get('/portfolio/{portfolio}/preview', [PortfolioController::class, 'show'])->name('portfolio.show');

        // Gallery (4:5 images)
        Route::resource('gallery', GalleryController::class)->only(['index', 'store', 'update', 'destroy']);

        // Client Logos
        Route::resource('client-logos', ClientLogoController::class)->except(['show']);

        // Pages (manual routes to avoid resource show conflict)
        Route::get('/pages',              [PageController::class, 'index'])->name('pages.index');
        Route::get('/pages/create',       [PageController::class, 'create'])->name('pages.create');
        Route::post('/pages',             [PageController::class, 'store'])->name('pages.store');
        Route::get('/pages/{page}',       [PageController::class, 'show'])->name('pages.show');
        Route::get('/pages/{page}/edit',  [PageController::class, 'edit'])->name('pages.edit');
        Route::put('/pages/{page}',       [PageController::class, 'update'])->name('pages.update');
        Route::delete('/pages/{page}',    [PageController::class, 'destroy'])->name('pages.destroy');

        // Content Resources
        Route::resource('services',     ServiceController::class)->except(['show']);
    Route::get ('about',                  [App\Http\Controllers\Admin\AboutController::class, 'edit']          )->name('about');
    Route::put ('about',                  [App\Http\Controllers\Admin\AboutController::class, 'update']        )->name('about.update');
    Route::delete('about/award',          [App\Http\Controllers\Admin\AboutController::class, 'deleteAward']   )->name('about.award.delete');
    Route::delete('about/value',          [App\Http\Controllers\Admin\AboutController::class, 'deleteValue']   )->name('about.value.delete');
    Route::delete('about/founder',        [App\Http\Controllers\Admin\AboutController::class, 'deleteFounder'] )->name('about.founder.delete');
    Route::delete('about/faq',            [App\Http\Controllers\Admin\AboutController::class, 'deleteFaq']     )->name('about.faq.delete');
        Route::resource('blog',         BlogController::class)->except(['show']);
        Route::resource('team',         TeamController::class)->except(['show']);
        Route::resource('testimonials', TestimonialController::class)->except(['show']);
        Route::resource('faqs',         FaqController::class)->except(['show']);
        Route::resource('pricing',      PricingController::class)->except(['show']);
        Route::post('careers/{career}/toggle/{field}', [CareerController::class, 'toggle'])->whereIn('field', ['status', 'show_dot', 'is_published'])->name('careers.toggle');
        Route::resource('careers',      CareerController::class)->except(['show']);

        // Contact Submissions
        Route::put('/contacts/move', [ContactController::class, 'move'])->name('contacts.move');
        Route::post('/contacts/sift', [ContactController::class, 'sift'])->middleware('throttle:6,1,sift')->name('contacts.sift');
        Route::get('/contacts',              [ContactController::class, 'index'])->name('contacts.index');
        Route::get('/contacts/{contact}',    [ContactController::class, 'show'])->name('contacts.show');
        Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');

    }); // end admin middleware group

}); // end admin prefix group