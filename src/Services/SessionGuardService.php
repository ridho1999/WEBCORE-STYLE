<?php

namespace CoreBank\Master\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SessionGuardService
{
    /**
     * Menimpa token lama kalau sudah ada baris untuk user+bank itu — inilah
     * mekanisme "kick"-nya: begitu token baru ditulis, token lama di sesi
     * manapun yang masih menyimpannya otomatis tidak cocok lagi.
     *
     * Ruling: pakai exists()-check manual (bukan updateOrInsert() seperti
     * disebut di plan) supaya created_at TIDAK ikut tertimpa setiap kali
     * user yang sama claim ulang — updateOrInsert($attrs, $values) akan
     * memakai $values yang sama persis untuk path UPDATE maupun INSERT,
     * jadi created_at di $values akan selalu di-reset ke now() pada UPDATE
     * kalau disertakan, atau tidak terisi sama sekali pada INSERT kalau
     * tidak disertakan — exists()-check manual di bawah menghindari
     * keduanya sekaligus.
     */
    public function claim(string $bankCode, int|string $userId): string
    {
        $token = Str::random(40);

        $exists = DB::table('active_sessions')
            ->where('user_id', $userId)
            ->where('bank_code', $bankCode)
            ->exists();

        if ($exists) {
            DB::table('active_sessions')
                ->where('user_id', $userId)
                ->where('bank_code', $bankCode)
                ->update(['token' => $token, 'updated_at' => now()]);
        } else {
            DB::table('active_sessions')->insert([
                'user_id' => $userId,
                'bank_code' => $bankCode,
                'token' => $token,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Disimpan sebagai NILAI payload sesi (bukan dibandingkan dengan ID
        // sesi itu sendiri) — supaya sesi milik user yang baru saja login
        // tetap valid walau regenerate() dipanggil sesudahnya (lihat
        // keputusan desain di plan).
        session(['master.active_session_token' => $token]);

        return $token;
    }

    /**
     * Fail-closed SENGAJA: baris tidak ada sama sekali → false (bukan
     * default "mengizinkan" kalau data tidak ditemukan).
     */
    public function isCurrent(string $bankCode, int|string $userId, ?string $sessionToken): bool
    {
        if ($sessionToken === null) {
            return false;
        }

        $stored = DB::table('active_sessions')
            ->where('user_id', $userId)
            ->where('bank_code', $bankCode)
            ->value('token');

        return $stored !== null && hash_equals($stored, $sessionToken);
    }
}
