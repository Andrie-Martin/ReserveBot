@props(['title', 'count' => null, 'level' => 2, 'description' => null, 'id' => null])
@php $level = in_array((int) $level, [2, 3, 4], true) ? (int) $level : 2; @endphp
{{-- A group on the page: heading, an optional plain count (hidden at 0) and content, separated from its neighbours by spacing, not by a border. --}}
<section {{ $attributes->class(['rb-section']) }} @if ($id) aria-labelledby="{{ $id }}" @endif>
  <div class="rb-section__head">
    <h{{ $level }} class="rb-section__title" @if ($id) id="{{ $id }}" @endif>{{ $title }}@if ($count)<span class="rb-section__count">{{ $count }}</span>@endif</h{{ $level }}>
    @isset($actions)<div class="rb-actions">{{ $actions }}</div>@endisset
  </div>
  @if (filled($description))<p class="rb-section__desc">{{ $description }}</p>@endif
  {{ $slot }}
</section>
