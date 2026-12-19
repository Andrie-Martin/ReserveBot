{{-- Phase 9 (admins): one block account or lab staff account --}}
@extends('layouts.app')
@use('App\Support\AccountFields')
@use('App\Support\TimeSlots')

@section('title', 'Edit '.$account->displayName())

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/booking.css') }}?v={{ filemtime(public_path('css/booking.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/manage.css') }}?v={{ filemtime(public_path('css/manage.css')) }}">
@endpush

@section('content')
<section class="card manage-card rb-booking rb-manage rb-ui">
  <header class="rb-booking__intro">
  <h1>Edit {{ $account->displayName() }}</h1>
  <p class="back"><a href="{{ route('accounts.index') }}"><x-ui.icon name="chevron" class="rb-icon rb-icon--sm" />All accounts</a></p>
  </header>

  @if (session('status'))
    <p class="success" role="status">{{ session('status') }}</p>
  @endif
  @if (session('problem'))
    <p class="error" role="alert">{{ session('problem') }}</p>
  @endif

  <div class="rb-booking__panel">
  <div class="acct-head">
    <x-avatar :user="$account" size="md" />
    <div>
      <p class="edit-title">{{ $account->displayName() }}</p>
      <p class="muted small acct-meta">
        @if ($account->isBlock())
          <span class="meta-unit">{{ $account->roleLabel() }}</span>
          <span class="meta-unit">Representative: {{ $account->name }}</span>
        @else
          <span class="meta-unit">{{ $account->roleLabel() }}@if ($account->section) · {{ $account->section->name }}@endif</span>
        @endif
        <span class="meta-unit">{{ $bookingCount === 1 ? '1 booking' : $bookingCount.' bookings' }}</span>
      </p>
      <p class="acct-status">
        @if (! $account->is_active)
          <span class="status-badge st-cancelled">Inactive</span>
        @endif
        @if ($account->must_change_password)
          <span class="tag-soft">Hasn’t picked a password</span>
        @endif
        @if ($account->hasConnectedEmail())
          <span class="tag-ok">Email connected</span>
        @else
          <span class="tag-warn">Email not connected</span>
        @endif
      </p>
    </div>
  </div>
  </div>

  <div class="rb-booking__panel">
  <h2>Details</h2>
  <form method="post" action="{{ route('accounts.update', $account) }}" class="mform acct-form">
    @csrf
    @method('PUT')
    @php
      $detailsBag = $errors->getBag('details');
      $detailsFocus = collect(['name', 'email', 'block_id', 'section_id'])->first(fn ($field) => $detailsBag->has($field));
    @endphp
    @if ($detailsBag->any())<div id="edit-errors">@include('manage._errors', ['bag' => $detailsBag])</div>@endif
    @include('accounts._fields', ['prefix' => 'edit', 'bag' => $detailsBag, 'focus' => $detailsFocus])
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked($detailsBag->any() ? old('is_active') : $account->is_active)> Can log in <span class="optional">(untick to turn the account off)</span></label>
    <button type="submit" class="btn-small">Save</button>
    <p class="hint">A new email has to be connected again: we email it a link.</p>
  </form>
  </div>

  <div class="rb-booking__panel">
  <h2>Set a new password</h2>
  <form method="post" action="{{ route('accounts.password', $account) }}" class="mform">
    @csrf
    @method('PUT')
    @php $passwordBag = $errors->getBag('password'); @endphp
    @if ($passwordBag->any())<div id="password-errors">@include('manage._errors', ['bag' => $passwordBag])</div>@endif
    <div class="inline-form">
      <label for="new-password" class="sr-only">New password</label>
      <input id="new-password" name="password" type="text" minlength="8" maxlength="64" required autocomplete="off" spellcheck="false" autocapitalize="off" placeholder="New password" @if ($passwordBag->any()) autofocus aria-invalid="true" aria-describedby="password-errors" @endif>
      <button type="submit" class="btn-small">Set password</button>
    </div>
    <p class="hint">{{ AccountFields::PASSWORD_HINT }} Give it to {{ $account->name }}; they’ll pick their own when they next log in. Any device logged in to the account is logged out.</p>
  </form>
  </div>

  <div class="rb-booking__panel">
  <h2 class="ubook-head"><span>Upcoming bookings @if ($upcoming->count()) <span class="count">{{ $upcoming->count() }}</span>@endif</span></h2>
  @if (! $account->is_active && $upcoming->isNotEmpty())
    <p class="error">This account is off, but these bookings still hold rooms or items. Open each one to cancel it if it’s no longer needed.</p>
  @endif
  @if ($upcoming->isEmpty())
    <p class="empty">No upcoming bookings for this account.</p>
  @else
    <ul class="ulist">
      @foreach ($upcoming as $b)
        @include('manage._upcoming_booking', ['b' => $b, 'over' => false, 'fields' => ['room', 'purpose']])
      @endforeach
    </ul>
  @endif
  </div>

  <div class="rb-booking__panel rb-delete" id="delete">
    <h2 id="delete-title" class="rb-delete__title">Delete {{ $account->displayName() }}’s account</h2>
    @if ($hasHistory)
      <p>{{ $account->displayName() }} has bookings or history, so deleting turns the account off instead: it can’t log in, and its bookings and history stay.</p>
    @else
      <p>{{ $account->displayName() }} has no bookings or history, so the account is deleted for good.</p>
    @endif
    {{-- Js::from writes the question as safe JavaScript, whatever characters the name has --}}
    <form method="post" action="{{ route('accounts.destroy', $account) }}" class="rb-delete__form" aria-labelledby="delete-title"
          onsubmit="return confirm({{ \Illuminate\Support\Js::from(($hasHistory ? 'Turn off ' : 'Delete ').$account->displayName().'’s account?') }})">
      @csrf
      @method('DELETE')
      <x-ui.button type="submit" variant="danger">Delete<span class="sr-only"> {{ $account->displayName() }}’s account</span></x-ui.button>
    </form>
  </div>
</section>
@endsection
