<?php

use App\Models\NoClassDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Built-in no-class days: the Philippine holidays and the PUP academic calendar's breaks (App\Support\SchoolCalendar).
 *
 *   source: null when lab staff or an admin marked the days; otherwise where they came from ('ph-2027', 'pup', ...)
 *
 * Every department that already exists gets the upcoming ones on its Manage → No-class days list now. New departments
 * get them when they're added, and the page offers any that are missing (after a yearly update, or one removed by hand).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('no_class_days', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('reason');
        });

        $today = CarbonImmutable::today();
        foreach (DB::table('departments')->orderBy('id')->pluck('id') as $departmentId) {
            NoClassDay::addBuiltIn((int) $departmentId, $today);
        }
    }

    public function down(): void
    {
        DB::table('no_class_days')->whereNotNull('source')->delete();
        Schema::table('no_class_days', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
