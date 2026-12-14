<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Onlayn dominonu sınamaq üçün 2 təsdiqlənmiş test istifadəçisi yaradır (lokal sınaq üçün).
 *   php artisan domino:test-users            → yaradır (şifrə: test1234)
 *   php artisan domino:test-users --password=1234
 *   php artisan domino:test-users --remove   → silir
 *
 * Qeyd: yalnız lokal sınaq üçündür; sınaqdan sonra --remove ilə silin.
 */
class TestDominoUsers extends Command
{
    protected $signature = 'domino:test-users {--password=test1234 : Hər iki hesabın şifrəsi} {--remove : Test hesablarını sil}';

    protected $description = 'Onlayn dominonu sınamaq üçün 2 təsdiqlənmiş test istifadəçisi yaradır (və ya silir)';

    public function handle(): int
    {
        $accounts = [
            ['username' => 'test1', 'name' => 'Test Birinci', 'email' => 'test1@test.local'],
            ['username' => 'test2', 'name' => 'Test İkinci', 'email' => 'test2@test.local'],
        ];

        if ($this->option('remove')) {
            $n = User::whereIn('username', ['test1', 'test2'])->orWhereIn('email', ['test1@test.local', 'test2@test.local'])->delete();
            $this->info("Silindi: {$n} test hesabı.");

            return self::SUCCESS;
        }

        $password = (string) $this->option('password');
        if (strlen($password) < 4) {
            $this->error('Şifrə ən azı 4 simvol olmalıdır.');

            return self::FAILURE;
        }

        foreach ($accounts as $a) {
            $u = User::where('username', $a['username'])->orWhere('email', $a['email'])->first() ?? new User();
            $u->forceFill([
                'username' => $a['username'],
                'name' => $a['name'],
                'email' => $a['email'],
                'password' => $password,       // 'hashed' cast avtomatik hash edir
                'email_verified_at' => now(),  // təsdiqlənmiş → onlayn siyahısında görünür
            ])->save();
            $this->line("  Giriş: {$a['email']}   (və ya istifadəçi adı: {$a['username']})   Şifrə: {$password}");
        }

        $this->info('2 test istifadəçisi hazırdır.');
        $this->line('İki ayrı brauzerdə (biri incognito) login səhifəsindən e-poçt + şifrə ilə daxil olun, hər ikisi domino səhifəsini açıq saxlasın.');
        $this->warn('Sınaqdan sonra silmək üçün: php artisan domino:test-users --remove');

        return self::SUCCESS;
    }
}
