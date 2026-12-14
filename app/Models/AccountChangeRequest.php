<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * An Admin asking another Admin to agree to a change to their account (see App\Services\AdminChanges).
 *
 *   edit:   new details (proposed): any of name, email, is_active (turned on or off)
 *   move:   to another department (proposed: department_id)
 *   delete: delete the account, or turn it off when it has history
 *
 * Nothing changes until the Admin it is about approves, on their home page or with the emailed button.
 * A request nobody answers ends after DAYS days.
 */
class AccountChangeRequest extends Model
{
    /** How long a request waits for an answer */
    public const DAYS = 7;

    protected $fillable = [
        'target_id', 'requested_by', 'action', 'proposed', 'status', 'outcome', 'answered_via', 'expires_at', 'answered_at',
    ];

    protected function casts(): array
    {
        return ['proposed' => 'array', 'expires_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    /** The Admin whose account it is */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_id');
    }

    /** The Admin who asked */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** Still waiting for an answer, and not past its days */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', 'pending')->where('expires_at', '>', now());
    }

    public function isOpen(): bool
    {
        return $this->status === 'pending' && $this->expires_at->isFuture();
    }

    /** Where it stands, in words */
    public function stateLabel(): string
    {
        return match (true) {
            $this->isOpen() => 'Waiting for an answer',
            $this->status === 'pending' => 'Ended without an answer',
            $this->status === 'approved' => 'Approved',
            $this->status === 'declined' => 'Declined',
            default => 'Cancelled',
        };
    }

    /** The badge colour for stateLabel() (the booking status colours) */
    public function stateBadge(): string
    {
        return match (true) {
            $this->isOpen() => 'st-pending',
            $this->status === 'approved' => 'st-confirmed',
            $this->status === 'declined' => 'st-rejected',
            default => 'st-cancelled',
        };
    }

    /**
     * What would change, one line each. $you: worded for the Admin it is about ("Change your email to ..."),
     * otherwise for everyone else ("Change the email to ...").
     *
     * @return list<string>
     */
    public function lines(bool $you = true): array
    {
        $changes = $this->proposed ?? [];
        $your = $you ? 'your' : 'the';

        return match ($this->action) {
            'edit' => array_values(array_filter([
                array_key_exists('name', $changes) ? 'Change '.$your.' name to “'.$changes['name'].'”' : null,
                array_key_exists('email', $changes) ? 'Change '.$your.' email to '.$changes['email']
                    .($you ? ' (you connect it again with the link we email it)' : '') : null,
                array_key_exists('is_active', $changes)
                    ? ($changes['is_active']
                        ? 'Turn '.$your.' account back on'.($you ? ', so you can log in again' : '')
                        : 'Turn '.$your.' account off'.($you ? ': you won’t be able to log in' : ''))
                    : null,
            ])),
            'move' => [($you ? 'Move you to the ' : 'Move to the ')
                .(Department::find($changes['department_id'] ?? null)?->name ?? 'another department')
                .($you ? ': from then on you run that department instead of this one' : '')],
            'delete' => [$you
                ? 'Delete your account. If it has approved, rejected or changed bookings, it is turned off instead and that history stays.'
                : 'Delete the account (turned off instead if it has approved, rejected or changed bookings)'],
            default => [],
        };
    }

    /** All of lines(false) in one sentence part: 'change the name to “Ana”; turn the account off' */
    public function summary(): string
    {
        return implode('; ', array_map('lcfirst', $this->lines(false)));
    }

    /** Would approving it end the account's logins (turn it off, or delete it)? */
    public function endsLogin(): bool
    {
        return $this->action === 'delete'
            || ($this->action === 'edit' && array_key_exists('is_active', $this->proposed ?? []) && ! $this->proposed['is_active']);
    }

    /** A short name for the request ("Change details", "Move", "Delete") */
    public function title(): string
    {
        return match ($this->action) {
            'edit' => 'Change details',
            'move' => 'Move to another department',
            default => 'Delete account',
        };
    }

    /**
     * The address behind the emailed buttons. Signed, so it works without logging in (a turned-off Admin can still
     * answer), only for this request, until it ends. $picked only marks a button on the page: opening it answers nothing.
     */
    public function emailUrl(string $picked): string
    {
        return URL::temporarySignedRoute('account-requests.email', $this->expires_at, [
            'accountRequest' => $this->id,
            'picked' => $picked,
        ]);
    }
}
