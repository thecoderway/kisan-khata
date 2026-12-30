<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditIntegrityCheckpoint extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'upgraded_at' => 'immutable_datetime',
        ];
    }
}
