<?php

namespace Database\Seeders;

use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Services\GymSettings;
use App\Services\MembershipService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            return;
        }

        $password = config('gym.demo_password');
        if (!is_string($password) || strlen($password) < 12) {
            throw new \RuntimeException('Set GYM_DEMO_PASSWORD to a development password of at least 12 characters.');
        }
        $admin = User::firstOrCreate(['email' => 'owner@example.test'], ['name' => 'Gym Owner', 'password' => Hash::make($password)]);
        foreach ([['Monthly', 1, 1500], ['Quarterly', 3, 4000], ['Half Yearly', 6, 7500], ['Yearly', 12, 13500]] as [$name, $months, $price]) {
            MembershipPlan::firstOrCreate(['name' => $name], ['duration_value' => $months, 'duration_unit' => 'months', 'price' => $price]);
        }

        $service = app(MembershipService::class);
        $monthly = MembershipPlan::where('name', 'Monthly')->firstOrFail();
        $first = ['Aarav','Diya','Vivaan','Anaya','Aditya','Isha','Arjun','Meera','Kabir','Tara'];
        $last = ['Sharma','Rao','Patel','Iyer'];
        foreach (range(0, 35) as $index) {
            $email = 'sample-'.($index + 1).'@example.test';
            if (Member::where('email', $email)->exists()) {
                continue;
            }
            $start = match (true) {
                $index < 10 => today()->subDays(3 + $index),
                $index < 18 => today()->subDays(22 + $index % 8),
                $index < 29 => today()->subDays(31 + $index % 15),
                $index < 33 => today()->addDays($index - 27),
                default => today()->subMonths(2),
            };
            $data = [
                'full_name' => $first[$index % 10].' '.$last[intdiv($index, 10)],
                'mobile_number' => '+1202555'.sprintf('%04d', 100 + $index),
                'email' => $email, 'joining_date' => min($start->toDateString(), today()->toDateString()),
                'start_date' => $start->toDateString(), 'membership_plan_id' => $monthly->id,
                'amount' => match ($index % 3) {0 => '1500', 1 => '750', default => '0'},
                'payment_method' => $index % 2 ? 'UPI' : 'Cash',
                'payment_date' => min($start->toDateString(), today()->toDateString()),
                'submission_key' => Str::uuid()->toString(),
            ];
            $member = $service->enroll($data, $admin->id);
            if ($index >= 33) {
                $service->enroll(array_replace($data, [
                    'start_date' => today()->subDays($index - 30)->toDateString(),
                    'payment_date' => today()->subDays($index - 30)->toDateString(),
                    'submission_key' => Str::uuid()->toString(),
                ]), $admin->id, $member);
            }
            if ($index >= 10 && $index <= 14) {
                $membership = $member->memberships()->firstOrFail();
                $membership->reminders()->create([
                    'member_id' => $member->id, 'reminder_type' => 'Development sample', 'channel' => 'mock',
                    'scheduled_at' => now('UTC')->subDay(), 'status' => 'Skipped',
                    'message_content' => 'Sample renewal reminder for '.$member->full_name.'.',
                    'idempotency_key' => 'sample:'.$membership->id, 'failure_reason' => 'Development seed data.',
                ]);
            }
        }
    }
}
