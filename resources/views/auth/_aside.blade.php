{{-- Supporting content follows the form in DOM order; desktop CSS places it in the left column. --}}
{{-- The banner mascot needs its own stylesheet; every auth page that includes this aside gets it from here. --}}
@push('styles')
  <link rel="stylesheet" href="{{ asset('css/login-mascot.css') }}?v={{ filemtime(public_path('css/login-mascot.css')) }}">
  <script src="{{ asset('js/login-mascot.js') }}?v={{ filemtime(public_path('js/login-mascot.js')) }}" defer></script>
@endpush
<div class="rb-auth-login__aside">
  <div class="rb-auth-login__intro">
    <p class="rb-auth-eyebrow">CEA reservation portal</p>
    <p class="rb-auth-login__headline">Make room for your next big idea.</p>
    <p class="rb-description">Reserve classrooms, laboratory spaces, and equipment through one straightforward departmental workflow.</p>
  </div>
  <div class="rb-auth-login__banner">
    <x-ui.login-mascot class="rb-login-mascot--banner" />
    <div class="rb-auth-login__art" aria-hidden="true">
      <p class="rb-auth-login__art-kicker">Purpose-built for CEA</p>
      <p class="rb-auth-login__art-title">Space to learn. To build. To create.</p>
    </div>
  </div>
</div>
