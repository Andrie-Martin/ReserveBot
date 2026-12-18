{{-- Departments (every Admin): one department's Admin accounts, adding one, asking an Admin to move here, and its details --}}
@extends('layouts.app')
@use('App\Support\AccountFields')
@use('App\Services\DepartmentSetup')

@section('title', 'Admins of '.$department->name)

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/booking.css') }}?v={{ filemtime(public_path('css/booking.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/manage.css') }}?v={{ filemtime(public_path('css/manage.css')) }}">
@endpush

@section('content')
<section class="card manage-card rb-booking rb-manage rb-ui">
  <header class="rb-booking__intro">
    <p class="rb-booking__kicker">{{ $user->roleLabel() }}</p>
    <h1>Admins of {{ $department->name }}</h1>
    <p class="back"><a href="{{ route('departments.index') }}">‹ All departments</a></p>
    <p class="muted">The people who run this department in ReserveBot. An Admin makes the department’s lab staff and block accounts, manages its rooms, equipment and timetable, and approves bookings.</p>
  </header>

  @if (session('status'))
    <p class="success" role="status">{{ session('status') }}</p>
  @endif
  @if (session('problem'))
    <p class="error" role="alert">{{ session('problem') }}</p>
  @endif
  @if ($setupLeft)
    <p class="notice">This department isn’t set up yet. Still to add: {{ DepartmentSetup::leftInWords($setupLeft) }}. Its Admins are shown these steps on their home page; blocks can’t book until they’re done.</p>
  @endif
  @unless ($emailSends)
    <p class="notice" role="note">{{ \App\Support\EmailSetup::logOnlyNotice() }}</p>
  @endunless

  <div class="rb-booking__panel">
  <details class="add-box" @if ($errors->getBag('add')->any()) open @endif>
    <summary>+ Add an admin</summary>
    <form method="post" action="{{ route('departments.admins.store', $department) }}" class="mform acct-form">
      @csrf
      @php
        $addBag = $errors->getBag('add');
        $addFocus = collect(['name', 'email', 'password'])->first(fn ($field) => $addBag->has($field));
        $invalid = fn (string $field) => ($addBag->has($field) ? 'aria-invalid="true" aria-describedby="add-errors"' : '').($addFocus === $field ? ' autofocus' : '');
      @endphp
      @if ($addBag->any())<div id="add-errors">@include('manage._errors', ['bag' => $addBag])</div>@endif
      <div class="mgrid">
        <div>
          <label for="add-name" class="field-label">Name</label>
          <input id="add-name" name="name" maxlength="100" required {!! $invalid('name') !!} value="{{ $addBag->any() ? old('name') : '' }}" placeholder="e.g. Juan Dela Cruz">
        </div>
        <div>
          <label for="add-email" class="field-label">Email</label>
          <input id="add-email" name="email" type="email" maxlength="150" required {!! $invalid('email') !!} value="{{ $addBag->any() ? old('email') : '' }}">
        </div>
        <div>
          <label for="add-password" class="field-label">Starting password</label>
          <input id="add-password" name="password" type="text" minlength="8" maxlength="64" required autocomplete="off" spellcheck="false" autocapitalize="off" {!! $invalid('password') !!}>
        </div>
      </div>
      <p class="hint">{{ AccountFields::PASSWORD_HINT }} Give the starting password to them in person or by chat; they’ll pick their own when they first log in.</p>
      <button type="submit" class="btn-small">Make admin account</button>
      <p class="hint">We email them a link to connect their email.</p>
    </form>
  </details>
  </div>

  @if ($otherAdmins->isNotEmpty())
    {{-- Ask an Admin of another department to move to this one. The same can be asked from that Admin's own page. --}}
    <div class="rb-booking__panel" id="move">
    <h2>Ask an Admin to move here</h2>
    <form method="post" action="{{ route('departments.admins.move-here', $department) }}" class="mform">
      @csrf
      @php $moveBag = $errors->getBag('move'); @endphp
      @if ($moveBag->any())<div id="move-errors">@include('manage._errors', ['bag' => $moveBag])</div>@endif
      <div class="inline-form">
        <label for="move-account" class="sr-only">Admin to ask</label>
        <select id="move-account" name="account_id" required @if ($moveBag->any()) autofocus aria-invalid="true" aria-describedby="move-errors" @endif>
          <option value="">Pick an Admin…</option>
          @foreach ($otherAdmins as $person)
            <option value="{{ $person->id }}" @selected((int) old('account_id') === $person->id)>{{ $person->name }} · now in {{ $person->department->name }}@unless ($person->is_active) (turned off)@endunless</option>
          @endforeach
        </select>
        <button type="submit" class="btn-small">Ask to move here</button>
      </div>
      <p class="hint">Nothing changes until they approve, on their home page or with the button we email them. Then they keep the same account, email and password, run {{ $department->name }} and no longer see their old department.</p>
    </form>
    </div>
  @endif

  <div class="rb-booking__panel">
    <h2>Admins <span class="count">{{ $admins->count() }}</span></h2>
    @if ($admins->isEmpty())
      <p class="empty">None yet. Use “+ Add an admin” above to make this department’s first Admin.</p>
    @else
      <table class="mtable acct-table">
        <colgroup><col class="c-name"><col class="c-status"><col class="c-edit"></colgroup>
        <thead>
          <tr>
            <th>Name</th>
            <th class="col-mid">Status</th>
            <th class="col-action"><span class="sr-only">Edit</span></th>
          </tr>
        </thead>
        <tbody>
          @foreach ($admins as $person)
            <tr @class(['off' => ! $person->is_active])>
              <td>
                <span class="acct-name">
                  <x-avatar :user="$person" />
                  <span>
                    <strong>{{ $person->name }}</strong>@if ($person->is($user)) <span class="tag-shared">you</span>@endif
                    <span class="acct-email">{{ $person->email }}</span>
                  </span>
                </span>
              </td>
              <td class="acct-status col-mid">
                @if (! $person->is_active)
                  <span class="status-badge st-cancelled">Inactive</span>
                @else
                  <span class="status-badge st-confirmed">Active</span>
                @endif
                @if ($person->must_change_password)
                  <span class="tag-soft">Hasn’t picked a password</span>
                @endif
                @if (! $person->hasConnectedEmail())
                  <span class="tag-warn">Email not connected</span>
                @endif
              </td>
              <td class="acct-edit col-action">
                @if ($person->is($user))
                  <a class="row-edit" href="{{ route('account') }}">My account</a>
                @else
                  <a class="row-edit" href="{{ route('admins.show', $person) }}">Edit<span class="sr-only"> {{ $person->name }}</span></a>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
      <p class="hint">Changing another Admin’s account is a request: nothing changes until they approve it.</p>
    @endif
  </div>

  <div class="rb-booking__panel" id="details">
  <h2>Department details</h2>
  <form method="post" action="{{ route('departments.update', $department) }}" class="mform acct-form">
    @csrf
    @method('PUT')
    @php
      $departmentBag = $errors->getBag('department');
      $departmentFocus = collect(['name', 'contact_email'])->first(fn ($field) => $departmentBag->has($field));
      $invalidDetail = fn (string $field) => ($departmentBag->has($field) ? 'aria-invalid="true" aria-describedby="department-errors"' : '').($departmentFocus === $field ? ' autofocus' : '');
    @endphp
    @if ($departmentBag->any())<div id="department-errors">@include('manage._errors', ['bag' => $departmentBag])</div>@endif
    <div class="mgrid">
      <div>
        <label for="department-name" class="field-label">Department name</label>
        <input id="department-name" name="name" maxlength="100" required {!! $invalidDetail('name') !!} value="{{ $departmentBag->any() ? old('name') : $department->name }}">
      </div>
      <div>
        <label for="department-email" class="field-label">Contact email <span class="optional">(optional)</span></label>
        <input id="department-email" name="contact_email" type="email" maxlength="150" {!! $invalidDetail('contact_email') !!} value="{{ $departmentBag->any() ? old('contact_email') : $department->contact_email }}">
      </div>
    </div>
    <button type="submit" class="btn-small">Save</button>
    <p class="hint">The name shows on every page of this department’s accounts.</p>
  </form>
  </div>
</section>
@endsection
