<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailGroup extends Model
{
    protected $fillable = ['name'];

    public function contacts()
    {
        return $this->belongsToMany(EmailContact::class, 'email_contact_group', 'group_id', 'contact_id');
    }
}
