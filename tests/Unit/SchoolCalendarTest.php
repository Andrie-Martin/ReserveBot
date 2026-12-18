<?php

namespace Tests\Unit;

use App\Support\SchoolCalendar;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** The built-in no-class days (Philippine holidays, PUP calendar) are well formed and match their sources */
class SchoolCalendarTest extends TestCase
{
    public function test_every_entry_is_well_formed(): void
    {
        $previous = '';
        foreach (SchoolCalendar::DAYS as $i => $entry) {
            $this->assertCount(4, $entry, 'entry '.$i);
            [$first, $last, $reason, $source] = $entry;
            foreach ([$first, $last] as $day) {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $day);
                $this->assertNotFalse($date, $day);
                $this->assertSame($day, $date->toDateString(), 'a real date: '.$day);
            }
            $this->assertLessThanOrEqual($last, $first, $reason);
            $this->assertGreaterThanOrEqual($previous, $first, 'in date order: '.$reason);
            $previous = $first;
            $this->assertNotSame('', trim($reason));
            $this->assertLessThanOrEqual(100, mb_strlen($reason), 'fits the reason column: '.$reason);
            $this->assertArrayHasKey($source, SchoolCalendar::SOURCES, $reason);
        }
    }

    public function test_it_follows_the_2027_proclamation_and_the_pup_calendar(): void
    {
        $covers = function (string $day, string $source): bool {
            foreach (SchoolCalendar::DAYS as [$first, $last, , $from]) {
                if ($from === $source && $first <= $day && $day <= $last) {
                    return true;
                }
            }

            return false;
        };

        // Proclamation No. 1427: regular holidays and special (non-working) days, including the additional ones
        foreach (['2027-01-01', '2027-02-06', '2027-03-25', '2027-03-26', '2027-03-27', '2027-04-09', '2027-05-01', '2027-06-12',
            '2027-08-21', '2027-08-30', '2027-11-01', '2027-11-02', '2027-11-30', '2027-12-08', '2027-12-24', '2027-12-25',
            '2027-12-30', '2027-12-31'] as $day) {
            $this->assertTrue($covers($day, 'ph-2027'), $day.' is a 2027 holiday');
        }
        // The EDSA People Power Revolution Anniversary is a special WORKING day: classes as usual
        foreach (SchoolCalendar::DAYS as [$first, $last]) {
            $this->assertFalse($first <= '2027-02-25' && $last >= '2027-02-25', 'February 25, 2027 is a school day');
        }
        // PUP: Christmas vacation from the day after the first semester ends (December 22) to January 5
        $this->assertContains(['2026-12-23', '2027-01-05', 'Christmas vacation', 'pup'], SchoolCalendar::DAYS);
    }

    public function test_only_entries_that_arent_over_are_upcoming(): void
    {
        $upcoming = SchoolCalendar::upcoming(CarbonImmutable::parse('2027-11-02'));

        $this->assertSame('2027-11-01', $upcoming[0][0]->toDateString(), 'one that ends today still counts');
        $this->assertSame([], SchoolCalendar::upcoming(CarbonImmutable::parse('2028-01-01')));
        $this->assertSame('PUP calendar', SchoolCalendar::label('pup'));
        $this->assertNull(SchoolCalendar::label(null));
    }
}
