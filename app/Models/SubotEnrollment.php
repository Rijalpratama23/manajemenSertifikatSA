<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubotEnrollment extends Model
{
    protected $table = 'subot_enrollments';

    protected $fillable = [
        'source_system',
        'id_peserta',
        'student_external_id',
        'enrollment_type',
        'external_enrollment_id',
        'source_reference_id',
        'external_program_id',
        'external_level_id',
        'external_class_id',
        'status_sumber',
        'tanggal_mulai',
        'tanggal_berakhir',
        'enrollment_updated_at',
        'membership_updated_at',
        'subscription_updated_at',
        'sumber_diubah_pada',
        'relation_valid',
        'content_hash',
        'disinkronkan_pada',
    ];

    protected function casts(): array
    {
        return [
            'external_enrollment_id' => 'integer',
            'source_reference_id' => 'integer',
            'external_program_id' => 'integer',
            'external_level_id' => 'integer',
            'external_class_id' => 'integer',
            'tanggal_mulai' => 'date',
            'tanggal_berakhir' => 'date',
            'enrollment_updated_at' => 'datetime',
            'membership_updated_at' => 'datetime',
            'subscription_updated_at' => 'datetime',
            'sumber_diubah_pada' => 'datetime',
            'relation_valid' => 'boolean',
            'disinkronkan_pada' => 'datetime',
        ];
    }

    public function peserta(): BelongsTo
    {
        return $this->belongsTo(Peserta::class, 'id_peserta', 'id_peserta');
    }
}
