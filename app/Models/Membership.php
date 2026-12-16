<?php

namespace App\Models;

use App\Services\MembershipService;
use Illuminate\Database\Eloquent\Model;

class Membership extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['agreed_fees' => 'decimal:2'];

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function reminders()
    {
        return $this->hasMany(ReminderLog::class);
    }

    public function getBalanceAttribute(): int
    {
        $paid = $this->getAttributes()['paid_amount'] ?? $this->payments()->whereNull('voided_at')->sum('amount');

        return MembershipService::minor($this->agreed_fees) - MembershipService::minor($paid);
    }

    public function scopeWithPaid($query)
    {
        return $query->withSum(['payments as paid_amount' => fn ($payments) => $payments->whereNull('voided_at')], 'amount');
    }

    public function status(int $threshold): string
    {
        if ($this->start_date > today()->toDateString()) {
            return 'Upcoming';
        }

        if ($this->expiry_date < today()->toDateString()) {
            return 'Expired';
        }

        return $this->expiry_date <= today()->addDays($threshold)->toDateString() ? 'Expiring Soon' : 'Active';
    }
}
