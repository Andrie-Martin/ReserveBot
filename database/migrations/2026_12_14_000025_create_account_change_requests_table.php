<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An Admin asks another Admin to agree to a change to their account: new details (name, email, turned on or off),
 * a move to another department, or deleting it. Nothing changes until the other Admin approves, in the app or with
 * the emailed button. A request nobody answers ends after 7 days (expires_at).
 *
 *   status:   pending, approved, declined, cancelled (by the Admin who asked, or because it can't be done anymore)
 *   proposed: edit: {"name": .., "email": .., "is_active": ..} (only what changes); move: {"department_id": ..}
 *             (not called "changes": Eloquent models already use that name for something else)
 *   outcome:  what happened, in words (for example "Turned off instead of deleted: the account has history")
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_id')->constrained('users')->cascadeOnDelete();       // the Admin whose account it is
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();    // the Admin who asked
            $table->enum('action', ['edit', 'move', 'delete']);
            $table->json('proposed')->nullable();
            $table->enum('status', ['pending', 'approved', 'declined', 'cancelled'])->default('pending');
            $table->string('outcome')->nullable();
            $table->enum('answered_via', ['app', 'email'])->nullable();
            // dateTime, not timestamp: an older MariaDB would otherwise reset a NOT NULL timestamp on every update
            $table->dateTime('expires_at');
            $table->dateTime('answered_at')->nullable();
            $table->timestamps();

            $table->index(['target_id', 'status']);
            $table->index(['requested_by', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_change_requests');
    }
};
