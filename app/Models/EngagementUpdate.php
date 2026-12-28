<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What happened on outsourced work: progress, reviews, requested changes and the final approval. */
class EngagementUpdate extends Model
{
    protected $fillable = ['engagement_id', 'user_id', 'kind', 'body'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
