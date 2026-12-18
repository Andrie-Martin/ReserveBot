@extends('layouts.app')
@use('App\Http\Controllers\ManageNoClassDaysController')
@use('App\Support\SchoolCalendar')

@section('title', 'No-class days')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/booking.css') }}?v={{ filemtime(public_path('css/booking.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/manage.css') }}?v={{ filemtime(public_path('css/manage.css')) }}">
@endpush

@section('content')
@php $today = \Carbon\CarbonImmutable::today(); @endphp
<section class="card manage-card rb-booking rb-manage rb-ui">
  <header class="rb-booking__intro">
  <h1>No-class days</h1>
  @include('manage._tabs')

  <p class="muted">Holidays, breaks and class suspensions in {{ $department->name }}. On these days none of its classes meet: block accounts get no face-to-face or class reminder emails, and the rooms of its classes show as free on Free rooms. Bookings already made stay as they are.</p>
  </header>

  <div class="add-row rb-booking__panel">
  <details class="add-box" @if ($errors->getBag('add')->any() || $upcoming->isEmpty()) open @endif>
    <summary>+ Mark no-class days</summary>
    <form method="post" action="{{ route('manage.no-class-days.store') }}" class="mform">
      @csrf
      @php
        $addBag = $errors->getBag('add');
        $addFocus = collect(['first_day', 'last_day', 'reason'])->first(fn ($field) => $addBag->has($field));
        $addInvalid = fn (string $field) => ($addBag->has($field) ? 'aria-invalid="true" aria-describedby="add-'.$field.'-error"' : '').($addFocus === $field ? ' autofocus' : '');
        $addMsg = fn (string $field) => $addBag->has($field) ? new \Illuminate\Support\HtmlString('<p class="field-error" id="add-'.$field.'-error">'.e($addBag->first($field)).'</p>') : '';
      @endphp
      <div class="mgrid">
        <div>
          <label for="add-first" class="field-label">First day</label>
          <input id="add-first" name="first_day" type="date" required {!! $addInvalid('first_day') !!} value="{{ old('first_day') }}">
          {!! $addMsg('first_day') !!}
        </div>
        <div>
          <label for="add-last" class="field-label">Last day <span class="optional">(empty for one day)</span></label>
          <input id="add-last" name="last_day" type="date" min="{{ $today->toDateString() }}" {!! $addInvalid('last_day') !!} value="{{ old('last_day') }}">
          {!! $addMsg('last_day') !!}
        </div>
        <div>
          <label for="add-reason" class="field-label">Reason</label>
          <input id="add-reason" name="reason" maxlength="100" required {!! $addInvalid('reason') !!} value="{{ old('reason') }}" placeholder="e.g. Christmas break">
          {!! $addMsg('reason') !!}
        </div>
      </div>
      <button type="submit" class="btn-small">Mark no-class days</button>
      <p class="hint">This counts for every class in {{ $department->name }}, up to {{ ManageNoClassDaysController::MAX_DAYS }} days at a time. If only one class isn’t meeting, mark it Online on the Today page instead.</p>
    </form>
  </details>
  </div>

  <div class="rb-booking__panel" id="built-in">
  <h2>Philippine holidays and the PUP calendar</h2>
  @if (empty($missing))
    <p class="muted">Every upcoming one is on the list below. Sources: {{ collect(SchoolCalendar::SOURCES)->map(fn ($source) => $source[0])->join(', ', ' and ') }}. Special working days, like the EDSA Anniversary, are school days.</p>
  @else
    <p>{{ count($missing) }} upcoming {{ count($missing) === 1 ? 'entry isn’t' : 'entries aren’t' }} on the list yet:</p>
    <ul class="built-in-list">
      @foreach ($missing as $stretch)
        <li><strong>{{ $stretch->when() }}</strong> · {{ $stretch->reason }} <span class="muted small">({{ $stretch->markedBy() }})</span></li>
      @endforeach
    </ul>
    <form method="post" action="{{ route('manage.no-class-days.built-in') }}">
      @csrf
      <button type="submit" class="btn-small">Add {{ count($missing) === 1 ? 'it' : 'them' }}</button>
    </form>
  @endif
  <p class="hint">Eid’l Fitr and Eid’l Adha are proclaimed separately each year, and class suspensions come at short notice: mark those above when they’re announced. Remove any day your department holds classes on.</p>
  </div>

  <div class="rb-booking__panel">
  <h2>Now and coming up <span class="count">{{ $upcoming->count() }}</span></h2>
  @if ($upcoming->isEmpty())
    <p class="empty">None yet. Classes meet on every day of the semester.</p>
  @else
  <table class="mtable no-class-table">
    <thead>
      <tr><th>Days</th><th>Reason</th><th class="hide-sm">Marked by</th><th class="col-action"><span class="sr-only">Remove</span></th></tr>
    </thead>
    <tbody>
      @foreach ($upcoming as $stretch)
        <tr>
          <td><strong>{{ $stretch->when() }}</strong>@if ($stretch->includes($today)) <span class="tag-shared">now</span>@endif
            @if ($stretch->dayCount() > 1)<br><span class="muted small">{{ $stretch->dayCount() }} days</span>@endif</td>
          <td>{{ $stretch->reason }}</td>
          <td class="hide-sm muted">{{ $stretch->markedBy() }}</td>
          <td class="col-action">
            <form method="post" action="{{ route('manage.no-class-days.destroy', $stretch) }}">
              @csrf
              @method('DELETE')
              <button type="submit" class="btn-mini">Remove<span class="sr-only"> {{ $stretch->when() }}</span></button>
            </form>
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>
  <p class="hint">Removing days brings their classes back: block accounts are asked again by email, as usual.</p>
  @endif
  </div>

  @if ($past->isNotEmpty())
  <div class="rb-booking__panel">
    <details class="done-list">
      <summary>Past <span class="count">{{ $past->count() }}</span></summary>
      <table class="mtable no-class-table">
        <thead>
          <tr><th>Days</th><th>Reason</th><th class="hide-sm">Marked by</th></tr>
        </thead>
        <tbody>
          @foreach ($past as $stretch)
            <tr>
              <td>{{ $stretch->when() }}</td>
              <td>{{ $stretch->reason }}</td>
              <td class="hide-sm muted">{{ $stretch->markedBy() }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </details>
  </div>
  @endif
</section>
@endsection
