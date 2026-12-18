@use('App\Support\TimeSlots')
<section class="rb-card rb-availability__day-card" id="day" aria-labelledby="day-title">
  <div class="rb-availability__day-head">
    <div>
      <h2 id="day-title">{{ $date->format('l, F j') }}@if ($date->isToday()) <span class="rb-availability__todaytag">Today</span>@endif</h2>
    </div>
    <div class="rb-availability__daynav">
      <x-ui.link-button variant="secondary" href="#calendar-and-agenda">Calendar and agenda</x-ui.link-button>
      @if ($prevUrl)
        <x-ui.link-button variant="secondary" class="rb-availability__btn-ghost rb-daynav-step" :href="$prevUrl" aria-label="Previous day"><x-ui.icon name="chevron" class="rb-icon rb-icon--sm rb-availability__chev--prev" /><span class="rb-daynav-word"> Previous day</span></x-ui.link-button>
      @else
        <span class="rb-availability__btn-ghost rb-availability__off rb-daynav-step" aria-disabled="true" aria-label="Previous day"><x-ui.icon name="chevron" class="rb-icon rb-icon--sm rb-availability__chev--prev" /><span class="rb-daynav-word"> Previous day</span></span>
      @endif
      @if ($nextUrl)
        <x-ui.link-button variant="secondary" class="rb-availability__btn-ghost rb-daynav-step" :href="$nextUrl" aria-label="Next day"><span class="rb-daynav-word">Next day </span><x-ui.icon name="chevron" class="rb-icon rb-icon--sm rb-availability__chev--next" /></x-ui.link-button>
      @else
        <span class="rb-availability__btn-ghost rb-availability__off rb-daynav-step" aria-disabled="true" aria-label="Next day"><span class="rb-daynav-word">Next day </span><x-ui.icon name="chevron" class="rb-icon rb-icon--sm rb-availability__chev--next" /></span>
      @endif
    </div>
  </div>

  @if ($dateError)
    <p class="rb-availability__error">{{ $dateError }}</p>
  @endif

  @if (! $isOpen)
    <p class="rb-availability__notice">Rooms aren’t booked on {{ $date->format('l') }}s. Pick another day in the calendar.</p>
  @else
    @unless ($inTerm)
      <p class="rb-availability__notice">This day is outside the semester, so there are no classes. Only bookings are shown.</p>
    @endunless
    @if ($inTerm && ($noClass ?? null))
      <p class="rb-availability__notice">No classes in {{ $department->name }} on this day ({{ $noClass }}), so the rooms of its classes are free. Bookings still count.</p>
    @endif


  @endif
</section>
