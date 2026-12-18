<?php

namespace Tests\Feature;

use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\DepartmentConfig;
use App\Models\NoClassDay;
use App\Models\Room;
use App\Models\User;
use App\Notifications\ClassReminder;
use App\Services\Bookings;
use App\Services\ClassChecks;
use App\Services\RoomAvailability;
use App\Support\BookingRules;
use App\Support\SchoolCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\UsesDisposableDatabase;
use Tests\TestCase;

/**
 * No-class days (holidays, breaks, class suspensions): lab staff and admins mark them on Manage → No-class days.
 * On those days none of the department's classes meet: no face-to-face or class reminder emails, the classes' rooms
 * are free on Free rooms, their sessions can't be booked, and nobody can answer face-to-face or online for them.
 * Database-backed: see Tests\Concerns\UsesDisposableDatabase.
 */
class NoClassDaysTest extends TestCase
{
    use UsesDisposableDatabase;

    /** The block's class meets on Mondays, 7:30 to 10:30 AM */
    private const MONDAY = '2026-11-09';

    private Department $department;

    private ClassSchedule $class;

    private User $rep;

    private User $staff;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startDisposableDatabase();
        // Sunday morning: the day-before email for Monday's 7:30 class is due
        $this->travelTo(CarbonImmutable::parse('2026-11-08 09:00', 'Asia/Manila'));

