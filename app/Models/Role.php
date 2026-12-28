<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    protected $fillable = ['name', 'description', 'permissions', 'scopes'];

    protected $casts = ['permissions' => 'array', 'scopes' => 'array', 'is_super' => 'boolean'];

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
