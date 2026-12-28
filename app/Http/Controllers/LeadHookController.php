<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Integration;
use App\Support\Inbox;
use App\Support\Integrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** The address where another website or tool may leave an enquiry. The long secret in it is the key. */
class LeadHookController extends Controller
{
    public function __invoke(Request $request, string $token)
    {
        $i = Integration::for('leads');
        abort_unless($i->active && hash_equals((string) $i->get('token'), $token), 404);
        $v = Validator::make($request->all(), ['id' => 'nullable|max:190', 'source' => 'nullable|string|max:60', 'name' => 'required|string|max:255', 'email' => 'required_without:phone|nullable|email|max:255', 'phone' => 'nullable|string|max:30',
            'subject' => 'nullable|string|max:255', 'service' => 'nullable|string|max:255', 'budget' => 'nullable|string|max:100', 'message' => 'nullable|string|max:5000']);
        if ($v->fails()) {
            Integrations::note('leads', false, 'Refused: '.$v->errors()->first());

            return response()->json(['ok' => false, 'errors' => $v->errors()], 422);
        }
        $data = $v->validated();
        $id = $data['id'] ?? null;
        if (is_scalar($id) && (string) $id !== '' && ! Integrations::firstTime((string) $id)) {
            return response()->json(['ok' => true, 'repeated' => true]);
        }
        $m = new Contact(['email' => $data['email'] ?? '', 'message' => $data['message'] ?? 'No message was sent along.'] + array_diff_key($data, ['id' => 1, 'source' => 1]));
        $m->forceFill(['source' => $data['source'] ?? 'Another tool']);
        Inbox::take($m);
        Integrations::note('leads', true, 'Received from '.$m->source.($m->is_spam ? ', sorted as spam' : ''), true);

        return response()->json(['ok' => true]);
    }
}
