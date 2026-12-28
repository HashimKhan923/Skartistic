<?php

namespace App\Http\Controllers\Admin;

use App\Models\AuditLead;

class AuditLeadController extends InboxController
{
    protected function about(): array
    {
        return [AuditLead::class, 'admin.audit-leads', 'Free Audit Requests', 'request', 'requests'];
    }

    public function show(AuditLead $lead)
    {
        $lead->update(['is_read' => true]);

        return view('admin.audit-leads.show', compact('lead'));
    }

    public function destroy(AuditLead $lead)
    {
        $lead->delete();

        return redirect()->route('admin.audit-leads.index', $lead->is_spam ? ['show' => 'spam'] : [])->with('success', 'Request deleted.');
    }
}
