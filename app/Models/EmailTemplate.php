<?php

namespace App\Models;

use App\Support\EmailDesign;
use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    protected $fillable = ['name', 'category', 'subject', 'preheader', 'mode', 'design', 'html', 'version', 'created_by', 'updated_by'];

    protected $attributes = ['mode' => 'blocks', 'category' => 'newsletter', 'version' => 1];

    protected $casts = ['design' => 'array'];

    public function workflows()
    {
        return $this->hasMany(EmailWorkflow::class, 'template_id');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The finished HTML, with the fields still in it. */
    public function render(?string $preheader = null): string
    {
        return $this->mode === 'html' ? EmailDesign::ownHtml((string) $this->html, $preheader ?? $this->preheader) : EmailDesign::html($this->design ?? [], $preheader ?? $this->preheader);
    }

    /** The words of a button that leads nowhere. Such a button is left out of the email. */
    public function deadButton(): ?string
    {
        foreach ($this->mode === 'blocks' ? ($this->design['sections'] ?? []) : [] as $s) {
            foreach (array_merge(...array_values($s['columns'] ?? [])) as $b) {
                if (in_array($b['type'] ?? '', ['button', 'banner']) && trim($b['label'] ?? '') !== '' && in_array(trim($b['url'] ?? ''), ['', 'https://'])) {
                    return $b['label'];
                }
            }
        }

        return null;
    }

    public function activityUrl(): string
    {
        return route('admin.email.templates.edit', $this->id, false);
    }
}
