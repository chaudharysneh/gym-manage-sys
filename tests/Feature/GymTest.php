<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\ReminderLog;
use App\Models\User;
use App\Services\GymSettings;
use App\Services\MembershipService;
use App\Services\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class GymTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-12 12:00:00', 'Asia/Kolkata'));
    }

    private function enrollment(array $changes = []): array
    {
        $plan = MembershipPlan::firstOrCreate(['name' => 'Monthly'], ['duration_value' => 1, 'duration_unit' => 'months', 'price' => '1500.00']);
        return array_replace([
            'full_name' => 'Sample Member', 'mobile_number' => '+12025550100',
            'joining_date' => '2026-12-01', 'start_date' => '2026-12-01',
            'membership_plan_id' => $plan->id, 'amount' => '500.00', 'payment_method' => 'UPI',
            'submission_key' => Str::uuid()->toString(),
        ], $changes);
    }

    public function test_login_and_main_pages(): void
    {
        $user = User::factory()->create(['password' => Hash::make('test-password')]);
        $this->post(route('login'), ['email' => $user->email, 'password' => 'test-password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        foreach (['dashboard','members.index','members.create','plans.index','plans.create','payments.index','payments.create','renewals.index','reminders.index','reports.index','settings.index'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_registration_payments_void_and_renewal_preserve_periods(): void
    {
        $this->actingAs(User::factory()->create());
        $data = $this->enrollment();
        $this->post(route('members.store'), $data)->assertRedirect();
        $member = Member::sole();
        $period = $member->memberships()->sole();
        $this->assertSame('2026-12-31', $period->expiry_date);
        $this->assertSame(100000, $period->balance);
        $this->get(route('members.show', $member))->assertOk()->assertSee('Sample Member');
        $this->get(route('dashboard'))->assertOk()->assertSee('₹500');
        $this->get(route('members.index', ['status' => 'Active']))->assertOk()->assertSee('Sample Member');
        $payment = [
            'membership_id' => $period->id, 'amount' => '1000.01', 'payment_method' => 'Cash',
            'payment_date' => '2026-12-12', 'submission_key' => Str::uuid()->toString(),
        ];
        $this->post(route('payments.store'), $payment)->assertSessionHasErrors('amount');
        $payment['amount'] = '1000.00';
        $this->post(route('payments.store'), $payment)->assertSessionHasNoErrors();
        $this->post(route('payments.store'), $payment)->assertSessionHasNoErrors();
        $this->assertSame(0, $period->balance);
        $this->assertDatabaseCount('payments', 2);
        $this->post(route('payments.void', Payment::latest('id')->first()), ['reason' => 'Entered in error'])->assertRedirect();
        $this->assertSame(100000, $period->balance);
        $renew = $this->enrollment(['start_date' => '2026-12-31', 'amount' => '0']);
        $this->post(route('members.renew.store', $member), $renew)->assertSessionHasErrors('start_date');
        $renew['start_date'] = '2027-01-01';
        $this->post(route('members.renew.store', $member), $renew)->assertSessionHasNoErrors();
        $this->post(route('members.renew.store', $member), $renew)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('memberships', 2);
        $this->assertSame($period->id, $member->fresh()->effective->id);
        $this->assertSame(250000, $member->memberships()->withPaid()->get()->sum('balance'));
        $this->get(route('reports.index'))->assertOk()->assertSee('₹500');
    }

    public function test_dates_and_reminder_deduplication(): void
    {
        $this->assertSame('2024-02-28', MembershipService::expiry('2024-01-31', 1, 'months'));
        $this->assertSame('2026-01-31', MembershipService::expiry('2026-01-01', 1, 'months'));
        $this->assertSame('2026-12-12', MembershipService::expiry('2026-12-12', 1, 'days'));
        $this->actingAs(User::factory()->create());
        $this->post(route('members.store'), $this->enrollment(['start_date' => '2026-11-20', 'messaging_consent' => '1']))->assertSessionHasNoErrors();
        $this->post(route('members.store'), $this->enrollment(['start_date' => '2026-11-20']))->assertSessionHasNoErrors();
        app(GymSettings::class)->save(['reminders_enabled' => '1', 'channel' => 'mock']);
        $service = app(ReminderService::class);
        $this->assertSame(1, $service->schedule());
        $this->assertSame(0, $service->schedule());
        $log = ReminderLog::sole();
        $this->assertSame('Accepted', $log->status);
        $this->assertNull($log->delivered_at);
        $this->get(route('reminders.show', $log))->assertOk();
    }

    public function test_plan_changes_preserve_existing_membership_and_member_can_be_edited(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('plans.store'), [
            'name' => 'Trial', 'duration_unit' => 'days', 'duration_value' => 7, 'price' => '240.00', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $plan = MembershipPlan::where('name', 'Trial')->sole();
        $this->post(route('members.store'), $this->enrollment([
            'membership_plan_id' => $plan->id, 'start_date' => '2026-12-15', 'amount' => '0',
        ]))->assertSessionHasNoErrors();
        $member = Member::sole();
        $this->assertSame('Upcoming', $member->status(7));
        $this->put(route('plans.update', $plan), [
            'name' => 'New Trial', 'duration_unit' => 'days', 'duration_value' => 14, 'price' => '500.00', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->put(route('members.update', $member), [
            'full_name' => 'Edited Sample', 'mobile_number' => '+12025550100', 'joining_date' => '2026-12-01',
        ])->assertSessionHasNoErrors();
        $period = $member->memberships()->sole();
        $this->assertSame('Trial', $period->plan_name_snapshot);
        $this->assertSame('2026-12-21', $period->expiry_date);
        $this->assertSame('240.00', $period->agreed_fees);
        $this->assertSame('Edited Sample', $member->fresh()->full_name);
    }

    public function test_whatsapp_callback_signature_and_duplicate_delivery(): void
    {
        config(['gym.whatsapp.secret' => 'test-signing-secret']);
        $this->actingAs(User::factory()->create());
        $this->post(route('members.store'), $this->enrollment(['messaging_consent' => '1']))->assertSessionHasNoErrors();
        $member = Member::sole();
        $log = $member->memberships()->sole()->reminders()->create([
            'member_id' => $member->id, 'reminder_type' => 'Expiry 7', 'channel' => 'whatsapp',
            'scheduled_at' => now('UTC'), 'status' => 'Accepted', 'message_content' => 'Test',
            'provider_message_id' => 'provider-1', 'idempotency_key' => 'test-1',
        ]);
        $payload = ['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'provider-1', 'status' => 'delivered']]]]]]]];
        $this->postJson('/webhooks/whatsapp', $payload, ['X-Hub-Signature-256' => 'invalid'])->assertForbidden();
        $signature = 'sha256='.hash_hmac('sha256', json_encode($payload), 'test-signing-secret');
        $this->postJson('/webhooks/whatsapp', $payload, ['X-Hub-Signature-256' => $signature])->assertNoContent();
        $firstDelivery = $log->fresh()->delivered_at;
        $this->travel(1)->minutes();
        $this->postJson('/webhooks/whatsapp', $payload, ['X-Hub-Signature-256' => $signature])->assertNoContent();
        $this->assertSame('Delivered', $log->fresh()->status);
        $this->assertSame($firstDelivery, $log->fresh()->delivered_at);
    }
}