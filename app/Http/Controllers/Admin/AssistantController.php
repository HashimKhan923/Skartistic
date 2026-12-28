<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiChat;
use App\Models\AiDraft;
use App\Models\AiUsage;
use App\Models\Integration;
use App\Models\Setting;
use App\Support\Ai;
use App\Support\AiTalk;
use App\Support\AiTools;
use App\Support\Audit;
use App\Support\Integrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AssistantController extends Controller
{
    private function mine(Request $request, int $id): AiChat
    {
        return AiChat::where('user_id', $request->user()->id)->findOrFail($id);
    }

    public function index(Request $request, ?int $chat = null)
    {
        $user = $request->user();
        $c = $chat ? $this->mine($request, $chat) : null;
        $talk = new AiTalk($user);
        $rights = $talk->rights();

        return view('admin.assistant.index', ['chat' => $c, 'hidden' => $c && $talk->hidden($c), 'closed' => $c ? $talk->closed($c) : null, 'ready' => Ai::ready(), 'left' => max(0, Ai::daily() - Ai::asked($user)), 'full' => Ai::spent() >= Ai::budget(), 'ideas' => AiTalk::ideas($user),
            'chats' => AiChat::where('user_id', $user->id)->latest('updated_at')->limit(40)->get()->each(fn ($x) => $x->shown = $x->rights === $rights ? $x->title : 'Closed conversation')]);
    }

    public function ask(Request $request)
    {
        $data = $request->validate(['text' => 'required|string|max:4000', 'chat' => 'nullable|integer', 'after' => 'nullable|integer'], ['text.required' => 'Write a question first.', 'text.max' => 'A question can have up to 4,000 characters.']);
        $c = (new AiTalk($request->user()))->ask(isset($data['chat']) ? $this->mine($request, $data['chat']) : null, trim($data['text']));

        return $this->answer($c, $data['after'] ?? 0);
    }

    public function step(Request $request, int $chat)
    {
        $c = $this->mine($request, $chat);
        // The answer is kept even when the person closes the page meanwhile
        ignore_user_abort(true);
        @set_time_limit(200);
        (new AiTalk($request->user()))->step($c);

        return $this->answer($c->refresh(), $request->integer('after'));
    }

    private function answer(AiChat $c, int $after)
    {
        return response()->json(['chat' => $c->id, 'url' => route('admin.assistant.show', $c, false), 'more' => $c->open, 'last' => (int) $c->messages()->max('id'), 'html' => view('admin.assistant.thread', ['messages' => $c->messages()->where('id', '>', $after)->get(), 'drafts' => $c->open ? collect() : $c->drafts, 'chat' => $c])->render()]);
    }

    public function draft(Request $request, int $draft)
    {
        $do = $request->validate(['do' => 'required|in:accept,drop'])['do'];
        $go = DB::transaction(function () use ($request, $draft, $do) {
            $d = AiDraft::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($draft);
            $form = in_array($d->kind, ['email', 'article']);
            if ($d->status !== 'waiting' && ! ($form && $do === 'accept')) {
                throw new \DomainException('This draft was already '.($d->status === 'done' ? 'used' : 'dismissed').'.');
            }
            $go = $do === 'accept' ? AiTools::accept($d, $request->user()) : null;
            $d->update(['status' => $do === 'accept' ? 'done' : 'dropped', 'url' => $form ? null : $go, 'decided_at' => now()]);
            Audit::record($do === 'accept' ? 'ai_draft_accepted' : 'ai_draft_dismissed', null, AiDraft::KINDS[$d->kind][0].': '.($d->data['title'] ?? $d->data['subject']));

            return $go;
        });
        if (! $go) {
            return back()->with('success', 'Draft dismissed.');
        }

        return redirect($go)->with('success', session()->hasOldInput() ? 'Prepared by the assistant. Check it before you go on.' : 'Created from the draft of the assistant. Check it before you use it.');
    }

    public function destroy(Request $request, int $chat)
    {
        $this->mine($request, $chat)->delete();

        return redirect()->route('admin.assistant.index')->with('success', 'Conversation deleted.');
    }

    /* ── Key, limit and costs ── */

    public function settings()
    {
        $month = AiUsage::where('created_at', '>=', now()->startOfMonth());

        return view('admin.assistant.settings', ['i' => Integration::for('assistant'), 'ready' => Ai::ready(), 'model' => Ai::model(), 'budget' => Ai::budget(), 'daily' => Ai::daily(), 'spent' => Ai::spent(),
            'people' => (clone $month)->groupBy('user_id', 'user_name')->selectRaw("user_id, user_name, sum(case when question = 1 and state != 'failed' then 1 else 0 end) as questions, sum(cost) as cost")->orderByDesc('cost')->get(),
            'log' => AiUsage::latest('id')->paginate(20)]);
    }

    public function save(Request $request)
    {
        $data = $request->validate(['token' => 'nullable|string|max:300', 'model' => ['required', Rule::in(array_keys(config('assistant.models')))], 'budget' => 'required|numeric|min:1|max:1000', 'daily' => 'required|integer|min:1|max:500'], [], ['token' => 'key', 'budget' => 'monthly limit', 'daily' => 'daily limit']);
        $i = Integration::for('assistant');
        $token = trim($data['token'] ?? '') ?: (string) $i->get('token');
        if ($token !== '') {
            try {
                Ai::check($token, $data['model']);
            } catch (\DomainException $e) {
                Integrations::note('assistant', false, 'Not saved: '.$e->getMessage(), true);

                return back()->withInput($request->except('token'))->with('error', 'Not saved. '.$e->getMessage());
            }
            $i->forceFill(['active' => true, 'config' => ['token' => $token]])->save();
            Integrations::note('assistant', true, 'The key and the model were checked and work', true);
        }
        foreach (['model', 'budget', 'daily'] as $k) {
            Setting::set('assistant_'.$k, (string) $data[$k]);
        }

        return back()->with('success', $token === '' ? 'Saved. Add a key to switch the assistant on.' : 'Saved. The key was tried and works.');
    }

    public function disconnect()
    {
        $i = Integration::where('key', 'assistant')->firstOrFail();
        $i->forceFill(['active' => false, 'config' => null, 'last_error_at' => null, 'last_error' => null])->save();
        Integrations::note('assistant', true, 'Disconnected, key deleted', true);
        $i->forceFill(['last_ok_at' => null])->saveQuietly();

        return back()->with('success', 'Switched off. The saved key is deleted.');
    }
}
