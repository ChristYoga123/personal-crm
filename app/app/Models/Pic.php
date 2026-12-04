<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\PicFactory;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

#[Fillable(['client_id', 'user_id', 'name', 'email', 'whatsapp', 'is_active', 'deactivated_at'])]
class Pic extends Model
{
    /** @use HasFactory<PicFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    /**
     * Every PIC gets a login account with the client role, kept in sync with the PIC's name and email.
     */
    protected static function booted(): void
    {
        static::creating(function (Pic $pic): void {
            $pic->user()->associate($pic->resolveAccount());
        });

        static::updated(function (Pic $pic): void {
            if ($pic->wasChanged(['name', 'email']) && $pic->user !== null) {
                $pic->user->update($pic->only(['name', 'email']));
            }
        });
    }

    /**
     * Find the client account for this PIC's email, or create one with an unusable random password.
     *
     * @throws ValidationException when the email already belongs to an admin.
     */
    public function resolveAccount(): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => $this->email],
            ['name' => $this->name, 'password' => Str::random(64)],
        );

        if (! $user->wasRecentlyCreated && ! $user->isClient() && $user->roles()->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Email ini sudah dipakai akun admin.',
            ]);
        }

        $user->assignRole(Role::Client);

        return $user;
    }

    /**
     * Email the PIC a link to set their password in the client panel.
     */
    public function sendInvitation(): void
    {
        $user = $this->user;
        $token = Password::broker()->createToken($user);

        $notification = new ResetPassword($token);
        $notification->url = Filament::getPanel('client')->getResetPasswordUrl($token, $user);

        $user->notify($notification);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * The login account used by this PIC in the client panel.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    /**
     * @return HasMany<MagicLink, $this>
     */
    public function magicLinks(): HasMany
    {
        return $this->hasMany(MagicLink::class, 'pic_id');
    }

    /**
     * @return HasMany<Approval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class, 'pic_id');
    }

    /**
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_pic')
            ->using(ProjectPic::class)
            ->withPivot(['assigned_at', 'revoked_at'])
            ->withTimestamps();
    }
}
