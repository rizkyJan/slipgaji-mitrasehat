<?php

namespace App\Services;

use App\Models\DoctorCombinedSlip;
use Carbon\Carbon;

/** Print-only document. Never writes or recomputes doctor fees. */
class DoctorCombinedSlipPdf
{
    public function render(DoctorCombinedSlip $combined): string
    {
        app(DoctorCombinedSlipBuilder::class)->assertIntact($combined);
        $s = (array) $combined->source_snapshot;
        $pdf = new PdfCanvas();
        $y = 0.0;
        $page = 0;
        $money = static fn (int $n): string => 'Rp '.number_format($n, 0, ',', '.');
        $clip = static fn (string $text, int $max = 57): string => function_exists('mb_strimwidth')
            ? mb_strimwidth($text, 0, $max, '..', 'UTF-8')
            : (strlen($text) > $max ? substr($text, 0, $max - 2).'..' : $text);

        $header = function () use (&$pdf, &$y, &$page, $combined, $s): void {
            if ($page > 0) $pdf->newPage();
            $page++;
            $pdf->jpeg(public_path('images/logo-pdf.jpg'), 43, 765, 54, 54);
            $pdf->rgb(.08, .22, .45);
            $pdf->text(105, 805, 'PT. MITRA SEHAT MAJU SENTOSA', 12, true);
            $pdf->text(105, 789, 'SLIP HONOR DOKTER GABUNGAN', 12, true);
            $pdf->rgb(.37, .43, .52);
            $pdf->text(548, 802, 'HALAMAN '.$page, 8, false, 'right');
            $pdf->line(43, 758, 548, 758, 1);
            $pdf->text(43, 738, 'Nama Dokter: '.((string) ($s['doctor_name'] ?? '-')), 10, true);
            $pdf->text(43, 722, 'NIP: '.((string) ($s['nip'] ?? '-')), 9);
            $periodLabel = Carbon::createFromFormat('!Y-m', (string)$combined->period)->locale('id')->translatedFormat('F Y');
            $pdf->text(43, 706, 'Periode: '.$periodLabel, 9);
            $pdf->text(43, 690, 'Nomor Slip Gabungan: '.$combined->slip_number, 9, true);
            $y = 665;
        };
        $header();

        $section = function (string $label) use (&$pdf, &$y, &$header): void {
            if ($y < 115) $header();
            $pdf->rgb(.88, .93, .98);
            $pdf->rectangle(43, $y - 5, 505, 23, true);
            $pdf->rgb(.07, .26, .54);
            $pdf->text(51, $y + 2, $label, 10, true);
            $y -= 33;
        };
        $row = function (string $label, int $amount, bool $strong = false) use (&$pdf, &$y, &$header, $money, $clip): void {
            if ($y < 85) $header();
            $pdf->rgb($strong ? .07 : .21, $strong ? .24 : .27, $strong ? .50 : .34);
            $pdf->text(51, $y, $clip($label), 9, $strong);
            $pdf->text(544, $y, $money($amount), 9, $strong, 'right');
            $y -= 19;
        };
        $pdf->rgb(.36, .39, .46);
        $pdf->text(43, $y, 'Satu nomor gabungan; nominal setiap unit berasal dari slip resmi yang telah disetujui.', 8);
        $y -= 25;

        foreach ((array) $s['sources'] as $i => $source) {
            $label = 'UNIT '.($i + 1).' - '.strtoupper($clip((string) $source['branch'], 43));
            $section($label);
            $pdf->rgb(.40, .44, .49);
            $pdf->text(51, $y, 'Sumber: '.(string) $source['number'], 8);
            $y -= 21;
            foreach ((array) $source['income'] as $name => $amount) {
                if ((int)$amount !== 0) $row((string)$name, (int)$amount);
            }
            $row('TOTAL PENERIMAAN UNIT', (int)$source['gross'], true);
            foreach ((array) $source['deductions'] as $name => $amount) {
                if ((int)$amount !== 0) $row('Potongan - '.(string)$name, (int)$amount);
            }
            $row('TOTAL POTONGAN UNIT', (int)$source['deduction'], true);
            $row('PPh 21 tercatat pada unit ini', (int)$source['pph21'], true);
            $row('HONOR BERSIH UNIT', (int)$source['net'], true);
            $row('Cash unit', (int)$source['cash']);
            $row('Transfer unit', (int)$source['transfer'], true);
            $y -= 12;
        }

        $section('REKAPITULASI GABUNGAN');
        $row('TOTAL PENERIMAAN', (int)$combined->gross_total, true);
        $row('TOTAL POTONGAN', (int)$combined->deduction_total, true);
        $row('TOTAL PPh 21 TERCATAT', (int)$combined->pph21_total, true);
        $row('TOTAL HONOR BERSIH', (int)$combined->net_total, true);
        $row('TOTAL CASH', (int)$combined->cash_total);
        $row('TOTAL TRANSFER', (int)$combined->transfer_total, true);
        if ($y < 95) $header();
        $y -= 12;
        $pdf->rgb(.42, .45, .52);
        $pdf->text(43, $y, 'Dokumen rekap internal, bukan bukti potong PPh 21 resmi / bukti transfer.', 8);
        $pdf->text(43, $y - 15, 'Slip unit asli tetap berlaku dan dapat diperiksa melalui nomor sumber di atas.', 8);
        return $pdf->output();
    }
}
