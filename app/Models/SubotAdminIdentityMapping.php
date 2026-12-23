<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubotAdminIdentityMapping extends Model
{
    protected $table = 'subot_admin_identity_mappings';

    protected $fillable = [
        'issuer',
        'subject',
        'admin_id',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id', 'id_admin');
    }
}
