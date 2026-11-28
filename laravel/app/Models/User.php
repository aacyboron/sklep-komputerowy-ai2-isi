<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable;

    public $timestamps = false;

    protected $fillable = [
        'email',
        'password_hash',
        'first_name',
        'last_name',
        'phone',
        'is_Admin',
    ];

    protected $hidden = [
        'password_hash',
        'totp_secret',
    ];

    protected function casts(): array
    {
        return [
            'is_Admin' => 'boolean',
        ];
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array
    {
        return ['pwd' => $this->passwordTokenFingerprint()];
    }

    public function passwordTokenFingerprint(): string
    {
        return hash_hmac('sha256', (string) $this->password_hash . '|' . (string) $this->totp_secret, (string) config('app.key'));
    }
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }
}
