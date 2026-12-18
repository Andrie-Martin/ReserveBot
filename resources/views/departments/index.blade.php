{{-- Departments (every Admin): every department at a glance, adding one, and the way in to each department's Admin accounts --}}
@extends('layouts.app')
@use('App\Services\DepartmentSetup')

@section('title', 'Departments')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/booking.css') }}?v={{ filemtime(public_path('css/booking.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/manage.css') }}?v={{ filemtime(public_path('css/manage.css')) }}">
@endpush

@section('content')
<section class="card manage-card rb-booking rb-manage rb-ui">
  <header class="rb-booking__intro">
    <p class="rb-booking__kicker">{{ $user->roleLabel() }}</p>
    <h1>Departments</h1>
    <p class="muted">Every department that uses ReserveBot. Any Admin can add a department, rename one, and make an Admin account for it. Changing, moving or deleting another Admin’s account is a request that Admin approves first.</p>
  </header>

  @if (session('status'))
    <p class="success" role="status">{{ session('status') }}</p>
  @endif
  @if (session('problem'))
    <p class="error" role="alert">{{ session('problem') }}</p>
  @endif

  {{-- A new department starts empty. Its first Admin (made on the next page) adds the rooms, timetable, equipment and accounts. --}}
  <div class="rb-booking__panel">
  <details class="add-box" @if ($errors->getBag('department')->any()) open @endif>
    <summary>+ Add a department</summary>
    <form method="post" action="{{ route('departments.store') }}" class="mform acct-form">
      @csrf
      @php
        $departmentBag = $errors->getBag('department');
        $departmentFocus = collect(['name', 'contact_email'])->first(fn ($field) => $departmentBag->has($field));
        $invalid = fn (string $field) => ($departmentBag->has($field) ? 'aria-invalid="true" aria-describedby="department-errors"' : '').($departmentFocus === $field ? ' autofocus' : '');
      @endphp
      @if ($departmentBag->any())<div id="department-errors">@include('manage._errors', ['bag' => $departmentBag])</div>@endif
      <div class="mgrid">
        <div>
          <label for="department-name" class="field-label">Department name</label>
          <input id="department-name" name="name" maxlength="100" required {!! $invalid('name') !!} value="{{ old('name') }}" placeholder="e.g. Electronics Engineering Department">
        </div>
        <div>
          <label for="department-email" class="field-label">Contact email <span class="optional">(optional)</span></label>
          <input id="department-email" name="contact_email" type="email" maxlength="150" {!! $invalid('contact_email') !!} value="{{ old('contact_email') }}">
        </div>
      </div>
      <button type="submit" class="btn-small">Add department</button>
      <p class="hint">It starts with the usual booking rules and nothing else. Next you give it an Admin, who adds its rooms, timetable, equipment and accounts.</p>
    </form>
  </details>
  </div>

  @if ($sent->isNotEmpty())
    {{-- Requests this Admin sent that are still waiting for the other Admin's answer --}}
    <div class="rb-booking__panel" id="sent">
      <h2>Your requests waiting for an answer <span class="count">{{ $sent->count() }}</span></h2>
      <ul class="mlist dept-requests">
        @foreach ($sent as $item)
          <li>
            <div class="dept-requests__what">
              <a href="{{ route('admins.show', $item->target) }}"><strong>{{ $item->target->name }}</strong></a> <span class="muted">({{ $item->target->department->name }})</span>:
              {{ $item->summary() }}.
              <span class="hint">Asked {{ $item->created_at->format('M j') }} · ends {{ $item->expires_at->format('M j, g:i A') }}</span>
            </div>
            <form method="post" action="{{ route('account-requests.cancel', $item) }}">
              @csrf
              @method('DELETE')
              <button type="submit" class="btn-ghost">Cancel<span class="sr-only"> your request to {{ $item->target->name }}</span></button>
            </form>
          </li>
        @endforeach
      </ul>
    </div>
  @endif

  @forelse ($departments as $department)
    <div class="rb-booking__panel dept-card" id="department-{{ $department->id }}">
      <div class="dept-card__head">
        <h2>{{ $department->name }}@if ($department->id === $user->department_id) <span class="tag-shared">yours</span>@endif</h2>
        <x-ui.link-button variant="secondary" size="compact" :href="route('departments.show', $department)">Admin accounts<span class="sr-only"> of {{ $department->name }}</span></x-ui.link-button>
      </div>
      @if ($department->active_admins_count === 0)
        <p class="error" role="note">{{ $department->admins_count === 0 ? 'This department has no Admin yet.' : 'No Admin of this department can log in.' }} Nobody can approve its accounts or manage it until one is added or turned back on.</p>
      @endif
      @if (! empty($setupLeft[$department->id]))
        <p class="hint dept-card__setup">Still to set up: {{ DepartmentSetup::leftInWords($setupLeft[$department->id]) }}. Blocks can’t book until then; the department’s Admins are shown these steps on their home page.</p>
      @endif
      <dl class="bfacts">
        <div class="bfact"><dt>Admins</dt><dd>{{ $department->admins_count }}@if ($department->admins_count > $department->active_admins_count) <span class="muted">({{ $department->admins_count - $department->active_admins_count }} turned off)</span>@endif</dd></div>
        <div class="bfact"><dt>Lab staff</dt><dd>{{ $department->staff_count }}</dd></div>
        <div class="bfact"><dt>Block accounts</dt><dd>{{ $department->blocks_count }}</dd></div>
        <div class="bfact"><dt>Rooms</dt><dd>{{ $department->rooms_count }}</dd></div>
        <div class="bfact"><dt>Requests waiting for approval</dt><dd>{{ (int) ($waiting[$department->id] ?? 0) }}</dd></div>
      </dl>
    </div>
  @empty
    <div class="rb-booking__panel">
      <p class="empty">No department yet. Use “+ Add a department” above to add the first one.</p>
    </div>
  @endforelse

  <p class="hint">The numbers of other departments are for information only: their bookings, rooms and accounts are run by their own Admins and lab staff.</p>
</section>
@endsection
