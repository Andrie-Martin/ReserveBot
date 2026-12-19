@extends('layouts.app')
@use('App\Services\ClassChecks')
@use('App\Support\TimeSlots')

@section('title', "Today's schedule")

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/booking.css') }}?v={{ filemtime(public_path('css/booking.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/operations.css') }}?v={{ filemtime(public_path('css/operations.css')) }}">
@endpush

@section('content')
<section class="card today-card rb-booking rb-ops rb-ui">
  <div class="today-head">
    <div>
      <h1>{{ $date->format('l, F j') }}</h1>
      <p class="muted">{{ $department->name }}</p>
    </div>
    <div class="daynav">
      @if ($prevUrl)
        <a class="btn-ghost rb-daynav-step" href="{{ $prevUrl }}" aria-label="Previous day"><x-ui.icon name="chevron" class="rb-daynav-icon rb-daynav-icon--prev" /><span class="rb-daynav-word">Previous day</span></a>
      @endif
      @unless ($date->isToday())
        <a class="btn-ghost" href="{{ route('today') }}">Today</a>
      @endunless
      @if ($nextUrl)
        <a class="btn-ghost rb-daynav-step" href="{{ $nextUrl }}" aria-label="Next day"><span class="rb-daynav-word">Next day</span><x-ui.icon name="chevron" class="rb-daynav-icon rb-daynav-icon--next" /></a>
      @endif
    </div>
  </div>

  {{-- After marking a class the result is shown in the class list (below), where the page returns to. --}}
  @if (session('status') && ! session('class_marked'))
    <p class="success" role="status">{{ session('status') }}</p>
  @endif
  @if (session('problem') && ! session('class_marked'))
    <p class="error" role="alert">{{ session('problem') }}</p>
  @endif

  <x-ui.section title="In use now" :count="$inUse->count()">
  @forelse ($inUse as $r)
    @if ($loop->first)<div class="rb-list">@endif
    @include('today._card', ['r' => $r, 'staff' => $staff])
    @if ($loop->last)</div>@endif
  @empty
    <p class="empty">Nothing is out right now.</p>
  @endforelse
  </x-ui.section>

  <x-ui.section title="To hand out" :count="$toHandOut->count()">
  @forelse ($toHandOut as $r)
    @if ($loop->first)<div class="rb-list">@endif
    @include('today._card', ['r' => $r, 'staff' => $staff])
    @if ($loop->last)</div>@endif
  @empty
    <p class="empty">No approved bookings left to hand out{{ $date->isToday() ? ' today' : '' }}.</p>
  @endforelse
  </x-ui.section>

  @if ($waiting->isNotEmpty())
    <x-ui.section title="Waiting for approval" :count="$waiting->count()">
    <div class="rb-list">
    @foreach ($waiting as $r)
      @include('today._card', ['r' => $r, 'staff' => $staff])
    @endforeach
    </div>
    </x-ui.section>
  @endif

  @if ($done->isNotEmpty())
    <section class="rb-section">
    <details class="done-list">
      <summary>Done <span class="count">{{ $done->count() }}</span> <span class="muted">completed, no-shows, cancelled and rejected</span></summary>
      <div class="rb-list">
      @foreach ($done as $r)
        @include('today._card', ['r' => $r, 'staff' => $staff])
      @endforeach
      </div>
    </details>
    </section>
  @endif

  @if ($classes->isNotEmpty())
    {{-- Phase 10: the department's classes this day. Online, or not confirmed by the 5-hour email, frees the room. --}}
    @php
      $freedCount = collect($classes)->filter(fn ($m) => in_array($m['state'], ['online', 'freed', 'off'], true))->count();
      $waitingCount = collect($classes)->where('state', 'waiting')->count();
    @endphp
    <section class="rb-section class-list" id="classes" aria-labelledby="classes-title">
      <div class="rb-section__head"><h2 class="rb-section__title class-list__head" id="classes-title">Classes</h2></div>
      <p class="rb-summary">{{ collect([$classes->count().' '.($classes->count() === 1 ? 'class' : 'classes'), $freedCount ? $freedCount.' '.($freedCount === 1 ? 'room' : 'rooms').' freed' : null, $waitingCount ? $waitingCount.' not confirmed yet' : null])->filter()->implode(' · ') }}</p>
      @if ($noClass ?? null)
        <x-ui.alert tone="info">No classes in {{ $department->name }} on this day: {{ $noClass }}. Every class’s room is free, and block accounts get no class emails. <a href="{{ route('manage.no-class-days') }}">No-class days</a></x-ui.alert>
      @endif
      @if (session('class_marked') && session('status'))
        <p class="success" role="status">{{ session('status') }}</p>
      @elseif (session('class_marked') && session('problem'))
        <p class="error" role="alert">{{ session('problem') }}</p>
      @endif
      <div class="class-scroll">
      <table class="mtable class-table">
        <thead>
          <tr><th>Time</th><th>Room</th><th>Class</th><th>Face-to-face?</th><th><span class="sr-only">Mark</span></th></tr>
        </thead>
        <tbody>
          @foreach ($classPager as $m)
            @php $freed = in_array($m['state'], ['online', 'freed', 'off'], true); @endphp
            <tr @class(['off' => $freed])>
              <td class="nowrap">{{ TimeSlots::span($m['start']->hour * 60 + $m['start']->minute, $m['end']->hour * 60 + $m['end']->minute) }}</td>
              <td>{{ $m['class']->room->name }}</td>
              <td>{{ $m['class']->course?->code ?? 'Class' }}@if ($m['class']->section) <span class="muted">· {{ $m['class']->section->name }}</span>@endif</td>
              <td>
                <span class="st {{ ClassChecks::BADGES[$m['state']] }}">{{ ClassChecks::LABELS[$m['state']] }}</span>
                @if ($m['state'] !== 'off' && $m['check']?->answeredBy)
                  <span class="muted small">by {{ $m['check']->answeredBy->name }}</span>
                @endif
              </td>
              <td>@include('classes._answer', ['m' => $m, 'route' => 'classes.mark'])</td>
            </tr>
          @endforeach
        </tbody>
      </table>
      </div>
      <x-ui.pager :paginator="$classPager" noun="classes" />
      <p class="hint">Block accounts get asked by email a day before. <strong>Online</strong>, or no answer by the 5-hour email, frees the room: it shows as free on Free rooms and can be booked. Mark a class here if the instructor tells you. For a holiday, a break or a class suspension, mark the days under <a href="{{ route('manage.no-class-days') }}">No-class days</a> instead.</p>
    </section>
  @endif

  <p class="hint">The buttons work at any time, on any day. A booking shows <strong>Late</strong> when it isn’t picked up {{ $staff->graceMinutes }} minutes after it starts, and <strong>Overdue</strong> when items are still out after it ends.@if ($date->gte(today())) For each room’s full day, see <a href="{{ route('rooms', ['date' => $date->toDateString()]) }}#day">Free rooms</a>.@endif</p>
</section>
@endsection
