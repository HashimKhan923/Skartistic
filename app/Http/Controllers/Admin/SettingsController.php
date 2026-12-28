<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Favicon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SettingsController extends Controller
{
    /** What this form may change. Other settings, such as approval rules and limits, belong to their own pages and rights. */
    private const TEXTS = ['site_name', 'site_tagline', 'site_email', 'site_phone', 'site_address', 'footer_copyright', 'hero_line1', 'hero_animated_words', 'hero_subtitle', 'statement_text', 'hero_btn1', 'hero_btn2', 'hero_badge_text', 'hero_trust_text',
        'promo_video', 'marquee_words', 'stats_clients', 'stats_projects', 'stats_reviews', 'stats_revenue', 'social_instagram', 'social_whatsapp', 'social_linkedin', 'social_youtube', 'social_pinterest', 'social_twitter', 'instagram_posts',
        'associate_partner_name', 'creative_partner_name', 'trustpilot_url', 'google_reviews_url', 'meta_title', 'meta_description'];

    private function uploadFile($file, string $folder): string
    {
        $ext = strtolower($file->getClientOriginalExtension());
        abort_unless(in_array($ext, ['jpg','jpeg','png','gif','webp','svg','ico','mp4','webm']), 422, 'Unsupported file type.');
        \App\Support\Uploads::plain($file, 'file');
        $dir = public_path('uploads/' . $folder);
        if (!file_exists($dir)) mkdir($dir, 0755, true);

        $name = time() . '_' . Str::random(8) . '.' . $file->getClientOriginalExtension();
        $file->move($dir, $name);

        return 'uploads/' . $folder . '/' . $name;
    }

    private function deleteFile(?string $path): void
    {
        if ($path && file_exists(public_path($path))) {
            unlink(public_path($path));
        }
    }

    public function index()
    {
        $settings = Setting::all()->pluck('value', 'key');
        return view('admin.settings.index', compact('settings'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'site_favicon'   => ['nullable', 'file', 'max:4096', 'extensions:png,svg,ico'],
            'trustpilot_url' => ['nullable', 'url:http,https'],
        ], ['site_favicon.extensions' => 'The favicon must be a PNG, SVG or ICO file.']);

        // ── 1. Save all plain text / URL fields ──
        foreach ($request->only(self::TEXTS) as $key => $value) {
            Setting::set($key, is_scalar($value) ? (string) $value : '');
        }

        // ── 2. Handle file uploads & removals ──
        $fileConfigs = [
            'site_logo'        => ['folder' => 'settings',       'remove_key' => 'remove_site_logo'],
            'promo_image'      => ['folder' => 'settings/promo', 'remove_key' => 'remove_promo_image'],
            'promo_video_file' => ['folder' => 'settings/promo', 'remove_key' => 'remove_promo_video_file'],
            'og_image'         => ['folder' => 'settings/seo',   'remove_key' => 'remove_og_image'],
            'associate_partner_logo' => ['folder' => 'settings/footer', 'remove_key' => 'remove_associate_partner_logo'],
            'creative_partner_logo' => ['folder' => 'settings/footer', 'remove_key' => 'remove_creative_partner_logo'],
            'trademark_logo' => ['folder' => 'settings/footer', 'remove_key' => 'remove_trademark_logo'],
            'trustpilot_logo' => ['folder' => 'settings/footer', 'remove_key' => 'remove_trustpilot_logo'],
            'google_reviews_logo' => ['folder' => 'settings/footer', 'remove_key' => 'remove_google_reviews_logo'],
        ];

        foreach ($fileConfigs as $field => $config) {
            $current   = Setting::get($field, '');
            $removeKey = $config['remove_key'];

            if ($request->boolean($removeKey) && $current) {
                $this->deleteFile($current);
                Setting::set($field, '');
                continue;
            }

            if ($request->hasFile($field) && $request->file($field)->isValid()) {
                $this->deleteFile($current);
                Setting::set($field, $this->uploadFile($request->file($field), $config['folder']));
            }
        }

        // ── 3. Favicon: one upload becomes every size browsers ask for ──
        if ($request->hasFile('site_favicon') || $request->boolean('remove_site_favicon')) {
            $old = Favicon::current();
            $icons = $request->hasFile('site_favicon') ? Favicon::make($request->file('site_favicon')) : [];
            Setting::set('site_favicon', $icons ? json_encode($icons) : '');
            Favicon::delete($old);
        }

        return back()->with('success', 'Settings saved successfully!');
    }

}