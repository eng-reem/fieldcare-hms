{{-- One row of filters: name => [type, options]. "actions" adds buttons. --}}
@props(['fields', 'f', 'reset'])
<form class="panel filters" method="GET" role="search">
    @foreach ($fields as $name => $field)
        @php([$type, $options] = [$field[0], $field[1] ?? null])
        <div @class(['search' => $type === 'search', 'grow' => $name === 'facility'])>
            <label for="f-{{ $name }}">{{ $type === 'search' ? __('ui.search') : __("ui.fields.$name") }}</label>
            @if ($type === 'select')
                <select class="form-select" id="f-{{ $name }}" name="{{ $name }}"><option value="">{{ __('ui.all') }}</option>@foreach ($options as $v => $text)<option value="{{ $v }}" @selected((string) $f[$name] === (string) $v)>{{ $text }}</option>@endforeach</select>
            @else
                <input class="form-control" type="{{ $type }}" id="f-{{ $name }}" name="{{ $name }}" value="{{ $f[$name] }}" @if ($type === 'search') placeholder="{{ $options }}" autocomplete="off" dir="auto" @endif>
            @endif
        </div>
    @endforeach
    <div class="actions"><button class="btn btn-primary">{{ __('ui.search') }}</button><a class="btn btn-quiet" href="{{ $reset }}">{{ __('ui.reset') }}</a>{{ $slot }}</div>
</form>
