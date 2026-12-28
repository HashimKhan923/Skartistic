<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Spam;
use Illuminate\Http\Request;

/** What messages and audit requests have in common: folders, spam and doing several at once. */
abstract class InboxController extends Controller
{
    /** @return array{0: class-string, 1: string, 2: string, 3: string, 4: string} model, route, title, one, many */
    abstract protected function about(): array;

    public function index(Request $request)
    {
        [$model, $route, $title, $one, $many] = $this->about();
        $f = $request->validate(['show' => 'nullable|in:unread,spam', 'q' => 'nullable|string|max:100']);
        $show = $f['show'] ?? 'inbox';
        $like = '%'.addcslashes($f['q'] ?? '', '%_\\').'%';
        $items = $model::query()->when($show === 'spam', fn ($q) => $q->spam(), fn ($q) => $q->genuine())->when($show === 'unread', fn ($q) => $q->where('is_read', false))
            ->when($f['q'] ?? null, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere($model === \App\Models\Contact::class ? 'message' : 'website_url', 'like', $like)))
            ->latest()->latest('id')->paginate(25)->withQueryString();

        return view('admin.inbox.index', compact('items', 'show', 'route', 'title', 'one', 'many') + ['q' => $f['q'] ?? '', 'counts' => ['unread' => $model::genuine()->where('is_read', false)->count(), 'spam' => $model::spam()->count()], 'unsorted' => $model::genuine()->whereNull('spam_checked_at')->count()]);
    }

    /** Several messages at once, or the whole Spam folder. */
    public function move(Request $request)
    {
        [$model, , , $one, $many] = $this->about();
        $data = $request->validate(['do' => 'required|in:spam,ok,read,unread,delete,empty', 'ids' => 'required_unless:do,empty|array|max:200', 'ids.*' => 'integer']);
        abort_if(in_array($data['do'], ['delete', 'empty']) && ! $request->user()->allowed('messages.delete'), 403);
        $q = $data['do'] === 'empty' ? $model::spam() : $model::whereKey($data['ids']);
        $n = (clone $q)->count();
        match ($data['do']) {
            'spam' => $q->update(['is_spam' => true, 'spam_why' => 'Marked by '.$request->user()->name, 'spam_checked_at' => now()]),
            'ok' => $q->update(['is_spam' => false, 'spam_why' => null, 'spam_checked_at' => now()]),
            'read' => $q->update(['is_read' => true]), 'unread' => $q->update(['is_read' => false]),
            default => $q->delete(),
        };
        $what = $n.' '.($n === 1 ? $one : $many);
        if (! in_array($data['do'], ['read', 'unread'])) {
            Audit::record(['spam' => 'marked_spam', 'ok' => 'marked_genuine'][$data['do']] ?? 'deleted', null, $what);
        }

        return back()->with('success', $what.' '.['spam' => 'moved to Spam. The same sender goes there from now on.', 'ok' => 'moved to the inbox. This sender is trusted from now on.', 'read' => 'marked as read.', 'unread' => 'marked as unread.', 'delete' => 'deleted.', 'empty' => 'deleted.'][$data['do']]);
    }

    /** Runs the filter over what came in before there was one. */
    public function sift()
    {
        [$model, , , $one, $many] = $this->about();
        $n = 0;
        foreach ($model::genuine()->whereNull('spam_checked_at')->lazyById(200) as $m) {
            if (Spam::sort($m)) {
                $m->saveQuietly();
                $n++;
            }
        }
        $n && Audit::record('marked_spam', null, "$n ".($n === 1 ? $one : $many).' by the filter');

        return back()->with('success', $n ? "$n ".($n === 1 ? $one : $many).' moved to Spam. Nothing was deleted, so have a look there.' : 'No spam found.');
    }
}
