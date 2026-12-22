<?php

namespace App\Services;

use App\Models\DoctorCombinedSlip;
use RuntimeException;

/** HMAC-scoped verification token without database migration or stored secrets. */
final class DoctorCombinedVerifyToken
{
    private function key(): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) $key = base64_decode(substr($key, 7), true) ?: '';
        if (strlen($key) < 32) throw new RuntimeException('APP_KEY payroll tidak valid.');
        return $key;
    }

    public function token(DoctorCombinedSlip $combined): string
    {
        if (empty($combined->signature)) throw new RuntimeException('Slip gabungan belum sah.');
        return substr(hash_hmac('sha256', 'doctor_combined_verify_v1|'.(int)$combined->id.'|'.(string)$combined->signature, $this->key()), 0, 48);
    }

    public function valid(DoctorCombinedSlip $combined, string $token): bool
    {
        return (bool) preg_match('/^[a-f0-9]{48}$/D', $token)
            && hash_equals($this->token($combined), $token);
    }

    public function url(DoctorCombinedSlip $combined): string
    {
        return route('doctors.combined.verify', ['combined' => $combined->id, 'token' => $this->token($combined)]);
    }
}
