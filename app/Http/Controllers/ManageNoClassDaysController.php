<?php

namespace App\Http\Controllers;

use App\Models\NoClassDay;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Lab staff and admins mark the days their department has no classes: holidays, breaks and class suspensions
 * (App\Models\NoClassDay). On those days none of the department's classes meet: block accounts get no face-to-face
 * or class reminder emails, the classes' rooms show as free on Free rooms, and their sessions can't be booked.
 * Bookings already made stay as they are.
 *
 * Every department starts with the Philippine holidays and the PUP calendar's breaks (App\Support\SchoolCalendar);
 * the page offers any of those that aren't on its list, to add in one go.
 */
class ManageNoClassDaysController extends Controller
{
    /** The most days one stretch can cover: a long break fits, a mistyped year (2207) doesn't */
    public const MAX_DAYS = 120;

    /** How many past stretches the page lists */
    private const PAST_SHOWN = 20;

    public function index(Request $request): View
    {
        $department = $request->user()->department;
        $today = CarbonImmutable::today()->toDateString();

        return view('manage.no_class_days', [
            'department' => $department,
            // Built-in days (Philippine holidays, PUP calendar) that aren't over and aren't on the list
            'missing' => NoClassDay::missingBuiltIn($department->id),
            // Now and coming up, soonest first
            'upcoming' => NoClassDay::with('creator')->where('department_id', $department->id)
                ->where('last_day', '>=', $today)->orderBy('first_day')->orderBy('id')->get(),
            // Already over, latest first: kept as a record, nothing to change
            'past' => NoClassDay::with('creator')->where('department_id', $department->id)
                ->where('last_day', '<', $today)->orderByDesc('first_day')->orderByDesc('id')->limit(self::PAST_SHOWN)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $today = CarbonImmutable::today();
        $validator = Validator::make($request->all(), [
            'first_day' => ['required', 'date_format:Y-m-d'],
            'last_day' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:100'],
        ], [
            'first_day.*' => 'Pick the first day with no classes.',
            'last_day.*' => 'Pick the last day with no classes, or leave it empty for one day.',
            'reason.required' => 'Say why there are no classes, for example “Christmas break”.',
            'reason.*' => 'Keep the reason under 100 characters.',
        ]);

        // Checks that compare the two days, with each other and with today
        $validator->after(function ($validator) use ($request, $today) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            [$first, $last] = $this->days($request);
            if ($last->lt($first)) {
                $validator->errors()->add('last_day', 'The last day can’t be before the first day.');
            } elseif ($last->lt($today)) {
                $validator->errors()->add('last_day', 'These days are over already. Pick today or a later day.');
            } elseif ($first->diffInDays($last) + 1 > self::MAX_DAYS) {
                $validator->errors()->add('last_day', 'Mark at most '.self::MAX_DAYS.' days at a time.');
            }
        });
        $data = $validator->validateWithBag('add');
        [$first, $last] = $this->days($request);

        $stretch = NoClassDay::create([
            'department_id' => $user->department_id,
            'first_day' => $first->toDateString(),
            'last_day' => $last->toDateString(),
            'reason' => $data['reason'],
            'created_by' => $user->id,
        ]);

        $message = 'Saved: no classes on '.$stretch->when().' ('.$stretch->reason.'). Block accounts get no class emails for '
            .($stretch->dayCount() === 1 ? 'that day' : 'those days').', and the rooms of '.$user->department->name.'’s classes show as free.';

        return $this->saved($message, [$stretch], $user->department_id);
    }

    /** Puts the Philippine holidays and PUP calendar days that aren't on the list on it */
    public function addBuiltIn(Request $request): RedirectResponse
    {
        $user = $request->user();
        $added = NoClassDay::addBuiltIn($user->department_id, null, $user->id);
        if (! $added) {
            return redirect()->route('manage.no-class-days')->with('status', 'Every upcoming Philippine holiday and PUP calendar day is already on the list.');
        }

        $message = 'Added '.count($added).' '.(count($added) === 1 ? 'entry' : 'entries').' from the Philippine holidays and the PUP calendar. '
            .'Block accounts get no class emails on those days, and the rooms of '.$user->department->name.'’s classes show as free.';

        return $this->saved($message, $added, $user->department_id);
    }

    public function destroy(Request $request, NoClassDay $noClassDay): RedirectResponse
    {
        abort_unless($noClassDay->department_id === $request->user()->department_id, 404);
        $noClassDay->delete();

        return redirect()->route('manage.no-class-days')->with('status', 'Removed: '.$noClassDay->when().' ('.$noClassDay->reason.'). '
            .'Classes on '.($noClassDay->dayCount() === 1 ? 'that day' : 'those days').' meet again, and block accounts get their class emails.');
    }

    /**
     * Back to the list with $message. Class-session bookings on the new days still hold their rooms: the message says
     * which, so they can be cancelled if the class isn't happening.
     *
     * @param  list<NoClassDay>  $stretches
     */
    private function saved(string $message, array $stretches, int $departmentId): RedirectResponse
    {
        $sessions = Reservation::blocking()
            ->whereNotNull('class_schedule_id')
            ->whereRelation('classSchedule', 'department_id', $departmentId)
            ->where(function ($query) use ($stretches) {
                foreach ($stretches as $stretch) {
                    $query->orWhere(fn ($q) => $q->where('start_time', '>=', $stretch->first_day->toDateString())
                        ->where('start_time', '<', $stretch->last_day->copy()->addDay()->toDateString()));
                }
            })
            ->orderBy('start_time')
            ->pluck('id');
        if ($sessions->isNotEmpty()) {
            $message .= ' '.($sessions->count() === 1 ? 'A class-session booking on these days still holds its room' : $sessions->count().' class-session bookings on these days still hold their rooms')
                .': #'.$sessions->implode(', #').'. '.($sessions->count() === 1 ? 'Cancel it if the class isn’t happening.' : 'Cancel them if those classes aren’t happening.');
        }

        return redirect()->route('manage.no-class-days')
            ->with('status', $message)
            ->with('status_tone', $sessions->isNotEmpty() ? 'warning' : null);
    }

    /** [first, last] from the form: a missing last day means the first day only */
    private function days(Request $request): array
    {
        $first = CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->input('first_day'));
        $last = filled($request->input('last_day')) ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->input('last_day')) : $first;

        return [$first, $last];
    }
}
