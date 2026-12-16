<section class="card panel stack"><form class="filters"><input type="hidden" name="member" value="{{ request('member') }}"><x-gym-field name="q" label="Find a member" type="search" :value="request('q')"/><button class="button">Search</button></form>
@if($periods->count())<form method="post" class="stack" action="{{ route('payments.store') }}">@csrf
<input type="hidden" name="submission_key" value="{{ old('submission_key',Str::uuid()->toString()) }}">
<div class="form-grid"><x-gym-field name="membership_id" label="Membership period" :value="request('membership')" :options="[''=>'Select period']+$periods->getCollection()->mapWithKeys(fn($p)=>[$p->id=>$p->member->full_name.' · '.$p->plan_name_snapshot.' · '.$p->start_date.' · '.$money($p->balance).' due'])->all()" required/>
<x-gym-field name="amount" label="Amount" type="number" min=".01" step=".01" required/>
<x-gym-field name="payment_method" label="Payment method" :options="array_combine(\App\Models\Payment::METHODS,\App\Models\Payment::METHODS)" required/>
<x-gym-field name="payment_date" label="Payment date" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required/>
<x-gym-field name="transaction_reference" label="Transaction reference"/>
<x-gym-field name="payment_notes" label="Notes" type="textarea"/></div><div class="actions form-actions"><button class="button primary">Record payment</button><a class="button" href="{{ route('payments.index') }}">Cancel</a></div></form>
@else<p>No outstanding membership periods found.</p>@endif
@include('gym.pager',['items'=>$periods])</section>