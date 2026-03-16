<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\WaitlistFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Waitlist extends Model
{
    /** @use HasFactory<WaitlistFactory> */
    use HasFactory;

    public const string SESSION_INVITE_KEY = 'waitlist_invite_token';

    protected $fillable = [
        'email',
        'name',
        'referral_token',
        'invite_token',
        'referred_by_id',
        'position',
    ];

    protected $casts = [
        'invited_at' => 'datetime',
        'redeemed_at' => 'datetime',
        'position' => 'integer',
    ];

    /** @return BelongsTo<Waitlist, $this> */
    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(Waitlist::class, 'referred_by_id');
    }

    /** @return HasMany<Waitlist, $this> */
    public function referrals(): HasMany
    {
        return $this->hasMany(Waitlist::class, 'referred_by_id');
    }

    public function isInvited(): bool
    {
        return $this->invited_at !== null;
    }
}
