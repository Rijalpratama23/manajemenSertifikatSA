<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubotLevel extends Model
{
    protected $table = 'subot_levels';

    protected $fillable = [
        'source_system',
        'external_level_id',
        'external_program_id',
        'name',
        'sumber_diubah_pada',
        'disinkronkan_pada',
    ];

    protected function casts(): array
    {
        return [
            'external_level_id' => 'integer',
            'external_program_id' => 'integer',
            'sumber_diubah_pada' => 'datetime',
            'disinkronkan_pada' => 'datetime',
        ];
    }
}
