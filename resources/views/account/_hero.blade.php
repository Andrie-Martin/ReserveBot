@props(['description' => null])
<header class="rb-account-hero">
  <h1 id="account-heading" class="rb-heading rb-heading--h1">My account</h1>
  @if ($description)<p class="rb-description">{{ $description }}</p>@endif
</header>
