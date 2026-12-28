<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person's conversation with the assistant. Nobody else can open it. */
class AiChat extends Model
{
    protected $guarded = [];

    protected $casts = ['title' => 'encrypted', 'open' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function messages()
    {
        return $this->hasMany(AiMessage::class, 'chat_id')->orderBy('id');
    }

    public function drafts()
    {
        return $this->hasMany(AiDraft::class, 'chat_id')->orderBy('id');
    }
}
