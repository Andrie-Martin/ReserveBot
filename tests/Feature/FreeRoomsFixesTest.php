<?php

namespace Tests\Feature;

use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Room;
use App\Models\Term;
use App\Models\User;
use App\Support\TimeSlots;
use Carbon\CarbonImmutable;
use Tests\Concerns\UsesDisposableDatabase;
use Tests\TestCase;

/**
 * QA TT-11 (the "outside the semester" notice) and FREE-09 (a room's Book button without a time search).
 * Database-backed: see Tests\Concerns\UsesDisposableDatabase.
 */
class FreeRoomsFixesTest extends TestCase
{
    use UsesDisposableDatabase;

    private Department $department;

    private User $rep;

    private ClassSchedule $class;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startDisposableDatabase();
        $this->travelTo(CarbonImmutable::parse('2026-11-09 08:00', 'Asia/Manila'));   // a Monday morning
        $this->department = $this->makeDepartment();
        $block = $this->makeBlock();
        $this->rep = $this->makeAccount($this->department, 'rep', ['section_id' => $block->id]);
        $this->class = $this->giveBlockAClass($this->department, $block);              // Mondays 7:30-10:30 AM
        $this->room = $this->class->room;
    }

    protected function tearDown(): void
    {
        $this->stopDisposableDatabase();
        parent::tearDown();
    }

    // ---- TT-11: the notice follows the semester the timetable uses, not any semester that is still on file ----

    public function test_the_outside_the_semester_notice_before_during_and_after_a_semester(): void
    {
        $term = Term::findOrFail($this->class->term_id);
        $page = fn () => $this->signedInAs($this->rep)->get('/rooms')->assertOk();

        $term->update(['start_date' => '2026-11-01', 'end_date' => '2026-12-19']);
        $page()->assertViewHas('inTerm', true)->assertDontSee('outside the semester');

        $term->update(['start_date' => '2027-02-08', 'end_date' => '2027-06-30']);     // before the semester
        $page()->assertViewHas('inTerm', false)->assertSee('This day is outside the semester, so there are no classes.');

        $term->update(['start_date' => '2026-06-01', 'end_date' => '2026-10-31']);     // after the semester
        $page()->assertViewHas('inTerm', false)->assertSee('This day is outside the semester, so there are no classes.');
    }

    public function test_an_old_semester_with_no_classes_left_does_not_hide_the_notice(): void
    {
        // Applying a new timetable moves the classes to the new semester but leaves the old one on file.
        Term::create(['name' => 'Old semester', 'start_date' => '2026-08-01', 'end_date' => '2026-12-19']);
        Term::whereKey($this->class->term_id)->update(['start_date' => '2027-02-08', 'end_date' => '2027-06-30']);

        $this->signedInAs($this->rep)->get('/rooms')->assertOk()
            ->assertViewHas('inTerm', false)->assertSee('This day is outside the semester, so there are no classes.');
    }

    // ---- FREE-09: Book on a room card without a time search still ends with that room picked ----

    public function test_book_without_a_time_search_names_the_room_and_starts_on_its_first_free_time(): void
    {
        // Monday 16th: the class holds the room until 10:30, so it is free from 10:30 AM to closing
        $url = route('book', ['for' => 'other', 'date' => '2026-11-16', 'room' => $this->room->id]);

        $step1 = $this->signedInAs($this->rep)->get($url)->assertOk()
            ->assertSee('Booking <strong>'.$this->room->name.'</strong>', false)
            ->assertSee(TimeSlots::span(630, 1260))
            ->assertViewHas('picked', fn ($picked) => $picked['from'] === '10:30' && $picked['to'] === '13:30' && $picked['room'] == $this->room->id);
        $this->assertStringContainsString('<option value="10:30" selected', $step1->getContent());

        // Pressing Next sends those fields: step 2 has the room selected, on "Room only"
        $step2 = $this->get(route('book', ['room' => $this->room->id, 'for' => 'other', 'date' => '2026-11-16', 'from' => '10:30', 'to' => '13:30']))->assertOk();
        $this->assertMatchesRegularExpression('/name="room" value="'.$this->room->id.'" checked/', $step2->getContent());

        // "Change" keeps the room and the day and times
        $changeUrl = $step2->viewData('changeUrl');
        $this->assertSame(route('book', ['for' => 'other', 'date' => '2026-11-16', 'from' => '10:30', 'to' => '13:30', 'room' => $this->room->id, 'change' => 1]), $changeUrl);
        $this->get($changeUrl)->assertOk()->assertViewHas('when', fn ($when) => $when === null)
            ->assertViewHas('picked', fn ($picked) => $picked['from'] === '10:30' && $picked['to'] === '13:30' && $picked['date'] === '2026-11-16');
    }

    public function test_a_time_the_room_is_busy_says_why_it_is_not_selected(): void
    {
        $this->signedInAs($this->rep)
            ->get(route('book', ['room' => $this->room->id, 'for' => 'other', 'date' => '2026-11-16', 'from' => '08:00', 'to' => '09:00']))
            ->assertOk()->assertSee($this->room->name.' isn’t free for that whole time', false);
    }

    public function test_a_time_picked_by_the_rep_is_never_replaced_and_other_choices_are_untouched(): void
    {
        $this->signedInAs($this->rep);
        // Times already in the address: step 1 shows them as given
        $this->get(route('book', ['for' => 'other', 'date' => '2026-11-16', 'from' => '14:00', 'to' => '15:00', 'change' => 1, 'room' => $this->room->id]))
            ->assertViewHas('picked', fn ($picked) => $picked['from'] === '14:00' && $picked['to'] === '15:00')->assertViewHas('carried', fn ($carried) => $carried === null);
        // No room in the address: nothing is carried or filled in
        $this->get(route('book', ['for' => 'other', 'date' => '2026-11-16']))
            ->assertViewHas('carried', fn ($carried) => $carried === null)->assertViewHas('picked', fn ($picked) => ! isset($picked['from']));
        // A class booking never carries a room
        $this->get(route('book', ['for' => 'class']))->assertViewHas('carried', fn ($carried) => $carried === null);
    }
}
