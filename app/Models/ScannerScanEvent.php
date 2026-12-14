<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScannerScanEvent extends Model
{
    protected $fillable = ['shop_id', 'pairing_session_id', 'barcode', 'context'];

    public function pairingSession(): BelongsTo
    {
        return $this->belongsTo(ScannerPairingSession::class, 'pairing_session_id');
    }
}
