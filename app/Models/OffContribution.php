<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OffContribution extends Model
{
    public const TO_SEND = 'to_send';

    public const DISCARDED = 'discarded';

    protected $primaryKey = 'barcode';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $fillable = ['barcode', 'status', 'decided_by', 'decided_at', 'note'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }
}