        $this->department = $this->makeDepartment();
        $block = $this->makeBlock();
        $this->class = $this->giveBlockAClass($this->department, $block);
        $this->rep = $this->makeAccount($this->department, 'rep', ['section_id' => $block->id]);
        $this->staff = $this->makeAccount($this->department, 'lab_staff');
        $this->admin = $this->makeAccount($this->department, 'admin');
    }

    protected function tearDown(): void
    {
        $this->stopDisposableDatabase();
        parent::tearDown();
    }

    private function noClassOnMonday(?Department $department = null, string $reason = 'Typhoon class suspension'): NoClassDay
    {
        return NoClassDay::create(['department_id' => ($department ?? $this->department)->id, 'first_day' => self::MONDAY,
            'last_day' => self::MONDAY, 'reason' => $reason, 'created_by' => $this->staff->id]);
    }

    private function monday(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::MONDAY, 'Asia/Manila');
    }

    private function stateOnMonday(): string
    {
        return app(ClassChecks::class)->states(collect([$this->class]), $this->monday())[$this->class->id];
    }

    public function test_lab_staff_and_admins_mark_and_remove_no_class_days(): void
    {
        $this->signedInAs($this->staff)->get('/manage/no-class-days')->assertOk()->assertSee('Mark no-class days');

        $this->post('/manage/no-class-days', ['first_day' => '2026-12-21', 'last_day' => '2027-01-03', 'reason' => 'Christmas break'])
            ->assertRedirect('/manage/no-class-days')->assertSessionHas('status');
        $stretch = NoClassDay::where('department_id', $this->department->id)->sole();
        $this->assertSame(['2026-12-21', '2027-01-03', 'Christmas break', $this->staff->id],
            [$stretch->first_day->toDateString(), $stretch->last_day->toDateString(), $stretch->reason, $stretch->created_by]);
        $this->assertSame(14, $stretch->dayCount());
        $this->assertSame('Mon, Dec 21, 2026 to Sun, Jan 3, 2027', $stretch->when());

        // One day: the last day can be left empty
        $this->signedInAs($this->admin)->post('/manage/no-class-days', ['first_day' => self::MONDAY, 'last_day' => '', 'reason' => 'Holiday'])
            ->assertRedirect('/manage/no-class-days');
        $holiday = NoClassDay::where('reason', 'Holiday')->sole();
        $this->assertSame([self::MONDAY, self::MONDAY], [$holiday->first_day->toDateString(), $holiday->last_day->toDateString()]);

        $page = $this->get('/manage/no-class-days')->assertOk();
        $page->assertSee('Christmas break')->assertSee('Mon, Dec 21, 2026 to Sun, Jan 3, 2027')->assertSee('Holiday');

        $this->delete('/manage/no-class-days/'.$stretch->id)->assertRedirect('/manage/no-class-days')->assertSessionHas('status');
        $this->assertModelMissing($stretch);
        $this->assertModelExists($holiday);
    }

    public function test_block_accounts_and_other_departments_cant_change_them(): void
    {
        $stretch = $this->noClassOnMonday();

        $this->signedInAs($this->rep)->get('/manage/no-class-days')->assertForbidden();
        $this->post('/manage/no-class-days', ['first_day' => self::MONDAY, 'reason' => 'Nope'])->assertForbidden();

        $outsider = $this->makeAccount($this->makeDepartment('Another department'), 'admin');
        $this->signedInAs($outsider)->delete('/manage/no-class-days/'.$stretch->id)->assertNotFound();
        $this->get('/manage/no-class-days')->assertOk()->assertDontSee('Typhoon class suspension');
        $this->assertModelExists($stretch);
    }

    public function test_the_form_refuses_days_that_make_no_sense(): void
    {
        $this->signedInAs($this->staff);
        $cases = [
            'last day before the first' => [['first_day' => '2026-11-12', 'last_day' => '2026-11-10', 'reason' => 'Break'], 'last_day'],
            'already over' => [['first_day' => '2026-11-02', 'last_day' => '2026-11-03', 'reason' => 'Break'], 'last_day'],
            'too long' => [['first_day' => '2026-11-09', 'last_day' => '2027-11-09', 'reason' => 'Break'], 'last_day'],
            'no reason' => [['first_day' => '2026-11-09', 'reason' => ''], 'reason'],
            'not a date' => [['first_day' => '2026-02-31', 'reason' => 'Break'], 'first_day'],
        ];
        foreach ($cases as $case => [$form, $field]) {
            $this->from('/manage/no-class-days')->post('/manage/no-class-days', $form)
                ->assertRedirect('/manage/no-class-days')->assertSessionHasErrorsIn('add', [$field]);
        }
        $this->assertSame(0, NoClassDay::count(), 'nothing saved');
    }

    public function test_no_class_emails_go_out_for_a_no_class_day(): void
    {
        $stretch = $this->noClassOnMonday();
        $this->assertSame('off', $this->stateOnMonday());

        $this->artisan('reminders:send')->assertSuccessful();
        Notification::assertNotSentTo($this->rep, ClassReminder::class);

        // Taken off again: the class meets, so the "is it face-to-face?" email goes out as usual
        $stretch->delete();
        $this->assertSame('waiting', $this->stateOnMonday());
        $this->artisan('reminders:send')->assertSuccessful();
        Notification::assertSentTo($this->rep, ClassReminder::class);
    }

    public function test_another_departments_no_class_day_changes_nothing_here(): void
    {
        $this->noClassOnMonday($this->makeDepartment('Another department'));

        $this->assertSame('waiting', $this->stateOnMonday());
        $this->artisan('reminders:send')->assertSuccessful();
        Notification::assertSentTo($this->rep, ClassReminder::class);
    }

    public function test_the_room_shows_as_free_on_free_rooms(): void
    {
        $room = Room::findOrFail($this->class->room_id);
        $busy = fn () => app(RoomAvailability::class)->busy(collect([$room->id]), $this->monday(), $this->staff)[$room->id] ?? [];
        $this->assertCount(1, $busy(), 'the class keeps its room on an ordinary Monday');

        $this->noClassOnMonday();
        $this->assertSame([], $busy(), 'and frees it on a no-class day');

        $this->signedInAs($this->staff)->get('/rooms?date='.self::MONDAY)->assertOk()
            ->assertSee('No classes in '.$this->department->name.' on this day (Typhoon class suspension)', false);

        // The block's calendar says why, and offers no Book button for the class session
        $agenda = app(RoomAvailability::class)->agenda($this->monday(), $this->monday(), $this->rep)[self::MONDAY];
        $this->assertSame(['No class · Typhoon class suspension', true], [$agenda[0]['check'], $agenda[0]['freed']]);
        $this->signedInAs($this->rep)->get('/rooms?date='.self::MONDAY)->assertOk()
            ->assertDontSee('session='.$this->class->id.'_'.self::MONDAY, false);
    }

    public function test_nobody_can_answer_face_to_face_for_a_class_that_doesnt_meet(): void
    {
        $this->noClassOnMonday();

        $this->signedInAs($this->staff)->from('/today?date='.self::MONDAY)
            ->post('/classes/'.$this->class->id.'/'.self::MONDAY.'/mark', ['answer' => 'f2f'])
            ->assertSessionHas('problem', fn (string $problem) => str_contains($problem, 'There are no classes on Monday, November 9'));

        $today = $this->get('/today?date='.self::MONDAY)->assertOk();
        $today->assertSee('No class · room freed')->assertSee('No classes in '.$this->department->name.' on this day: Typhoon class suspension', false);
        $today->assertDontSee('/classes/'.$this->class->id.'/'.self::MONDAY.'/mark', false);

        // The rep's home page and the emailed link say the same, without answer buttons
        $this->signedInAs($this->rep)->get('/rep')->assertOk()->assertSee('No class · Typhoon class suspension')
            ->assertDontSee('/classes/'.$this->class->id.'/'.self::MONDAY.'/answer', false);
        $link = app(ClassChecks::class)->link($this->class, $this->monday(), $this->rep, 'online');
        $this->get($link)->assertOk()->assertSee('There are no classes on this day (Typhoon class suspension)', false)
            ->assertDontSee('id="check-answers"', false);
    }

    public function test_class_sessions_on_no_class_days_cant_be_booked(): void
    {
        $bookings = app(Bookings::class);
        $rules = BookingRules::for(DepartmentConfig::forDepartment($this->department));
        $key = $this->class->id.'_'.self::MONDAY;
        $keys = fn () => array_column($bookings->sessions($this->rep, $rules), 'key');
        $this->assertContains($key, $keys(), 'an ordinary Monday can be booked');

        $this->noClassOnMonday();
        $this->assertNotContains($key, $keys());
        [$session, $problem] = $bookings->findSession($this->rep, $key, $rules);
        $this->assertNull($session);
        $this->assertStringContainsString('There are no classes on Monday, November 9 (Typhoon class suspension)', $problem);
    }

    public function test_the_philippine_holidays_and_pup_calendar_are_offered_and_added_once(): void
    {
        // Now: November 8, 2026 (setUp), so everything on the built-in list is still to come
        $this->signedInAs($this->staff)->get('/manage/no-class-days')->assertOk()
            ->assertSee('Philippine holidays and the PUP calendar')->assertSee('Christmas vacation')->assertSee('Add them');
        $this->assertCount(count(SchoolCalendar::DAYS), NoClassDay::missingBuiltIn($this->department->id));

        $this->post('/manage/no-class-days/built-in')->assertRedirect('/manage/no-class-days')->assertSessionHas('status');
        $this->assertSame(count(SchoolCalendar::DAYS), NoClassDay::where('department_id', $this->department->id)->whereNotNull('source')->count());
        $this->assertSame([], NoClassDay::missingBuiltIn($this->department->id));
        $this->get('/manage/no-class-days')->assertOk()
            ->assertSee('Every upcoming one is on the list')->assertSee('PUP calendar')->assertSee('Proclamation No. 1427');

        // Pressing it again adds nothing; one removed by hand is offered again
        $this->post('/manage/no-class-days/built-in')
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'already on the list'));
        NoClassDay::where('department_id', $this->department->id)->where('reason', 'Labor Day')->delete();
        $this->assertSame(['Labor Day'], array_map(fn (NoClassDay $row) => $row->reason, NoClassDay::missingBuiltIn($this->department->id)));

        $this->signedInAs($this->rep)->post('/manage/no-class-days/built-in')->assertForbidden();
    }

    public function test_built_in_days_that_are_over_are_left_out_and_the_rest_count_as_no_class_days(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-26 08:00', 'Asia/Manila'));     // Good Friday

        $added = NoClassDay::addBuiltIn($this->department->id);
        $this->assertSame('2027-03-25', $added[0]->first_day->toDateString(), 'Holy Week is still on: it ends tomorrow');
        $this->assertNotContains('Christmas vacation', array_map(fn (NoClassDay $row) => $row->reason, $added));
        $this->assertSame('Maundy Thursday, Good Friday and Black Saturday', NoClassDay::reasonFor($this->department->id, CarbonImmutable::today()));
        $this->assertNull($added[0]->created_by);
        $this->assertSame('Proclamation No. 1427', $added[0]->markedBy());
    }

    public function test_a_new_department_starts_with_the_built_in_days(): void
    {
        $this->signedInAs($this->admin)->post('/departments', ['name' => 'Department of Holiday Tests'])->assertRedirect();

        $department = Department::where('name', 'Department of Holiday Tests')->sole();
        $this->assertSame(count(SchoolCalendar::DAYS), NoClassDay::where('department_id', $department->id)->whereNotNull('source')->count());
    }
}
