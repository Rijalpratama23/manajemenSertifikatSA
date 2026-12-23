<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubotSyncRun extends Model
{
    protected $table = 'subot_sync_runs';

    protected $fillable = [
        'run_uuid',
        'source_system',
        'stream',
        'mode',
        'status',
        'window_start',
        'window_end',
        'pages_processed',
        'records_received',
        'records_upserted',
        'records_flagged',
        'started_at',
        'finished_at',
        'error_summary',
    ];

    protected function casts(): array
    {
        return [
            'window_start' => 'datetime',
            'window_end' => 'datetime',
            'pages_processed' => 'integer',
            'records_received' => 'integer',
            'records_upserted' => 'integer',
            'records_flagged' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function reviewItems(): HasMany
    {
        return $this->hasMany(SubotReviewItem::class, 'sync_run_id');
    }
}
