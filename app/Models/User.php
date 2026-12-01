<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) ($this->is_active ?? true)
            && strtolower(trim((string) $this->role)) === 'admin';
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'is_active',
        'is_super_admin',
        'saas_tenant_id',
        'last_login_at',
        'last_login_ip',
        'password_reset_requested_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'pin_hash',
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
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
            'last_login_at' => 'datetime',
            'password_reset_requested_at' => 'datetime',
        ];
    }

    public function saasTenant(): BelongsTo
    {
        return $this->belongsTo(SaasTenant::class, 'saas_tenant_id');
    }

    public static function normalizePhone(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if ($digits === '' || $digits === null) {
            return null;
        }

        if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            return substr($digits, 2);
        }

        return $digits;
    }

    /**
     * @return list<string>
     */
    public static function phoneSearchCandidates(string $raw): array
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return [];
        }

        $candidates = [$digits];
        if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            $candidates[] = substr($digits, 2);
        } elseif (strlen($digits) === 10 || strlen($digits) === 11) {
            $candidates[] = '55'.$digits;
        }

        return array_values(array_unique($candidates));
    }

    public static function formatPhone(?string $digits): ?string
    {
        $clean = static::normalizePhone($digits);
        if (! $clean) {
            return null;
        }

        if (strlen($clean) === 11) {
            return sprintf('(%s) %s-%s', substr($clean, 0, 2), substr($clean, 2, 5), substr($clean, 7, 4));
        }

        if (strlen($clean) === 10) {
            return sprintf('(%s) %s-%s', substr($clean, 0, 2), substr($clean, 2, 4), substr($clean, 6, 4));
        }

        return $clean;
    }
}
