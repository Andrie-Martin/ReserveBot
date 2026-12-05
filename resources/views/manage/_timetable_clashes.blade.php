{{-- Upcoming bookings at the same time as a class (or blocked time) in the same room.
     $clashes: [['booking' => Reservation, 'row' => timetable row], ...] --}}
@use('App\Support\TimetableRules')
@use('App\Support\TimeSlots')
<ul class="ulist tt-clashes">
  @foreach ($clashes as $clash)
    @php
      $b = $clash['booking'];
      $row = $clash['row'];
      $from = $b->start_time->hour * 60 + $b->start_time->minute;
      $to = $b->end_time->isSameDay($b->start_time) ? $b->end_time->hour * 60 + $b->end_time->minute : 1440;
    @endphp
    <li class="ubook">
      <details>
        <summary>
          <span class="ubook-when">{{ $b->start_time->format('D, M j') }} · {{ TimeSlots::span($from, $to) }}</span>
          <span class="ubook-tags">
            <span class="tag-warn">Clash</span>
            <span class="status-badge st-{{ strtolower($b->status) }}">{{ $b->statusLabel() }}</span>
          </span>
        </summary>
        <dl class="ubook-detail">
          <div><dt>Room</dt><dd>{{ $b->room?->name }}</dd></div>
          <div><dt>Purpose</dt><dd>“{{ $b->purpose }}”</dd></div>
          <div><dt>Booked by</dt><dd>{{ $b->bookedBy() }}</dd></div>
          <div><dt>Timetable</dt><dd>
            @if ($row['type'] === 'Blocked')
              Room isn’t available then ({{ TimetableRules::span($row) }}{{ $row['note'] ? ', '.$row['note'] : '' }}).
            @else
              {{ TimetableRules::what($row) }}, {{ TimetableRules::span($row) }}.
            @endif
          </dd></div>
        </dl>
        <a href="{{ route('bookings.show', $b) }}">Open<span class="sr-only"> booking {{ $b->id }}</span></a>
      </details>
    </li>
  @endforeach
</ul>
