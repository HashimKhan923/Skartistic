<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Contact extends Model {
    use Concerns\LogsActivity, Concerns\Screened;

    protected $fillable = ['name','email','phone','subject','service','budget','message','is_read'];

    protected function activitySubject(): string { return 'message'; }
    protected function activityAction(string $event): string { return $event === 'created' ? 'received' : $event; }
    public function activityUrl(): string { return route('admin.contacts.show', $this->id, false); }
}
