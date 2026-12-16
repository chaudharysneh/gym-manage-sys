<h2>Membership details</h2>
<input type="hidden" name="submission_key" value="{{ old('submission_key',Str::uuid()->toString()) }}">
<div class="form-grid"><div class="field"><label for="field-membership_plan_id">Membership plan</label><select id="field-membership_plan_id" name="membership_plan_id" required><option value="">Select a plan</option>@foreach($plans as $plan)<option value="{{ $plan->id }}" data-price="{{ $plan->price }}" data-unit="{{ $plan->duration_unit }}" data-duration="{{ $plan->duration_value }}" @selected(old('membership_plan_id')==$plan->id)>{{ $plan->name }} · {{ $money($minor($plan->price)) }}</option>@endforeach</select></div>
<x-gym-field name="start_date" label="Start date" type="date" :value="$start" required/>
<x-gym-field name="agreed_fees" label="Agreed fees" type="number" min="0" step=".01"/>
<x-gym-field name="amount" label="Initial payment" type="number" min="0" step=".01"/>
<x-gym-field name="payment_method" label="Payment method" :options="[''=>'Select method']+array_combine(\App\Models\Payment::METHODS,\App\Models\Payment::METHODS)"/>
<x-gym-field name="membership_notes" label="Membership notes" type="textarea"/>
</div><p>Expiry <strong data-expiry>—</strong> · Pending <strong data-pending>0.00</strong></p>
@if($plans->isEmpty())<p><a class="text-link" href="{{ route('plans.create') }}">Create an active membership plan</a> to continue.</p>@endif
