@extends('layouts.app')
@section('title', __('ui.nav.imports'))
@section('content')
<div class="page-head"><div><h1>{{ __('ui.nav.imports') }}</h1><small class="text-secondary">{{ __('ui.import_text') }}</small></div></div>
<div class="recent mb-3">
    <section class="panel"><h2>{{ __('ui.templates') }}</h2><p class="text-secondary">{{ __('ui.template_help') }}</p>
        @foreach ($types as $type)<a class="btn btn-quiet" href="{{ route('imports.template', $type) }}"><i class="bi bi-download" aria-hidden="true"></i> {{ __("ui.import_types.$type") }}</a>@endforeach</section>
    <form class="panel" method="POST" action="{{ route('imports.store') }}" enctype="multipart/form-data">
        @csrf
        <h2>{{ __('ui.new_import') }}</h2>
        <div class="fields">
            <x-field name="import_type" :options="Arr::only(__('ui.import_types'), $types)" required />
            <x-field name="import_file" type="file" accept=".xlsx,.csv" required :hint="__('ui.import_file_hint')" />
        </div>
        <button class="btn btn-primary mt-3">{{ __('ui.check_file') }}</button>
    </form>
</div>
<section class="panel"><h2>{{ __('ui.past_imports') }}</h2>
    @if ($batches->isEmpty())<p class="empty">{{ __('ui.none_recorded') }}</p>@else
    <div class="table-responsive"><table class="table table-hover"><thead><tr><th>#</th><th>{{ __('ui.date') }}</th><th>{{ __('ui.fields.import_type') }}</th><th>{{ __('ui.fields.file') }}</th><th>{{ __('ui.fields.user') }}</th>@foreach (['total', 'imported', 'duplicate', 'failed'] as $c)<th>{{ __("ui.import_counts.$c") }}</th>@endforeach<th>{{ __('ui.status') }}</th></tr></thead>
        <tbody>@foreach ($batches as $b)<tr><td><a href="{{ route('imports.show', $b->id) }}">{{ $b->id }}</a></td><td class="text-nowrap"><bdi>{{ substr($b->created_at, 0, 16) }}</bdi></td><td>{{ __("ui.import_types.$b->type") }}</td><td><bdi>{{ $b->file_name }}</bdi></td><td><bdi>{{ $b->user_name }}</bdi></td>
            <td>{{ $b->total_rows }}</td><td>{{ $b->imported_rows }}</td><td>{{ $b->duplicate_rows }}</td><td>{{ $b->failed_rows }}</td><td><span class="badge-status {{ ['preview' => 'open', 'discarded' => 'inactive'][$b->status] ?? '' }}">{{ __("ui.import_status.$b->status") }}</span></td></tr>@endforeach</tbody></table></div>
    <div class="pages">{{ $batches->links() }}</div>@endif
</section>
@endsection
