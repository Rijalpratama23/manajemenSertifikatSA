<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Peserta extends Model
{
    const CREATED_AT = 'dibuat_pada';

    const UPDATED_AT = 'diubah_pada';

    protected $table = 'peserta';

    protected $primaryKey = 'id_peserta';

    protected $fillable = [
        'id_eksternal',
        'lms_skillin_user_id',
        'sumber',
        'status_sumber',
        'terdaftar_kursus',
        'disinkronkan_pada',
        'sumber_diubah_pada',
        'nis',
        'nama',
        'tempat_lahir',
        'tanggal_lahir',
        'email',
        'asal_instansi',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
            'lms_skillin_user_id' => 'integer',
            'terdaftar_kursus' => 'boolean',
            'disinkronkan_pada' => 'datetime',
            'sumber_diubah_pada' => 'datetime',
        ];
    }

    public function sertifikat(): HasMany
    {
        return $this->hasMany(Sertifikat::class, 'id_peserta', 'id_peserta');
    }

    public function skillinCertificates(): HasMany
    {
        return $this->hasMany(SkillinCertificate::class, 'id_peserta', 'id_peserta');
    }

    public function jenisSertifikat(): BelongsToMany
    {
        return $this->belongsToMany(
            JenisSertifikat::class,
            'peserta_jenis_sertifikat',
            'id_peserta',
            'id_jenis',
            'id_peserta',
            'id_jenis',
        );
    }

    public function skillinPrograms(): BelongsToMany
    {
        return $this->belongsToMany(
            SkillinProgram::class,
            'skillin_certificates',
            'id_peserta',
            'skillin_program_id',
            'id_peserta',
            'id',
        )->withPivot('external_certificate_id', 'issued_at');
    }
}
