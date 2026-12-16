<section class="card panel"><form method="post" class="stack" @unless(isset($member)) data-enrollment @endunless action="{{ isset($member)?route('members.update',$member):route('members.store') }}">@csrf
@isset($member) @method('PUT') @endisset
<h2>Member details</h2><div class="form-grid">
<x-gym-field name="full_name" label="Full name" :value="$member->full_name??''" required/>
<x-gym-field name="mobile_number" label="Mobile number" type="tel" :value="$member->mobile_number??''" required/>
<x-gym-field name="email" label="Email" type="email" :value="$member->email??''"/>
<x-gym-field name="gender" label="Gender" :value="$member->gender??''"/>
<x-gym-field name="joining_date" label="Joining date" type="date" :value="$member->joining_date??today()->toDateString()" required/>
<x-gym-field name="notes" label="Notes" type="textarea" :value="$member->notes??''"/>
</div><label><input type="hidden" name="messaging_consent" value="0"><input type="checkbox" name="messaging_consent" value="1" @checked(old('messaging_consent',$member->messaging_consent??false))> Member consents to renewal reminders</label>
@unless(isset($member)) @include('gym.enrollment-fields',['start'=>today()->toDateString()]) @endunless
<div class="actions form-actions"><button class="button primary">Save member</button><a class="button" href="{{ isset($member)?route('members.show',$member):route('members.index') }}">Cancel</a></div></form></section>