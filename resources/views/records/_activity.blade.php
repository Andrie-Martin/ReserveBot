{{-- Records → Activity: one row per thing that happened, newest first. $rows from App\Services\Records::describe(). --}}
<table class="mtable records-table records-table--activity">
  <thead>
    <tr><th>When</th><th>Who</th><th>What happened</th><th>Booking</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $event)
      @php $b = $event->booking; @endphp
      <tr>
        <td class="records-when" data-label="When">
          <span class="records-date">{{ $event->at->format('M j, Y') }}</span>
          <span class="records-sub">{{ $event->at->format('g:i A') }}</span>
        </td>
        <td class="records-who" data-label="Who">
          <strong>{{ $event->who }}</strong>
          @if ($event->role)<span class="records-sub">{{ $event->role }}</span>@endif
        </td>
        <td class="records-what" data-label="What happened">
          <span class="records-kind records-kind--{{ \Illuminate\Support\Str::slug($event->what) }}">{{ $event->label }}</span>
          @unless (in_array($event->what, ['booked', 'Confirmed', 'Rejected', 'Cancelled'], true))
            {{-- The badge says it all for these four; moves, hand-outs and returns say more --}}
            <span class="records-text">{{ ucfirst($event->text) }}.</span>
          @endunless
          @if ($event->reason)<span class="records-why">“{{ $event->reason }}”</span>@endif
        </td>
        <td class="records-booking" data-label="Booking">
          <a href="{{ route('bookings.show', [$b, 'from' => 'records']) }}">#{{ $b->id }}<span class="sr-only"> (open the booking)</span></a>
          {{ $b->room?->name ?? 'Equipment only' }}@if ($b->user) · {{ $b->user->displayName() }}@endif
          <span class="records-sub">{{ $b->start_time->format('D, M j') }} · {{ \App\Http\Controllers\RecordsController::span($b->start_time, $b->end_time) }}</span>
        </td>
      </tr>
    @endforeach
  </tbody>
</table>
