<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A comment on a bug, or a line of its history. */
class BugUpdate extends Model
{
    protected $fillable = ['bug_id', 'user_id', 'kind', 'body'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
