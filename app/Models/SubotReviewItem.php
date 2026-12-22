<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubotReviewItem extends Model
{
    protected $table = 'subot_review_items';

    protected $fillable = [
        'source_system',
        'sync_run_id',
        'stream',
        'issue_code',
        'severity',
        'entity_type',
        'external_entity_id',
        'conflicting_external_id',
        'field_name',
        'actual_length',
        'max_allowed_length',
        'value_sha256',
        'metadata_json',
        'status',
        'resolution_note',
        'resolved_by',
        'resolved_at',
        'first_seen_at',
        'last_seen_at',
        'occurrence_count',
    ];

    protected function casts(): array
    {
        return [
            'metadata_json' => 'array',
            'actual_length' => 'integer',
            'max_allowed_length' => 'integer',
            'occurrence_count' => 'integer',
            'resolved_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(SubotSyncRun::class, 'sync_run_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'resolved_by', 'id_admin');
    }
}
