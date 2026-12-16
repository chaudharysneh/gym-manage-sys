<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Member extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['messaging_consent' => 'boolean'];

    public function memberships()
    {
        return $this->hasMany(Membership::class);
    }

    public function currentMembership()
    {
        return $this->hasOne(Membership::class)->ofMany(
            ['start_date' => 'max', 'id' => 'max'],
            fn ($query) => $query->where('start_date', '<=', today()->toDateString())
        );
    }

    public function nextMembership()
    {
        return $this->hasOne(Membership::class)->ofMany(
            ['start_date' => 'min', 'id' => 'min'],
            fn ($query) => $query->where('start_date', '>', today()->toDateString())
        );
    }

    public function getEffectiveAttribute()
    {
        $current = $this->currentMembership;

        return $current && $current->expiry_date >= today()->toDateString()
            ? $current
            : ($this->nextMembership ?? $current);
    }

    public function status(int $threshold): string
    {
        return $this->archived_at ? 'Archived' : ($this->effective?->status($threshold) ?? 'Expired');
    }
}
