@extends('layouts.app')
@use('App\Support\BookingRules')

@section('title', 'My bookings')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/booking.css') }}?v={{ filemtime(public_path('css/booking.css')) }}">
@endpush

@section('content')
<section class="card mine-card rb-booking rb-ui">
  <div class="mine-head">
    <div>
      <h1>My bookings</h1>
      <p class="muted">You can cancel a booking until {{ BookingRules::duration($rules->cancelMinutes) }} before it starts.</p>
    </div>
    <a class="btn-book" href="{{ route('book') }}">New booking</a>
  </div>

  <x-ui.section title="Coming up" :count="$upcoming->count()">
    @if ($upcoming->isEmpty())
      <p class="empty">Nothing coming up. <a href="{{ route('book') }}">Book a room or equipment</a>.</p>
    @else
      <ul class="blist">
        @foreach ($upcoming as $b)
          @include('bookings._row', ['b' => $b, 'rules' => $rules])
        @endforeach
      </ul>
    @endif
  </x-ui.section>

  <div id="past">
    <x-ui.section title="Past and closed" :count="method_exists($past, 'total') ? $past->total() : $past->count()">
      @if ($past->isEmpty())
        <p class="empty">No past or closed bookings yet.</p>
      @else
        <ul class="blist past">
          @foreach ($past as $b)
            @include('bookings._row', ['b' => $b, 'rules' => $rules])
          @endforeach
        </ul>
        @if (method_exists($past, 'total'))
          <x-ui.pager :paginator="$past" noun="bookings" />
        @endif
      @endif
    </x-ui.section>
  </div>
</section>
@endsection
