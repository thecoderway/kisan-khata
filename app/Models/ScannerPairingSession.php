<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScannerPairingSession extends Model
{
    protected $fillable = [
        'session_uuid',
        'shop_id',
        'created_by',
        'pairing_token_hash',
        'device_secret_hash',
        'device_name',
        'expires_at',
        'paired_at',
        'last_seen_at',
        'disconnected_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'paired_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'camera_command_requested_at' => 'datetime',
            'camera_command_consumed_at' => 'datetime',
            'disconnected_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ScannerScanEvent::class, 'pairing_session_id');
    }

    public function isActive(): bool
    {
        return $this->disconnected_at === null && $this->expires_at->isFuture();
    }
}
