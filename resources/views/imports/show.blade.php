@extends('layouts.app')
@section('title', __('ui.nav.imports').' #'.$batch->id)
@php([$open, $mine] = [$batch->status === 'preview', $batch->user_id === auth()->id()])
@section('content')
<div class="page-head"><div><h1>{{ __("ui.import_types.$batch->type") }} <bdi>#{{ $batch->id }}</bdi></h1><small class="text-secondary"><bdi>{{ $batch->file_name }}</bdi></small></div><span class="badge-status {{ $open ? 'open' : '' }}">{{ __("ui.import_status.$batch->status") }}</span></div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="cards">
    @foreach (['total' => ['list-ol', $batch->total_rows], ...($open ? ['valid' => ['check-circle', $valid]] : ['imported' => ['check-circle', $batch->imported_rows]]), 'duplicate' => ['files', $batch->duplicate_rows], 'failed' => ['x-circle', $batch->failed_rows]] as $key => [$icon, $n])
        <div @class(['panel stat', 'attention' => $n && in_array($key, ['duplicate', 'failed'])])><i class="bi bi-{{ $icon }}" aria-hidden="true"></i><div><span>{{ __("ui.import_counts.$key") }}</span><strong>{{ $n }}</strong></div></div>
    @endforeach
</div>
@if ($open && $mine)
<div class="form-actions mb-3">
    @if ($valid)<form method="POST" action="{{ route('imports.confirm', $batch->id) }}" data-ask="{{ __('ui.confirm_import_ask', ['n' => $valid]) }}">@csrf<button class="btn btn-primary">{{ __('ui.confirm_import', ['n' => $valid]) }}</button></form>@else<span>{{ __('ui.nothing_valid') }}</span>@endif
    <form method="POST" action="{{ route('imports.discard', $batch->id) }}">@csrf @method('DELETE')<button class="btn btn-quiet">{{ __('ui.discard') }}</button></form>
</div>
@endif
@if ($rejects->isNotEmpty())
<section class="panel mb-3"><div class="section-head"><h2>{{ __($open ? 'ui.rejected_rows' : 'ui.rejected_done') }}</h2><a class="btn btn-quiet" href="{{ route('imports.rejected', $batch->id) }}"><i class="bi bi-download" aria-hidden="true"></i> {{ __('ui.download_rejected') }}</a></div>
    <div class="table-responsive"><table class="table"><thead><tr><th>{{ __('ui.row_number') }}</th><th></th><th>{{ __('ui.column') }}</th><th>{{ __('ui.fields.value') }}</th><th>{{ __('ui.problem') }}</th></tr></thead>
        <tbody>@foreach ($rejects as $e)
            <tr><td>{{ $e->row_number }}</td><td><span class="badge-status {{ $e->error_code === 'duplicate' ? 'inactive' : 'open' }}">{{ __("ui.row_type.$e->error_code") }}</span></td><td>{{ $e->column ? (Lang::has("ui.fields.$e->column") ? __("ui.fields.$e->column") : $e->column) : '—' }}</td><td><bdi>{{ $e->column ? (json_decode($e->row_data, true)[$e->column] ?? '—') : '—' }}</bdi></td><td>{{ json_decode($e->message_params)->text }}</td></tr>
        @endforeach</tbody></table></div><div class="pages">{{ $rejects->links() }}</div></section>
@endif
@if ($sample->isNotEmpty())
<section class="panel"><h2>{{ __('ui.valid_sample') }}</h2><div class="table-responsive"><table class="table"><thead><tr><th>{{ __('ui.row_number') }}</th>@foreach (array_keys($sample->first()) as $c)<th>{{ __("ui.fields.$c") }}</th>@endforeach</tr></thead>
    <tbody>@foreach ($sample as $n => $row)<tr><td>{{ $n }}</td>@foreach ($row as $v)<td><bdi>{{ $v ?? '—' }}</bdi></td>@endforeach</tr>@endforeach</tbody></table></div></section>
@endif
@endsection
