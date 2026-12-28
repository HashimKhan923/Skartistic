<?php

namespace App\Services;

use App\Models\Integration;
use App\Models\Setting;
use App\Support\Integrations;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Homepage Instagram posts, best source first:
 *   1. the official API, when an access token is saved
 *   2. Instagram's own profile embed, which always shows the newest posts and needs no token
 *   3. post links pasted in Settings
 * Instagram answers 200 with a "may be broken" page when an account does not allow embedding,
 * so every embed is checked here first and a broken one is never shown to visitors.
 */
class InstagramFeed
{
    private const API = 'https://graph.instagram.com';
    private const LIMIT = 6;

    public function forHomepage(array $settings): array
    {
        [$token, $url, $handle, $links] = $this->inputs($settings);
        $base = ['url' => $url, 'handle' => $handle];
        if ($token === '' && ! $handle && ! $links) {
            return $base + ['posts' => [], 'embeds' => [], 'profile' => null];
        }

        // Fresh for 15 minutes; after that visitors get the saved copy while a new one is fetched behind them
        $key = 'instagram_home_'.md5($token.'|'.$handle.'|'.implode(',', $links));
        $feed = Cache::flexible($key, [900, 172800], function () use ($token, $handle, $links) {
            $feed = $this->build($token, $handle, $links);
            rescue(fn () => Integrations::note('instagram', ($feed['posts'] || $feed['profile'] || $feed['embeds']) && ! $feed['error'], $feed['error'] ? 'The token failed: '.$feed['error'] : ($feed['posts'] || $feed['profile'] || $feed['embeds'] ? 'The homepage shows your posts' : ($feed['blocked'] ? 'Instagram does not allow your profile to be shown on websites' : 'Instagram did not answer'))));

            return $feed;
        });

        return $base + $feed;
    }

    /** Runs every source now, for the dashboard's "Check connection" button. */
    public function diagnose(array $settings): array
    {
        [$token, $url, $handle, $links] = $this->inputs($settings);
        $feed = $this->build($token, $handle, $links);
        Cache::forget('instagram_home_'.md5($token.'|'.$handle.'|'.implode(',', $links)));

        if ($feed['posts']) {
            return ['ok' => true, 'message' => 'Connected. '.count($feed['posts']).' latest posts are loading through the Instagram API.'];
        }
        if ($feed['profile']) {
            return ['ok' => true, 'message' => "Working. The latest posts from @$handle are shown automatically.".($feed['error'] ? ' The access token failed: '.$feed['error'] : '')];
        }
        if ($feed['embeds']) {
            return ['ok' => true, 'message' => 'Showing the post links you pasted. New posts will not appear on their own until the account allows embedding or a token is added.'];
        }

        $why = [];
        if ($token !== '') $why[] = 'Instagram rejected the access token: '.($feed['error'] ?: 'no posts returned').'.';
        if (! $handle) $why[] = 'Add your Instagram profile link under Social Media Links.';
        elseif ($feed['blocked']) $why[] = "Instagram does not allow @$handle to be embedded on websites. In the Instagram app open Settings, find Embeds (or Website embeds) and turn it on, and check that the account is public with no age or country limit. Or add an access token here.";
        else $why[] = 'Instagram could not be reached from the server. Try again in a few minutes.';

        return ['ok' => false, 'message' => implode(' ', $why)];
    }

    /** Pasted post links become Instagram's own embed pages. Anything else is dropped. */
    public function embeds(string $links): array
    {
        preg_match_all('~instagram\.com/(?:[\w.]+/)?(p|reel|tv)/([\w-]+)~i', $links, $matches, PREG_SET_ORDER);

        $embeds = [];
        foreach ($matches as $match) {
            $embeds[] = 'https://www.instagram.com/'.strtolower($match[1]).'/'.$match[2].'/embed/';
        }

        return array_slice(array_values(array_unique($embeds)), 0, self::LIMIT);
    }

    private function inputs(array $settings): array
    {
        $url = trim((string) ($settings['social_instagram'] ?? ''));
        $handle = preg_match('~instagram\.com/([\w.]+)~i', $url, $m) && ! in_array(strtolower($m[1]), ['p', 'reel', 'tv']) ? $m[1] : null;

        return [trim((string) (Integration::for('instagram')->get('token') ?: ($settings['instagram_access_token'] ?? ''))), $url, $handle, $this->embeds((string) ($settings['instagram_posts'] ?? ''))];
    }

