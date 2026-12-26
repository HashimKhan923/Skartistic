<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Collection;

/** Rows for the Compare Plans table: saved by the admin, or worked out from each plan's own feature list. */
class PlanComparison
{
    // Different plans word the same thing differently ("Basic SEO setup" / "SEO optimization"); these line them up.
    private const TOPICS = [
        'Website'                => '/\b(web|website)\b.*\b(development|design|build)|\bwebsite \(/i',
        'UI/UX design'           => '/\bui\s*\/?\s*ux\b/i',
        'Branding & graphics'    => '/\b(brand|branding|graphic|logo)\b/i',
        'SEO & analytics'        => '/\bseo\b/i',
        'Mobile app'             => '/\bmobile apps?\b/i',
        'API integration'        => '/\bapi\b/i',
        'Payment gateway'        => '/\bpayment\b/i',
        'CMS'                    => '/\bcms\b|content management/i',
        'Multi-language'         => '/\blanguage/i',
        'Contact & forms'        => '/\bforms?\b/i',
        'Revisions'              => '/\brevisions?\b/i',
        'Support'                => '/\bsupport\b(?!.*language)/i',
    ];

    /** @return array<int, array{label: string, highlight: bool, values: array<int, string>}> values: 'yes', 'no' or text */
    public static function rows(Collection $plans): array
    {
        $saved = json_decode((string) Setting::get('plan_comparison', ''), true);

        return is_array($saved) && $saved ? $saved : self::derive($plans);
    }

    public static function derive(Collection $plans): array
    {
        $rows = [];
        $used = [];
        foreach (self::TOPICS as $label => $pattern) {
            $values = [];
            foreach ($plans as $plan) {
                $hits = array_values(array_filter($plan->features ?? [], function ($f) use ($label, $pattern) {
                    // "One website revision" is about revisions, "Multi-language support" about languages
                    if ($label === 'Website' && preg_match(self::TOPICS['Revisions'], $f)) return false;
                    if ($label === 'Support' && preg_match(self::TOPICS['Multi-language'], $f)) return false;
                    return preg_match($pattern, $f) === 1;
                }));
                foreach (array_merge($hits, array_filter($plan->excluded_features ?? [], fn ($f) => preg_match($pattern, $f))) as $f) {
                    $used[$f] = true;
                }
                $values[$plan->id] = $hits ? implode(', ', $hits) : 'no';
            }
            if (array_filter($values, fn ($v) => $v !== 'no')) {
                $rows[] = ['label' => $label, 'highlight' => false, 'values' => $values];
            }
        }

        foreach ($plans->flatMap(fn ($p) => array_merge($p->features ?? [], $p->excluded_features ?? []))->unique() as $feature) {
            if (isset($used[$feature])) continue;
            $values = $plans->mapWithKeys(fn ($p) => [$p->id => in_array($feature, $p->features ?? []) ? 'yes' : 'no'])->all();
            $rows[] = ['label' => $feature, 'highlight' => false, 'values' => $values];
        }

        return $rows;
    }
}
