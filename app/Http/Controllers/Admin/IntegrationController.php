<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Models\Client;
use App\Models\Integration;
use App\Support\CloudStore;
use App\Support\Integrations;
use App\Support\Offsite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IntegrationController extends Controller
{
    private const OWN = ['offsite', 'leads', 'instagram', 'whatsapp', 'payments', 'hosting'];

    public function index()
    {
        return view('admin.integrations.index', ['groups' => collect(Integrations::all())->groupBy('group', true)]);
    }

    public function show(Request $request, string $service)
    {
        abort_unless(in_array($service, self::OWN), 404);
        $user = $request->user();

        return view('admin.integrations.show', [
            'key' => $service, 's' => Integrations::all()[$service], 'i' => Integration::for($service), 'manage' => $user->allowed('integrations.settings'),
            'logs' => DB::table('integration_logs')->leftJoin('users', 'users.id', '=', 'integration_logs.user_id')->where('service', $service)->latest('integration_logs.id')->select('integration_logs.*', 'users.name as who')->paginate(15),
            'copies' => $service === 'offsite' ? Backup::whereNotNull('offsite_key')->latest('offsite_at')->limit(10)->get() : collect(),
            'people' => $service === 'whatsapp' && $user->allowed('clients.sensitive') ? Client::visibleTo($user)->whereNotNull('phone')->orderBy('name')->get(['id', 'name', 'company', 'phone'])->map(fn ($c) => ['name' => $c->name, 'number' => self::number($c->phone)])->filter(fn ($c) => $c['number'])->values() : collect(),
        ]);
    }

    /** WhatsApp wants the number with its country and without signs. A local number is taken as Pakistani. */
    private static function number(string $phone): ?string
    {
        $n = preg_replace('/\D/', '', $phone);
        $n = str_starts_with($n, '00') ? substr($n, 2) : (str_starts_with($n, '0') ? '92'.substr($n, 1) : $n);

        return strlen($n) >= 10 && strlen($n) <= 15 ? $n : null;
    }

    public function update(Request $request, string $service)
    {
        $i = Integration::for($service);
        if ($service === 'instagram') {
            $token = $request->validate(['token' => 'required|string|max:1000'])['token'];
            $i->forceFill(['active' => true, 'config' => ['token' => trim($token)]])->save();
        } elseif ($service === 'offsite') {
            $data = $request->validate(['endpoint' => 'required|url|max:200', 'region' => ['required', 'max:40', 'regex:/^[a-z0-9-]+$/'], 'bucket' => ['required', 'max:63', 'regex:/^[a-z0-9][a-z0-9.-]+$/'], 'folder' => ['nullable', 'max:100', 'regex:~^[\w/-]+$~'], 'days' => 'required|integer|min:7|max:3650', 'access' => ($i->get('key') ? 'nullable' : 'required').'|string|max:200', 'hidden' => ($i->get('secret') ? 'nullable' : 'required').'|string|max:300'],
                ['region.regex' => 'The region has only small letters, numbers and dashes, for example auto.', 'bucket.regex' => 'That is not a valid bucket name.', 'folder.regex' => 'The folder name has signs that do not work.'], ['access' => 'access key', 'hidden' => 'secret key', 'endpoint' => 'address']);
            if (! CloudStore::allowed($data['endpoint'])) {
                throw ValidationException::withMessages(['endpoint' => 'Use the https address of the storage, without the bucket name and without anything behind it.']);
            }
            // Another address must not receive the old keys
            if ($i->get('endpoint') && parse_url($i->get('endpoint'), PHP_URL_HOST) !== parse_url($data['endpoint'], PHP_URL_HOST) && (empty($data['access']) || empty($data['hidden']))) {
                throw ValidationException::withMessages(['access' => 'The address is different, so enter both keys again.']);
            }
            $config = ['endpoint' => rtrim($data['endpoint'], '/'), 'region' => $data['region'], 'bucket' => $data['bucket'], 'folder' => $data['folder'] ?? '', 'days' => (int) $data['days'], 'key' => $data['access'] ?? $i->get('key'), 'secret' => $data['hidden'] ?? $i->get('secret')];
            try {
                (new CloudStore($config))->check();
            } catch (\DomainException $e) {
                Integrations::note('offsite', false, 'Not saved: '.$e->getMessage(), true);

                return back()->withInput($request->except(['access', 'hidden']))->with('error', 'Not saved. '.$e->getMessage());
            }
            Integration::for('offsite')->forceFill(['active' => true, 'config' => $config])->save();
            // What lies in another bucket does not count as a copy in this one
            $same = $i->get('bucket') === $config['bucket'] && $i->get('endpoint') === $config['endpoint'];
            $same || Backup::whereNotNull('offsite_at')->update(['offsite_key' => null, 'offsite_at' => null]);
            Backup::whereNull('offsite_at')->update(['offsite_tries' => 0]);
            Integrations::note('offsite', true, 'Connected: writing, reading and deleting work', true);

            return back()->with('success', 'Connected. Writing, reading and deleting were tried and work.');
        } elseif ($service === 'leads') {
            // The address is shown this once
            return back()->with('address', route('hooks.leads', Integrations::newAddress()))->with('success', 'New address made. Copy it now; it is not shown again.');
        } else {
            abort(404);
        }

        return $this->check($service);
    }

    public function check(string $service)
    {
        abort_unless(in_array($service, ['offsite', 'instagram']), 404);
        [$ok, $note] = Integrations::check($service);

        return back()->with($ok ? 'success' : 'error', $note);
    }

    public function copy()
    {
        $b = Offsite::run(true);

        return back()->with('success', $b ? $b->number.' was copied and checked. Press again for the next one.' : 'The newest backups are already in the cloud, or there is none yet.');
    }

    public function destroy(string $service)
    {
        $i = Integration::where('key', $service)->whereIn('key', ['offsite', 'leads', 'instagram'])->firstOrFail();
        $i->forceFill(['active' => false, 'config' => null, 'last_error_at' => null, 'last_error' => null])->save();
        Integrations::note($service, true, 'Disconnected, keys deleted', true);
        $i->forceFill(['last_ok_at' => null])->saveQuietly();

        return back()->with('success', 'Disconnected. The saved keys are deleted.');
    }
}
