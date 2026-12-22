<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubotProgram extends Model
{
    protected $table = 'subot_programs';

    protected $fillable = [
        'source_system',
        'external_program_id',
        'name',
        'sumber_diubah_pada',
        'disinkronkan_pada',
    ];

    protected function casts(): array
    {
        return [
            'external_program_id' => 'integer',
            'sumber_diubah_pada' => 'datetime',
            'disinkronkan_pada' => 'datetime',
        ];
    }
}
