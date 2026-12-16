<?php

namespace App\Services;

use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MembershipService
{
    public static function minor(string|int|float $amount): int
    {
        if (is_float($amount)) {
            $amount = number_format($amount, 2, '.', '');
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    public static function decimal(int $minor): string
    {
        return sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);
    }

    public static function expiry(string $start, int $duration, string $unit): string
    {
        $date = CarbonImmutable::parse($start);

        return ($unit === 'months' ? $date->addMonthsNoOverflow($duration) : $date->addDays($duration))
            ->subDay()->toDateString();
    }

    public function enroll(array $data, int $admin, ?Member $member = null): Member
    {
        return DB::transaction(function () use ($data, $admin, $member) {
            $existing = Membership::where('submission_key', $data['submission_key'])->first();
            if ($existing) {
                return $existing->member;
            }

            $previous = null;
            if ($member) {
                $member = Member::lockForUpdate()->findOrFail($member->id);
                $existing = $member->memberships()->where('submission_key', $data['submission_key'])->first();
                if ($existing) {
                    return $member;
                }
                if ($member->archived_at) {
                    throw ValidationException::withMessages(['start_date' => 'Archived members cannot be renewed.']);
                }
                $previous = $member->memberships()->latest('start_date')->first();
            } else {
                $consent = (bool) ($data['messaging_consent'] ?? false);
                $member = Member::create(collect($data)->only(['full_name', 'mobile_number', 'email', 'gender', 'joining_date', 'notes'])->all() + [
                    'member_code' => 'MEM-'.Str::ulid(),
                    'messaging_consent' => $consent,
                    'messaging_consent_at' => $consent ? now() : null,
                ]);
            }

            $plan = MembershipPlan::where('is_active', true)->findOrFail($data['membership_plan_id']);
            $expiry = self::expiry($data['start_date'], $plan->duration_value, $plan->duration_unit);
            if ($previous && $data['start_date'] <= $previous->expiry_date) {
                throw ValidationException::withMessages(['start_date' => 'Choose a date after the latest membership expires.']);
            }

            $membership = $member->memberships()->create([
                'membership_plan_id' => $plan->id,
                'previous_membership_id' => $previous?->id,
                'plan_name_snapshot' => $plan->name,
                'duration_value_snapshot' => $plan->duration_value,
                'duration_unit_snapshot' => $plan->duration_unit,
                'start_date' => $data['start_date'],
                'expiry_date' => $expiry,
                'agreed_fees' => $data['agreed_fees'] ?? $plan->price,
                'notes' => $data['membership_notes'] ?? null,
                'created_by' => $admin,
                'submission_key' => $data['submission_key'],
            ]);

            if (self::minor($data['amount'] ?? 0) > 0) {
                $this->recordPayment($membership, $data + ['payment_date' => today()->toDateString()], $admin);
            }

            if ($previous) {
                $previous->reminders()->where('status', 'Pending')->update(['status' => 'Cancelled']);
                $this->audit($admin, 'membership.renewed', 'membership', $membership->id);
            }

            return $member;
        }, 3);
    }

    public function recordPayment(Membership $membership, array $data, int $admin): Payment
    {
        return DB::transaction(function () use ($membership, $data, $admin) {
            $membership = Membership::lockForUpdate()->findOrFail($membership->id);
            $existing = $membership->payments()->where('submission_key', $data['submission_key'])->first();
            if ($existing) {
                return $existing;
            }

            $amount = self::minor($data['amount']);
            if ($amount <= 0 || $amount > $membership->balance) {
                throw ValidationException::withMessages(['amount' => 'Enter a positive amount within the outstanding balance.']);
            }

            $payment = $membership->payments()->create([
                'member_id' => $membership->member_id,
                'payment_code' => 'PAY-'.Str::ulid(),
                'amount' => self::decimal($amount),
                'payment_date' => $data['payment_date'],
                'payment_method' => $data['payment_method'],
                'transaction_reference' => $data['transaction_reference'] ?? null,
                'notes' => $data['payment_notes'] ?? null,
                'recorded_by' => $admin,
                'submission_key' => $data['submission_key'],
            ]);
            $this->audit($admin, 'payment.recorded', 'payment', $payment->id);

            return $payment;
        }, 3);
    }

    public function void(Payment $payment, string $reason, int $admin): void
    {
        DB::transaction(function () use ($payment, $reason, $admin) {
            Membership::lockForUpdate()->findOrFail($payment->membership_id);
            $updated = Payment::whereKey($payment->id)->whereNull('voided_at')->update([
                'voided_at' => now(), 'voided_by' => $admin, 'void_reason' => $reason,
            ]);
            if ($updated) {
                $this->audit($admin, 'payment.voided', 'payment', $payment->id);
            }
        }, 3);
    }

    private function audit(int $user, string $action, string $type, int $id): void
    {
        DB::table('activity_logs')->insert([
            'user_id' => $user, 'action' => $action, 'subject_type' => $type,
            'subject_id' => $id, 'created_at' => now('UTC'),
        ]);
    }
}
