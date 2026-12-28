<?php

namespace App\Support;

use App\Mail\NewAuditMail;
use App\Mail\NewContactMail;
use App\Models\AuditLead;
use App\Models\Contact;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Everything visitors send comes in here: it is sorted, kept, and announced when it is not spam. */
class Inbox
{
    public static function take(Contact|AuditLead $m, ?Request $form = null): void
    {
        if (Spam::sort($m, $form)) {
            $m instanceof Contact && Spam::known($m) || $m->save();

            return;
        }
        $m->save();
        $m instanceof Contact
            ? ClientMail::enquiry($m, 'New website message', [['Name', $m->name], ['Email', $m->email], ['Phone', $m->phone], ['Subject', $m->subject], ['Service', $m->service], ['Budget', $m->budget], ['Message', $m->message]])
            : ClientMail::enquiry($m, 'New audit request', [['Name', $m->name], ['Email', $m->email], ['Phone', $m->phone], ['Website', $m->website_url]]);
        try {
            if ($to = Setting::get('site_email')) {
                Mail::to($to)->send($m instanceof Contact ? new NewContactMail($m) : new NewAuditMail($m));
            }
        } catch (\Exception $e) {
            Log::error('Website message mail failed: '.$e->getMessage());
        }
    }
}
