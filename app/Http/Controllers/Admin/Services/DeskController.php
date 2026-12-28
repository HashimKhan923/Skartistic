<?php

namespace App\Http\Controllers\Admin\Services;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Project;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What contracts, renewals and outsourced work share: choosing linked records and reading a cycle. */
abstract class DeskController extends Controller
{
    /** Lists for the pickers, limited to what this person may see. */
    protected function lists($record): array
    {
        $user = auth()->user();

        return [
            'clients'  => Client::visibleTo($user)->orderBy('name')->get(['id', 'name', 'company']),
            'projects' => Project::visibleTo($user)->with('client:id,name')->orderBy('name')->get(['id', 'name', 'client_id']),
            'vendors'  => $user->allowed('vendors.view') ? Vendor::where(fn ($q) => $q->where('status', 'active')->orWhere('id', $record->vendor_id))->orderBy('name')->get(['id', 'name', 'business_name']) : collect(),
        ];
    }

    /** Checks linked records. One that this person cannot see stays as it is; a project brings its own client. */
    protected function link(Request $request, array $data, $record): array
    {
        $user = $request->user();
        foreach (['client_id' => Client::class, 'project_id' => Project::class] as $key => $model) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            if ($record->$key && ! $model::visibleTo($user)->whereKey($record->$key)->exists()) {
                $data[$key] = $record->$key;
            } elseif ($data[$key] && ! $model::visibleTo($user)->whereKey($data[$key])->exists()) {
                throw ValidationException::withMessages([$key => 'Choose the '.str_replace('_id', '', $key).' from the list.']);
            }
        }
        $owner = ! empty($data['project_id']) ? Project::whereKey($data['project_id'])->value('client_id') : null;
        if ($owner && array_key_exists('client_id', $data)) {
            if ($data['client_id'] && (int) $data['client_id'] !== (int) $owner) {
                throw ValidationException::withMessages(['project_id' => 'This project belongs to a different client.']);
            }
            $data['client_id'] = $owner;
        }

        return $data;
    }

    protected function vendorRules(bool $required = false): array
    {
        return ['vendor_id' => [$required ? 'required_without:new_vendor' : 'nullable', 'nullable', Rule::exists('vendors', 'id')], 'new_vendor' => 'nullable|string|max:255'];
    }

    /** A name typed under "New" becomes a vendor, unless that vendor already exists. */
    protected function vendor(Request $request, array $data, $record, string $type): array
    {
        $new = trim((string) ($data['new_vendor'] ?? ''));
        unset($data['new_vendor']);
        if (! $request->user()->allowed('vendors.view')) {
            $data['vendor_id'] = $record->vendor_id;
        } elseif ($new !== '' && $request->user()->allowed('vendors.create')) {
            $data['vendor_id'] = (Vendor::where('name', $new)->first() ?? Vendor::create(['name' => $new, 'type' => $type]))->id;
        }

        return $data;
    }

    protected function cycleRules(): array
    {
        return ['cycle' => ['required', Rule::in(array_keys(config('work.cycles')))], 'every' => 'required_if:cycle,custom|nullable|integer|min:1|max:120', 'unit' => ['required_if:cycle,custom', 'nullable', Rule::in(array_keys(config('work.units')))]];
    }

    protected function cycle(array $data): array
    {
        if ($data['cycle'] !== 'custom') {
            [, $data['every'], $data['unit']] = config('work.cycles')[$data['cycle']];
        } elseif ($data['unit'] === 'day' && $data['every'] < 7) {
            throw ValidationException::withMessages(['every' => 'The shortest cycle is 7 days.']);
        }
        unset($data['cycle']);

        return $data;
    }

    protected function like(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }
}
