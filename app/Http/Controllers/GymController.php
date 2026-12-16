<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Services\GymSettings;
use App\Services\MembershipService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GymController extends Controller
{
    public function __construct(private GymSettings $settings, private MembershipService $service) {}

    private function page(string $page, array $data = [])
    {
        return view('gym', $data + ['page' => $page, 'settings' => $this->settings->all()]);
    }

    private function validPayments()
    {
        return Payment::whereNull('voided_at');
    }

    private function outstanding()
    {
        return Membership::query()->selectRaw('agreed_fees - COALESCE((SELECT SUM(amount) FROM payments WHERE payments.membership_id = memberships.id AND voided_at IS NULL), 0) as outstanding');
    }

    private function totalOutstanding(): int
    {
        return MembershipService::minor(DB::query()->fromSub($this->outstanding(), 'balances')->sum('outstanding'));
    }

    private function memberQuery(Request $request)
    {
        return Member::query()->when($request->filled('q'), function ($query) use ($request) {
            $search = '%'.substr((string) $request->input('q'), 0, 120).'%';
            $query->where(fn ($query) => $query->where('full_name', 'like', $search)
                ->orWhere('mobile_number', 'like', $search)->orWhere('member_code', 'like', $search));
        });
    }

    private function statusFilter($query, string $status)
    {
        $today = today()->toDateString();
        $limit = today()->addDays((int) $this->settings->all()['threshold'])->toDateString();
        $valid = fn ($membership) => $membership->where('expiry_date', '>=', $today);

        return match ($status) {
            'Archived' => $query->whereNotNull('archived_at'),
            'Active' => $query->whereNull('archived_at')->whereHas('currentMembership', fn ($m) => $m->where('expiry_date', '>', $limit)),
            'Expiring Soon' => $query->whereNull('archived_at')->whereHas('currentMembership', fn ($m) => $m->whereBetween('expiry_date', [$today, $limit])),
            'Expired' => $query->whereNull('archived_at')->whereHas('currentMembership', fn ($m) => $m->where('expiry_date', '<', $today))->whereDoesntHave('nextMembership'),
            'Upcoming' => $query->whereNull('archived_at')->whereDoesntHave('currentMembership', $valid)->whereHas('nextMembership'),
            default => $query->whereNull('archived_at'),
        };
    }

    public function dashboard(Request $request)
    {
        $settings = $this->settings->all();
        $stats = [];
        foreach (['Active', 'Expiring Soon', 'Expired'] as $status) {
            $stats[$status] = $this->statusFilter(Member::query(), $status)->count();
        }
        $monthly = MembershipService::minor($this->validPayments()->whereBetween('payment_date', [
            today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString(),
        ])->sum('amount'));
        $range = $request->input('range', 'month');
        $start = match ($range) {
            'last' => today()->startOfMonth()->subMonth(),
            '3' => today()->startOfMonth()->subMonths(2),
            '6' => today()->startOfMonth()->subMonths(5),
            'year' => today()->startOfYear(),
            default => today()->startOfMonth(),
        };
        $end = $range === 'last' ? $start->copy()->endOfMonth() : today();
        $daily = $this->validPayments()->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('payment_date, SUM(amount) as total')->groupBy('payment_date')->pluck('total', 'payment_date');
        $trend = [];
        $byMonth = in_array($range, ['3', '6', 'year'], true);
        for ($date = $start->copy(); $date <= $end; $byMonth ? $date->addMonth() : $date->addDay()) {
            $label = $date->format($byMonth ? 'M' : 'j M');
            $amount = $byMonth
                ? $daily->filter(fn ($value, $key) => str_starts_with($key, $date->format('Y-m')))->sum()
                : $daily->get($date->toDateString(), 0);
            $trend[$label] = MembershipService::minor($amount);
        }
        $upcoming = $this->statusFilter(Member::query(), 'Expiring Soon')->with('currentMembership')
            ->orderBy(Membership::select('expiry_date')->whereColumn('member_id', 'members.id')
                ->where('start_date', '<=', today()->toDateString())->latest('start_date')->limit(1))
            ->limit(6)->get();

        return $this->page('dashboard', [
            'stats' => $stats, 'total' => Member::whereNull('archived_at')->count(),
            'monthly' => $monthly, 'outstanding' => $this->totalOutstanding(), 'trend' => $trend,
            'upcoming' => $upcoming, 'recent' => $this->validPayments()->with('member')->latest('payment_date')->latest('id')->limit(5)->get(),
            'range' => $range,
        ]);
    }

    public function members(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:120', 'status' => 'nullable|string', 'plan' => 'nullable|integer',
            'expiry' => 'nullable|date_format:Y-m-d', 'payment' => 'nullable|in:pending,paid', 'sort' => 'nullable|in:name,newest',
        ]);
        $effective = function ($query, $callback) {
            $query->where(fn ($q) => $q->whereHas('currentMembership', function ($membership) use ($callback) {
                $callback($membership);
                $membership->where('expiry_date', '>=', today()->toDateString());
            })->orWhere(function ($q) use ($callback) {
                $q->whereDoesntHave('currentMembership', fn ($m) => $m->where('expiry_date', '>=', today()->toDateString()))
                    ->where(fn ($q) => $q->whereHas('nextMembership', $callback)
                        ->orWhere(fn ($q) => $q->whereDoesntHave('nextMembership')->whereHas('currentMembership', $callback)));
            }));
        };
        $query = $this->statusFilter($this->memberQuery($request), $filters['status'] ?? '');
        if (!empty($filters['plan']) || !empty($filters['expiry'])) {
            $effective($query, fn ($m) => $m->when($filters['plan'] ?? null, fn ($m, $plan) => $m->where('membership_plan_id', $plan))
                ->when($filters['expiry'] ?? null, fn ($m, $expiry) => $m->where('expiry_date', '<=', $expiry)));
        }
        if (!empty($filters['payment'])) {
            $hasBalance = fn ($m) => $m->whereRaw('ROUND(agreed_fees - COALESCE((SELECT SUM(amount) FROM payments WHERE payments.membership_id = memberships.id AND voided_at IS NULL), 0), 2) > 0');
            $filters['payment'] === 'pending' ? $query->whereHas('memberships', $hasBalance) : $query->whereDoesntHave('memberships', $hasBalance);
        }
        $query = $query->with(['currentMembership' => fn ($m) => $m->withPaid(), 'nextMembership' => fn ($m) => $m->withPaid()]);
        $query = ($filters['sort'] ?? '') === 'newest' ? $query->latest('id') : $query->orderBy('full_name');

        return $this->page('members', ['members' => $query->paginate(15)->withQueryString(), 'plans' => MembershipPlan::orderBy('name')->get()]);
    }

    private function memberRules(): array
    {
        return [
            'full_name' => 'required|string|max:120', 'mobile_number' => ['required', 'regex:/^\+?[1-9][0-9]{7,14}$/'],
            'email' => 'nullable|email|max:255', 'gender' => 'nullable|string|max:40',
            'joining_date' => 'required|date_format:Y-m-d', 'notes' => 'nullable|string|max:4000',
            'messaging_consent' => 'nullable|boolean',
        ];
    }

    private function enrollmentRules(): array
    {
        return [
            'membership_plan_id' => ['required', Rule::exists('membership_plans', 'id')->where('is_active', true)],
            'start_date' => 'required|date_format:Y-m-d', 'agreed_fees' => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99',
            'amount' => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99',
            'payment_method' => ['nullable', Rule::in(Payment::METHODS)],
            'membership_notes' => 'nullable|string|max:4000', 'submission_key' => 'required|uuid',
        ];
    }

    private function enrollmentData(Request $request, array $rules): array
    {
        $data = $request->validate($rules);
        if (MembershipService::minor($data['amount'] ?? 0) > 0 && empty($data['payment_method'])) {
            $request->validate(['payment_method' => ['required', Rule::in(Payment::METHODS)]]);
        }

        return $data;
    }

    public function memberForm() { return $this->page('member-form', ['plans' => MembershipPlan::where('is_active', true)->get()]); }

    public function storeMember(Request $request)
    {
        $member = $this->service->enroll($this->enrollmentData($request, $this->memberRules() + $this->enrollmentRules()), $request->user()->id);

        return redirect()->route('members.show', $member)->with('status', 'Member registered.');
    }

    public function member(Member $member)
    {
        $member->load(['currentMembership', 'nextMembership']);
        return $this->page('member', [
            'member' => $member,
            'history' => $member->memberships()->withPaid()->latest('start_date')->get(),
            'payments' => Payment::whereBelongsTo($member)->with('membership')->latest('payment_date')->paginate(10, ['*'], 'payments'),
            'reminders' => \App\Models\ReminderLog::whereBelongsTo($member)->latest()->paginate(10, ['*'], 'reminders'),
        ]);
    }

    public function editMember(Member $member) { return $this->page('member-form', ['member' => $member]); }

    public function updateMember(Request $request, Member $member)
    {
        $data = $request->validate($this->memberRules());
        $consent = $request->boolean('messaging_consent');
        $data['messaging_consent'] = $consent;
        $data['messaging_consent_at'] = $consent ? ($member->messaging_consent_at ?? now()) : null;
        $member->update($data);

        return redirect()->route('members.show', $member)->with('status', 'Member updated.');
    }

    public function archive(Member $member)
    {
        DB::transaction(function () use ($member) {
            Member::lockForUpdate()->findOrFail($member->id)->update(['archived_at' => now()]);
            \App\Models\ReminderLog::whereBelongsTo($member)->where('status', 'Pending')->update(['status' => 'Cancelled']);
        });

        return redirect()->route('members.index')->with('status', 'Member archived.');
    }

    public function renewForm(Member $member)
    {
        abort_if($member->archived_at, 404);
        $latest = $member->memberships()->latest('expiry_date')->first();
        $start = $latest && $latest->expiry_date >= today()->toDateString()
            ? CarbonImmutable::parse($latest->expiry_date)->addDay()->toDateString() : today()->toDateString();
        return $this->page('renew-form', [
            'member' => $member, 'start' => $start, 'latest' => $latest,
            'balance' => $member->memberships()->withPaid()->get()->sum('balance'),
            'plans' => MembershipPlan::where('is_active', true)->get(),
        ]);
    }

    public function renew(Request $request, Member $member)
    {
        $this->service->enroll($this->enrollmentData($request, $this->enrollmentRules()), $request->user()->id, $member);

        return redirect()->route('members.show', $member)->with('status', 'Membership renewed.');
    }

    public function plans(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:120']);
        return $this->page('plans', ['plans' => MembershipPlan::when($data['q'] ?? null, fn ($q, $search) =>
            $q->where('name', 'like', '%'.$search.'%'))->orderBy('name')->paginate(15)->withQueryString()]);
    }

    public function planForm(?MembershipPlan $plan = null) { return $this->page('plan-form', ['plan' => $plan]); }

    public function savePlan(Request $request, ?MembershipPlan $plan = null)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('membership_plans')->ignore($plan?->id)],
            'duration_value' => 'required|integer|min:1|max:3650', 'duration_unit' => 'required|in:days,months',
            'price' => 'required|numeric|decimal:0,2|min:0|max:99999999.99',
            'description' => 'nullable|string|max:4000', 'is_active' => 'required|boolean',
        ]);
        ($plan ?? new MembershipPlan)->fill($data)->save();

        return redirect()->route('plans.index')->with('status', 'Plan saved.');
    }

    public function payments(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:120', 'member' => 'nullable|integer',
            'method' => ['nullable', Rule::in(Payment::METHODS)],
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
        ]);
        $query = Payment::with(['member', 'membership'])
            ->when($filters['member'] ?? null, fn ($q, $id) => $q->where('member_id', $id))
            ->when($filters['method'] ?? null, fn ($q, $method) => $q->where('payment_method', $method))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->where('payment_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->where('payment_date', '<=', $date))
            ->when($filters['q'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->where('payment_code', 'like', '%'.$search.'%')
                ->orWhere('transaction_reference', 'like', '%'.$search.'%')->orWhereIn('member_id', $this->memberQuery($request)->select('id'))));
        return $this->page('payments', [
            'payments' => $query->latest('payment_date')->latest('id')->paginate(15)->withQueryString(),
            'filtered' => MembershipService::minor((clone $query)->whereNull('voided_at')->sum('amount')),
            'today' => MembershipService::minor($this->validPayments()->where('payment_date', today()->toDateString())->sum('amount')),
            'monthly' => MembershipService::minor($this->validPayments()->where('payment_date', '>=', today()->startOfMonth()->toDateString())->sum('amount')),
            'total' => MembershipService::minor($this->validPayments()->sum('amount')),
            'outstanding' => $this->totalOutstanding(),
            'balances' => Membership::with('member')->withPaid()->whereRaw('ROUND(agreed_fees - COALESCE((SELECT SUM(amount) FROM payments WHERE payments.membership_id = memberships.id AND voided_at IS NULL), 0), 2) > 0')
                ->latest('expiry_date')->paginate(15, ['*'], 'balances')->withQueryString(),
        ]);
    }

    public function paymentForm(Request $request)
    {
        $data = $request->validate(['member' => 'nullable|integer', 'membership' => 'nullable|integer', 'q' => 'nullable|string|max:120']);
        return $this->page('payment-form', [
            'periods' => Membership::with('member')->withPaid()
                ->when($data['member'] ?? null, fn ($q, $id) => $q->where('member_id', $id))
                ->when($data['q'] ?? null, fn ($q) => $q->whereIn('member_id', $this->memberQuery($request)->select('id')))
                ->whereRaw('ROUND(agreed_fees - COALESCE((SELECT SUM(amount) FROM payments WHERE payments.membership_id = memberships.id AND voided_at IS NULL), 0), 2) > 0')
                ->latest('expiry_date')->paginate(50)->withQueryString(),
        ]);
    }

    public function recordPayment(Request $request)
    {
        $data = $request->validate([
            'membership_id' => 'required|exists:memberships,id', 'amount' => 'required|numeric|decimal:0,2|min:0.01|max:99999999.99',
            'payment_method' => ['required', Rule::in(Payment::METHODS)], 'payment_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'transaction_reference' => 'nullable|string|max:255', 'payment_notes' => 'nullable|string|max:4000', 'submission_key' => 'required|uuid',
        ]);
        $this->service->recordPayment(Membership::findOrFail($data['membership_id']), $data, $request->user()->id);

        return redirect()->route('payments.index')->with('status', 'Payment recorded.');
    }

    public function void(Request $request, Payment $payment)
    {
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        $this->service->void($payment, $data['reason'], $request->user()->id);

        return back()->with('status', 'Payment voided.');
    }

    public function renewals(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:120', 'tab' => 'nullable|in:today,7,30,expired,history', 'plan' => 'nullable|integer']);
        $tab = $data['tab'] ?? '7';
        $today = today()->toDateString();
        $query = Membership::with(['member', 'reminders' => fn ($q) => $q->whereNotNull('sent_at')->latest('sent_at')])->withPaid()
            ->whereIn('member_id', $this->memberQuery($request)->when($tab !== 'history', fn ($q) => $q->whereNull('archived_at'))->select('id'))
            ->when($data['plan'] ?? null, fn ($q, $id) => $q->where('membership_plan_id', $id));
        if ($tab === 'history') {
            $query->whereNotNull('previous_membership_id')->latest('id');
        } else {
            $query->where('start_date', '<=', $today)->whereNotExists(function ($q) use ($today, $tab) {
                $q->selectRaw('1')->from('memberships as newer')->whereColumn('newer.member_id', 'memberships.member_id')
                    ->whereColumn('newer.start_date', '>', 'memberships.start_date');
                if ($tab !== 'expired') {
                    $q->where('newer.start_date', '<=', $today);
                }
            });
            $tab === 'expired' ? $query->where('expiry_date', '<', $today)->latest('expiry_date')
                : $query->whereBetween('expiry_date', [$today, today()->addDays($tab === 'today' ? 0 : (int) $tab)->toDateString()])->orderBy('expiry_date');
        }

        return $this->page('renewals', ['periods' => $query->paginate(15)->withQueryString(), 'tab' => $tab, 'plans' => MembershipPlan::orderBy('name')->get()]);
    }

    public function reports(Request $request)
    {
        $data = $request->validate(['range' => 'nullable|in:today,week,month,last,year,custom', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $range = $data['range'] ?? 'month';
        $today = today();
        $from = match ($range) {
            'today' => $today, 'week' => $today->copy()->startOfWeek(), 'year' => $today->copy()->startOfYear(),
            'last' => $today->copy()->startOfMonth()->subMonth(),
            'custom' => CarbonImmutable::parse($data['from'] ?? $today->toDateString()),
            default => $today->copy()->startOfMonth(),
        };
        $to = match ($range) {
            'last' => $from->copy()->endOfMonth(),
            'custom' => CarbonImmutable::parse($data['to'] ?? $today->toDateString()),
            default => $today,
        };
        $dates = [$from->toDateString(), $to->toDateString()];
        if ($dates[0] > $dates[1]) {
            throw \Illuminate\Validation\ValidationException::withMessages(['to' => 'Choose an end date on or after the start date.']);
        }
        $payments = $this->validPayments()->whereBetween('payment_date', $dates);
        $collectionsByDate = (clone $payments)->selectRaw('payment_date, SUM(amount) as total')->groupBy('payment_date')->get();
        $periodTotals = fn (int $length) => $collectionsByDate
            ->groupBy(fn ($row) => substr($row->payment_date, 0, $length))
            ->map(fn ($group) => $group->sum(fn ($row) => MembershipService::minor($row->total)))
            ->sortKeysDesc();
        return $this->page('reports', [
            'range' => $range, 'dates' => $dates, 'outstanding' => $this->totalOutstanding(),
            'total' => MembershipService::minor((clone $payments)->sum('amount')),
            'months' => $periodTotals(7), 'years' => $periodTotals(4),
            'methods' => (clone $payments)->selectRaw('payment_method, COUNT(*) as count, SUM(amount) as total')->groupBy('payment_method')->get(),
            'days' => $payments->selectRaw('payment_date, SUM(amount) as total')->groupBy('payment_date')->orderByDesc('payment_date')->paginate(15)->withQueryString(),
            'members' => Member::whereNull('archived_at')->count(),
            'active' => $this->statusFilter(Member::query(), 'Active')->count() + $this->statusFilter(Member::query(), 'Expiring Soon')->count(),
            'expired' => $this->statusFilter(Member::query(), 'Expired')->count(),
            'upcoming' => $this->statusFilter(Member::query(), 'Expiring Soon')->count(),
            'new' => Member::whereBetween('joining_date', $dates)->count(),
            'renewed' => Membership::whereNotNull('previous_membership_id')->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->count(),
        ]);
    }

    public function settings() { return $this->page('settings'); }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'gym_name' => 'required|string|max:120', 'contact' => 'nullable|string|max:30', 'gym_email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:500', 'currency' => 'required|in:INR,USD,EUR,GBP',
            'timezone' => 'required|timezone', 'threshold' => 'required|integer|min:1|max:90',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'reminders_enabled' => 'required|boolean', 'offsets' => ['required', 'max:100', 'regex:/^-?[0-9]{1,2}(,-?[0-9]{1,2})*$/'],
            'send_time' => 'required|date_format:H:i', 'channel' => 'required|in:whatsapp,sms,mock',
            'template' => 'required|string|max:4000', 'provider_template' => 'nullable|alpha_dash|max:120', 'language' => 'required|string|max:20',
        ]);
        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('gym', 'public');
        }
        $this->settings->save($data);

        return back()->with('status', 'Settings saved.');
    }
}
