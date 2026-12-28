<?php

namespace App\Models\Concerns;

/** Messages from the website that may be spam. */
trait Screened
{
    public function initializeScreened(): void
    {
        $this->mergeCasts(['is_spam' => 'boolean', 'spam_checked_at' => 'datetime']);
    }

    public function scopeGenuine($q)
    {
        return $q->where($this->getTable().'.is_spam', false);
    }

    public function scopeSpam($q)
    {
        return $q->where($this->getTable().'.is_spam', true);
    }
}
