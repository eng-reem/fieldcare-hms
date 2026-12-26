@props(['name', 'value' => null, 'type' => 'text', 'options' => null, 'required' => false, 'hint' => null, 'wide' => false, 'label' => null])
@php
    // "items[0][dosage]" is read back as "items.0.dosage".
    $key = str_replace(['[', ']'], ['.', ''], $name);
    $id = str_replace('.', '-', $key);
    $current = $type === 'password' ? null : old($key, $value);
    $error = $errors->first($key);
    $attrs = $attributes->merge(['id' => $id, 'name' => $name, 'aria-describedby' => $error || $hint ? "$id-help" : null])->class([$options !== null ? 'form-select' : 'form-control', 'is-invalid' => $error]);
@endphp
<div @class(['field', 'wide' => $wide])>
    <label for="{{ $id }}">{{ $label ?? __('ui.fields.'.\Illuminate\Support\Str::afterLast($key, '.')) }}@if ($required) <span aria-hidden="true">*</span>@endif</label>
    @if ($options !== null)
        <select {{ $attrs }} @required($required)><option value="">{{ __('ui.choose') }}</option>
            @foreach ($options as $group => $choice)
                @if (is_iterable($choice))
                    <optgroup label="{{ $group }}">@foreach ($choice as $k => $text)<option value="{{ $k }}" @selected((string) $current === (string) $k)>{{ $text }}</option>@endforeach</optgroup>
                @else
                    <option value="{{ $group }}" @selected((string) $current === (string) $group)>{{ $choice }}</option>
                @endif
            @endforeach</select>
    @elseif ($type === 'textarea')
        <textarea {{ $attrs->merge(['rows' => 3]) }}>{{ $current }}</textarea>
    @else
        <input {{ $attrs }} type="{{ $type }}" value="{{ $current }}" @required($required)>
    @endif
    @if ($error || $hint)<small id="{{ $id }}-help" @class(['text-danger' => $error])>{{ $error ?: $hint }}</small>@endif
    {{ $slot }}
</div>
