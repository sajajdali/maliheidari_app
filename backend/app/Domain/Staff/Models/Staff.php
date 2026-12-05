<?php

namespace App\Domain\Staff\Models;

use App\Domain\Clients\Models\Client;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class Staff extends Authenticatable
{
    use HasApiTokens, HasRoles, SoftDeletes;

    protected $table = 'staff';

    protected string $guard_name = 'staff';

    protected $fillable = [
        'name', 'username', 'password', 'mobile', 'avatar_path',
        'is_owner', 'is_active', 'must_change_password',
        'max_active_clients', 'assignment_mode', 'chat_from', 'chat_to',
        'failed_logins', 'locked_until', 'last_login_at', 'last_seen_at',
    ];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_owner' => 'boolean',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function assignedClients(): HasMany
    {
        return $this->hasMany(Client::class, 'assigned_staff_id');
    }

    public function hasScopedOnly(string $basePermission): bool
    {
        if ($this->is_owner || $this->can($basePermission)) {
            return false;
        }

        return $this->can($basePermission.'.own');
    }

    public function canAccessPermission(string $basePermission): bool
    {
        if ($this->is_owner) {
            return true;
        }

        return $this->can($basePermission) || $this->can($basePermission.'.own');
    }

    public function canAccessClient(Client $client, string $basePermission = 'clients.view'): bool
    {
        if ($this->is_owner || $this->can($basePermission)) {
            return true;
        }

        return $this->can($basePermission.'.own') && $client->assigned_staff_id === $this->id;
    }
}
