{{-- The answer to an emailed request when the account itself is gone (its owner approved deleting it) --}}
@extends('layouts.app')

@section('title', $ok ? 'Done' : 'Request not answered')
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/auth.css') }}?v={{ filemtime(public_path('css/auth.css')) }}">
@endpush

@section('content')
<x-ui.auth-card class="rb-auth-card--message">
  <x-slot:heading><h1 class="rb-heading rb-heading--h1">{{ $ok ? 'Done' : 'Nothing was changed' }}</h1></x-slot:heading>
  <x-ui.alert :tone="$ok ? 'success' : 'danger'" role="status">{{ $message }}</x-ui.alert>
  <x-slot:footer>
    <a class="rb-button rb-button--primary rb-button--regular" href="{{ route('login') }}">Go to the login page</a>
  </x-slot:footer>
</x-ui.auth-card>
@endsection
