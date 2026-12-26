<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Career extends Model
{
        protected $fillable = [
        'title','department','location','type','experience',
        'summary','description','responsibilities','requirements',
        'benefits','apply_email','apply_url','deadline',
        'is_published','status','show_dot','sort_order',
    ];
 
    protected $casts = [
        'responsibilities' => 'array',
        'requirements'     => 'array',
        'benefits'         => 'array',
        'is_published'     => 'boolean',
        'show_dot'         => 'boolean',
        'deadline'         => 'date',
    ];

    protected $attributes = ['status' => 'open', 'show_dot' => true];

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** Where Apply leads. Null once the position is closed, so no page can offer it by accident. */
    public function applyUrl(): ?string
    {
        if (! $this->isOpen()) {
            return null;
        }
        if ($this->apply_url) {
            return $this->apply_url;
        }

        return $this->apply_email
            ? 'mailto:'.$this->apply_email.'?subject='.rawurlencode('Application: '.$this->title)
            : route('contact', ['role' => $this->id]);
    }
}
