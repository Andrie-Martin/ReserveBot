@use('App\Support\TimeSlots')
{{-- One upcoming booking: date, time and status always show; the rest opens under it. $fields lists what to show: qty, room, who, purpose. --}}
@php
  $account = $b->user;
  $rows = [];
  if (in_array('qty', $fields, true)) $rows['Quantity'] = $b->asked;
  if (in_array('room', $fields, true)) $rows['Room'] = $b->room?->name ?? 'No room';
  if (in_array('who', $fields, true)) {
    if (! $account) {
      $rows['Booked by'] = 'Deleted account';
    } elseif ($account->isBlock()) {
      $rows['Block'] = $account->displayName();
      if (filled($b->representativeName())) $rows['Rep'] = $b->representativeName();
    } else {
      $rows['Booked by'] = $account->displayName();
    }
  }
  if (in_array('purpose', $fields, true) && filled($b->purpose)) $rows['Purpose'] = $b->purpose;
@endphp
<li @class(['ubook', 'over' => $over])>
  <details>
    <summary>
      <span class="ubook-when">{{ $b->start_time->format('D, M j') }} · {{ TimeSlots::span($b->start_time->hour * 60 + $b->start_time->minute, $b->end_time->isSameDay($b->start_time) ? $b->end_time->hour * 60 + $b->end_time->minute : 1440) }}</span>
      <span class="ubook-tags">
        @if ($over)<span class="tag-warn">Too many</span>@endif
        <span class="status-badge st-{{ strtolower($b->status) }}">{{ $b->statusLabel() }}</span>
      </span>
    </summary>
    <dl class="ubook-detail">
      @foreach ($rows as $label => $value)
        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
      @endforeach
    </dl>
    <a href="{{ route('bookings.show', $b) }}#change">Open<span class="sr-only"> the booking on {{ $b->start_time->format('D, M j') }}</span></a>
  </details>
</li>
