<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One automatic email to clients: off, waiting for a check, or sent by itself. */
class EmailWorkflow extends Model
{
    protected $fillable = ['mode', 'template_id', 'account_id', 'days'];

    protected $casts = ['days' => 'array'];

    public function template()
    {
        return $this->belongsTo(EmailTemplate::class);
    }

    public function getLabelAttribute(): string
    {
        return config("email.workflows.$this->key.label");
    }
}
