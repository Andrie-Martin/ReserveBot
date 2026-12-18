<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * December 2026: the College admin account was merged into the Admin. Every account belongs to a department again,
 * and there are three roles. Needs no database.
 */
class AdminRoleTest extends TestCase
{
    public function test_there_are_three_roles_and_every_one_belongs_to_a_department(): void
    {
        $this->assertSame(['rep' => 'Block account', 'lab_staff' => 'Lab staff', 'admin' => 'Admin'], User::ROLE_LABELS);
        $this->assertSame(['rep', 'lab_staff', 'admin'], User::DEPARTMENT_ROLES);
        $this->assertSame(['rep', 'lab_staff'], User::MANAGED_ROLES, 'Admins are changed on Departments, with their consent, never on Accounts');
        $this->assertFalse(method_exists(User::class, 'isCollegeAdmin'));
    }

    public function test_an_admin_lands_on_the_admin_home_page(): void
    {
        $admin = new User(['name' => 'Someone', 'email' => 'someone@gmail.com', 'role' => 'admin', 'is_active' => true]);
        $admin->id = 777;
        $this->assertStringEndsWith('/admin', $admin->homeUrl());
        $this->assertSame('Admin', $admin->roleLabel());
    }

    public function test_the_college_admin_pages_are_gone(): void
    {
        foreach (['/college', '/college/departments/1', '/college/admins/1'] as $old) {
            $this->get($old)->assertNotFound();
        }
        $this->assertFalse(app('router')->has('college.home'));
        $this->assertTrue(app('router')->has('departments.index'));
        $this->assertTrue(app('router')->has('records'));
    }

    public function test_the_old_command_is_replaced(): void
    {
        $commands = array_keys(app(\Illuminate\Contracts\Console\Kernel::class)->all());
        $this->assertContains('admin:make', $commands);
        $this->assertNotContains('college-admin:make', $commands);
    }
}
