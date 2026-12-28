<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailAccount;
use App\Models\Notice;
use App\Models\PushDevice;
use App\Support\Notices;
use App\Support\Push;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Everyone's own notifications, on every page limited to the signed-in person. */
class NoticeController extends Controller
{
    private function mine()
    {
        return Notice::where('user_id', auth()->id())->where('bell', true);
    }

    public function index(Request $request)
    {
        $f = $request->validate(['show' => 'nullable|in:unread,open,done,archived', 'category' => ['nullable', Rule::in(array_keys(config('notify.categories')))]]);
        Notices::sync($request->user());
        Notices::lend();
        $show = $f['show'] ?? 'open';
        $in = fn (string $k) => match ($k) {
            'archived' => $this->mine()->whereNotNull('archived_at'),
            'done'     => $this->mine()->whereNotNull('closed_at')->whereNull('archived_at'),
            'unread'   => $this->mine()->whereNull('closed_at')->whereNull('archived_at')->whereNull('read_at'),
            default    => $this->mine()->whereNull('closed_at')->whereNull('archived_at'),
        };

        return view('admin.notices.index', [
            'show' => $show, 'last' => (int) $in('open')->max('id'), 'category' => $f['category'] ?? null, 'counts' => ['open' => $in('open')->count(), 'unread' => $in('unread')->count()],
            'notices' => $in($show)->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))->orderByDesc($show === 'done' ? 'closed_at' : 'told_at')->orderByDesc('id')->paginate(30)->withQueryString(),
            'devices' => PushDevice::where('user_id', auth()->id())->latest()->get(), 'mutes' => $request->user()->notify_mutes ?? [], 'mailbox' => (bool) EmailAccount::main(), 'key' => rescue(fn () => Push::publicKey()),
        ]);
    }

    public function change(Request $request, int $notice)
    {
        $do = $request->validate(['do' => 'required|in:read,unread,archive,restore'])['do'];
        $n = Notice::where('user_id', auth()->id())->findOrFail($notice);
        $n->update(match ($do) {
            'read' => ['read_at' => $n->read_at ?? now()], 'unread' => ['read_at' => null],
            'archive' => ['archived_at' => now(), 'read_at' => $n->read_at ?? now()], 'restore' => ['archived_at' => null],
        });

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', ['read' => 'Marked as read.', 'unread' => 'Marked as unread.', 'archive' => 'Archived. You are not reminded of it again.', 'restore' => 'It is back in your list.'][$do]);
    }

    /** Only what this person had on the screen: something that arrives in the same second stays unread. */
    public function readAll(Request $request)
    {
        $last = $request->validate(['last' => 'required|integer'])['last'];
        $this->mine()->whereNull('read_at')->where('id', '<=', $last)->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'Everything is marked as read.');
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['on' => 'nullable|array', 'on.*' => 'array', 'on.*.*' => Rule::in($all = array_keys(config('notify.categories')))]);
        $user = $request->user();
        $user->forceFill(['notify_mutes' => array_filter(['email' => array_values(array_diff($all, $data['on']['email'] ?? [])), 'push' => array_values(array_diff($all, $data['on']['push'] ?? []))])])->save();

        return redirect()->to(route('admin.notices.index').'#settings')->with('success', 'Your settings are saved.');
    }

    /* ── Phones and browsers ── */

    public function device(Request $request)
    {
        $data = $request->validate(['endpoint' => 'required|string|max:1500', 'name' => 'nullable|string|max:100']);
        if (! Push::allowed($data['endpoint'])) {
            return response()->json(['message' => 'This browser uses a notification service that is not supported.'], 422);
        }
        // A browser belongs to whoever switched it on last
        PushDevice::updateOrCreate(['hash' => hash('sha256', $data['endpoint'])], ['endpoint' => $data['endpoint'], 'user_id' => auth()->id(), 'name' => $data['name'] ?? 'Browser']);
        PushDevice::where('user_id', auth()->id())->latest('id')->skip(10)->take(50)->get()->each->delete();

        return response()->json(['ok' => true]);
    }

    public function testDevice(Request $request)
    {
        [$state, $why] = Push::wake($request->user());

        return $state === 'sent' ? response()->json(['message' => 'Sent. It should appear within a few seconds.']) : response()->json(['message' => $why], 422);
    }

    public function dropDevice(Request $request)
    {
        $data = $request->validate(['endpoint' => 'nullable|string|max:1500', 'id' => 'nullable|integer']);
        PushDevice::where('user_id', auth()->id())->where(fn ($q) => isset($data['endpoint']) ? $q->where('hash', hash('sha256', $data['endpoint'])) : $q->whereKey($data['id'] ?? 0))->delete();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'This device gets no more notifications.');
    }

    /** What the woken browser shows. It says who the device belongs to, so a shared computer never shows someone else's news. */
    public function latest(Request $request)
    {
        $user = $request->user();
        abort_unless(PushDevice::where('user_id', $user->id)->where('hash', (string) $request->header('X-Device'))->exists(), 404);
        $new = Notice::where('user_id', $user->id)->whereNull('closed_at')->whereNull('archived_at')->whereNull('read_at')->whereExists(fn ($q) => $q->from('notice_sends')->whereColumn('notice_id', 'notices.id')->where('channel', 'push')->where(fn ($w) => $w->where('sent_at', '>', now()->subMinutes(30))->orWhere(fn ($x) => $x->where('status', 'queued')->where('next_at', '<=', now()))));
        $n = (clone $new)->count();
        $one = $new->orderByRaw("case tone when 'bad' then 0 when 'warn' then 1 else 2 end")->latest('id')->first();

        return response()->json(! $one ? ['title' => 'SK Artistic dashboard', 'body' => 'Notifications work on this device.', 'url' => route('admin.notices.index', [], false)]
            : ['title' => $one->title, 'body' => $one->sub.($n > 1 ? "\nand ".($n - 1).' more' : ''), 'url' => $n > 1 ? route('admin.notices.index', ['show' => 'unread'], false) : $one->url]);
    }
}
