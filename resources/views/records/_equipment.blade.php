{{-- Records → Equipment: one row per item booked, the latest date first. $rows: plain rows from App\Services\Records::equipment(). --}}
@use('App\Models\Reservation')
@use('Carbon\CarbonImmutable')
<table class="mtable records-table records-table--equipment">
  <thead>
    <tr><th>Booking</th><th>When</th><th>Item</th><th class="col-mid">Qty</th><th>Borrower</th><th>Booked by</th><th>Status</th></tr>
  </thead>
  <tbody>
    @foreach ($rows as $row)
      @php
        $start = CarbonImmutable::parse($row->start_time);
        $end = CarbonImmutable::parse($row->end_time);
      @endphp
      <tr>
        <td class="records-id" data-label="Booking"><a href="{{ route('bookings.show', [$row->reservation_id, 'from' => 'records']) }}">#{{ $row->reservation_id }}<span class="sr-only"> (open the booking)</span></a></td>
        <td class="records-when" data-label="When">
          <span class="records-date">{{ $start->format('D, M j, Y') }}</span>
          <span class="records-sub">{{ \App\Http\Controllers\RecordsController::span($start, $end) }}@if ($row->room) · {{ $row->room }}@endif</span>
        </td>
        <td class="records-item" data-label="Item">
          <strong>{{ $row->item }}</strong>
          @if ($row->typed)<span class="tag-soft">typed in</span>@endif
        </td>
        <td class="records-qty col-mid" data-label="Qty">{{ $row->qty ?? '—' }}</td>
        <td class="records-borrower" data-label="Borrower">
          @if (filled($row->borrower_name))
            {{ $row->borrower_name }}
            @if (filled($row->borrower_id_number))<span class="records-sub">{{ $row->borrower_id_number }}</span>@endif
          @else
            <span class="muted">—</span>
          @endif
        </td>
        <td class="records-who" data-label="Booked by">
          <strong>{{ $row->block ?? $row->owner_name }}</strong>
          @if (filled($row->rep_name ?? null))<span class="records-sub">Rep: {{ $row->rep_name }}</span>@endif
        </td>
        <td class="records-status" data-label="Status"><span class="status-badge st-{{ strtolower($row->status) }}">{{ Reservation::STATUS_LABELS[$row->status] ?? $row->status }}</span></td>
      </tr>
    @endforeach
  </tbody>
</table>
