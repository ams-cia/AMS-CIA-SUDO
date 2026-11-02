<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Login dengan akun Microsoft (Entra ID):
     * - microsoft_email = akun Microsoft (userPrincipalName) yang boleh masuk sebagai user ini;
     * - microsoft_id = object ID Entra, diikat saat login pertama agar akun lain dengan alamat sama tidak bisa masuk.
     *
     * Akun yang sudah ada diberi akun Microsoft dummy (diganti Super Admin di Manajemen User);
     * Super Admin & Administrator mendapat akun Microsoft khusus (dibuat oleh IT di Entra ID).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('microsoft_email')->nullable()->unique()->after('email');
            $table->string('microsoft_id')->nullable()->unique()->after('microsoft_email');
        });

        $taken = [];

        foreach (DB::table('users')->orderBy('id')->get(['id', 'email']) as $row) {
            $user = User::withTrashed()->find($row->id);

            $base = match (true) {
                $user->hasRole(User::SUPER_ADMIN_ROLE) => User::SUPER_ADMIN_MICROSOFT_ACCOUNT,
                $user->hasRole(User::ADMIN_ROLE) => User::ADMIN_MICROSOFT_ACCOUNT,
                default => Str::lower(Str::before($row->email, '@')).'@'.User::DUMMY_MICROSOFT_DOMAIN,
            };

            // Alamat ganda (mis. dua Administrator) diberi akhiran angka
            $account = $base;
            for ($i = 2; in_array($account, $taken, true); $i++) {
                $account = Str::replaceFirst('@', $i.'@', $base);
            }
            $taken[] = $account;

            DB::table('users')->where('id', $row->id)->update(['microsoft_email' => $account]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['microsoft_email']);
            $table->dropUnique(['microsoft_id']);
            $table->dropColumn(['microsoft_email', 'microsoft_id']);
        });
    }
};
