<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class AuditLead extends Model {
    use Concerns\LogsActivity, Concerns\Screened;

    protected $fillable = [
        'name','email','phone','website_url','business_type',
        'budget_range','goals','services_needed','is_read'
    ];
    protected $casts = ['services_needed' => 'array', 'is_read' => 'boolean'];

    protected function activitySubject(): string { return 'lead'; }
    protected function activityAction(string $event): string { return $event === 'created' ? 'received' : $event; }
    public function activityUrl(): string { return route('admin.audit-leads.show', $this->id, false); }
}
