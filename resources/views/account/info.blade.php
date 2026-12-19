@extends('layouts.app')

@section('title', 'My account')
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/auth.css') }}?v={{ filemtime(public_path('css/auth.css')) }}">
@endpush

@section('content')
<section class="rb-account-page rb-ui rb-stack" aria-labelledby="account-heading">
  @include('account._hero')
  @include('account._tabs')
  {{-- DOM order is the focus order and the visual order: information, email connection, then photo. --}}
  <div class="rb-account-layout">
    <x-ui.section title="Your information" id="account-info-heading" class="rb-account-info-card">@include('account._information-form')</x-ui.section>
    @include('account._email-state')
    <x-ui.section title="Profile photo" id="account-photo-heading" class="rb-account-photo-card">@include('account._photo')</x-ui.section>
  </div>
  <x-ui.install-card variant="card" />
</section>
@endsection
