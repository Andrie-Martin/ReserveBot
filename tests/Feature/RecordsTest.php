<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\OverrideLog;
use App\Models\Room;
use App\Models\Section;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Concerns\UsesDisposableDatabase;
use Tests\TestCase;

/**
 * Records (lab staff and admins): the department's activity log, every room booking and every item booked, with
 * filters and a CSV download. Approvals, rejections and a block's own cancelling are written to the booking's
 * history now, so they show here and on the booking. Database-backed: see Tests\Concerns\UsesDisposableDatabase.
 */
class RecordsTest extends TestCase
{
    use UsesDisposableDatabase;

    private Department $cpe;

    private User $admin;

    private User $staff;

    private User $rep;

    private Section $block;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startDisposableDatabase();
        $this->travelTo(CarbonImmutable::parse('2026-11-09 08:00', 'Asia/Manila'));
        $this->cpe = $this->makeDepartment('Computer Engineering Test Department');
        $this->admin = $this->makeAccount($this->cpe, 'admin', ['name' => 'Ana Admin']);
        $this->staff = $this->makeAccount($this->cpe, 'lab_staff', ['name' => 'Leo Staff']);
        $this->block = $this->makeBlock();
        $this->giveBlockAClass($this->cpe, $this->block);
        $this->rep = $this->makeAccount($this->cpe, 'rep', ['section_id' => $this->block->id, 'name' => 'Bea Prieto']);
        $this->room = $this->makeRoom($this->cpe);
    }

    protected function tearDown(): void
    {
        $this->stopDisposableDatabase();
        parent::tearDown();
    }

    public function test_lab_staff_and_admins_open_records_and_block_accounts_cannot(): void
    {
        $pages = ['/records', '/records/rooms', '/records/equipment', '/records/activity/download', '/records/rooms/download', '/records/equipment/download'];
        foreach ($pages as $page) {
            $this->get($page)->assertRedirect('/login');
        }
        $this->signedInAs($this->rep);
        foreach ($pages as $page) {
            $this->get($page)->assertForbidden();
        }
        foreach ([$this->staff, $this->admin] as $account) {
            $this->signedInAs($account);
            $this->get('/records')->assertOk()->assertSee('Records')->assertSee('Nothing has happened yet.')
                ->assertSee('Download for Excel');
            $this->get('/records/rooms')->assertOk()->assertSee('Nothing booked yet.');
            $this->get('/records/equipment')->assertOk()->assertSee('Nothing booked yet.');
        }
        $this->get('/records/everything/download')->assertNotFound();
    }

    public function test_the_activity_log_lists_bookings_made_and_every_change_since(): void
    {
        $approved = $this->makeBooking($this->rep, $this->room, '2026-11-12 13:00', 'Pending', ['purpose' => 'Approved one']);
        $rejected = $this->makeBooking($this->rep, $this->room, '2026-11-13 13:00', 'Pending', ['purpose' => 'Rejected one']);
        $cancelled = $this->makeBooking($this->rep, $this->room, '2026-11-14 13:00', 'Confirmed', ['purpose' => 'Cancelled one']);

        $this->signedInAs($this->admin)->post(route('bookings.approve', $approved))->assertSessionHas('status');
        $this->post(route('bookings.reject', $rejected), ['reason' => 'Room under repair'])->assertSessionHas('status');
        $this->signedInAs($this->rep)->post(route('bookings.cancel', $cancelled), ['reason' => 'Class moved online'])->assertSessionHas('status');
        $this->signedInAs($this->staff)->from('/today')->post(route('bookings.hand-out', $approved))->assertSessionHas('status');

        // Every decision is in the booking's history now: who, what, why
        $this->assertSame(['Confirmed', 'InUse'], OverrideLog::where('reservation_id', $approved->id)->orderBy('id')->get()->map(fn ($log) => $log->new_value['status'])->all());
        $this->assertSame('Room under repair', OverrideLog::where('reservation_id', $rejected->id)->sole()->reason);
        $cancelLog = OverrideLog::where('reservation_id', $cancelled->id)->sole();
        $this->assertSame(['Cancelled', $this->rep->id, ['status' => 'Confirmed']], [$cancelLog->action, $cancelLog->changed_by, $cancelLog->old_value]);

        $page = $this->get('/records')->assertOk()->getContent();
        foreach (['Ana Admin', '>Approved</span>', '>Rejected</span>', '“Room under repair”', $this->block->name, '>Cancelled</span>', '“Class moved online”',
            'Leo Staff', '>Handed out</span>', 'Handed out the key and items.', '>Booked</span>'] as $text) {
            $this->assertStringContainsString($text, $page, $text);
        }
        $this->assertStringNotContainsString('Approved it.', $page, 'the badge says it; the sentence only when it adds something');
        $this->assertStringContainsString(e(route('bookings.show', [$approved, 'from' => 'records'])), $page);
        $this->assertSame(7, substr_count($page, '<tr>') - 1, '3 bookings made + 4 changes (the header row aside)');

        // The booking's own History says the same, with the block's name for its own cancelling
        $booking = $this->get(route('bookings.show', [$cancelled, 'from' => 'records']))->assertOk()
            ->assertSee($this->block->name.'</strong> cancelled it.', false)->getContent();
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('records'), '#').'"\s+aria-current="page"#', $booking, 'opened from Records, Records stays lit');
        $this->get(route('bookings.show', $approved))->assertOk()->assertSee('Ana Admin</strong> approved it.', false);

        // Filter by what happened
        $rejectedOnly = $this->get('/records?what=Rejected')->assertOk()->getContent();
        $this->assertSame(1, substr_count($rejectedOnly, 'records-kind--rejected'));
        $this->assertStringNotContainsString('records-kind--confirmed', $rejectedOnly);
        $this->assertStringNotContainsString('records-kind--booked', $rejectedOnly);

        // The download says it in words too
        $csv = $this->get('/records/activity/download')->assertOk()->streamedContent();
        $this->assertStringContainsString('Approved it', $csv);
        $this->assertStringContainsString('Room under repair', $csv);
    }

    public function test_records_show_only_the_departments_own_bookings(): void
    {
        $other = $this->makeDepartment('Other Test Department');
        $otherBlock = $this->makeBlock('BSECE 2-');
        $this->giveBlockAClass($other, $otherBlock);
        $otherRep = $this->makeAccount($other, 'rep', ['section_id' => $otherBlock->id]);
        $shared = $this->room;
        $other->rooms()->attach($shared);       // a room both departments use
        $item = $this->makeEquipment($other, 'Other Dept Projector');
        $theirs = $this->makeBooking($otherRep, $shared, '2026-11-12 13:00', 'Confirmed', ['purpose' => 'Their booking']);
        $theirs->equipment()->attach($item->id, ['qty_requested' => 1]);
        $mine = $this->makeBooking($this->rep, $shared, '2026-11-12 08:00', 'Confirmed', ['purpose' => 'Our booking']);

        $this->signedInAs($this->staff);
        $this->get('/records/rooms')->assertOk()->assertSee('Our booking')->assertDontSee('Their booking');
        $this->get('/records/equipment')->assertOk()->assertDontSee('Other Dept Projector')->assertDontSee($otherBlock->name);
        $this->get('/records')->assertOk()->assertSee('#'.$mine->id)->assertDontSee('#'.$theirs->id.'<', false);
        $this->get('/records?q=%23'.$theirs->id)->assertOk()->assertSee('Nothing matches these filters.');
        // Their items aren't even in the filter list
        $this->get('/records/equipment')->assertDontSee('>Other Dept Projector<', false);

        $csv = $this->get('/records/rooms/download')->assertOk()->streamedContent();
        $this->assertStringContainsString('Our booking', $csv);
        $this->assertStringNotContainsString('Their booking', $csv);
    }

    public function test_rooms_and_equipment_rows_with_their_filters(): void
    {
        $projector = $this->makeEquipment($this->cpe, 'Projector', 5, 3);
        $cable = $this->makeEquipment($this->cpe, 'HDMI Cable', 5, 3);
        $secondRoom = $this->makeRoom($this->cpe);
        $a = $this->makeBooking($this->rep, $this->room, '2026-11-10 08:00', 'Confirmed', ['purpose' => 'Morning lecture',
            'borrower_name' => 'Jose Ramos', 'borrower_id_number' => '2022-00731-MN-0', 'other_items' => 'Bluetooth speaker x1']);
        $a->equipment()->attach([$projector->id => ['qty_requested' => 2], $cable->id => ['qty_requested' => 1]]);
        $b = $this->makeBooking($this->rep, $secondRoom, '2026-11-20 13:00', 'Pending', ['purpose' => 'Afternoon review']);
        $c = $this->makeBooking($this->rep, null, '2026-11-11 10:00', 'Completed', ['purpose' => 'Items only',
            'borrower_name' => 'Ana Cruz', 'borrower_id_number' => '2023-01111-MN-0']);
        $c->equipment()->attach($projector->id, ['qty_requested' => 1]);

        $this->signedInAs($this->admin);
        // Rooms: equipment-only bookings aren't room bookings
        $rooms = $this->get('/records/rooms')->assertOk()->getContent();
        $this->assertStringContainsString('Morning lecture', $rooms);
        $this->assertStringContainsString('Afternoon review', $rooms);
        $this->assertStringNotContainsString('Items only', $rooms);
        $this->assertLessThan(strpos($rooms, 'Morning lecture'), strpos($rooms, 'Afternoon review'), 'the latest date first');
        $this->get('/records/rooms?room='.$secondRoom->id)->assertSee('Afternoon review')->assertDontSee('Morning lecture');
        $this->get('/records/rooms?status=Pending')->assertSee('Afternoon review')->assertDontSee('Morning lecture');
        $this->get('/records/rooms?from=2026-11-15&to=2026-11-30')->assertSee('Afternoon review')->assertDontSee('Morning lecture');
        $this->get('/records/rooms?from=2026-11-30&to=2026-11-15')->assertSee('Afternoon review', false);     // swapped dates still work
        $this->get('/records/rooms?q='.urlencode($this->block->name))->assertSee('Morning lecture');
        $this->get('/records/rooms?q='.urlencode('#'.$b->id))->assertSee('Afternoon review')->assertDontSee('Morning lecture');
        $this->get('/records/rooms?q=100%25')->assertOk()->assertSee('Nothing matches these filters.');     // % is a letter, not a wildcard
        $this->get('/records/rooms?status=Nonsense&room=abc&from=2026-02-31&q[]=x')->assertOk()->assertSee('Morning lecture');

        // Equipment: one row per item, typed-in items too, and the borrower
        $items = $this->get('/records/equipment')->assertOk()->getContent();
        foreach (['Projector', 'HDMI Cable', 'Bluetooth speaker x1', 'typed in', 'Jose Ramos', '2022-00731-MN-0', 'Ana Cruz'] as $text) {
            $this->assertStringContainsString($text, $items, $text);
        }
        $this->assertSame(4, substr_count($items, 'class="records-id"'), 'projector ×2 and cable and the speaker on #a, projector on #c');
        $only = $this->get('/records/equipment?item='.$projector->id)->assertOk()->getContent();
        $this->assertSame(2, substr_count($only, 'class="records-id"'));
        $this->assertStringNotContainsString('HDMI Cable</strong>', $only);
        $typed = $this->get('/records/equipment?item=typed')->assertOk()->getContent();
        $this->assertSame(1, substr_count($typed, 'class="records-id"'));
        $this->get('/records/equipment?q=2023-01111')->assertSee('Ana Cruz')->assertDontSee('Jose Ramos');
    }

    public function test_the_download_has_every_matching_row_and_opens_safely_in_excel(): void
    {
        $this->makeBooking($this->rep, $this->room, '2026-11-10 08:00', 'Confirmed', ['purpose' => '=HYPERLINK("http://example.invalid","Click")']);
        $this->makeBooking($this->rep, $this->room, '2026-11-11 08:00', 'Pending', ['purpose' => 'Niño’s review']);

        $response = $this->signedInAs($this->staff)->get('/records/rooms/download?status=Confirmed')->assertOk();
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=reservebot-rooms-records-2026-11-09.csv', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF".'"Booking #",Date,Time,Room', $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(', $csv, 'a formula is written as text');
        $this->assertStringNotContainsString('Niño', $csv, 'only the matching rows');

        $all = $this->get('/records/rooms/download')->streamedContent();
        $this->assertStringContainsString('Niño’s review', $all, 'UTF-8 kept');
        $this->assertSame(3, count(array_filter(explode("\n", trim($all)))), 'a header and two rows');

        $activity = $this->get('/records/activity/download')->assertOk()->streamedContent();
        $this->assertStringContainsString('Date,Time,Who,Role,What', $activity);
        $this->assertStringContainsString('Booked', $activity);
        $this->assertStringContainsString($this->block->name, $activity);
        $this->assertStringContainsString('Item,Quantity', $this->get('/records/equipment/download')->streamedContent());
    }

    public function test_pages_of_25_keep_the_filters(): void
    {
        for ($i = 0; $i < 27; $i++) {
            $this->makeBooking($this->rep, $this->room, CarbonImmutable::parse('2026-11-10 08:00')->addDays($i)->toDateTimeString(), 'Confirmed', ['purpose' => 'Row '.$i]);
        }
        $this->signedInAs($this->staff);
        $first = $this->get('/records/rooms?status=Confirmed')->assertOk()->getContent();
        $this->assertStringContainsString('Showing 1–25 of 27 bookings', $first);
        $this->assertStringContainsString(e(route('records.rooms', ['status' => 'Confirmed', 'page' => 2])).'#records', $first);
        $second = $this->get('/records/rooms?status=Confirmed&page=2')->assertOk()->getContent();
        $this->assertStringContainsString('Showing 26–27 of 27 bookings', $second);
        $this->assertStringContainsString('Row 0', $second, 'the oldest date is last');
    }

    public function test_the_menu_and_home_page_lead_to_records(): void
    {
        foreach ([[$this->staff, '/staff'], [$this->admin, '/admin']] as [$account, $home]) {
            $this->signedInAs($account)->get($home)->assertOk()->assertSee(route('records'), false)->assertSee('Records of every booking');
            $this->assertMatchesRegularExpression('#href="'.preg_quote(route('records'), '#').'"\s+aria-current="page"#', $this->get('/records/rooms')->assertOk()->getContent());
        }
        $this->signedInAs($this->rep)->get('/rep')->assertOk()->assertDontSee(route('records'), false);
    }
}
