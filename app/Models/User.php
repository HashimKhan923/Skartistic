<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    public const STATUSES = ['active' => 'Active', 'inactive' => 'Deactivated', 'suspended' => 'Suspended'];

    private ?Collection $activeGrants = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'avatar',
        'designation',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'access_expires_at' => 'datetime',
            'last_login_at' => 'datetime',
            'must_change_password' => 'boolean',
            'notify_mutes' => 'array',
        ];
    }

    public function accessRole()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function grants()
    {
        return $this->hasMany(AccessGrant::class);
    }

    public function isSuper(): bool
    {
        return $this->role_id ? (bool) $this->accessRole?->is_super : in_array($this->role, ['admin', 'super_admin']);
    }

    public function isActive(): bool
    {
        return ($this->status ?? 'active') === 'active' && ! $this->access_expires_at?->isPast() && ($this->role_id || $this->isSuper());
    }

    /** @return array<int, string> every ability this person holds right now, temporary ones included */
    public function abilities(): array
    {
        return array_values(array_unique(array_merge($this->accessRole?->permissions ?? [], $this->activeGrants()->pluck('ability')->filter()->all())));
    }

    /** The one question every permission check comes down to, for example allowed('invoice.view'). */
    public function allowed(string $ability): bool
    {
        return $this->isSuper() || in_array($ability, $this->abilities(), true);
    }

    /** "all" or "assigned": how many of a section's records this person sees. */
    public function scopeOf(string $section): string
    {
        return $this->isSuper() ? 'all' : ($this->accessRole?->scopes[$section] ?? 'all');
    }

    /** @return array<int, int> ids of records shared with this person one by one */
    public function grantedRecords(string $type): array
    {
        return $this->activeGrants()->where('subject_type', $type)->pluck('subject_id')->all();
    }

    /** Nobody may manage a person who has access they do not have themselves, and nobody manages their own access. */
    public function canManage(User $other): bool
    {
        if ($this->is($other)) {
            return false;
        }

        return $this->isSuper() || (! $other->isSuper() && $this->covers($other->abilities(), $other->accessRole?->scopes ?? []));
    }

    /** True when this set of access is no wider than this person's own, in actions and in which records it reaches. */
    public function covers(array $abilities, array $scopes = []): bool
    {
        if ($this->isSuper()) {
            return true;
        }
        if (array_diff($abilities, $this->abilities())) {
            return false;
        }
        foreach (config('access.sections') as $key => $section) {
            if (! empty($section['scoped']) && in_array("$key.view", $abilities) && ($scopes[$key] ?? 'all') === 'all' && $this->scopeOf($key) !== 'all') {
                return false;
            }
        }

        return true;
    }

    private function activeGrants(): Collection
    {
        return $this->activeGrants ??= $this->grants()->active()->get();
    }
}
