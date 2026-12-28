<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FrontendController;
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

        // Private files on clients and projects
        Route::post('/files/{type}/{id}', [FileController::class, 'store'])->whereIn('type', ['client', 'project'])->whereNumber('id')->name('files.store');
        Route::get('/files/{file:uuid}', [FileController::class, 'download'])->name('files.download');
        Route::delete('/files/{file:uuid}', [FileController::class, 'destroy'])->name('files.destroy');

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

        // Settings
        Route::post('/settings/instagram-check', [SettingsController::class, 'checkInstagram'])->name('settings.instagram');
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
        Route::get('/contacts',              [ContactController::class, 'index'])->name('contacts.index');
        Route::get('/contacts/{contact}',    [ContactController::class, 'show'])->name('contacts.show');
        Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');

    }); // end admin middleware group

}); // end admin prefix group