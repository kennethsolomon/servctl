<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DatabaseUser extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'database_id',
        'username',
        'password_encrypted',
    ];

    protected $hidden = [
        'password_encrypted',
    ];

    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }

    public function activityProperties(): array
    {
        return ['username' => $this->username];
    }
}
