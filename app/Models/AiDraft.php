<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Something the assistant prepared. It becomes real only when the person presses the button. */
class AiDraft extends Model
{
    /** kind => name, icon, button, the permission it needs */
    public const KINDS = [
        'task'      => ['Task', 'check-square', 'Create this task', 'tasks.create'],
        'email'     => ['Email', 'mail', 'Open and check', 'clientmail.create'],
        'proposal'  => ['Proposal', 'file-text', 'Create as draft', 'proposal.create'],
        'quotation' => ['Quotation', 'calculator', 'Create as draft', 'quotation.create'],
        'article'   => ['Knowledge Base page', 'book', 'Open and check', 'knowledge.view'],
    ];

    protected $guarded = [];

    protected $casts = ['data' => 'encrypted:array', 'decided_at' => 'datetime'];
}
