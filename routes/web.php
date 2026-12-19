<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountRequestsController;
use App\Http\Controllers\AccountsController;
use App\Http\Controllers\AdminAccountsController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ClassCheckController;
use App\Http\Controllers\DepartmentsController;
use App\Http\Controllers\EmailLinkController;
use App\Http\Controllers\ManageEquipmentController;
use App\Http\Controllers\ManageNoClassDaysController;
use App\Http\Controllers\ManageRoomsController;
use App\Http\Controllers\ManageRulesController;
use App\Http\Controllers\ManageTimetableController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\RecordsController;
use App\Http\Controllers\RepController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\TodayController;
use Illuminate\Support\Facades\Route;

// ---- Log in / log out ----
// 'guest' = only for people who aren't logged in (others go to their home page)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');

    // Phase 9: "Forgot password?" emails a link to pick a new one
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:forgot-password')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:reset-password')->name('password.update');
});
// Not 'guest': a browser that is already logged in (the form was still open in another tab) is told so,
// instead of the new login being dropped without a word. See LoginController::login.
Route::post('/login', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// Phase 9: the button in the "connect your email" email. 'signed' = only the exact link we sent,
// before it expires; it works whether or not you're logged in (e.g. opened on a phone).
Route::get('/connect-email/{user}/{hash}', [EmailLinkController::class, 'connect'])
    ->middleware(['signed', 'throttle:email-links'])->name('email.connect');

// Phase 10: the buttons in the "is your class face-to-face?" emails. A page for one rep that works
// without logging in, until the class ends ('signed' = only the exact link we sent).
Route::match(['get', 'post'], '/class-check/{class}/{date}/{user}', [ClassCheckController::class, 'email'])
    ->where('date', '\d{4}-\d{2}-\d{2}')
    ->middleware(['signed', 'throttle:email-links'])->name('class-check');

// The Approve and Decline buttons in the email asking an Admin to agree to a change to their account. A page that
// works without logging in (a turned-off Admin can answer too) until the request ends; only its buttons answer.
Route::match(['get', 'post'], '/account-requests/{accountRequest}/answer', [AccountRequestsController::class, 'email'])
    ->middleware(['signed', 'throttle:email-links'])->name('account-requests.email');

// ---- Pages for logged-in users ('auth' sends everyone else to /login) ----
// 'auth.session' logs a session out when the account's password changes (on another device, or by an admin).
// 'account' logs out turned-off accounts and asks for a new password after an admin set one.
Route::middleware(['auth', 'auth.session', 'account'])->group(function () {
    // Everyone lands on their own home page
    Route::get('/', fn () => redirect(auth()->user()->homeUrl()))->name('home');

    // Phase 9: first login (or after an admin set a new password): pick your own password
    Route::get('/welcome', [PasswordController::class, 'welcome'])->name('welcome');
    Route::put('/welcome', [PasswordController::class, 'saveWelcome'])->name('welcome.save');

    // Phase 9: My account (everyone): Information and Password tabs
    Route::get('/account', [AccountController::class, 'edit'])->name('account');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::post('/account/photo', [AccountController::class, 'photo'])->name('account.photo');
    Route::delete('/account/photo', [AccountController::class, 'removePhoto'])->name('account.photo.remove');
    Route::post('/account/email-link', [EmailLinkController::class, 'resend'])->name('email.resend');
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])->name('password.change');
    Route::get('/photos/{user}', [PhotoController::class, 'show'])->name('photos.show');

    // Phase 4: which rooms are free (every role)
    Route::get('/rooms', [AvailabilityController::class, 'index'])->middleware('role:rep,lab_staff,admin')->name('rooms');

    // Phase 5: booking a room, equipment, or both (block accounts; the role key is still 'rep')
    Route::middleware('role:rep')->group(function () {
        // Phase 9: only after the rep's Gmail or PUP webmail is connected
        Route::middleware('email.connected')->group(function () {
            Route::get('/book', [BookingController::class, 'create'])->name('book');
            Route::post('/book', [BookingController::class, 'store'])->name('book.store');
        });

        // Phase 6: a rep's own bookings, and cancelling one (with a reason)
        Route::get('/my-bookings', [BookingController::class, 'mine'])->name('bookings.mine');
        Route::post('/bookings/{reservation}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');

        // Phase 10: is one of the block's classes face-to-face? (home page)
        Route::post('/classes/{class}/{date}/answer', [ClassCheckController::class, 'asRep'])
            ->where('date', '\d{4}-\d{2}-\d{2}')->name('classes.answer');
    });

    // One booking: the block that made it, and its department's lab staff and admins
    Route::get('/bookings/{reservation}', [BookingController::class, 'show'])->middleware('role:rep,lab_staff,admin')->name('bookings.show');

    // Phase 6: lab staff and admins approve or reject requests
    Route::middleware('role:lab_staff,admin')->group(function () {
        Route::get('/requests', [ReviewController::class, 'index'])->name('requests');
        Route::post('/bookings/{reservation}/approve', [ReviewController::class, 'approve'])->name('bookings.approve');
        Route::post('/bookings/{reservation}/reject', [ReviewController::class, 'reject'])->name('bookings.reject');

        // Phase 7: the lab staff's day
        Route::get('/today', [TodayController::class, 'index'])->name('today');
        Route::post('/bookings/{reservation}/hand-out', [TodayController::class, 'handOut'])->name('bookings.hand-out');
        Route::post('/bookings/{reservation}/returned', [TodayController::class, 'returned'])->name('bookings.returned');
        Route::post('/bookings/{reservation}/no-show', [TodayController::class, 'noShow'])->name('bookings.no-show');
        Route::post('/bookings/{reservation}/staff-cancel', [TodayController::class, 'cancel'])->name('bookings.staff-cancel');
        Route::post('/bookings/{reservation}/move', [TodayController::class, 'move'])->name('bookings.move');

        // Records: the department's activity log, every room booking and every item booked, with a CSV download
        Route::get('/records', [RecordsController::class, 'activity'])->name('records');
        Route::get('/records/rooms', [RecordsController::class, 'rooms'])->name('records.rooms');
        Route::get('/records/equipment', [RecordsController::class, 'equipment'])->name('records.equipment');
        Route::get('/records/{kind}/download', [RecordsController::class, 'download'])
            ->whereIn('kind', ['activity', 'rooms', 'equipment'])->name('records.download');

        // Phase 10: lab staff and admins mark a class face-to-face or online (Today page)
        Route::post('/classes/{class}/{date}/mark', [ClassCheckController::class, 'asStaff'])
            ->where('date', '\d{4}-\d{2}-\d{2}')->name('classes.mark');

        // Phase 8: managing rooms, equipment and the booking rules
        Route::prefix('manage')->name('manage.')->group(function () {
            Route::get('/', fn () => redirect()->route('manage.rooms'))->name('index');
            Route::get('/rooms', [ManageRoomsController::class, 'index'])->name('rooms');
            Route::post('/rooms', [ManageRoomsController::class, 'store'])->name('rooms.store');
            Route::get('/rooms/{room}', [ManageRoomsController::class, 'edit'])->name('rooms.edit');
            Route::put('/rooms/{room}', [ManageRoomsController::class, 'update'])->name('rooms.update');
            Route::delete('/rooms/{room}', [ManageRoomsController::class, 'destroy'])->name('rooms.destroy');
            Route::get('/equipment', [ManageEquipmentController::class, 'index'])->name('equipment');
            Route::post('/equipment', [ManageEquipmentController::class, 'store'])->name('equipment.store');
            Route::get('/equipment/{equipment}', [ManageEquipmentController::class, 'edit'])->name('equipment.edit');
            Route::put('/equipment/{equipment}', [ManageEquipmentController::class, 'update'])->name('equipment.update');
            Route::delete('/equipment/{equipment}', [ManageEquipmentController::class, 'destroy'])->name('equipment.destroy');
            Route::post('/categories', [ManageEquipmentController::class, 'storeCategory'])->name('categories.store');
            Route::put('/categories/{category}', [ManageEquipmentController::class, 'updateCategory'])->name('categories.update');
            Route::get('/rules', [ManageRulesController::class, 'edit'])->name('rules');
            Route::put('/rules', [ManageRulesController::class, 'update'])->name('rules.update');
            Route::put('/semesters/{term}', [ManageRulesController::class, 'updateTerm'])->name('terms.update');

            // Holidays, breaks and class suspensions: days the department has no classes (no class emails, rooms free)
            Route::get('/no-class-days', [ManageNoClassDaysController::class, 'index'])->name('no-class-days');
            Route::post('/no-class-days', [ManageNoClassDaysController::class, 'store'])->name('no-class-days.store');
            Route::post('/no-class-days/built-in', [ManageNoClassDaysController::class, 'addBuiltIn'])->name('no-class-days.built-in');
            Route::delete('/no-class-days/{noClassDay}', [ManageNoClassDaysController::class, 'destroy'])
                ->whereNumber('noClassDay')->name('no-class-days.destroy');

            // Phase 11: the timetable. A new one (uploaded, or changed on the site) is checked, then
            // replaces the one in use right away; the one in use is kept as a backup.
            Route::get('/timetable', [ManageTimetableController::class, 'index'])->name('timetable');
            Route::get('/timetable/view', [ManageTimetableController::class, 'view'])->name('timetable.view');
            Route::get('/timetable/download', [ManageTimetableController::class, 'download'])->name('timetable.download');
            Route::post('/timetable/upload', [ManageTimetableController::class, 'upload'])->name('timetable.upload');
            Route::post('/timetable/draft', [ManageTimetableController::class, 'start'])->name('timetable.start');
            Route::get('/timetable/draft', [ManageTimetableController::class, 'draft'])->name('timetable.draft');
            Route::delete('/timetable/draft', [ManageTimetableController::class, 'discard'])->name('timetable.discard');
            Route::get('/timetable/draft/download', [ManageTimetableController::class, 'downloadDraft'])->name('timetable.draft.download');
            Route::post('/timetable/draft/rows', [ManageTimetableController::class, 'addRow'])->name('timetable.rows.store');
            Route::post('/timetable/draft/rows/undo', [ManageTimetableController::class, 'undo'])->name('timetable.rows.undo');
            Route::get('/timetable/draft/rows/{row}', [ManageTimetableController::class, 'editRow'])->whereNumber('row')->name('timetable.rows.edit');
            Route::put('/timetable/draft/rows/{row}', [ManageTimetableController::class, 'updateRow'])->whereNumber('row')->name('timetable.rows.update');
            Route::delete('/timetable/draft/rows/{row}', [ManageTimetableController::class, 'deleteRow'])->whereNumber('row')->name('timetable.rows.destroy');
            Route::get('/timetable/check', [ManageTimetableController::class, 'check'])->name('timetable.check');
            Route::post('/timetable/semester', [ManageTimetableController::class, 'semester'])->name('timetable.semester');
            Route::post('/timetable/replace', [ManageTimetableController::class, 'apply'])->name('timetable.apply');
            Route::get('/timetable/backups/{backup}/download', [ManageTimetableController::class, 'downloadBackup'])->name('timetable.backups.download');
            Route::post('/timetable/backups/{backup}/restore', [ManageTimetableController::class, 'restore'])->name('timetable.backups.restore');
        });
    });

    // Block accounts
    Route::prefix('rep')->name('rep.')->middleware('role:rep')->group(function () {
        Route::get('/', [RepController::class, 'home'])->name('home');
    });

    // Lab staff (admins can open these too)
    Route::prefix('staff')->name('staff.')->middleware('role:lab_staff,admin')->group(function () {
        Route::get('/', [StaffController::class, 'home'])->name('home');
    });

    // Admins
    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/', [AdminController::class, 'home'])->name('home');
    });

    // Every Admin: the departments, adding one, and each department's Admin accounts (until December 2026 this was
    // the College admin's). A new Admin is made at once; changing, moving or deleting an existing Admin is a request
    // that Admin approves on their home page or by email. Nothing inside another department: no bookings or rooms.
    Route::middleware('role:admin')->group(function () {
        Route::get('/departments', [DepartmentsController::class, 'index'])->name('departments.index');
        Route::post('/departments', [DepartmentsController::class, 'store'])->name('departments.store');
        Route::get('/departments/{department}', [DepartmentsController::class, 'show'])->name('departments.show');
        Route::put('/departments/{department}', [DepartmentsController::class, 'update'])->name('departments.update');
        Route::post('/departments/{department}/admins', [DepartmentsController::class, 'storeAdmin'])->name('departments.admins.store');
        // Asking an Admin of another department to move here (from the department's page) ...
        Route::post('/departments/{department}/admins/move', [DepartmentsController::class, 'moveHere'])->name('departments.admins.move-here');

        // ... or from the Admin's own page: new details, another department, or deleting the account
        Route::get('/admins/{account}', [AdminAccountsController::class, 'show'])->name('admins.show');
        Route::put('/admins/{account}', [AdminAccountsController::class, 'update'])->name('admins.update');
        Route::put('/admins/{account}/department', [AdminAccountsController::class, 'move'])->name('admins.move');
        Route::delete('/admins/{account}', [AdminAccountsController::class, 'destroy'])->name('admins.destroy');

        // Answering a request about your own account (home page), or cancelling one you sent
        Route::post('/account-requests/{accountRequest}/approve', [AccountRequestsController::class, 'approve'])->name('account-requests.approve');
        Route::post('/account-requests/{accountRequest}/decline', [AccountRequestsController::class, 'decline'])->name('account-requests.decline');
        Route::delete('/account-requests/{accountRequest}', [AccountRequestsController::class, 'cancel'])->name('account-requests.cancel');
    });

    // Phase 9 (admins only): the department's block accounts and lab staff accounts
    Route::prefix('accounts')->name('accounts.')->middleware('role:admin')->group(function () {
        Route::get('/', [AccountsController::class, 'index'])->name('index');
        Route::post('/', [AccountsController::class, 'store'])->name('store');
        Route::get('/{account}', [AccountsController::class, 'edit'])->name('edit');
        Route::put('/{account}', [AccountsController::class, 'update'])->name('update');
        Route::put('/{account}/password', [AccountsController::class, 'password'])->name('password');
        Route::delete('/{account}', [AccountsController::class, 'destroy'])->name('destroy');
    });
});

// ---- Any other address: our "Page not found" page ----
Route::fallback(fn () => abort(404));
