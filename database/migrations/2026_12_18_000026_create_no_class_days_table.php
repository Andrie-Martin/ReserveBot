<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Days with no classes in a department: holidays, breaks and class suspensions. Lab staff and admins mark them on
 * Manage → No-class days. On those days none of the department's classes meet: block accounts get no face-to-face
 * or class reminder emails, and the classes' rooms show as free on Free rooms (App\Services\ClassChecks, state 'off').
 *
 * One row is one stretch of days, first_day to last_day (the same day for a single day).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('no_class_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->date('first_day');
            $table->date('last_day');
            $table->string('reason', 100);                                                  // e.g. "Christmas break"
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['department_id', 'last_day', 'first_day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('no_class_days');
    }
};
