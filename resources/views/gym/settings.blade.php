<form class="stack" action="{{ route('settings.update') }}" method="post" enctype="multipart/form-data">@csrf @method('PUT')
<section class="card panel stack"><h2>Gym details</h2><div class="form-grid">
@foreach(['gym_name'=>'Gym name','contact'=>'Contact number','gym_email'=>'Gym email','address'=>'Address','timezone'=>'Timezone'] as $name=>$label)<x-gym-field :name="$name" :label="$label" :value="$settings[$name]"/>@endforeach
<x-gym-field name="currency" label="Currency" :value="$settings['currency']" :options="['INR'=>'INR','USD'=>'USD','EUR'=>'EUR','GBP'=>'GBP']"/>
<x-gym-field name="logo" label="Gym logo" type="file" accept="image/png,image/jpeg,image/webp"/>
<x-gym-field name="threshold" label="Expiring soon threshold (days)" type="number" :value="$settings['threshold']" min="1" max="90"/>
</div></section>
<section class="card panel stack"><h2>Renewal reminders</h2><p class="muted">{{ app(\App\Services\ReminderService::class)->configured($settings) ? 'Selected provider is configured.' : 'Messaging credentials or the approved WhatsApp template are incomplete.' }}</p><div class="form-grid">
<x-gym-field name="reminders_enabled" label="Automatic reminders" :value="$settings['reminders_enabled']" :options="[0=>'Disabled',1=>'Enabled']"/>
<x-gym-field name="channel" label="Channel" :value="$settings['channel']" :options="['whatsapp'=>'WhatsApp','sms'=>'SMS','mock'=>'Development mock']"/>
<x-gym-field name="offsets" label="Days before expiry, separated by commas" :value="$settings['offsets']"/>
<x-gym-field name="send_time" label="Sending time" type="time" :value="$settings['send_time']"/>
<x-gym-field name="provider_template" label="Approved WhatsApp template name" :value="$settings['provider_template']"/>
<x-gym-field name="language" label="WhatsApp template language" :value="$settings['language']"/>
<x-gym-field name="template" label="Manual and SMS message template" type="textarea" :value="$settings['template']"/>
</div><p class="muted">Placeholders: {member}, {gym}, {plan}, {expiry}, {days}, {amount}, {contact}.</p>
<div class="actions form-actions"><button class="button primary">Save settings</button></div></section></form>
<section class="card panel stack section-gap" id="account"><h2>Administrator account</h2>
<form class="stack" method="post" action="{{ route('account.update') }}">@csrf @method('PUT')<div class="form-grid">
<x-gym-field name="name" label="Name" :value="auth()->user()->name" required/>
<x-gym-field name="email" label="Account email" type="email" :value="auth()->user()->email" required/>
<x-gym-field name="current_password" label="Current password" type="password" autocomplete="current-password" required/>
<x-gym-field name="password" label="New password (optional)" type="password" autocomplete="new-password"/>
<x-gym-field name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password"/>
</div><div class="actions form-actions"><button class="button primary">Update account</button></div></form></section>