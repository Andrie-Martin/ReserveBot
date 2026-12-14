<?php

namespace App\Http\Controllers;

use App\Models\AccountChangeRequest;
use App\Services\DepartmentSetup;
use App\Services\DeskStats;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function home(Request $request): View
    {
        $user = $request->user()->load('department', 'section');

        return view('home', [
            'title' => 'Admin',
            'user' => $user,
            'intro' => 'Approve requests, run the day, and manage the department and its accounts.',
            // Other Admins asking to change this Admin's account: nothing changes until they approve here or by email
            'accountRequests' => AccountChangeRequest::open()->where('target_id', $user->id)
                ->with('requester.department')->oldest()->get(),
            'stats' => DeskStats::for($user),
            // A new department starts empty: what it still has to add before its blocks can book
            'setup' => DepartmentSetup::for($user->department, $user),
            'classes' => null,
            'ready' => [
                ['label' => 'Review requests', 'url' => route('requests')],
                ['label' => "Today's schedule", 'url' => route('today')],
                ['label' => 'See which rooms are free', 'url' => route('rooms')],
                ['label' => 'Manage rooms, equipment and rules', 'url' => route('manage.rooms')],
                ['label' => 'Timetable (new semester)', 'url' => route('manage.timetable')],
                ['label' => 'Records of every booking', 'url' => route('records')],
                ['label' => 'Block and lab staff accounts', 'url' => route('accounts.index')],
                ['label' => 'Departments and their Admins', 'url' => route('departments.index')],
            ],
            'comingNext' => [
                'Reminders by Facebook Messenger, once the site is online',
            ],
        ]);
    }
}
