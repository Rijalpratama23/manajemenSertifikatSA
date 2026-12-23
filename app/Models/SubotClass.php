<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubotClass extends Model
{
    protected $table = 'subot_classes';

    protected $fillable = [
        'source_system',
        'external_class_id',
        'name',
        'sumber_diubah_pada',
        'disinkronkan_pada',
    ];

    protected function casts(): array
    {
        return [
            'external_class_id' => 'integer',
            'sumber_diubah_pada' => 'datetime',
            'disinkronkan_pada' => 'datetime',
        ];
    }
}
