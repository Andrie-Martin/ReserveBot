{{-- Opened from the Approve or Decline button in the email asking an Admin to agree to a change to their account.
     Works without logging in, until the request ends. Only pressing a button here answers (link checkers in email apps
     open links too). $picked: the email button that was pressed, which only marks the matching button here. --}}
@extends('layouts.app')

@section('title', 'Request to change your account')
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/auth.css') }}?v={{ filemtime(public_path('css/auth.css')) }}">
@endpush

@section('content')
<x-ui.auth-card class="rb-auth-card--message rb-consent">
  <x-slot:heading>
    <p class="rb-consent__kicker">Account request</p>
    <h1 class="rb-heading rb-heading--h1">Do you agree to this change?</h1>
  </x-slot:heading>

  @if (session('status'))
    <x-ui.alert tone="success" role="status">{{ session('status') }}</x-ui.alert>
  @endif
  @if (session('problem'))
    <x-ui.alert tone="danger" role="alert">{{ session('problem') }}</x-ui.alert>
  @endif

  <div class="rb-consent__request">
    <p><strong>{{ $item->requester->name }}</strong> ({{ $item->requester->department->name }}) asks to make this change to {{ $item->target->name }}’s Admin account:</p>
    <ul>
      @foreach ($item->lines() as $line)
        <li>{{ $line }}</li>
      @endforeach
    </ul>
    <p class="rb-consent__when">Asked {{ $item->created_at->format('M j, g:i A') }}@if ($item->isOpen()) · ends {{ $item->expires_at->format('M j, g:i A') }} if you don’t answer @endif</p>
  </div>

  @if ($item->isOpen())
    @if ($picked)
      <p class="rb-consent__hint">You pressed <strong>{{ $picked === 'approve' ? 'Approve' : 'Decline' }}</strong> in the email. Press it again below to answer.</p>
    @endif
    <form method="post" action="{{ request()->fullUrl() }}" class="rb-consent__buttons"
          @if ($item->endsLogin())
            onsubmit="return event.submitter?.value !== 'approve' || confirm({{ \Illuminate\Support\Js::from($item->action === 'delete' ? 'Approve deleting your account?' : 'Approve turning your account off?') }})"
          @endif>
      @csrf
      <x-ui.button type="submit" name="answer" value="approve" variant="primary" :autofocus="$picked === 'approve'">Approve</x-ui.button>
      <x-ui.button type="submit" name="answer" value="decline" variant="secondary" :autofocus="$picked === 'decline'">Decline</x-ui.button>
    </form>
    <p class="rb-consent__hint">Nothing changes unless you approve. Answering for {{ $item->target->name }}.</p>
  @else
    <p class="rb-consent__state">This request is: <strong>{{ $item->stateLabel() }}</strong>.@if (filled($item->outcome) && $item->status !== 'pending') {{ $item->outcome }}@endif</p>
  @endif

  <x-slot:footer>
    @auth
      <a href="{{ url('/') }}">Go to my home page</a>
    @else
      <a href="{{ route('login') }}">Log in</a>
    @endauth
  </x-slot:footer>
</x-ui.auth-card>
@endsection
