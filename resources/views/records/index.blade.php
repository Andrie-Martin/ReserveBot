{{-- Records (lab staff and admins): the department's activity log, every room booking and every item booked, with filters
     and a download of every matching row. Read-only. Needs $tab, $tabs, $filters, $page, $rows (see RecordsController). --}}
@extends('layouts.app')
@use('App\Models\Reservation')
@use('App\Services\Records')

@section('title', 'Records · '.$tabs[$tab])

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/booking.css') }}?v={{ filemtime(public_path('css/booking.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/manage.css') }}?v={{ filemtime(public_path('css/manage.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/records.css') }}?v={{ filemtime(public_path('css/records.css')) }}">
@endpush

@section('content')
@php
  $routeOf = fn (string $key) => $key === 'activity' ? 'records' : 'records.'.$key;
  $here = route($routeOf($tab));
  $headings = ['activity' => 'What happened', 'rooms' => 'Room bookings', 'equipment' => 'Items booked'];
  $nouns = ['activity' => 'changes', 'rooms' => 'bookings', 'equipment' => 'items'];
@endphp
<section class="card manage-card rb-booking rb-manage rb-records rb-ui">
  <header class="rb-booking__intro">
    <p class="rb-booking__kicker">{{ $user->roleLabel() }}</p>
    <h1>Records</h1>
    <p class="muted">Every booking of {{ $user->department->name }}: which rooms and equipment were booked, by which block, and everything that happened to each booking since. Nothing here changes a booking.</p>
  </header>

  <nav class="rb-subnav" aria-label="Records">
    @foreach ($tabs as $key => $label)
      <a class="rb-subnav__link" href="{{ route($routeOf($key)) }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
  </nav>

  <form class="rb-booking__panel mform records-filter" method="get" action="{{ $here }}" role="search" aria-label="Filter the {{ strtolower($tabs[$tab]) }} records">
    <div class="records-filter__grid">
      <div>
        <label for="records-from" class="field-label">{{ $tab === 'activity' ? 'From' : 'Booked for, from' }}</label>
        <input id="records-from" name="from" type="date" value="{{ $filters['from']?->toDateString() }}">
      </div>
      <div>
        <label for="records-to" class="field-label">To</label>
        <input id="records-to" name="to" type="date" value="{{ $filters['to']?->toDateString() }}">
      </div>
      @if ($tab === 'activity')
        <div>
          <label for="records-what" class="field-label">What happened</label>
          <select id="records-what" name="what">
            <option value="">Everything</option>
            @foreach (Records::WHAT as $value => $label)
              <option value="{{ $value }}" @selected($filters['what'] === $value)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
      @elseif ($tab === 'rooms')
        <div>
          <label for="records-room" class="field-label">Room</label>
          <select id="records-room" name="room">
            <option value="">Every room</option>
            @foreach ($rooms as $room)
              <option value="{{ $room->id }}" @selected($filters['room'] === $room->id)>{{ $room->name }}</option>
            @endforeach
          </select>
        </div>
      @else
        <div>
          <label for="records-item" class="field-label">Item</label>
          <select id="records-item" name="item">
            <option value="">Every item</option>
            @foreach ($items as $item)
              <option value="{{ $item->id }}" @selected($filters['item'] === $item->id)>{{ $item->name }}</option>
            @endforeach
            <option value="typed" @selected($filters['item'] === 'typed')>Typed-in items</option>
          </select>
        </div>
      @endif
      @if ($tab !== 'activity')
        <div>
          <label for="records-status" class="field-label">Status</label>
          <select id="records-status" name="status">
            <option value="">Any status</option>
            @foreach (Reservation::STATUS_LABELS as $value => $label)
              <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
      @endif
      <div class="records-filter__search">
        <label for="records-q" class="field-label">Search</label>
        <input id="records-q" name="q" type="search" maxlength="60" value="{{ $filters['q'] }}" autocomplete="off"
               placeholder="{{ $tab === 'equipment' ? 'Booking #, block, item or borrower' : 'Booking #, block, room or name' }}">
      </div>
    </div>
    <div class="records-filter__actions">
      <button type="submit" class="btn-small">Show</button>
      @if ($filtered)
        <a class="btn-ghost" href="{{ $here }}">Clear filters</a>
      @endif
      <a class="btn-ghost records-download" href="{{ $downloadUrl }}" download>
        <svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true" focusable="false"><path d="M10 3v10m-4-4 4 4 4-4M4 16h12" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Download for Excel<span class="sr-only"> ({{ $page->total() }} {{ $nouns[$tab] }}, CSV file)</span>
      </a>
    </div>
    <p class="hint">The download has every {{ $filtered ? 'matching ' : '' }}row, not just this page. It is a CSV file: Excel and Google Sheets open it.</p>
  </form>

  <div class="rb-booking__panel records-panel" id="records">
    <h2>{{ $headings[$tab] }} <span class="count">{{ $page->total() }}</span></h2>
    @if ($rows->isEmpty())
      <p class="empty">{{ $filtered ? 'Nothing matches these filters.' : ($tab === 'activity' ? 'Nothing has happened yet.' : 'Nothing booked yet.') }}</p>
    @else
      @include('records._'.$tab)
      <x-ui.pager :paginator="$page" :noun="$nouns[$tab]" />
    @endif
  </div>
</section>
@endsection
