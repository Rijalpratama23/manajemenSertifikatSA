<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SkillinProgram extends Model
{
    protected $table = 'skillin_programs';

    protected $fillable = [
        'external_program_id',
        'name',
        'has_template',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'external_program_id' => 'integer',
            'has_template' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(SkillinCertificate::class, 'skillin_program_id');
    }

    public function peserta(): BelongsToMany
    {
        return $this->belongsToMany(
            Peserta::class,
            'skillin_certificates',
            'skillin_program_id',
            'id_peserta',
            'id',
            'id_peserta',
        )->withPivot('external_certificate_id', 'issued_at');
    }
}
