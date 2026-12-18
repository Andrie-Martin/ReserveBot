<?php

namespace App\Services;

use App\Models\AccountChangeRequest;
use App\Models\Department;
use App\Models\User;
use App\Notifications\AccountChangeAnswered;
use App\Notifications\AccountChangeAsked;
use App\Support\AccountFields;
use Closure;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Changes to another Admin's account happen only with that Admin's consent.
 *
 * An Admin asks (ask) and nothing changes yet. The Admin it is about answers on their home page or with the emailed
 * buttons (approve, decline), or the Admin who asked takes it back (cancel). A request nobody answers ends after
 * AccountChangeRequest::DAYS days. Each account has at most one waiting request of each kind (edit, move, delete).
 *
 * Approving checks the change again (the email may have been taken since, or the Admin who asked may have been
 * turned off), then makes it. Emails about requests only go to connected emails, so a mistyped address can't answer.
 * Every step is written to the log: who, which account, which request; never an email address or a password.
 */
final class AdminChanges
{
    /** The form (error bag) each kind of request comes from */
    public const BAGS = ['edit' => 'details', 'move' => 'move', 'delete' => 'delete'];

    /**
     * Asks $target to agree to $action with $changes. Throws a ValidationException (in the form's bag) while a
     * request of the same kind is still waiting for them.
     *
     * @return array{0: AccountChangeRequest, 1: bool}  the request, and whether it was emailed
     */
    public function ask(User $by, User $target, string $action, array $changes = []): array
    {
        $request = DB::transaction(function () use ($by, $target, $action, $changes) {
            // The account's row is locked, so two Admins asking at the same moment can't both get through
            User::whereKey($target->id)->lockForUpdate()->first();
            $waiting = AccountChangeRequest::open()->with('requester')
                ->where('target_id', $target->id)->where('action', $action)->first();
            if ($waiting) {
                $mine = $waiting->requested_by === $by->id;
                throw ValidationException::withMessages([
                    'request' => 'A request like this is already waiting for '.$target->name.'’s answer (asked by '
                        .($mine ? 'you' : $waiting->requester->name).' on '.$waiting->created_at->format('M j').').'
                        .($mine ? ' Cancel it below to ask for something else.' : ' Wait for their answer first.'),
                ])->errorBag(self::BAGS[$action]);
            }

            return AccountChangeRequest::create([
                'target_id' => $target->id,
                'requested_by' => $by->id,
                'action' => $action,
                'proposed' => $changes ?: null,
                'status' => 'pending',
                'expires_at' => now()->addDays(AccountChangeRequest::DAYS),
            ]);
        });
        $this->log('asked another Admin to agree to a change', $by, $target, $request);

        return [$request, $this->email($target, new AccountChangeAsked($request->load('requester.department')))];
    }

    /**
     * The Admin it is about agrees. The change is checked again, then made.
     *
     * @return array{0: bool, 1: string}  whether it was made, and what to tell the Admin who answered
     */
    public function approve(AccountChangeRequest $request, string $via): array
    {
        [$done, $message, $after] = DB::transaction(function () use ($request, $via) {
            $fresh = AccountChangeRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $fresh || ! $fresh->isOpen()) {
                return [false, $this->notWaiting($fresh), null];
            }
            $target = User::whereKey($fresh->target_id)->lockForUpdate()->first();
            $by = User::find($fresh->requested_by);
            if ($target?->role !== 'admin') {
                $this->close($fresh, 'cancelled', 'Closed without a change: the account isn’t an Admin account anymore.', $via);

                return [false, 'This request was closed without a change: the account isn’t an Admin account anymore.', null];
            }
            if ($by?->role !== 'admin' || ! $by->is_active) {
                $this->close($fresh, 'cancelled', 'Closed without a change: '.($by->name ?? 'the Admin who asked').' isn’t an Admin who can log in anymore.', $via);

                return [false, 'This request was closed without a change: '.($by->name ?? 'the Admin who asked').' isn’t an Admin who can log in anymore.', null];
            }

            return match ($fresh->action) {
                'edit' => $this->edit($fresh, $target, $by, $via),
                'move' => $this->move($fresh, $target, $by, $via),
                default => $this->delete($fresh, $target, $by, $via),
            };
        });

        if ($after) {
            $after();
        }

