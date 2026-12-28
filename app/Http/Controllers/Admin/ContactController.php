<?php

namespace App\Http\Controllers\Admin;

use App\Models\Contact;

class ContactController extends InboxController
{
    protected function about(): array
    {
        return [Contact::class, 'admin.contacts', 'Contact Messages', 'message', 'messages'];
    }

    public function show(Contact $contact)
    {
        $contact->update(['is_read' => true]);

        return view('admin.contacts.show', compact('contact'));
    }

    public function destroy(Contact $contact)
    {
        $contact->delete();

        return redirect()->route('admin.contacts.index', $contact->is_spam ? ['show' => 'spam'] : [])->with('success', 'Message deleted.');
    }
}
