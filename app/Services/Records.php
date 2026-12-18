<?php

namespace App\Services;

use App\Models\Equipment;
use App\Models\OverrideLog;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Records (lab staff and admins): what happened to their department's bookings, and every room and item booked.
 *
 *  - activity():  every booking made, and every change to one (approved, rejected, handed out, returned, no-show,
 *                 cancelled, moved), newest first. A booking's own row gives "booked"; override_logs gives the rest.
 *  - rooms():     one row per booking of a room
 *  - equipment(): one row per item booked (the listed items, and what was typed in as "other items")
 *
 * A department sees only the bookings made by its own block accounts, the same as on Requests and Today.
 * Read-only. The pages show 25 rows at a time; the download (CSV, opens in Excel) has every matching row.
 */
final class Records
{
    public const PER_PAGE = 25;

    /** The kinds of change, as the Activity filter lists them */
    public const WHAT = [
        'booked' => 'Booked',
        'Confirmed' => 'Approved',
        'Rejected' => 'Rejected',
        'InUse' => 'Handed out',
        'Completed' => 'Returned',
        'NoShow' => 'No-show',
        'Cancelled' => 'Cancelled',
        'moved' => 'Moved',
        'items' => 'Items changed',
    ];

    /**
     * The filters in the address. Anything that doesn't make sense is left out rather than refused.
     *
     * @return array{from: ?CarbonImmutable, to: ?CarbonImmutable, q: string, status: ?string, room: ?int, item: int|string|null, what: ?string}
     */
    public static function filters(Request $request): array
    {
        // Only plain text counts (a hand-made address can send lists)
        $text = fn (string $key): string => is_string($request->query($key)) ? $request->query($key) : '';
        $from = self::day($text('from'));
        $to = self::day($text('to'));
        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $number = fn (string $key): ?int => preg_match('/^\d{1,9}$/', $text($key)) ? (int) $text($key) : null;

        return [
            'from' => $from,
            'to' => $to,
            'q' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text('q'))), 0, 60),
            'status' => array_key_exists($text('status'), Reservation::STATUS_LABELS) ? $text('status') : null,
            'room' => $number('room'),
            'item' => $text('item') === 'typed' ? 'typed' : $number('item'),
            'what' => array_key_exists($text('what'), self::WHAT) ? $text('what') : null,
        ];
    }

    /** The filters as they go back into links (download, pages) */
    public static function query(array $filters): array
    {
        return array_filter([
            'from' => $filters['from']?->toDateString(),
            'to' => $filters['to']?->toDateString(),
            'q' => $filters['q'] !== '' ? $filters['q'] : null,
            'status' => $filters['status'],
            'room' => $filters['room'],
            'item' => $filters['item'],
            'what' => $filters['what'],
        ], fn ($value) => $value !== null);
    }

    /**
     * Rows of (at, what, reservation_id, actor_id, log_id), newest first: a booking being made ('booked'), and each
     * logged change ('Confirmed', 'Rejected', 'InUse', 'Completed', 'NoShow', 'Cancelled', 'moved', 'items').
     */
    public function activity(User $viewer, array $f): Builder
    {
        $booked = DB::table('reservations')
            ->selectRaw("reservations.created_at as at, 'booked' as what, reservations.id as reservation_id, reservations.user_id as actor_id, null as log_id");
        $changed = DB::table('override_logs')
            ->selectRaw("override_logs.created_at as at, case override_logs.action when 'Rescheduled' then 'moved' when 'Cancelled' then 'Cancelled'
                when 'EquipmentUpdated' then 'items' else json_unquote(json_extract(override_logs.new_value, '$.status')) end as what,
                override_logs.reservation_id as reservation_id, override_logs.changed_by as actor_id, override_logs.id as log_id");

        $query = DB::query()->fromSub($booked->unionAll($changed), 'events')
            ->join('reservations as r', 'r.id', '=', 'events.reservation_id')
            ->join('users as owner', 'owner.id', '=', 'r.user_id')
            ->where('owner.department_id', $viewer->department_id)
            ->select('events.*');

        if ($f['from']) {
            $query->where('events.at', '>=', $f['from']->startOfDay()->toDateTimeString());
        }
        if ($f['to']) {
            $query->where('events.at', '<', $f['to']->addDay()->startOfDay()->toDateTimeString());
        }
        if ($f['what']) {
            $query->where('events.what', $f['what']);
        }
        if ($f['q'] !== '') {
            if ($id = self::bookingNumber($f['q'])) {
                $query->where('events.reservation_id', $id);
            } else {
                $like = self::like($f['q']);
                $query->leftJoin('sections as owner_block', 'owner_block.id', '=', 'owner.section_id')
                    ->leftJoin('rooms as room', 'room.id', '=', 'r.room_id')
                    ->leftJoin('users as actor', 'actor.id', '=', 'events.actor_id')
                    ->leftJoin('sections as actor_block', 'actor_block.id', '=', 'actor.section_id')
                    ->where(fn ($where) => $where->where('owner_block.name', 'like', $like)
                        ->orWhere('owner.name', 'like', $like)
                        ->orWhere('r.rep_name', 'like', $like)
                        ->orWhere('r.purpose', 'like', $like)
                        ->orWhere('room.name', 'like', $like)
                        ->orWhere('actor.name', 'like', $like)
                        ->orWhere('actor_block.name', 'like', $like));
            }
        }

        return $query->orderByDesc('events.at')->orderByDesc('events.log_id')->orderByDesc('events.reservation_id');
    }

    /**
     * A page (or chunk) of activity() rows, ready to show: when, who, what they did, and the booking.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    public function describe(Collection $rows): Collection
    {
        $bookings = Reservation::with(['room', 'user.section', 'equipment', 'classSchedule.course'])
            ->whereIn('id', $rows->pluck('reservation_id')->unique())->get()->keyBy('id');
        $logs = OverrideLog::whereIn('id', $rows->pluck('log_id')->filter()->unique())->get()->keyBy('id');
        $actors = User::with('section')->whereIn('id', $rows->pluck('actor_id')->unique())->get()->keyBy('id');

        return $rows->map(function (object $row) use ($bookings, $logs, $actors) {
            $log = $row->log_id ? $logs->get($row->log_id) : null;
            $actor = $actors->get($row->actor_id);

            return (object) [
                'at' => CarbonImmutable::parse($row->at),
                'what' => $row->what,
                'label' => self::WHAT[$row->what] ?? (string) $row->what,
                'actor' => $actor,
                'who' => $actor?->displayName() ?? 'Deleted account',
                'role' => $actor?->roleLabel(),
                'text' => $log ? $log->describe() : 'made the booking',
                'reason' => $log && $log->hasOwnReason() ? $log->reason : null,
                'booking' => $bookings->get($row->reservation_id),
            ];
        })->filter(fn (object $event) => $event->booking !== null)->values();
    }

    /** Every booking of a room, newest first */
    public function rooms(User $viewer, array $f): EloquentBuilder
    {
        $query = Reservation::query()
            ->with(['room', 'user.section', 'reviewer', 'classSchedule.course', 'equipment'])
            ->whereNotNull('room_id')
            ->whereRelation('user', 'department_id', $viewer->department_id);
        $this->bookingFilters($query, $f, 'reservations');
        if ($f['room']) {
            $query->where('room_id', $f['room']);
        }
        if ($f['q'] !== '') {
            if ($id = self::bookingNumber($f['q'])) {
                $query->whereKey($id);
            } else {
                $like = self::like($f['q']);
                $query->where(fn ($where) => $where->where('rep_name', 'like', $like)
                    ->orWhere('purpose', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)
                        ->orWhereHas('section', fn ($section) => $section->where('name', 'like', $like)))
                    ->orWhereHas('room', fn ($room) => $room->where('name', 'like', $like)));
            }
        }

        return $query->orderByDesc('start_time')->orderByDesc('id');
    }

    /**
     * One row per item booked, newest booking first: the listed items (equipment_id, qty) and, as their own row,
     * what was typed in as other items (typed = 1, no equipment_id or qty).
     */
    public function equipment(User $viewer, array $f): Builder
    {
        $listed = DB::table('reservation_equipment')
            ->join('equipment', 'equipment.id', '=', 'reservation_equipment.equipment_id')
            ->selectRaw('reservation_equipment.reservation_id as reservation_id, equipment.id as equipment_id, equipment.name as item, reservation_equipment.qty_requested as qty, 0 as typed');
        $typed = DB::table('reservations')->whereNotNull('other_items')->where('other_items', '<>', '')
            ->selectRaw('reservations.id as reservation_id, null as equipment_id, reservations.other_items as item, null as qty, 1 as typed');

        $query = DB::query()->fromSub($listed->unionAll($typed), 'lines')
            ->join('reservations as r', 'r.id', '=', 'lines.reservation_id')
            ->join('users as owner', 'owner.id', '=', 'r.user_id')
            ->leftJoin('sections as block', 'block.id', '=', 'owner.section_id')
            ->leftJoin('rooms as room', 'room.id', '=', 'r.room_id')
            ->where('owner.department_id', $viewer->department_id)
            ->select(['lines.*', 'r.start_time', 'r.end_time', 'r.status', 'r.borrower_name', 'r.borrower_id_number',
                'r.rep_name', 'r.purpose', 'owner.name as owner_name', 'block.name as block', 'room.name as room']);
        $this->bookingFilters($query, $f, 'r');
        if ($f['item'] === 'typed') {
            $query->where('lines.typed', 1);
        } elseif ($f['item']) {
            $query->where('lines.equipment_id', $f['item']);
        }
        if ($f['q'] !== '') {
            if ($id = self::bookingNumber($f['q'])) {
                $query->where('r.id', $id);
            } else {
                $like = self::like($f['q']);
                $query->where(fn ($where) => $where->where('lines.item', 'like', $like)
                    ->orWhere('block.name', 'like', $like)
                    ->orWhere('owner.name', 'like', $like)
                    ->orWhere('r.rep_name', 'like', $like)
                    ->orWhere('r.borrower_name', 'like', $like)
                    ->orWhere('r.borrower_id_number', 'like', $like)
                    ->orWhere('r.purpose', 'like', $like));
            }
        }

        return $query->orderByDesc('r.start_time')->orderByDesc('r.id')->orderBy('lines.typed')->orderBy('lines.item');
    }

    /** The rooms a department can filter by: its own, and any it booked before they stopped being shared with it */
    public function roomChoices(User $viewer): Collection
    {
        $booked = Reservation::query()->whereNotNull('room_id')->whereRelation('user', 'department_id', $viewer->department_id)
            ->distinct()->pluck('room_id');

        return Room::query()
            ->where(fn ($query) => $query->whereHas('departments', fn ($department) => $department->whereKey($viewer->department_id))
                ->orWhereIn('id', $booked))
            ->orderBy('name')->get(['id', 'name']);
    }

    /** The department's equipment (also the items it no longer lends) */
    public function itemChoices(User $viewer): Collection
    {
        return Equipment::query()
            ->whereHas('category', fn ($category) => $category->where('department_id', $viewer->department_id))
            ->orderBy('name')->get(['id', 'name']);
    }

    /** The booking's day and status filters, on the bookings table as $table */
    private function bookingFilters(EloquentBuilder|Builder $query, array $f, string $table): void
    {
        if ($f['from']) {
            $query->where($table.'.start_time', '>=', $f['from']->startOfDay()->toDateTimeString());
        }
        if ($f['to']) {
            $query->where($table.'.start_time', '<', $f['to']->addDay()->startOfDay()->toDateTimeString());
        }
        if ($f['status']) {
            $query->where($table.'.status', $f['status']);
        }
    }

    /** "12" or "#12": a booking's number */
    private static function bookingNumber(string $q): ?int
    {
        return preg_match('/^#?\s*(\d{1,9})$/', $q, $match) ? (int) $match[1] : null;
    }

    /** A LIKE pattern that finds $q anywhere, with % and _ taken literally */
    private static function like(string $q): string
    {
        return '%'.addcslashes($q, '%_\\').'%';
    }

    private static function day(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }

        return $day && $day->format('Y-m-d') === $value ? $day : null;
    }
}