    private function build(string $token, ?string $handle, array $links): array
    {
        $feed = ['posts' => [], 'embeds' => [], 'profile' => null, 'blocked' => false, 'error' => null];

        if ($token !== '') {
            [$feed['posts'], $feed['error']] = $this->fetch($token);
            $lastGood = 'instagram_last_good_'.md5($token);
            if ($feed['posts']) {
                Cache::put($lastGood, $feed['posts'], now()->addDays(2));
                $this->refreshToken($token);

                return $feed;
            }
            if ($feed['posts'] = Cache::get($lastGood, [])) {
                return $feed; // a short outage should not empty the section
            }
        }

        $profile = $handle ? 'https://www.instagram.com/'.$handle.'/embed/' : null;
        $state = $this->check(array_filter([$profile, ...$links]));
        $feed['blocked'] = $profile && $state[$profile] === 'blocked';
        $feed['profile'] = $profile && $state[$profile] === 'ok' ? $profile : null;
        $feed['embeds'] = array_values(array_filter($links, fn ($link) => $state[$link] === 'ok'));

        return $feed;
    }

    /** @return array<string, string> url => ok | blocked | unknown */
    private function check(array $urls): array
    {
        $urls = array_values($urls);
        if (! $urls) {
            return [];
        }
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn ($url) => $pool->as($url)->timeout(6)->withUserAgent('Mozilla/5.0 (compatible; website embed check)')->get($url),
            $urls
        ));

        $state = [];
        foreach ($urls as $url) {
            $response = $responses[$url] ?? null;
            $ok = $response instanceof \Illuminate\Http\Client\Response && $response->successful();
            $state[$url] = ! $ok ? 'unknown' : (str_contains($response->body(), 'may be broken') ? 'blocked' : 'ok');
        }

        return $state;
    }

    /** @return array{0: array, 1: ?string} posts and the reason when there are none */
    private function fetch(string $token): array
    {
        try {
            $response = Http::timeout(6)->get(self::API.'/me/media', [
                'fields'       => 'id,caption,media_type,media_url,thumbnail_url,permalink',
                'limit'        => self::LIMIT,
                'access_token' => $token,
            ]);
        } catch (\Throwable $e) {
            // The exception text can contain the request URL, and with it the token
            logger()->warning('Instagram API unreachable: '.class_basename($e));

            return [[], 'could not reach Instagram'];
        }

        if (! $response->successful()) {
            $reason = (string) $response->json('error.message', 'HTTP '.$response->status());
            logger()->warning('Instagram API error: '.$reason);

            return [[], $reason];
        }

        $posts = collect($response->json('data', []))->map(fn ($post) => [
            'image'     => ($post['media_type'] ?? '') === 'VIDEO' ? ($post['thumbnail_url'] ?? null) : ($post['media_url'] ?? null),
            'permalink' => $post['permalink'] ?? null,
            'caption'   => (string) ($post['caption'] ?? ''),
            'video'     => ($post['media_type'] ?? '') === 'VIDEO',
        ])->filter(fn ($post) => $post['image'] && $post['permalink'])->values()->all();

        return [$posts, $posts ? null : 'the account has no posts'];
    }

    /** Long-lived tokens expire after 60 days unless they are refreshed. */
    private function refreshToken(string $token): void
    {
        if ((int) Setting::get('instagram_token_refreshed_at', 0) > now()->subDays(30)->timestamp) {
            return;
        }

        try {
            $fresh = Http::timeout(5)->get(self::API.'/refresh_access_token', [
                'grant_type'   => 'ig_refresh_token',
                'access_token' => $token,
            ])->json('access_token');
        } catch (\Throwable $e) {
            logger()->warning('Instagram token refresh failed: '.class_basename($e));

            return;
        }

        Setting::set('instagram_token_refreshed_at', (string) now()->timestamp);
        if (is_string($fresh) && $fresh !== '') {
            $i = Integration::for('instagram');
            $i->get('token') ? $i->forceFill(['config' => ['token' => $fresh]])->saveQuietly() : Setting::set('instagram_access_token', $fresh);
        }
    }
}
