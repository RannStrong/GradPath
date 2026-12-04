<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'nama',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'role' => Role::class,
    ];

    public function dosen(): HasOne
    {
        return $this->hasOne(Dosen::class);
    }

    public function pengajuans(): HasMany
    {
        return $this->hasMany(Pengajuan::class, 'mahasiswa_id');
    }

    public function pembimbingAktif(): HasOne
    {
        return $this->hasOne(Pembimbing::class, 'mahasiswa_id')
            ->where('aktif', true);
    }

    public function isRole(Role $role): bool
    {
        return $this->role === $role;
    }

    public function isMahasiswa(): bool
    {
        return $this->isRole(Role::Mahasiswa);
    }

    public function isDosen(): bool
    {
        return $this->isRole(Role::Dosen);
    }

    public function isKaprodi(): bool
    {
        return $this->isRole(Role::Kaprodi);
    }
}
