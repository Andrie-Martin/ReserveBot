@extends('layouts.app')

@section('title', $title)

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}?v={{ filemtime(public_path('css/dashboard.css')) }}">
  @endpush

@section('content')
<x-ui.install-card />
@if ($user->role === 'rep')
  @include('home._representative')
@else
<section class="card rb-dashboard rb-dashboard--staff rb-ui">
  <header class="rb-dashboard__intro">
    <h1>Welcome, {{ $user->name }}</h1>
    <p class="muted">
      {{ $user->department->name }}@if ($user->section) · {{ $user->section->name }}@endif
    </p>
  </header>
  @include('home._login-notice')
  {{-- The answer to a request about this Admin's account (Approve or Decline below) --}}
  @if (session('status'))
    <p class="success" role="status">{{ session('status') }}</p>
  @endif
  @if (session('problem'))
    <p class="error" role="alert">{{ session('problem') }}</p>
  @endif
  @if (! empty($accountRequests) && $accountRequests->isNotEmpty())
    @include('home._account-requests')
  @endif
  @if (! empty($setup) && ! $setup['complete'])
    @include('home._setup')
  @endif

  @if (! empty($stats))
    {{-- One plain line of the department's counts (read-only, from DeskStats); a count of 0 is left out. --}}
    @php $summary = collect($stats)->filter(fn ($stat) => $stat['value'] > 0)->map(fn ($stat) => $stat['value'].' '.lcfirst($stat['label'])); @endphp
    <x-ui.section title="Needs you now" id="needs-you">
      <p class="rb-summary">{{ $summary->isEmpty() ? 'Nothing is waiting for approval and no equipment is out.' : $summary->implode(' · ') }}</p>
      <p class="rb-dashboard__more">
        <a class="rb-link" href="{{ route('requests') }}">See all requests</a>
        <a class="rb-link" href="{{ route('today') }}">See today’s schedule</a>
      </p>
    </x-ui.section>
  @endif
</section>
@endif
@endsection
