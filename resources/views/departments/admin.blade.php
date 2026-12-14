{{-- Departments (every Admin): another Admin's account. Every change here is a request that Admin approves or declines. --}}
@extends('layouts.app')

@section('title', $account->name)

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/booking.css') }}?v={{ filemtime(public_path('css/booking.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/manage.css') }}?v={{ filemtime(public_path('css/manage.css')) }}">
@endpush

@section('content')
@php
  $waiting = $requests->filter(fn ($item) => $item->isOpen())->keyBy('action');
  $bagError = fn (string $bag) => $errors->getBag($bag)->any();
@endphp
<section class="card manage-card rb-booking rb-manage rb-ui">
  <header class="rb-booking__intro">
    <p class="rb-booking__kicker">{{ auth()->user()->roleLabel() }}</p>
    <h1>{{ $account->name }}</h1>
    <p class="back"><a href="{{ route('departments.show', $account->department) }}">‹ Admins of {{ $account->department->name }}</a></p>
    <p class="muted consent-note">You can ask {{ $account->name }} to agree to a change to their account. Nothing changes until they approve it, on their home page or with the button we email them. A request they don’t answer ends after {{ \App\Models\AccountChangeRequest::DAYS }} days.</p>
  </header>

  @if (session('status'))
    <p class="success" role="status">{{ session('status') }}</p>
  @endif
  @if (session('problem'))
    <p class="error" role="alert">{{ session('problem') }}</p>
  @endif
  @if ($cantAnswer)
    <p class="notice" role="note">{{ $cantAnswer }}</p>
  @endif

  <div class="rb-booking__panel">
  <div class="acct-head">
    <x-avatar :user="$account" size="md" />
    <div>
      <p class="edit-title">{{ $account->name }}</p>
      <p class="muted small acct-meta">
        <span class="meta-unit">{{ $account->roleLabel() }}</span>
        <span class="meta-unit">{{ $account->department->name }}</span>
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

  @if ($requests->isNotEmpty())
    <div class="rb-booking__panel" id="requests">
      <h2>Requests about this account</h2>
      <ul class="mlist dept-requests">
        @foreach ($requests as $item)
          <li>
            <div class="dept-requests__what">
              <strong>{{ $item->title() }}</strong>: {{ $item->summary() }}.
              <span class="hint">Asked by {{ $item->requester->is(auth()->user()) ? 'you' : $item->requester->name }} on {{ $item->created_at->format('M j, g:i A') }}@if ($item->isOpen()) · ends {{ $item->expires_at->format('M j, g:i A') }}@elseif ($item->answered_at) · {{ strtolower($item->stateLabel()) }} {{ $item->answered_at->format('M j, g:i A') }}@if ($item->answered_via === 'email') (by email)@endif @endif</span>
              @if (filled($item->outcome) && $item->status !== 'pending')<span class="outcome">{{ $item->outcome }}</span>@endif
            </div>
            <span class="status-badge {{ $item->stateBadge() }}">{{ $item->stateLabel() }}</span>
            @if ($item->isOpen() && $item->requested_by === auth()->id())
              <form method="post" action="{{ route('account-requests.cancel', $item) }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-ghost">Cancel<span class="sr-only"> this request</span></button>
              </form>
            @endif
          </li>
        @endforeach
      </ul>
    </div>
  @endif

  <div class="rb-booking__panel">
  <h2>Details</h2>
  <form method="post" action="{{ route('admins.update', $account) }}" class="mform acct-form">
    @csrf
    @method('PUT')
    @php
      $detailsBag = $errors->getBag('details');
      $detailsFocus = collect(['name', 'email'])->first(fn ($field) => $detailsBag->has($field));
      $invalid = fn (string $field) => ($detailsBag->has($field) ? 'aria-invalid="true" aria-describedby="edit-errors"' : '').($detailsFocus === $field ? ' autofocus' : '');
    @endphp
    @if ($detailsBag->any())<div id="edit-errors">@include('manage._errors', ['bag' => $detailsBag])</div>@endif
    <div class="mgrid">
      <div>
        <label for="edit-name" class="field-label">Name</label>
        <input id="edit-name" name="name" maxlength="100" required {!! $invalid('name') !!} value="{{ old('name', $account->name) }}">
      </div>
      <div>
        <label for="edit-email" class="field-label">Email</label>
        <input id="edit-email" name="email" type="email" maxlength="150" required {!! $invalid('email') !!} value="{{ old('email', $account->email) }}">
      </div>
    </div>
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked($bagError('details') ? old('is_active') : $account->is_active)> Can log in <span class="optional">(untick to ask to turn the account off)</span></label>
    @if ($account->is_active && $otherActiveAdmins === 0)
      <p class="hint">This is the only Admin of {{ $account->department->name }} who can log in. Turning the account off would leave the department with nobody to run it.</p>
    @endif
    <button type="submit" class="btn-small" @disabled($waiting->has('edit'))>Ask {{ $account->name }} to approve</button>
    <p class="hint">{{ $waiting->has('edit') ? 'A request for new details is already waiting for their answer.' : 'A new email has to be connected again: once they approve, we email it a link.' }}</p>
  </form>
  </div>

  <div class="rb-booking__panel" id="department">
  <h2>Department</h2>
  <form method="post" action="{{ route('admins.move', $account) }}" class="mform">
    @csrf
    @method('PUT')
    @php $moveBag = $errors->getBag('move'); @endphp
    @if ($moveBag->any())<div id="move-errors">@include('manage._errors', ['bag' => $moveBag])</div>@endif
    <div class="inline-form">
      <label for="move-department" class="sr-only">Department</label>
      <select id="move-department" name="department_id" required @if ($moveBag->any()) autofocus aria-invalid="true" aria-describedby="move-errors" @endif>
        @foreach ($departments as $option)
          <option value="{{ $option->id }}" @selected((int) ($moveBag->any() ? old('department_id') : $account->department_id) === $option->id)>{{ $option->name }}@if ($option->id === $account->department_id) (now)@endif</option>
        @endforeach
      </select>
      <button type="submit" class="btn-small" @disabled($waiting->has('move'))>Ask to move them</button>
    </div>
    <p class="hint">{{ $waiting->has('move') ? 'A request to move them is already waiting for their answer.' : 'Once they approve, they keep the same account, email and password, run the department picked here and no longer see '.$account->department->name.'.' }}</p>
    @if ($account->is_active && $otherActiveAdmins === 0)
      <p class="hint">This is the only Admin of {{ $account->department->name }} who can log in. Moving them would leave that department with nobody to run it.</p>
    @endif
  </form>
  </div>

  <div class="rb-booking__panel">
    <h2>Password</h2>
    <p class="hint">Only {{ $account->name }} can change their password. If they forgot it, they press “Forgot your password?” on the login page and we email them a link.</p>
  </div>

  <div class="rb-booking__panel rb-delete" id="delete">
    <h2 id="delete-title" class="rb-delete__title">Delete {{ $account->name }}’s account</h2>
    @php $deleteBag = $errors->getBag('delete'); @endphp
    @if ($deleteBag->any())<div id="delete-errors">@include('manage._errors', ['bag' => $deleteBag])</div>@endif
    @if ($hasHistory)
      <p>{{ $account->name }} has approved, rejected or changed bookings, so if they approve, the account is turned off instead: it can’t log in, and that history stays.</p>
    @else
      <p>{{ $account->name }} has no history, so if they approve, the account is deleted for good.</p>
    @endif
    @if ($waiting->has('delete'))
      <p class="hint">A request to delete the account is already waiting for their answer.</p>
    @else
      {{-- Js::from writes the question as safe JavaScript, whatever characters the name has --}}
      <form method="post" action="{{ route('admins.destroy', $account) }}" class="rb-delete__form" aria-labelledby="delete-title"
            onsubmit="return confirm({{ \Illuminate\Support\Js::from('Ask '.$account->name.' to approve '.($hasHistory ? 'turning off' : 'deleting').' their account?') }})">
        @csrf
        @method('DELETE')
        <x-ui.button type="submit" variant="danger">Ask to delete<span class="sr-only"> {{ $account->name }}’s account</span></x-ui.button>
      </form>
    @endif
  </div>
</section>
@endsection
