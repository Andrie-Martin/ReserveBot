<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Days with no classes in a department (a holiday, a break, a class suspension), from first_day to last_day.
 * Lab staff and admins mark them on Manage → No-class days. On those days none of the department's classes meet:
 * App\Services\ClassChecks gives them the state 'off', so no class emails go out and their rooms show as free.
 */
class NoClassDay extends Model
{
    protected $fillable = ['department_id', 'first_day', 'last_day', 'reason', 'created_by'];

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
