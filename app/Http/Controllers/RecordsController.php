<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Services\Records;
use App\Support\TimeSlots;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Records (lab staff and admins): the department's activity log, every room booking and every item booked,
 * with filters, 25 rows a page, and a download of every matching row (CSV, which opens in Excel).
 * Read-only: nothing here changes a booking. See App\Services\Records.
 */
class RecordsController extends Controller
{
    private const TABS = ['activity' => 'Activity', 'rooms' => 'Rooms', 'equipment' => 'Equipment'];

    public function __construct(private Records $records) {}

    /** GET /records: who did what, and when */
    public function activity(Request $request): View
    {
        $filters = Records::filters($request);
        $page = $this->records->activity($request->user(), $filters)->paginate(Records::PER_PAGE)->withQueryString()->fragment('records');

        return $this->page($request, 'activity', $filters, $page, $this->records->describe(collect($page->items())));
    }

    /** GET /records/rooms: every booking of a room */
    public function rooms(Request $request): View
    {
        $filters = Records::filters($request);
        $page = $this->records->rooms($request->user(), $filters)->paginate(Records::PER_PAGE)->withQueryString()->fragment('records');

        return $this->page($request, 'rooms', $filters, $page, collect($page->items()));
    }

    /** GET /records/equipment: every item booked */
    public function equipment(Request $request): View
    {
        $filters = Records::filters($request);
        $page = $this->records->equipment($request->user(), $filters)->paginate(Records::PER_PAGE)->withQueryString()->fragment('records');

        return $this->page($request, 'equipment', $filters, $page, collect($page->items()));
    }

    /** GET /records/{kind}/download: every matching row as a CSV file (UTF-8, opens in Excel) */
    public function download(Request $request, string $kind): StreamedResponse
    {
        abort_unless(array_key_exists($kind, self::TABS), 404);
        $user = $request->user();
        $filters = Records::filters($request);
        $name = 'reservebot-'.($kind === 'activity' ? 'activity' : $kind.'-records').'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($kind, $user, $filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");      // so Excel reads the file as UTF-8 (names with ñ, the “ ” quotes)
            $write = fn (array $row) => fputcsv($out, array_map(self::cell(...), $row), ',', '"', '');

            if ($kind === 'activity') {
                $write(['Date', 'Time', 'Who', 'Role', 'What', 'Details', 'Reason', 'Booking #', 'Booking date', 'Booking time', 'Room', 'Items', 'Block']);
                $this->records->activity($user, $filters)->chunk(500, function (Collection $rows) use ($write) {
                    foreach ($this->records->describe($rows) as $event) {
                        $b = $event->booking;
                        $write([$event->at->format('Y-m-d'), $event->at->format('g:i A'), $event->who, $event->role, $event->label,
                            ucfirst($event->text), $event->reason, $b->id, $b->start_time->format('Y-m-d'), self::span($b->start_time, $b->end_time),
                            $b->room?->name, $b->itemsText(), $b->user?->displayName()]);
                    }
                });
            } elseif ($kind === 'rooms') {
                $write(['Booking #', 'Date', 'Time', 'Room', 'Block', 'Representative', 'Purpose', 'Items', 'Status', 'Reason', 'Approved or rejected by', 'Booked on']);
                $this->records->rooms($user, $filters)->chunk(500, function (Collection $bookings) use ($write) {
                    foreach ($bookings as $b) {
                        $write([$b->id, $b->start_time->format('Y-m-d'), self::span($b->start_time, $b->end_time), $b->room?->name,
                            $b->user?->displayName(), $b->representativeName(), $b->purpose, $b->itemsText(), $b->statusLabel(),
                            $b->status_reason, $b->reviewer?->displayName(), $b->created_at?->format('Y-m-d g:i A')]);
                    }
                });
            } else {
                $write(['Booking #', 'Date', 'Time', 'Item', 'Quantity', 'Typed in', 'Borrower', 'Borrower ID number', 'Block', 'Representative', 'Room', 'Status']);
                $this->records->equipment($user, $filters)->chunk(500, function (Collection $rows) use ($write) {
                    foreach ($rows as $row) {
                        $start = CarbonImmutable::parse($row->start_time);
                        $write([$row->reservation_id, $start->format('Y-m-d'), self::span($start, CarbonImmutable::parse($row->end_time)), $row->item,
                            $row->qty, $row->typed ? 'Yes' : 'No', $row->borrower_name, $row->borrower_id_number,
                            $row->block ?? $row->owner_name, $row->rep_name ?? $row->owner_name, $row->room,
                            Reservation::STATUS_LABELS[$row->status] ?? $row->status]);
                    }
                });
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    private function page(Request $request, string $tab, array $filters, $page, Collection $rows): View
    {
        $user = $request->user()->loadMissing('department');

        return view('records.index', [
            'user' => $user,
            'tab' => $tab,
            'tabs' => self::TABS,
            'filters' => $filters,
            'page' => $page,
            'rows' => $rows,
            'filtered' => Records::query($filters) !== [],
            'downloadUrl' => route('records.download', ['kind' => $tab] + Records::query($filters)),
            'rooms' => $tab === 'rooms' ? $this->records->roomChoices($user) : collect(),
            'items' => $tab === 'equipment' ? $this->records->itemChoices($user) : collect(),
        ]);
    }

    /** '1:00–3:00 PM' */
    public static function span(\DateTimeInterface $start, \DateTimeInterface $end): string
    {
        $from = CarbonImmutable::instance($start);
        $to = CarbonImmutable::instance($end);

        return TimeSlots::span($from->hour * 60 + $from->minute, $to->hour * 60 + $to->minute);
    }

    /**
     * One cell of the CSV. Text a spreadsheet would run as a formula (starting with =, +, -, @, a tab or a
     * carriage return) gets a ' in front, so a typed-in purpose or reason can't run anything when the file is opened.
     */
    private static function cell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$text : $text;
    }
}
