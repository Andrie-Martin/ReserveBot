{{-- Records → Rooms: one row per booking of a room, the latest date first. $rows: Reservation models. --}}
<table class="mtable records-table records-table--rooms">
  <thead>
    <tr><th>Booking</th><th>When</th><th>Room</th><th>Booked by</th><th>Purpose</th><th>Status</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $b)
      <tr>
        <td class="records-id" data-label="Booking"><a href="{{ route('bookings.show', [$b, 'from' => 'records']) }}">#{{ $b->id }}<span class="sr-only"> (open the booking)</span></a></td>
        <td class="records-when" data-label="When">
          <span class="records-date">{{ $b->start_time->format('D, M j, Y') }}</span>
          <span class="records-sub">{{ \App\Http\Controllers\RecordsController::span($b->start_time, $b->end_time) }}</span>
        </td>
        <td class="records-room" data-label="Room"><strong>{{ $b->room?->name }}</strong></td>
        <td class="records-who" data-label="Booked by">
          <strong>{{ $b->user?->displayName() ?? 'Deleted account' }}</strong>
          @if (filled($b->representativeName()))<span class="records-sub">Rep: {{ $b->representativeName() }}</span>@endif
        </td>
        <td class="records-purpose" data-label="Purpose">
          {{ $b->classSchedule?->course ? $b->classSchedule->course->code.' · ' : '' }}{{ $b->purpose }}
          @if ($b->hasEquipment())<span class="records-sub">With {{ $b->itemsText() }}</span>@endif
        </td>
        <td class="records-status" data-label="Status">
          <span class="status-badge st-{{ strtolower($b->status) }}">{{ $b->statusLabel() }}</span>
          @if ($b->reviewer && in_array($b->status, ['Confirmed', 'Rejected', 'InUse', 'Completed', 'NoShow'], true))
            <span class="records-sub">{{ $b->status === 'Rejected' ? 'Rejected' : 'Approved' }} by {{ $b->reviewer->displayName() }}</span>
          @endif
        </td>
      </tr>
    @endforeach
  </tbody>
</table>
