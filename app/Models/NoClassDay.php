<?php

namespace App\Models;

use App\Support\SchoolCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Days with no classes in a department (a holiday, a break, a class suspension), from first_day to last_day.
 * Lab staff and admins mark them on Manage → No-class days. On those days none of the department's classes meet:
 * App\Services\ClassChecks gives them the state 'off', so no class emails go out and their rooms show as free.
 *
 * source: null when lab staff or an admin marked them; otherwise where a built-in one came from (the Philippine
 * holidays and the PUP calendar, App\Support\SchoolCalendar), which every department starts with.
 */
class NoClassDay extends Model
{
    protected $fillable = ['department_id', 'first_day', 'last_day', 'reason', 'source', 'created_by'];

    protected function casts(): array
    {
        return ['first_day' => 'date', 'last_day' => 'date'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Who marked them (null if that account was deleted) */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The stretches that include $date (not "on": Eloquent models already have a static on() for connections) */
    public function scopeCovering(Builder $query, CarbonImmutable $date): void
    {
        $day = $date->toDateString();

        $query->where('first_day', '<=', $day)->where('last_day', '>=', $day);
    }

    /** The stretches with at least one day from $from to $to */
    public function scopeBetween(Builder $query, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $query->where('first_day', '<=', $to->toDateString())->where('last_day', '>=', $from->toDateString());
    }

    /**
     * Why each department has no classes on $date: department id => reason. Departments with classes that day are
     * left out. When two stretches overlap, the one that starts later says why (a suspension inside a break).
     *
     * @return array<int, string>
     */
    public static function reasonsOn(CarbonImmutable $date): array
    {
        return self::covering($date)->orderBy('first_day')->orderBy('id')->get(['department_id', 'reason'])
            ->pluck('reason', 'department_id')->all();
    }

    /** Why $departmentId has no classes on $date, or null when its classes meet */
    public static function reasonFor(int $departmentId, CarbonImmutable $date): ?string
    {
        return self::covering($date)->where('department_id', $departmentId)->orderBy('first_day')->orderBy('id')->get(['reason'])->last()?->reason;
    }

    /**
     * Every no-class day of these departments from $from to $to: [department id]['Y-m-d'] => reason
     *
     * @param  iterable<int>  $departmentIds
     * @return array<int, array<string, string>>
     */
    public static function daysBetween(iterable $departmentIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ids = collect($departmentIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $days = [];
        $stretches = self::whereIn('department_id', $ids)->between($from, $to)->orderBy('first_day')->orderBy('id')->get();
        foreach ($stretches as $stretch) {
            $day = $stretch->first_day->toImmutable()->startOfDay()->max($from->startOfDay());
            $last = $stretch->last_day->toImmutable()->startOfDay()->min($to->startOfDay());
            for (; $day->lte($last); $day = $day->addDay()) {
                $days[$stretch->department_id][$day->toDateString()] = $stretch->reason;
            }
        }

        return $days;
    }

    /**
     * The built-in days (Philippine holidays, PUP calendar) that aren't over yet and aren't on the department's list,
     * as unsaved rows. One that was removed counts as missing, so it can be added back.
     *
     * @return list<self>
     */
    public static function missingBuiltIn(int $departmentId, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $have = self::where('department_id', $departmentId)->whereNotNull('source')->get(['first_day', 'last_day', 'source'])
            ->map(fn (self $row) => $row->source.'|'.$row->first_day->toDateString().'|'.$row->last_day->toDateString())->all();

        $missing = [];
        foreach (SchoolCalendar::upcoming($today) as [$first, $last, $reason, $source]) {
            if (! in_array($source.'|'.$first->toDateString().'|'.$last->toDateString(), $have, true)) {
                $missing[] = new self(['department_id' => $departmentId, 'first_day' => $first->toDateString(),
                    'last_day' => $last->toDateString(), 'reason' => $reason, 'source' => $source]);
            }
        }

        return $missing;
    }

    /**
     * Puts the missing built-in days on the department's list (see missingBuiltIn). Returns the rows it added.
     *
     * @return list<self>
     */
    public static function addBuiltIn(int $departmentId, ?CarbonImmutable $today = null, ?int $by = null): array
    {
        $added = [];
        foreach (self::missingBuiltIn($departmentId, $today) as $row) {
            $row->created_by = $by;
            $row->save();
            $added[] = $row;
        }

        return $added;
    }

    /** Who or what put it on the list: 'PUP calendar', 'Proclamation No. 1427', or the person's name */
    public function markedBy(): string
    {
        return SchoolCalendar::label($this->source) ?? $this->creator?->name ?? '—';
    }

    /** Does this stretch include $date? */
    public function includes(CarbonImmutable $date): bool
    {
        $day = $date->toDateString();

        return $this->first_day->toDateString() <= $day && $this->last_day->toDateString() >= $day;
    }

    /** How many days it covers */
    public function dayCount(): int
    {
        return (int) $this->first_day->diffInDays($this->last_day) + 1;
    }

    /** 'Thu, Dec 24, 2026', or 'Mon, Dec 21 to Sun, Jan 3, 2027' (the first day's year only when it differs) */
    public function when(): string
    {
        if ($this->first_day->isSameDay($this->last_day)) {
            return $this->first_day->format('D, M j, Y');
        }

        return $this->first_day->format($this->first_day->year === $this->last_day->year ? 'D, M j' : 'D, M j, Y')
            .' to '.$this->last_day->format('D, M j, Y');
    }
}
