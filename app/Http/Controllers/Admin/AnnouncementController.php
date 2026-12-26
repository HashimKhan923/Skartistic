<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Setting;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.announcements.index', [
            'announcements' => Announcement::orderBy('sort_order')->latest('id')->get(),
            'liveIds'       => Announcement::live()->pluck('id')->all(),
            'enabled'       => Setting::get('announcement_enabled', '1') === '1',
            'editing'       => $request->integer('edit') ? Announcement::find($request->integer('edit')) : null,
        ]);
    }

    public function store(Request $request)
    {
        Announcement::create($this->data($request));

        return redirect()->route('admin.announcements.index')->with('success', $request->boolean('is_published') ? 'Announcement published.' : 'Draft saved.');
    }

    public function update(Request $request, Announcement $announcement)
    {
        $announcement->update($this->data($request));

        return redirect()->route('admin.announcements.index')->with('success', 'Announcement updated.');
    }

    public function destroy(Announcement $announcement)
    {
        $announcement->delete();

        return redirect()->route('admin.announcements.index')->with('success', 'Announcement deleted.');
    }

    /** Publish or unpublish one announcement. */
    public function toggle(Announcement $announcement)
    {
        $announcement->update(['is_published' => ! $announcement->is_published]);

        return back()->with('success', $announcement->is_published ? 'Announcement published.' : 'Announcement hidden.');
    }

    /** The master switch for the whole bar. */
    public function enable(Request $request)
    {
        Setting::set('announcement_enabled', $request->boolean('enabled') ? '1' : '0');

        return back()->with('success', $request->boolean('enabled') ? 'Announcement bar turned on.' : 'Announcement bar turned off.');
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'message'    => 'required|string|max:300',
            'link_text'  => 'nullable|string|max:80',
            'link_url'   => ['nullable', 'required_with:link_text', 'string', 'max:500', 'regex:~^(https?://|/|mailto:|tel:|#)~i'],
            'bg_color'   => ['required', 'regex:/^#[0-9a-f]{6}$/i'],
            'text_color' => ['required', 'regex:/^#[0-9a-f]{6}$/i'],
            'link_color' => ['required', 'regex:/^#[0-9a-f]{6}$/i'],
            'align'      => 'required|in:left,center',
            'starts_at'  => 'nullable|date',
            'ends_at'    => 'nullable|date|after_or_equal:starts_at',
            'sort_order' => 'nullable|integer',
        ], ['link_url.regex' => 'The link must start with https:// or /.']);
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['is_dismissible'] = $request->boolean('is_dismissible');
        $data['is_published'] = $request->boolean('is_published');

        return $data;
    }
}
