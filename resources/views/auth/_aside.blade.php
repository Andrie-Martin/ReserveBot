{{-- Supporting content follows the form in DOM order; desktop CSS places it in the left column. --}}
{{-- The banner mascot needs its own stylesheet; every auth page that includes this aside gets it from here. --}}
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/login-mascot.css') }}?v={{ filemtime(public_path('css/login-mascot.css')) }}">
  <script src="{{ asset('js/login-mascot.js') }}?v={{ filemtime(public_path('js/login-mascot.js')) }}" defer></script>
@endpush
<div class="rb-auth-login__aside">
  <div class="rb-auth-login__intro">
    <p class="rb-auth-login__headline">Room and equipment booking for the College of Engineering</p>
    <p class="rb-description">Class representatives book classrooms, laboratories and equipment. Lab staff and admins approve the requests and hand things out.</p>
  </div>
  <div class="rb-auth-login__banner">
    <x-ui.login-mascot class="rb-login-mascot--banner" />
    <img class="rb-auth-login__preview" src="{{ asset('images/free-rooms-preview.png') }}" width="1280" height="800" loading="lazy"
         alt="The Free rooms page: one day's classes for a block, each with a Book button, and a search for rooms free between two times.">
  </div>
</div>
