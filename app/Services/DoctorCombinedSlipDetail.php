<?php

namespace App\Services;

use App\Models\DoctorPayroll;
use RuntimeException;

/** R4.33: read-only print detail from each signed ORIGINAL slip. */
final class DoctorCombinedSlipDetail
{
    public function forSource(array $source): array
    {
        $p = DoctorPayroll::query()->findOrFail((int) ($source['payroll_id'] ?? 0));
        app(DoctorSlipVerification::class)->assertIntact($p);
        $originalSignature = (string) ($source['source_signature'] ?? '');
        if ($originalSignature === '' || !hash_equals($originalSignature, (string) $p->verification_signature)
            || (string) $p->slip_number !== (string) ($source['number'] ?? '')) {
            throw new RuntimeException('Slip sumber tidak cocok dengan dokumen gabungan.');
        }
        return self::fromSnapshot($source, (array) $p->calculation_snapshot);
    }

    /** Pure read-only grouping; never calculate/write gross/net/tax. */
    public static function fromSnapshot(array $source, array $calc): array
    {
        $income = (array) ($source['income'] ?? []);
        $rules = (array) ($calc['rules'] ?? []);
        $recapMode = ($calc['input_mode'] ?? '') === 'recap' && is_array($calc['recap'] ?? null);
        $recap = $recapMode ? (array) $calc['recap'] : [];
        $counts = (array) ($recap['counts'] ?? []);
        $shifts = (array) ($calc['shifts'] ?? []);
        $actions = (array) ($calc['actions'] ?? []);
        $groupRows = [];
        $addCandidate = static function (string $component, string $label, int $qty, string $rate, int $amount) use (&$groupRows): void {
            if ($amount < 0) return;
            $groupRows[$component][] = ['label' => $label, 'qty' => $qty > 0 ? $qty.'x' : '', 'rate' => $rate, 'amount' => $amount];
        };
        $money = static fn ($n): string => number_format((int) round((float) ($n ?? 0)), 0, ',', '.');
        $decimal = static fn ($n): string => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
        $shiftLabels = (array) config('doctor_payroll.shift_labels', []);

        if ($recapMode) {
            foreach ((array) ($recap['transport'] ?? []) as $tr) {
                $qty = (int) ($tr['count'] ?? 0);
                if ($qty <= 0) continue;
                $type = (string) ($tr['type'] ?? '-');
                $label = (string) ($shiftLabels[$type] ?? $type);
                if (($tr['mode'] ?? 'full') !== 'full') {
                    $start = (string) ($tr['start_time'] ?? '');
                    $end = (string) ($tr['end_time'] ?? '');
                    $label .= preg_match('/^\d{2}:\d{2}$/', $start) && preg_match('/^\d{2}:\d{2}$/', $end)
                        ? ' ('.$start.' - '.$end.')' : ' (jam tidak tercatat)';
                }
                $addCandidate('Uang Transport', $label, $qty, $money($tr['per_visit'] ?? 0), (int) ($tr['subtotal'] ?? 0));
            }
        } else {
            $byShift = [];
            foreach ($shifts as $shift) {
                $type = (string) ($shift['type'] ?? '-');
                $label = (string) ($shiftLabels[$type] ?? $type);
                if ((float) ($shift['standard_hours'] ?? 0) > 0
                    && (float) ($shift['hours'] ?? 0) + .00001 < (float) ($shift['standard_hours'] ?? 0)
                    && ($shift['transport_mode'] ?? '') !== 'full') {
                    $start = (string) ($shift['start_time'] ?? '');
                    $end = (string) ($shift['end_time'] ?? '');
                    $label .= preg_match('/^\d{2}:\d{2}$/', $start) && preg_match('/^\d{2}:\d{2}$/', $end)
                        ? ' ('.$start.' - '.$end.')' : ' (jam tidak tercatat)';
                }
                if (($shift['transport_mode'] ?? '') === 'manual') $label .= ' (koreksi)';
                $per = (int) ($shift['transport'] ?? 0);
                $key = $label.'|'.$per;
                if (!isset($byShift[$key])) $byShift[$key] = ['label' => $label, 'qty' => 0, 'amount' => 0, 'rate' => $money($per)];
                $byShift[$key]['qty']++;
                $byShift[$key]['amount'] += $per;
            }
            foreach ($byShift as $tr) $addCandidate('Uang Transport', $tr['label'], $tr['qty'], $tr['rate'], $tr['amount']);
        }

        $paid = ['bpjs_regular' => 0, 'bpjs_poli2' => 0, 'umum_regular' => 0, 'umum_poli2' => 0,
            'usg' => 0, 'homecare_clinic' => 0, 'homecare_own' => 0];
        if ($recapMode) {
            $paid['bpjs_regular'] = (int) ($counts['bpjs_regular'] ?? 0);
            $paid['bpjs_poli2'] = (int) ($counts['poli2_bpjs_paid'] ?? 0);
            $paid['umum_regular'] = (int) ($counts['umum_regular'] ?? 0);
            $paid['umum_poli2'] = (int) ($counts['poli2_umum_paid'] ?? 0);
            foreach (['usg', 'homecare_clinic', 'homecare_own'] as $key) $paid[$key] = (int) ($counts[$key] ?? 0);
        } else {
            foreach ($shifts as $shift) {
                $poli = ($shift['type'] ?? '') === 'poli2';
                $paid[$poli ? 'bpjs_poli2' : 'bpjs_regular'] += (int) ($shift['bpjs_paid'] ?? 0);
                $paid[$poli ? 'umum_poli2' : 'umum_regular'] += (int) ($shift['general_paid'] ?? 0);
                foreach (['usg', 'homecare_clinic', 'homecare_own'] as $key) $paid[$key] += (int) ($shift[$key] ?? 0);
            }
        }
        $noPatientFee = ($rules['patient_mode'] ?? 'all') === 'none';
        foreach ([
            ['bpjs_regular', 'Uang Pasien BPJS', 'BPJS - reguler', 'bpjs_fee'],
            ['bpjs_poli2', 'Uang Pasien BPJS', 'BPJS - Poli 2', 'bpjs_fee'],
            ['umum_regular', 'Uang Pasien Umum', 'Umum - reguler', 'general_fee'],
            ['umum_poli2', 'Uang Pasien Umum', 'Umum - Poli 2', 'general_fee'],
            ['usg', 'Uang Pasien USG', 'USG', 'usg_fee'],
            ['homecare_clinic', 'Fee Homecare', 'Homecare - kendaraan klinik', 'homecare_clinic'],
            ['homecare_own', 'Fee Homecare', 'Homecare - kendaraan sendiri', 'homecare_own'],
        ] as [$key, $component, $label, $ruleKey]) {
            $qty = $paid[$key];
            if ($qty <= 0) continue;
            $rate = (int) ($rules[$ruleKey] ?? 0);
            if ($noPatientFee && in_array($key, ['bpjs_regular', 'bpjs_poli2', 'umum_regular', 'umum_poli2'], true)) $rate = 0;
            $addCandidate($component, $label, $qty, $money($rate), $qty * $rate);
        }
        $mouth = (array) ($calc['mouth_opening'] ?? []);
        if ((int) ($mouth['count'] ?? 0) > 0) {
            $addCandidate('Uang Buka Mulut', 'Buka mulut', (int) $mouth['count'], $money($mouth['rate'] ?? 0), (int) ($mouth['total'] ?? 0));
        }
        $byAction = [];
        foreach ($actions as $action) {
            $qty = (int) ($action['qty'] ?? 0);
            if ($qty <= 0) continue;
            $label = (string) ($action['label'] ?? 'Tindakan');
            $rate = ($action['mode'] ?? 'fixed') === 'fixed' ? $money($action['unit_fee'] ?? 0) : $decimal($action['percentage'] ?? 0).'%';
            $key = $label.'|'.$rate;
            if (!isset($byAction[$key])) $byAction[$key] = ['label' => $label, 'qty' => 0, 'rate' => $rate, 'amount' => 0];
            $byAction[$key]['qty'] += $qty;
            $byAction[$key]['amount'] += (int) ($action['fee'] ?? 0);
        }
        foreach ($byAction as $action) {
            $addCandidate('Fee Tindakan', $action['label'], $action['qty'], $action['rate'], $action['amount']);
        }

        $groups = ['TRANSPORT / KEHADIRAN' => [], 'PASIEN / LAYANAN' => [], 'TINDAKAN' => [], 'LAINNYA' => []];
        foreach ($income as $component => $value) {
            $amount = (int) $value;
            if ($amount === 0) continue;
            $name = (string) $component;
            $category = match ($name) {
                'Uang Transport' => 'TRANSPORT / KEHADIRAN',
                'Uang Pasien BPJS', 'Uang Pasien Umum', 'Uang Pasien USG', 'Fee Homecare', 'Uang Buka Mulut' => 'PASIEN / LAYANAN',
                'Fee Tindakan' => 'TINDAKAN',
                default => 'LAINNYA',
            };
            $rows = $groupRows[$name] ?? [];
            // Display counts/rates only when their signed source amounts reconcile exactly.
            // Otherwise fall back to the ORIGINAL signed gross component, never invent a rate.
            if (!$rows || array_sum(array_column($rows, 'amount')) !== $amount) {
                $rows = [['label' => $name, 'qty' => '', 'rate' => '', 'amount' => $amount]];
                // Homecare entered as an extra (rather than a counted visit) is in LAINNYA.
                if ($name === 'Fee Homecare') $category = 'LAINNYA';
            }
            foreach ($rows as $row) $groups[$category][] = $row;
        }
        $groups = array_filter($groups, static fn ($entries) => count($entries) > 0);
        $sum = 0;
        foreach ($groups as $entries) $sum += array_sum(array_column($entries, 'amount'));
        if ($sum !== (int) ($source['gross'] ?? -1)) {
            throw new RuntimeException('Rincian pemasukan tidak sesuai nominal slip sumber.');
        }
        return $groups;
    }
}
