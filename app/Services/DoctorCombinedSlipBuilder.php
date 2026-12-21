<?php

namespace App\Services;

use App\Models\DoctorCombinedSlip;
use App\Models\DoctorPayroll;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Isolated aggregation of approved, already-signed doctor payroll snapshots. */
class DoctorCombinedSlipBuilder
{
    private function signingKey(): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true) ?: '';
        }
        if (strlen($key) < 32) {
            throw new RuntimeException('APP_KEY payroll tidak valid.');
        }
        return $key;
    }

    private function signature(DoctorCombinedSlip $combined): string
    {
        $data = [
            'version' => 1,
            'id' => (int) $combined->id,
            'number' => (string) $combined->slip_number,
            'employee_id' => (int) $combined->employee_id,
            'period' => (string) $combined->period,
            'source_snapshot' => $combined->source_snapshot,
            'gross_total' => (int) $combined->gross_total,
            'deduction_total' => (int) $combined->deduction_total,
            'pph21_total' => (int) $combined->pph21_total,
            'net_total' => (int) $combined->net_total,
            'cash_total' => (int) $combined->cash_total,
            'transfer_total' => (int) $combined->transfer_total,
        ];
        return hash_hmac('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $this->signingKey());
    }

    /** Pure arithmetic validation, independently testable without database. */
    public static function validAmounts(array $row): bool
    {
        foreach (['gross', 'deduction', 'net', 'cash', 'transfer'] as $key) {
            if (!isset($row[$key]) || !is_int($row[$key]) || $row[$key] < 0) {
                return false;
            }
        }
        return $row['gross'] - $row['deduction'] === $row['net']
            && $row['net'] - $row['cash'] === $row['transfer'];
    }

    public function create(int $employeeId, string $period, int $userId): DoctorCombinedSlip
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw new RuntimeException('Periode penggajian tidak valid.');
        }

        try {
            return DB::transaction(function () use ($employeeId, $period, $userId) {
            $existing = DoctorCombinedSlip::query()
                ->where('employee_id', $employeeId)
                ->where('period', $period)->lockForUpdate()->first();
            if ($existing) {
                return $existing; // Idempotent: never invent a second consolidated number.
            }

            $payrolls = DoctorPayroll::query()->with('assignment.employee')
                ->whereHas('assignment', fn ($q) => $q->where('employee_id', $employeeId))
                ->where('period', $period)->orderBy('id')->lockForUpdate()->get();

            if ($payrolls->count() < 2 || $payrolls->count() > 10) {
                throw new RuntimeException('Gabungan hanya untuk 2 sampai 10 slip dari unit berbeda.');
            }
            if ($payrolls->contains(fn ($p) => $p->status !== 'approved')) {
                throw new RuntimeException('Semua slip unit pada periode tersebut harus sudah disetujui.');
            }

            $snapshot = $this->capture($payrolls, $employeeId, $period);
            $totals = ['gross_total'=>0, 'deduction_total'=>0, 'pph21_total'=>0, 'net_total'=>0, 'cash_total'=>0, 'transfer_total'=>0];
            foreach ($snapshot['sources'] as $row) {
                foreach ($totals as $field => $unused) {
                    $map = ['gross_total'=>'gross', 'deduction_total'=>'deduction', 'pph21_total'=>'pph21', 'net_total'=>'net', 'cash_total'=>'cash', 'transfer_total'=>'transfer'];
                    $totals[$field] += $row[$map[$field]];
                }
            }
            $combined = DoctorCombinedSlip::query()->create([
                'employee_id' => $employeeId,
                'period' => $period,
                'source_snapshot' => $snapshot,
                ...$totals,
                'created_by' => $userId,
                'issued_at' => now(),
                'slip_number' => null,
                'signature' => null,
            ]);
            $combined->slip_number = 'MSMS/DRG/'.str_replace('-', '/', $period).'/'.str_pad((string)$combined->id, 7, '0', STR_PAD_LEFT);
            $combined->signature = $this->signature($combined);
            $combined->save();
            return $combined;
            }, 3);
        } catch (\Illuminate\Database\QueryException $e) {
            // Concurrent double-submit: return the already-issued unique document, if present.
            $existing = DoctorCombinedSlip::query()->where('employee_id', $employeeId)
                ->where('period', $period)->first();
            if ($existing) return $existing;
            throw $e;
        }
    }

    private function capture(Collection $payrolls, int $employeeId, string $period): array
    {
        $branches = [];
        $sources = [];
        $doctorName = null;
        $doctorNip = null;
        $verification = app(DoctorSlipVerification::class);

        foreach ($payrolls as $p) {
            if (!$p->assignment || (int)$p->assignment->employee_id !== $employeeId || $p->period !== $period) {
                throw new RuntimeException('Identitas dokter atau periode berbeda.');
            }
            $verification->assertIntact($p); // Refuse unsigned/altered sources.
            if (empty($p->slip_number)) {
                throw new RuntimeException('Slip sumber belum mempunyai nomor resmi.');
            }
            $branch = trim((string) $p->assignment->branch);
            if ($branch === '' || isset($branches[Str::lower($branch)])) {
                throw new RuntimeException('Unit slip kosong atau duplikat. Periksa penugasan dokter.');
            }
            $branches[Str::lower($branch)] = true;

            $calc = (array) $p->calculation_snapshot;
            $incomingName = (string)($calc['doctor']['name'] ?? $p->assignment->employee?->name ?? '');
            $incomingNip = (string)($calc['doctor']['nip'] ?? $p->assignment->employee?->employee_code ?? '');
            if ($doctorName !== null && ($incomingName !== $doctorName || $incomingNip !== $doctorNip)) {
                throw new RuntimeException('Nama/NIP pada snapshot sumber tidak konsisten.');
            }
            $doctorName = $incomingName;
            $doctorNip = $incomingNip;

            $row = [
                'payroll_id'=>(int) $p->id,
                'number'=>(string) $p->slip_number,
                'source_signature'=>(string) $p->verification_signature,
                'branch'=>$branch,
                'profile'=>(string) ($calc['doctor']['profile'] ?? ''),
                'gross'=>(int) $p->gross_total,
                'deduction'=>(int) $p->deduction_total,
                'net'=>(int) $p->net_total,
                'cash'=>(int) $p->cash_total,
                'transfer'=>(int) $p->transfer_due,
                'income'=>(array) ($calc['income'] ?? []),
                'deductions'=>(array) ($calc['deductions'] ?? []),
            ];
            if (!self::validAmounts($row)) {
                throw new RuntimeException('Rekonsiliasi nominal slip sumber gagal.');
            }
            if (array_sum(array_map('intval', $row['income'])) !== $row['gross']
                || array_sum(array_map('intval', $row['deductions'])) !== $row['deduction']) {
                throw new RuntimeException('Rincian pemasukan/potongan slip sumber tidak cocok dengan nominal resmi.');
            }
            $row['pph21'] = 0;
            foreach ($row['deductions'] as $label => $amount) {
                if (preg_match('/\bpph\s*21\b/i', (string)$label)) {
                    $row['pph21'] += (int) $amount;
                }
            }
            $sources[] = $row;
        }

        if (count($branches) < 2 || $doctorName === null || $doctorName === '') {
            throw new RuntimeException('Minimal dua unit yang berbeda diperlukan.');
        }
        return ['doctor_name'=>$doctorName, 'nip'=>$doctorNip, 'sources'=>$sources];
    }

    public function assertIntact(DoctorCombinedSlip $combined): void
    {
        if (!is_string($combined->signature) || !hash_equals($combined->signature, $this->signature($combined))) {
            throw new RuntimeException('Integritas dokumen gabungan tidak valid.');
        }
        $snapshot = (array) $combined->source_snapshot;
        $sources = (array) ($snapshot['sources'] ?? []);
        if (count($sources) < 2) {
            throw new RuntimeException('Dokumen gabungan tidak mempunyai sumber yang valid.');
        }
        // A newly added or replaced source must not silently be omitted from an issued combined slip.
        $liveIds = DoctorPayroll::query()
            ->whereHas('assignment', fn ($q) => $q->where('employee_id', $combined->employee_id))
            ->where('period', $combined->period)->pluck('id')->map(fn ($v) => (int)$v)->sort()->values()->all();
        $storedIds = array_map(fn ($row) => (int)($row['payroll_id'] ?? 0), $sources);
        sort($storedIds);
        if ($liveIds !== $storedIds) {
            throw new RuntimeException('Daftar slip sumber berubah sejak gabungan diterbitkan. Hubungi admin sebelum memakai dokumen.');
        }
        $verification = app(DoctorSlipVerification::class);
        foreach ($sources as $source) {
            $p = DoctorPayroll::query()->with('assignment')->findOrFail((int) $source['payroll_id']);
            $verification->assertIntact($p);
            if ((int) $p->assignment->employee_id !== (int) $combined->employee_id
                || (string) $p->period !== (string) $combined->period
                || !hash_equals((string) $source['source_signature'], (string) $p->verification_signature)
                || (string) $p->slip_number !== (string) $source['number']) {
                throw new RuntimeException('Data sumber berubah. Periksa slip asli.');
            }
        }
    }
}
