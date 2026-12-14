<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\User;
use App\Support\AccountFields;
use App\Support\AccountRules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Makes an Admin account from the server, for whoever runs ReserveBot. On the website any Admin makes Admin
 * accounts (Departments); this is for the very first one, or the way back in when no Admin can log in:
 *
 *   php artisan admin:make "Juan Dela Cruz" juan.delacruz@gmail.com
 *   php artisan admin:make "Ana Reyes" ana.reyes@gmail.com --department=bsece
 *
 * The department is picked by its short name (slug, e.g. bscpe); without --department it is the first one.
 * It asks for a starting password (typed twice, not shown). The person picks their own at the first login.
 */
class MakeAdmin extends Command
{
    protected $signature = 'admin:make
        {name : The person or office, e.g. "Juan Dela Cruz"}
        {email : The email they will log in with}
        {--department= : The department\'s short name (slug), e.g. bscpe. Leave it out for the first department}
        {--password= : Starting password (you are asked for it when this is left out)}';

    protected $description = 'Makes an Admin account for a department';

    public function handle(): int
    {
        $slug = $this->option('department');
        $department = $slug !== null
            ? Department::where('slug', $slug)->first()
            : Department::orderBy('id')->first();
        if (! $department) {
            $this->error($slug !== null
                ? 'There is no department with the short name “'.$slug.'”. These exist: '.Department::orderBy('slug')->pluck('slug')->join(', ').'.'
                : 'There is no department yet. Add one first (php artisan db:seed adds BSCpE).');
            $this->line('Nothing was made.');

            return self::FAILURE;
        }

        $name = (string) preg_replace('/\s+/u', ' ', trim((string) $this->argument('name')));
        $email = AccountRules::email($this->argument('email'));
        $password = $this->option('password');
        if ($password === null) {
            $password = (string) $this->secret('Starting password ('.AccountFields::PASSWORD_HINT.')');
            if ($password !== (string) $this->secret('Type it again')) {
                $this->error('The two passwords don’t match. Nothing was made.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(['name' => $name, 'email' => $email, 'password' => $password], [
            'name' => ['required', 'string', 'max:100'],
            'email' => AccountFields::email('admin'),
            'password' => AccountFields::password(),
        ], AccountFields::MESSAGES);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $problem) {
                $this->error($problem);
            }
            $this->line('Nothing was made.');

            return self::FAILURE;
        }

        $admin = User::create([
            'department_id' => $department->id,
            'role' => 'admin',
            'name' => $name,
            'email' => $email,
            'password' => $password,            // hashed automatically by the User model
            'must_change_password' => true,     // they pick their own at the first login
            'is_active' => true,
        ]);

        $this->info('Made an Admin account for '.$admin->name.' ('.$admin->email.') in the '.$department->name.'.');
        $this->line('Give them the starting password; they’ll pick their own when they first log in.');
        $this->line($admin->sendConnectEmail(welcome: true)
            ? 'We emailed them a link to connect their email.'
            : 'The welcome email couldn’t be sent (see README, Email). They can send the link again from My account.');

        return self::SUCCESS;
    }
}