        return [$done, $message];
    }

    /** @return array{0: bool, 1: string} */
    public function decline(AccountChangeRequest $request, string $via): array
    {
        [$done, $message, $after] = DB::transaction(function () use ($request, $via) {
            $fresh = AccountChangeRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $fresh || ! $fresh->isOpen()) {
                return [false, $this->notWaiting($fresh), null];
            }
            $this->close($fresh, 'declined', null, $via);
            $target = $fresh->target;
            $by = $fresh->requester;
            $this->log('declined a change to their Admin account', $target, $target, $fresh);

            return [true, 'Declined. Nothing about your account changed. '.$by->name.' can see your answer.',
                fn () => $this->email($by, new AccountChangeAnswered($target->name, false, $fresh->lines(false), null))];
        });
        if ($after) {
            $after();
        }

        return [$done, $message];
    }

    /**
     * The Admin who asked takes the request back.
     *
     * @return array{0: bool, 1: string}
     */
    public function cancel(AccountChangeRequest $request, User $by): array
    {
        return DB::transaction(function () use ($request, $by) {
            $fresh = AccountChangeRequest::whereKey($request->id)->lockForUpdate()->first();
            if (! $fresh || ! $fresh->isOpen()) {
                return [false, $this->notWaiting($fresh)];
            }
            $this->close($fresh, 'cancelled', 'Cancelled by '.$by->name.'.', null);
            $this->log('cancelled their request', $by, $fresh->target, $fresh);

            return [true, 'Cancelled your request to '.$fresh->target->name.'. Nothing was changed.'];
        });
    }

    /** @return array{0: bool, 1: string, 2: ?Closure} */
    private function edit(AccountChangeRequest $request, User $target, User $by, string $via): array
    {
        $changes = $request->proposed ?? [];
        if (array_key_exists('email', $changes)) {
            // The email may have been taken by another account since it was asked
            $check = Validator::make(['email' => $changes['email']], ['email' => AccountFields::email('admin', $target->id)], AccountFields::MESSAGES);
            if ($check->fails()) {
                $why = $check->errors()->first('email');
                $this->close($request, 'cancelled', 'Couldn’t be done: '.$why, $via);

                return [false, 'This change can’t be made anymore: '.$why.' Nothing was changed.', null];
            }
        }

        $done = [];
        $wasActive = $target->is_active;
        if (array_key_exists('name', $changes)) {
            $target->name = $changes['name'];
            $done[] = 'Your name is now '.$changes['name'].'.';
        }
        $emailChanged = array_key_exists('email', $changes) && $changes['email'] !== $target->email;
        if ($emailChanged) {
            $target->email = $changes['email'];
            $target->email_verified_at = null;      // the new email needs its own link
            $done[] = 'Your email is now '.$changes['email'].': we emailed it a link to connect it.';
        }
        if (array_key_exists('is_active', $changes)) {
            $target->is_active = (bool) $changes['is_active'];
            $done[] = $target->is_active ? 'Your account is turned on again.' : 'Your account is turned off: it can’t log in anymore.';
        }
        $target->save();

        $note = $wasActive && ! $target->is_active ? $this->noAdminLeft($target) : '';
        $this->close($request, 'approved', 'Done.'.$note, $via);
        $this->log('approved a change to their Admin account', $target, $target, $request);
        $lines = $request->lines(false);

        return [true, 'Done. '.implode(' ', $done), function () use ($target, $by, $emailChanged, $lines, $note) {
            if ($emailChanged) {
                $target->sendConnectEmail();
            }
            $this->email($by, new AccountChangeAnswered($target->name, true, $lines, trim($note) ?: null));
        }];
    }

    /** @return array{0: bool, 1: string, 2: ?Closure} */
    private function move(AccountChangeRequest $request, User $target, User $by, string $via): array
    {
        $to = Department::find($request->proposed['department_id'] ?? null);
        $from = $target->department;
        if (! $to) {
            $this->close($request, 'cancelled', 'Couldn’t be done: the department isn’t there anymore.', $via);

            return [false, 'This change can’t be made anymore: the department isn’t there anymore. Nothing was changed.', null];
        }
        if ($to->is($from)) {
            $this->close($request, 'approved', 'Nothing to do: already an Admin of the '.$to->name.'.', $via);

            return [true, 'You are already an Admin of the '.$to->name.', so nothing changed.', null];
        }

        if ($target->isOnlyActiveAdmin()) {      // the others may have been turned off since it was asked
            $this->close($request, 'cancelled', 'Couldn’t be done: you are the only Admin of the '.$from->name.' who can log in.', $via);

            return [false, 'This change can’t be made anymore: you are the only Admin of the '.$from->name.' who can log in, so moving would leave it with nobody to run it. Nothing was changed.', null];
        }

        $lines = $request->lines(false);
        $target->update(['department_id' => $to->id]);
        $left = User::where('department_id', $from->id)->where('role', 'admin')->where('is_active', true)->exists()
            ? '' : ' The '.$from->name.' now has no Admin who can log in.';
        $this->close($request, 'approved', 'Moved from the '.$from->name.' to the '.$to->name.'.'.$left, $via);
        $this->log('approved moving their Admin account', $target, $target, $request, ['from_department_id' => $from->id]);
        $outcome = 'Moved from the '.$from->name.' to the '.$to->name.'.'.$left;

        return [true, 'Done. You now run the '.$to->name.' and no longer see the '.$from->name.'.'.$left,
            fn () => $this->email($by, new AccountChangeAnswered($target->name, true, $lines, $outcome))];
    }

    /** @return array{0: bool, 1: string, 2: ?Closure} */
    private function delete(AccountChangeRequest $request, User $target, User $by, string $via): array
    {
        $lines = $request->lines(false);
        if ($target->hasHistory()) {
            $wasActive = $target->is_active;
            $target->update(['is_active' => false]);
            $note = $wasActive ? $this->noAdminLeft($target) : '';
            $outcome = 'Turned off instead of deleted: the account has approved, rejected or changed bookings, and that history stays.'.$note;
            $this->close($request, 'approved', $outcome, $via);
            $this->log('approved deleting their Admin account (turned off: it has history)', $target, $target, $request);

            return [true, 'Your account has approved, rejected or changed bookings, so it was turned off instead of deleted. It can’t log in anymore, and that history stays.',
                fn () => $this->email($by, new AccountChangeAnswered($target->name, true, $lines, $outcome))];
        }

        $name = $target->name;
        $photo = $target->photo_path;
        $note = $target->is_active ? $this->noAdminLeft($target) : '';
        $this->log('approved deleting their Admin account', $target, $target, $request);
        DB::table('password_reset_tokens')->where('email', $target->email)->delete();
        $target->delete();      // its requests (this one included) go with it

        return [true, 'Your account is deleted.', function () use ($photo, $by, $name, $lines, $note) {
            Photos::delete($photo);
            $this->email($by, new AccountChangeAnswered($name, true, $lines, 'The account is deleted.'.$note));
        }];
    }

    private function close(AccountChangeRequest $request, string $status, ?string $outcome, ?string $via): void
    {
        $request->forceFill([
            'status' => $status,
            'outcome' => $outcome,
            'answered_via' => in_array($status, ['approved', 'declined'], true) ? $via : null,
            'answered_at' => now(),
        ])->save();
    }

    /** Why a request can't be answered anymore */
    private function notWaiting(?AccountChangeRequest $request): string
    {
        return match (true) {
            $request === null => 'This request isn’t there anymore.',
            $request->status === 'pending' => 'This request ended on '.$request->expires_at->format('M j, g:i A').' without an answer, so nothing was changed.',
            $request->status === 'approved' => 'This request was already approved.',
            $request->status === 'declined' => 'This request was already declined. Nothing was changed.',
            default => 'This request was cancelled. Nothing was changed.',
        };
    }

    /** Said when an Admin turned off leaves their department with no Admin who can log in */
    private function noAdminLeft(User $target): string
    {
        $others = User::where('department_id', $target->department_id)->where('role', 'admin')->where('is_active', true)
            ->whereKeyNot($target->id)->exists();

        return $others ? '' : ' The '.$target->department->name.' now has no Admin who can log in.';
    }

    /** Emails $to, only if their email is connected. False if it wasn't sent. */
    private function email(User $to, Notification $notification): bool
    {
        if (! $to->hasConnectedEmail()) {
            return false;
        }
        try {
            $to->notify($notification);

            return true;
        } catch (Throwable $e) {
            report($e);     // the reason goes to the log (storage/logs/laravel.log)

            return false;
        }
    }

    /** Who did what to which account. Never an email address or a password. */
    private function log(string $what, User $by, ?User $account, AccountChangeRequest $request, array $extra = []): void
    {
        Log::info('Admin '.$what, ['by' => $by->id, 'account' => $account?->id, 'request' => $request->id, 'action' => $request->action] + $extra);
    }
}
