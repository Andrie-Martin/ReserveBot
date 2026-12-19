{{-- The Manage pages --}}
<nav class="rb-subnav" aria-label="Manage">
  <a class="rb-subnav__link" href="{{ route('manage.rooms') }}" @if (request()->routeIs('manage.rooms*')) aria-current="page" @endif>Rooms</a>
  <a class="rb-subnav__link" href="{{ route('manage.equipment') }}" @if (request()->routeIs('manage.equipment*', 'manage.categories*')) aria-current="page" @endif>Equipment</a>
  <a class="rb-subnav__link" href="{{ route('manage.rules') }}" @if (request()->routeIs('manage.rules*', 'manage.terms*')) aria-current="page" @endif>Booking rules</a>
  <a class="rb-subnav__link" href="{{ route('manage.timetable') }}" @if (request()->routeIs('manage.timetable*')) aria-current="page" @endif>Timetable</a>
  <a class="rb-subnav__link" href="{{ route('manage.no-class-days') }}" @if (request()->routeIs('manage.no-class-days*')) aria-current="page" @endif>No-class days</a>
</nav>
@if (session('status'))
  @if (session('status_tone') === 'warning')
    <x-ui.alert tone="warning" role="status">{{ session('status') }}</x-ui.alert>
  @else
    <p class="success" role="status">{{ session('status') }}</p>
  @endif
@endif
