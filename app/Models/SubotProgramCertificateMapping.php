<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubotProgramCertificateMapping extends Model
{
    protected $table = 'subot_program_certificate_mappings';

    protected $fillable = [
        'source_system',
        'external_program_id',
        'external_level_id',
        'id_jenis',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'external_program_id' => 'integer',
            'external_level_id' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function jenisSertifikat(): BelongsTo
    {
        return $this->belongsTo(JenisSertifikat::class, 'id_jenis', 'id_jenis');
    }
}
