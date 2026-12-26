<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TrustGroup;
use App\Models\TrustItem;
use App\Support\Uploads;
use Illuminate\Http\Request;

/** Homepage "Verified & Partners" section: headings and the logos under each. */
class TrustController extends Controller
{
    public const ICONS = ['badge-check', 'landmark', 'network', 'award', 'shield', 'handshake', 'globe', 'star'];

    public function index()
    {
        return view('admin.trust.index', ['groups' => TrustGroup::with('items')->orderBy('sort_order')->orderBy('id')->get(), 'icons' => self::ICONS]);
    }

    public function storeGroup(Request $request)
    {
        TrustGroup::create($this->groupData($request));

        return back()->with('success', 'Group added.');
    }

    public function updateGroup(Request $request, TrustGroup $group)
    {
        $group->update($this->groupData($request));

        return back()->with('success', 'Group saved.');
    }

    public function destroyGroup(TrustGroup $group)
    {
        $group->items->each(fn ($item) => Uploads::delete($item->logo));
        $group->delete();

        return back()->with('success', 'Group and its logos deleted.');
    }

    public function storeItem(Request $request)
    {
        $data = $this->itemData($request, true);
        TrustItem::create($data);

        return back()->with('success', 'Logo added.');
    }

    public function updateItem(Request $request, TrustItem $item)
    {
        $old = $item->logo;
        $item->update($this->itemData($request, false));
        if ($item->logo !== $old) {
            Uploads::delete($old);
        }

        return back()->with('success', 'Logo saved.');
    }

    public function destroyItem(TrustItem $item)
    {
        Uploads::delete($item->logo);
        $item->delete();

        return back()->with('success', 'Logo deleted.');
    }

    private function groupData(Request $request): array
    {
        $data = $request->validate(['title' => 'required|string|max:120', 'icon' => 'required|in:'.implode(',', self::ICONS), 'sort_order' => 'nullable|integer']);
        $data['sort_order'] = $data['sort_order'] ?? 0;

        return $data;
    }

    private function itemData(Request $request, bool $new): array
    {
        $data = $request->validate([
            'trust_group_id' => 'required|exists:trust_groups,id',
            'name'           => 'required|string|max:120',
            'subtitle'       => 'nullable|string|max:120',
            'url'            => 'nullable|url:http,https|max:500',
            'sort_order'     => 'nullable|integer',
            'logo'           => ($new ? 'required|' : 'nullable|').Uploads::LOGO_RULE,
        ]);
        unset($data['logo']);
        if ($request->hasFile('logo')) {
            $data['logo'] = Uploads::store($request->file('logo'), 'trust');
        }
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['is_published'] = $request->boolean('is_published');

        return $data;
    }
}
