<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The no-class days every department starts with: the Philippine regular holidays and special (non-working) days,
 * and the breaks on the PUP academic calendar. App\Models\NoClassDay::addBuiltIn() puts the upcoming ones on a
 * department's Manage → No-class days list, where lab staff and admins can remove any that don't apply.
 *
 * Updating it (once a year):
 *  - Holidays: Malacañang proclaims next year's around September (2026: Proclamation No. 1006, s. 2025; 2027:
 *    Proclamation No. 1427, s. 2026). Copy the regular holidays and special (non-working) days, not the special
 *    (working) days: those are school days (EDSA People Power Revolution Anniversary, February 25).
 *    Eid'l Fitr and Eid'l Adha are proclaimed separately, close to the date: add them when they are.
 *  - PUP: https://www.pup.edu.ph/about/calendar (days with no classes only: vacations, holidays the calendar adds).
 * Then press "Add them" on Manage → No-class days (each department) to put the new ones on its list.
 */
final class SchoolCalendar
{
    /** Where the days come from: key => [short label for the list, full name] */
    public const SOURCES = [
        'ph-2026' => ['Proclamation No. 1006', 'Proclamation No. 1006, s. 2025 (holidays for 2026)'],
        'ph-2027' => ['Proclamation No. 1427', 'Proclamation No. 1427, s. 2026 (holidays for 2027)'],
        'pup' => ['PUP calendar', 'PUP academic calendar, AY 2026-2027'],
    ];

    /**
     * [first day, last day, reason, source], in order of the first day. Days next to each other with one source are one
     * entry. Overlaps are fine (Christmas Day is a holiday and inside PUP's Christmas vacation): either one frees the day.
     */
    public const DAYS = [
        // PUP academic calendar, AY 2026-2027: the first semester ends December 22, the second starts January 20
        ['2026-12-23', '2027-01-05', 'Christmas vacation', 'pup'],
        // 2026, Proclamation No. 1006 (what's left of the year)
        ['2026-12-24', '2026-12-25', 'Christmas Eve and Christmas Day', 'ph-2026'],
        ['2026-12-30', '2026-12-31', 'Rizal Day and Last Day of the Year', 'ph-2026'],

        // 2027, Proclamation No. 1427 (February 25, EDSA Anniversary, is a special working day: classes as usual),
        // with Easter Sunday and Araw ng Maynila from the PUP calendar
        ['2027-01-01', '2027-01-01', 'New Year’s Day', 'ph-2027'],
        ['2027-02-06', '2027-02-06', 'Chinese New Year', 'ph-2027'],
        ['2027-03-25', '2027-03-27', 'Maundy Thursday, Good Friday and Black Saturday', 'ph-2027'],
        ['2027-03-28', '2027-03-28', 'Easter Sunday', 'pup'],
        ['2027-04-09', '2027-04-09', 'Araw ng Kagitingan (Day of Valor)', 'ph-2027'],
        ['2027-05-01', '2027-05-01', 'Labor Day', 'ph-2027'],
        ['2027-06-12', '2027-06-12', 'Independence Day', 'ph-2027'],
        ['2027-06-24', '2027-06-24', 'Araw ng Maynila (Manila Day)', 'pup'],
        ['2027-08-21', '2027-08-21', 'Ninoy Aquino Day', 'ph-2027'],
        ['2027-08-30', '2027-08-30', 'National Heroes Day', 'ph-2027'],
        ['2027-11-01', '2027-11-02', 'All Saints’ Day and All Souls’ Day', 'ph-2027'],
        ['2027-11-30', '2027-11-30', 'Bonifacio Day', 'ph-2027'],
        ['2027-12-08', '2027-12-08', 'Feast of the Immaculate Conception of Mary', 'ph-2027'],
        ['2027-12-24', '2027-12-25', 'Christmas Eve and Christmas Day', 'ph-2027'],
        ['2027-12-30', '2027-12-31', 'Rizal Day and Last Day of the Year', 'ph-2027'],
    ];

    /**
     * The entries that aren't over yet on $today, as [first, last, reason, source] with dates as CarbonImmutable
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable, 2: string, 3: string}>
     */
    public static function upcoming(CarbonImmutable $today): array
    {
        $list = [];
        foreach (self::DAYS as [$first, $last, $reason, $source]) {
            if ($last >= $today->toDateString()) {
                $list[] = [CarbonImmutable::createFromFormat('!Y-m-d', $first), CarbonImmutable::createFromFormat('!Y-m-d', $last), $reason, $source];
            }
        }

        return $list;
    }

    /** 'PUP calendar', 'Proclamation No. 1427', … (null for a key that isn't listed) */
    public static function label(?string $source): ?string
    {
        return self::SOURCES[$source][0] ?? null;
    }
}
