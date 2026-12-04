<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dosen extends Model
{
    use HasFactory;

    protected $table = 'dosens';

    protected $fillable = [
        'user_id',
        'nidn',
        'kuota',
        'terisi',
    ];

    protected $casts = [
        'kuota' => 'integer',
        'terisi' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pengajuans(): HasMany
    {
        return $this->hasMany(Pengajuan::class);
    }

    public function pembimbings(): HasMany
    {
        return $this->hasMany(Pembimbing::class);
    }

    public function sisaKuota(): int
    {
        return max(0, $this->kuota - $this->terisi);
    }
}
