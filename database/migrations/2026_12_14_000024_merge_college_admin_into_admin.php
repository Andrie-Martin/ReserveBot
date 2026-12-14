<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The College admin is merged into the Admin (undoes the schema of 2026_11_10_000023).
 *
 * Every Admin now has the College admin's Departments pages: adding and renaming departments, and making the Admin
 * accounts of any department. Changing, moving or deleting another Admin needs that Admin's consent
 * (account_change_requests, the next migration).
 *
 * Existing College admin accounts become Admins of the first department (BSCpE where it exists, otherwise the
 * oldest one). They keep their name, email, password and photo. Then:
 *  - users.role loses 'college_admin'
 *  - users.department_id is required again (CHECK chk_users_department goes)
 *
 * MariaDB only (like 2026_11_10_000023, which this reverses).
 */
return new class extends Migration
{
    public function up(): void
    {
        $collegeAdmins = DB::table('users')->where('role', 'college_admin')->count();
        if ($collegeAdmins > 0) {
            $department = DB::table('departments')->where('slug', 'bscpe')->value('id')
                ?? DB::table('departments')->orderBy('id')->value('id');
            if ($department === null) {
                throw new RuntimeException("Can't merge: {$collegeAdmins} College admin account(s) exist but there is no department to put them in. Add a department first.");
            }
            DB::table('users')->where('role', 'college_admin')
                ->update(['role' => 'admin', 'department_id' => $department, 'updated_at' => now()]);
        }

        DB::statement('ALTER TABLE users DROP CONSTRAINT chk_users_department');
        DB::statement('ALTER TABLE users MODIFY department_id BIGINT UNSIGNED NOT NULL');
        DB::statement("ALTER TABLE users MODIFY role ENUM('rep', 'lab_staff', 'admin') NOT NULL DEFAULT 'rep'");
    }

    /** Brings the College admin role back as a choice. The accounts that were College admins stay Admins. */
    public function down(): void
    {
        DB::statement("ALTER TABLE users MODIFY role ENUM('rep', 'lab_staff', 'admin', 'college_admin') NOT NULL DEFAULT 'rep'");
        DB::statement('ALTER TABLE users MODIFY department_id BIGINT UNSIGNED NULL');
        DB::statement("ALTER TABLE users ADD CONSTRAINT chk_users_department CHECK (
            (role = 'college_admin' AND department_id IS NULL) OR (role <> 'college_admin' AND department_id IS NOT NULL))");
    }
};
