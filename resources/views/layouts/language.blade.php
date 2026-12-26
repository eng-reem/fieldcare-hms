@php($other = app()->getLocale() === 'ar' ? 'en' : 'ar')
<form method="POST" action="{{ route('locale') }}">
    @csrf
    <button name="locale" value="{{ $other }}" class="btn btn-quiet" lang="{{ $other }}"><i class="bi bi-translate" aria-hidden="true"></i> {{ $other === 'ar' ? 'العربية' : 'English' }}</button>
</form>
