<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * إنشاء حساب مدير أو إعادة تعيينه (مفيد إذا نُسيت كلمة مرور المدير).
 *
 *   php artisan damas:create-admin admin
 *   php artisan damas:create-admin owner --name="صاحب المحل" --password=secret123
 */
class CreateAdmin extends Command
{
    protected $signature = 'damas:create-admin
        {username : اسم المستخدم للدخول (حروف إنجليزية وأرقام) / login username}
        {--name= : الاسم الظاهر / display name}
        {--password= : كلمة المرور، تُولَّد عشوائياً إن لم تُحدَّد / password (random if omitted)}';

    protected $description = 'إنشاء حساب مدير أو إعادة تعيين كلمة مروره / Create an admin account or reset its password';

    public function handle(): int
    {
        $username = trim((string) $this->argument('username'));

        if (! preg_match('/^[A-Za-z0-9._-]{3,60}$/', $username)) {
            $this->error('اسم المستخدم يجب أن يكون 3-60 حرفاً إنجليزياً أو رقماً (ويمكن استخدام . _ -).');
            $this->line('Username must be 3-60 characters: letters, digits, dot, underscore or dash.');

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?? '');
        $generated = $password === '';

        if ($generated) {
            $password = Str::password(12, symbols: false);
        } elseif (mb_strlen($password) < 6) {
            $this->error('كلمة المرور يجب ألا تقل عن 6 أحرف. / Password must be at least 6 characters.');

            return self::FAILURE;
        }

        $user = User::query()->where('username', $username)->first();
        $created = $user === null;
        $user ??= new User(['username' => $username]);

        $user->fill([
            'name' => $this->option('name') ?: ($user->name ?: 'المدير'),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'password' => $password,
        ])->save();

        // المدير يصل إلى كل المحلات تلقائياً، فلا حاجة لربطه بمحلات
        $user->shops()->detach();

        $this->info($created
            ? 'تم إنشاء حساب المدير. / Admin account created.'
            : 'تم تحويل الحساب إلى مدير فعّال وتغيير كلمة مروره. / Existing account is now an active admin with a new password.');

        $this->table(
            ['اسم المستخدم / Username', 'كلمة المرور / Password'],
            [[$username, $generated ? $password : '(كما أدخلتها / as provided)']],
        );

        if ($generated) {
            $this->warn('احفظ كلمة المرور الآن، فلن تظهر مرة أخرى. / Save this password now; it will not be shown again.');
        }

        return self::SUCCESS;
    }
}
