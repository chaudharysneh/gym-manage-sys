<section class="card panel"><form class="stack" method="post" action="{{ $plan?route('plans.update',$plan):route('plans.store') }}">@csrf @if($plan) @method('PUT') @endif
<div class="form-grid"><x-gym-field name="name" label="Plan name" :value="$plan?->name" required/>
<x-gym-field name="price" label="Fee" type="number" step=".01" min="0" :value="$plan?->price" required/>
<x-gym-field name="duration_value" label="Duration" type="number" min="1" :value="$plan?->duration_value" required/>
<x-gym-field name="duration_unit" label="Duration unit" :value="$plan?->duration_unit??'months'" :options="['months'=>'Months','days'=>'Days']"/>
<x-gym-field name="description" label="Description" type="textarea" :value="$plan?->description"/>
<x-gym-field name="is_active" label="Status" :value="$plan?(int)$plan->is_active:1" :options="[1=>'Active',0=>'Inactive']"/></div>
<div class="actions form-actions"><button class="button primary">Save plan</button><a class="button" href="{{ route('plans.index') }}">Cancel</a></div></form></section>