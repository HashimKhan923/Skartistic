<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Technology;
use App\Support\Uploads;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** One logo per technology, used on every service page that lists it. */
class TechnologyController extends Controller
{
    public function index()
    {
        $technologies = Technology::orderBy('name')->get();
        $have = $technologies->map(fn ($tech) => Technology::key($tech->name))->flip();

        // Names already typed on service pages, so the missing logos can be uploaded in one go
        $used = [];
        foreach (Service::all(['title', 'tech_categories']) as $service) {
            foreach ($service->tech_categories ?? [] as $category) {
                foreach ($category['items'] ?? [] as $item) {
                    $key = Technology::key($item['name'] ?? '');
                    if ($key === '') continue;
                    $used[$key]['name'] ??= $item['name'];
                    $used[$key]['services'][$service->title] = true;
                    $used[$key]['own'] = ($used[$key]['own'] ?? false) || ! empty($item['icon_image']) || ! empty($item['icon_url']);
                }
            }
        }
        $missing = collect($used)->filter(fn ($tech, $key) => ! $have->has($key) && ! $tech['own'])->sortBy('name');

        return view('admin.technologies.index', compact('technologies', 'missing', 'used'));
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:80|unique:technologies,name', 'logo' => 'required|'.Uploads::LOGO_RULE], ['name.unique' => 'This technology already has a logo. Replace it below.']);
        Technology::create(['name' => $data['name'], 'logo' => Uploads::store($request->file('logo'), 'technologies')]);

        return back()->with('success', $data['name'].' logo added.');
    }

    public function update(Request $request, Technology $technology)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('technologies', 'name')->ignore($technology)], 'logo' => 'nullable|'.Uploads::LOGO_RULE]);
        $old = $technology->logo;
        $technology->name = $data['name'];
        if ($request->hasFile('logo')) {
            $technology->logo = Uploads::store($request->file('logo'), 'technologies');
        }
        $technology->save();
        if ($technology->logo !== $old) {
            Uploads::delete($old);
        }

        return back()->with('success', $technology->name.' updated.');
    }

    public function destroy(Technology $technology)
    {
        Uploads::delete($technology->logo);
        $technology->delete();

        return back()->with('success', $technology->name.' logo deleted.');
    }
}
