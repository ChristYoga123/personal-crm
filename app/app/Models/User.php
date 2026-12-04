<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'totp_secret'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUlids, Notifiable;

    /**
     * Roles and permissions always live on the web guard, also while the client panel's
     * "client" guard is active (both guards share the users table).
     */
    protected string $guard_name = 'web';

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
            'totp_secret' => 'encrypted',
            'totp_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * PIC profiles of this account; one person can be PIC for several clients.
     *
     * @return HasMany<Pic, $this>
     */
    public function pics(): HasMany
    {
        return $this->hasMany(Pic::class, 'user_id');
    }

    public function isClient(): bool
    {
        return $this->hasRole(Role::Client);
    }

    /**
     * Admins enter the admin panel; active PICs of active clients enter the client panel.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => ! $this->isClient() && $this->roles()->exists(),
            'client' => $this->isClient() && $this->pics()
                ->where('is_active', true)
                ->whereRelation('client', 'is_active', true)
                ->exists(),
            default => false,
        };
    }
}
