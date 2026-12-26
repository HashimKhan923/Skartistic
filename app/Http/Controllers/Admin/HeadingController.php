<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\About;
use App\Support\Headings;
use Illuminate\Http\Request;

class HeadingController extends Controller
{
    public function index()
    {
        $about = About::first();
        // These four are normally edited on the About page, so that text is their starting point
        $elsewhere = [
            'about.values' => [$about?->values_title ?: 'Our Core Values', $about?->values_tag],
            'about.awards' => [$about?->milestones_title ?: 'Our Journey of Impact', $about?->milestones_tag],
            'about.faq'    => [$about?->faq_title ?: 'Frequently Asked Questions About SK Artistic', $about?->faq_tag],
        ];

        $groups = [];
        foreach (config('headings') as $group => $headings) {
            foreach ($headings as $key => [$label, $tag, $parts]) {
                $default = ['tag' => $tag ?? ($elsewhere[$key][1] ?? null), 'parts' => $parts ?: [[$elsewhere[$key][0] ?? '', null]]];
                $groups[$group][$key] = [
                    'label'   => $label,
                    'default' => $default,
                    'current' => array_replace($default, Headings::saved()[$key] ?? []),
                    'edited'  => isset(Headings::saved()[$key]),
                ];
            }
        }

        return view('admin.headings.index', compact('groups'));
    }

    public function update(Request $request, string $key)
    {
        abort_unless(collect(config('headings'))->contains(fn ($group) => isset($group[$key])), 404);

        $data = $request->validate([
            'tag'           => 'nullable|string|max:80',
            'parts'         => 'required|array|min:1|max:12',
            'parts.*.text'  => 'required|string|max:160',
            'parts.*.color' => ['nullable', 'regex:/^(accent|#[0-9a-f]{6})$/i'],
            'parts.*.space' => 'nullable|boolean',
        ], ['parts.*.text.required' => 'Every part of the heading needs some text.']);

        $parts = array_values($data['parts']);
        $saved = Headings::saved();
        $saved[$key] = [
            'tag'   => $data['tag'] ?? '',
            // Laravel trims each field, so the gap between two parts travels as its own flag
            'parts' => array_map(fn ($part, $i) => [$part['text'].(($part['space'] ?? false) && $i < count($parts) - 1 ? ' ' : ''), $part['color'] ?? null], $parts, array_keys($parts)),
        ];
        Headings::save($saved);

        return back()->with('success', 'Heading published.')->with('open', $key);
    }

    public function destroy(string $key)
    {
        $saved = Headings::saved();
        unset($saved[$key]);
        Headings::save($saved);

        return back()->with('success', 'Heading restored to the original.')->with('open', $key);
    }
}
