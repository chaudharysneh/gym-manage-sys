@props(['name','label','value'=>'','type'=>'text','options'=>null])
@if($options !== null)
@php($id = $attributes->get('id', 'field-'.$name))
<div class="field"><label for="{{ $id }}">{{ $label }}</label>
<select id="{{ $id }}" name="{{ $name }}" {{ $attributes->except('id') }}>@foreach($options as $key=>$option)<option value="{{ $key }}" @selected((string) old($name,$value)===(string)$key)>{{ $option }}</option>@endforeach</select>
@error($name)<small class="error">{{ $message }}</small>@enderror
</div>
@else
<label class="field"><span>{{ $label }}</span>
@if($type==='textarea')
<textarea name="{{ $name }}" {{ $attributes }}>{{ old($name,$value) }}</textarea>
@else
<input type="{{ $type }}" name="{{ $name }}" @unless(in_array($type,['password','file'])) value="{{ old($name,$value) }}" @endunless {{ $attributes }}>
@endif
@error($name)<small class="error">{{ $message }}</small>@enderror
</label>

@endif
