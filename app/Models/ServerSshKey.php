<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerSshKey extends Model
{
    use HasFactory;

    protected $fillable = [
        'server_id',
        'public_key',
        'private_key_encrypted',
        'fingerprint',
    ];

    protected $hidden = [
        'private_key_encrypted',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
