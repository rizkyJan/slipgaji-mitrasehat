<?php

namespace App\Services;

use App\Models\DoctorCombinedSlip;
use Carbon\Carbon;

/** R4.33: print-only R2 design; the original honor, tax and issued number are untouched. */
final class DoctorCombinedSlipPdf
{
    public function render(DoctorCombinedSlip $combined): string
    {
        app(DoctorCombinedSlipBuilder::class)->assertIntact($combined);
        $snapshot = (array) $combined->source_snapshot;
        $sources = (array) ($snapshot['sources'] ?? []);
        // R4.34: urutan cetak saja. Snapshot tersimpan dan verifikasi tidak diubah.
        $displaySources = [];
        foreach ($sources as $source) {
            $branch = (string) ($source['branch'] ?? '');
            $priority = stripos($branch, 'Klinik Pratama Mitra Sehat') !== false ? 0
                : (stripos($branch, 'Darasan') !== false ? 1 : 2);
            $displaySources[] = ['priority' => $priority, 'position' => count($displaySources), 'source' => $source];
        }
        usort($displaySources, static fn (array $a, array $b): int =>
            ($a['priority'] <=> $b['priority']) ?: ($a['position'] <=> $b['position']));
        $sources = array_column($displaySources, 'source');
        $pdf = new PdfCanvas();
        $name = (string) ($snapshot['doctor_name'] ?? '-');
        $nip = (string) ($snapshot['nip'] ?? '-');
        $number = (string) $combined->slip_number;
        $period = Carbon::createFromFormat('!Y-m', (string) $combined->period)->locale('id')->translatedFormat('F Y');
        $date = ($combined->issued_at ?? $combined->created_at ?? now())->locale('id')->translatedFormat('d F Y');
        $format = static fn (int $amount): string => number_format($amount, 0, ',', '.');
        $clip = static function (string $v, int $length = 49): string {
            if (function_exists('mb_strlen') && function_exists('mb_substr')) {
                return mb_strlen($v, 'UTF-8') > $length ? mb_substr($v, 0, $length - 3, 'UTF-8').'...' : $v;
            }
            return strlen($v) > $length ? substr($v, 0, $length - 3).'...' : $v;
        };
        $blue = static function () use ($pdf): void { $pdf->rgb(.09, .27, .62); };
        $ink = static function () use ($pdf): void { $pdf->rgb(.12, .22, .38); };
        $muted = static function () use ($pdf): void { $pdf->rgb(.38, .45, .57); };
        $header = static function (bool $appendix) use ($pdf, $blue, $muted): void {
            $pdf->jpeg(public_path('images/logo-pdf.jpg'), 48, 768, 63, 63);
            $blue();
            $pdf->text(124, 804, 'PT. MITRA SEHAT MAJU SENTOSA', 11.7, true);
            $muted();
            $pdf->text(124, 788, 'Jl Veteran No 70, Sukoharjo, Jawa Tengah', 8);
            $blue();
            $pdf->text(548, 804, $appendix ? 'LAMPIRAN REKAP HONOR' : 'SLIP HONOR DOKTER GABUNGAN', $appendix ? 11.5 : 10.9, true, 'right');
            $pdf->line(48, 763, 548, 763, 1.1);
        };
        $footer = static function () use ($pdf, $muted): void {
            $muted();
            $pdf->line(48, 48, 548, 48, .4);
            $pdf->text(48, 34, 'Dokumen rahasia. Diterbitkan sistem Mitra Sehat Payroll.', 7.2);
        };
        $band = static function (string $title, float $y, bool $dark = false) use ($pdf, $blue): void {
            if ($dark) {
                $pdf->rgb(.10, .29, .64);
                $pdf->rectangle(48, $y - 10, 500, 28, true);
                $pdf->rgb(1, 1, 1);
            } else {
                $pdf->rgb(.89, .94, 1);
                $pdf->rectangle(48, $y - 9, 500, 25, true);
                $blue();
            }
            $pdf->text(58, $y, $title, 9.5, true);
        };

        // MAIN SLIP: same visual hierarchy as the standalone doctor PDF.
        $header(false);
        $ink();
        $meta = [
            ['Periode', $period],
            ['Nama Dokter', $name],
            ['NIP', $nip],
            ['Unit / Cabang', implode(' & ', array_map(static fn ($s) => (string) ($s['branch'] ?? '-'), $sources))],
            ['Nomor Slip', $number],
        ];
        $metaY = 733;
        foreach ($meta as [$key, $value]) {
            $muted(); $pdf->text(48, $metaY, $key, 8.7);
            $ink(); $pdf->text(156, $metaY, ': '.$clip($value, 58), 8.7, true);
            $metaY -= 21;
        }
        $y = 623;
        $mainPage = static function () use ($pdf, $header, $footer, &$y): void {
            $footer(); $pdf->newPage(); $header(false);
            $pdf->rgb(.38, .45, .57);
            $pdf->text(48, 731, 'Lanjutan slip honor gabungan', 9);
            $y = 702;
        };
        $ensure = static function (float $need) use (&$y, $mainPage): void {
            if ($y - $need < 235) $mainPage();
        };
        $mainRow = static function (string $label, int $amount, bool $bold = false) use ($pdf, $ink, $blue, $format, $clip, &$y, $ensure): void {
            $ensure(26);
            $bold ? $blue() : $ink();
            $pdf->text(61, $y, $clip($label, 56), 9.2, $bold);
            $pdf->text(538, $y, $format($amount), 9.4, $bold, 'right');
            $y -= $bold ? 34 : 26;
        };
        $ensure(43);
        $band('PENERIMAAN', $y); $y -= 37;
        foreach ($sources as $source) $mainRow('Honor '.(string) ($source['branch'] ?? '-'), (int) $source['gross']);
        $mainRow('TOTAL PENERIMAAN', (int) $combined->gross_total, true);
        $y -= 11;
        if ((int) $combined->deduction_total > 0) {
            $ensure(48);
            $band('PENGURANGAN', $y); $y -= 36;
            foreach ($sources as $source) {
                foreach ((array) ($source['deductions'] ?? []) as $label => $amount) {
                    if ((int) $amount <= 0) continue;
                    $mainRow((string) $label.' - '.(string) ($source['branch'] ?? '-'), (int) $amount);
                }
            }
            $mainRow('TOTAL PENGURANGAN', (int) $combined->deduction_total, true);
            $y -= 7;
        }
        if ((int) $combined->cash_total > 0) $mainRow('DITERIMA CASH', (int) $combined->cash_total, true);
        if ((int) $combined->transfer_total > 0) {
            $ensure(46);
            $band('TRANSFER', $y, true);
            $pdf->rgb(1, 1, 1);
            $pdf->text(537, $y, 'Rp '.$format((int) $combined->transfer_total), 10.2, true, 'right');
            $y -= 45;
        }
        // Keep the document's original issued date rather than rewriting its issuance history.
        if ($y < 260) $mainPage();
        $muted();
        $terbilang = trim((string) Terbilang::rupiah((int) $combined->net_total));
        $lines = explode("\n", wordwrap($terbilang, 73, "\n", false));
        foreach ($lines as $i => $line) {
            $pdf->text($i === 0 ? 48 : 114, $y, ($i === 0 ? 'Terbilang: ' : '').$line, 8);
            $y -= 16;
        }
        $dateY = min($y - 40, 222);
        if ($dateY < 184) { $mainPage(); $dateY = 220; }
        $muted(); $pdf->line(48, $dateY + 10, 548, $dateY + 10, .5);
        $pdf->text(548, $dateY - 9, 'Sukoharjo, '.$date, 8.8, false, 'right');

        // QR is a real public verification route, protected by an HMAC secret and full source integrity checks.
        $qrY = $dateY - 118;
        $verifyUrl = app(DoctorCombinedVerifyToken::class)->url($combined);
        $pdf->qr($verifyUrl, 48, $qrY, 83);
        $blue(); $pdf->text(145, $qrY + 65, 'VERIFIKASI KEASLIAN', 10, true);
        $muted();
        $pdf->text(145, $qrY + 47, 'Pindai untuk memeriksa slip gabungan', 8);
        $pdf->text(145, $qrY + 32, 'beserta seluruh slip unit sumber.', 8);
        $footer();

        // APPENDIX: one source unit per starting page; auto-page-break for long detailed slips.
        $detail = app(DoctorCombinedSlipDetail::class);
        foreach ($sources as $source) {
            $groups = $detail->forSource((array) $source);
            $pdf->newPage();
            $appendixY = 0.0;
            $unitName = (string) ($source['branch'] ?? '-');
            $appendixHeader = static function (bool $continued = false) use ($pdf, $header, $name, $unitName, $period, $clip, $blue, $ink, $muted, &$appendixY): void {
                $header(true);
                $ink(); $pdf->text(48, 734, $clip($name, 48), 10.2, true);
                $muted(); $pdf->text(548, 734, $period, 8.8, false, 'right');
                $blue(); $pdf->text(48, 715, 'UNIT: '.strtoupper($clip($unitName, 51)).($continued ? ' (LANJUTAN)' : ''), 9.2, true);
                $pdf->line(48, 693, 548, 693, .5);
                $pdf->rgb(.965, .972, .987); $pdf->rectangle(48, 657, 500, 25, true);
                $blue(); $pdf->text(58, 666, 'KOMPONEN', 8.5, true);
                $pdf->text(351, 666, 'JUMLAH', 8.4, true, 'right');
                $pdf->text(434, 666, 'TARIF', 8.4, true, 'right');
                $pdf->text(540, 666, 'NOMINAL (Rp)', 8.4, true, 'right');
                $appendixY = 640;
            };
            $appendixHeader();
            $appendixPageBreak = static function () use ($pdf, $footer, $appendixHeader): void {
                $footer(); $pdf->newPage(); $appendixHeader(true);
            };
            foreach ($groups as $groupName => $entries) {
                $subtotal = array_sum(array_map(static fn ($r) => (int) $r['amount'], $entries));
                if ($appendixY < 130) $appendixPageBreak();
                $pdf->rgb(.89, .94, 1);
                $pdf->rectangle(48, $appendixY - 6, 500, 22, true);
                $blue(); $pdf->text(58, $appendixY + 2, (string) $groupName, 8.7, true);
                $pdf->text(540, $appendixY + 2, 'Rp '.$format($subtotal), 8.7, true, 'right');
                $appendixY -= 35;
                foreach ($entries as $entry) {
                    if ($appendixY < 86) $appendixPageBreak();
                    $ink();
                    $pdf->text(61, $appendixY, $clip((string) $entry['label'], 42), 8.4);
                    if ($entry['qty'] !== '') $pdf->text(351, $appendixY, (string) $entry['qty'], 8.3, false, 'right');
                    if ($entry['rate'] !== '') $pdf->text(434, $appendixY, (string) $entry['rate'], 8.3, false, 'right');
                    $pdf->text(540, $appendixY, $format((int) $entry['amount']), 8.5, false, 'right');
                    $appendixY -= 23;
                }
                $appendixY -= 8;
            }
            $appendixSummary = static function (string $label, int $value, bool $strong) use ($pdf, $format, $clip, $ink, $blue, &$appendixY, $appendixPageBreak): void {
                if ($appendixY < 97) $appendixPageBreak();
                $strong ? $blue() : $ink();
                $pdf->text(58, $appendixY, $clip($label, 53), 8.8, $strong);
                $pdf->text(540, $appendixY, 'Rp '.$format($value), 9, $strong, 'right');
                $appendixY -= 26;
            };
            $appendixY -= 3;
            $appendixSummary('TOTAL PENERIMAAN', (int) $source['gross'], true);
            foreach ((array) ($source['deductions'] ?? []) as $label => $amount) {
                if ((int) $amount > 0) $appendixSummary((string) $label, (int) $amount, false);
            }
            if ((int) $source['cash'] > 0) $appendixSummary('DITERIMA CASH', (int) $source['cash'], false);
            if ((int) $source['transfer'] > 0) $appendixSummary('TRANSFER', (int) $source['transfer'], true);
            $footer();
        }
        return $pdf->output();
    }
}
