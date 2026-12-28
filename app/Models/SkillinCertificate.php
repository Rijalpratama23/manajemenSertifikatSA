<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SkillinCertificate extends Model
{
    protected $table = 'skillin_certificates';

    protected $fillable = [
        'external_certificate_id',
        'id_peserta',
        'skillin_program_id',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'external_certificate_id' => 'integer',
            'issued_at' => 'date',
        ];
    }

    public function peserta(): BelongsTo
    {
        return $this->belongsTo(Peserta::class, 'id_peserta', 'id_peserta');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(SkillinProgram::class, 'skillin_program_id');
    }
}
