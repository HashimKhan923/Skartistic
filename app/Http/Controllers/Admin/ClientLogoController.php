<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClientLogo;
use App\Support\Uploads;
use Illuminate\Http\Request;

class ClientLogoController extends Controller
{
    public function index()
    {
        $logos = ClientLogo::orderBy('sort_order')->get();
        return view('admin.client-logos.index', compact('logos'));
    }

    public function create()
    {
        return view('admin.client-logos.form');
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'logo' => 'required|'.Uploads::LOGO_RULE,
        ]);

        ClientLogo::create([
            'name'        => $request->name,
            'logo'        => Uploads::store($request->file('logo'), 'clients'),
            'website_url' => $request->website_url,
            'is_published'=> $request->boolean('is_published'),
            'sort_order'  => $request->input('sort_order', 0),
        ]);

        return redirect()->route('admin.client-logos.index')->with('success', 'Logo added!');
    }

    public function edit(ClientLogo $clientLogo)
    {
        return view('admin.client-logos.form', ['logo' => $clientLogo]);
    }

    public function update(Request $request, ClientLogo $clientLogo)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'logo' => 'nullable|'.Uploads::LOGO_RULE,
        ]);
        $data = $request->only(['name','website_url']);
        $data['sort_order'] = $request->input('sort_order') ?? 0;
        $data['is_published'] = $request->boolean('is_published');
        if ($request->hasFile('logo')) {
            $data['logo'] = Uploads::store($request->file('logo'), 'clients');
        }
        $clientLogo->update($data);
        return redirect()->route('admin.client-logos.index')->with('success', 'Logo updated!');
    }

    public function destroy(ClientLogo $clientLogo)
    {
        $clientLogo->delete();
        return back()->with('success', 'Logo deleted!');
    }
}