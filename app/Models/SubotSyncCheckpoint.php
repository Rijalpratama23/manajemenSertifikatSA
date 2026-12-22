<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubotSyncCheckpoint extends Model
{
    protected $table = 'subot_sync_checkpoints';

    protected $fillable = [
        'source_system',
        'stream',
        'last_committed_watermark',
        'active_run_uuid',
        'active_cursor',
        'active_window_end',
        'last_full_reconcile_at',
    ];

    protected function casts(): array
    {
        return [
            'last_committed_watermark' => 'datetime',
            'active_window_end' => 'datetime',
            'last_full_reconcile_at' => 'datetime',
        ];
    }
}
