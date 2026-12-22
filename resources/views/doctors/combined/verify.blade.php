<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Verifikasi Slip Honor Gabungan - Mitra Sehat</title>
  <style>
    body{margin:0;background:#f1f5fb;color:#162d4e;font-family:Arial,Helvetica,sans-serif;font-size:15px}
    main{max-width:650px;margin:34px auto;background:white;border-radius:14px;padding:28px;box-shadow:0 5px 30px #112b5012}
    h1{font-size:22px;margin:0 0 8px;color:#113b83}.sub{color:#5a708e;font-size:13px}
    .status{margin:25px 0 20px;padding:14px 16px;background:#e9f5eb;color:#145d29;border-radius:8px;font-weight:bold}
    .invalid{background:#fff1f0;color:#9d2424}
    table{width:100%;border-collapse:collapse;margin:10px 0 18px}td{padding:10px 4px;border-bottom:1px solid #e5eaf1}
    td:last-child{text-align:right;font-weight:600}.block{margin-top:22px;color:#194e9c;font-weight:bold}
    small{font-size:12px;color:#65758e}
  </style>
</head>
<body><main>
<h1>PT. MITRA SEHAT MAJU SENTOSA</h1>
<div class="sub">Verifikasi keaslian slip honor dokter gabungan</div>
@if (!$valid)
  <div class="status invalid">Verifikasi tidak dapat diselesaikan. Slip sumber berubah atau tidak lagi sesuai dengan dokumen gabungan.</div>
@else
  <div class="status">TERVERIFIKASI - nomor gabungan dan seluruh slip sumber sesuai.</div>
  <table>
    <tr><td>Nomor Slip</td><td>{{ $combined->slip_number }}</td></tr>
    <tr><td>Dokter</td><td>{{ $snapshot['doctor_name'] ?? '-' }}</td></tr>
    <tr><td>Periode</td><td>{{ $combined->period }}</td></tr>
    <tr><td>Total Penerimaan</td><td>Rp {{ number_format($combined->gross_total,0,',','.') }}</td></tr>
    <tr><td>PPh 21</td><td>Rp {{ number_format($combined->pph21_total,0,',','.') }}</td></tr>
    <tr><td>Honor Bersih</td><td>Rp {{ number_format($combined->net_total,0,',','.') }}</td></tr>
    @if ((int)$combined->cash_total > 0)
      <tr><td>Cash</td><td>Rp {{ number_format($combined->cash_total,0,',','.') }}</td></tr>
    @endif
    @if ((int)$combined->transfer_total > 0)
      <tr><td>Transfer</td><td>Rp {{ number_format($combined->transfer_total,0,',','.') }}</td></tr>
    @endif
  </table>
  <div class="block">Slip sumber per unit</div>
  <table>
    @foreach ($sources as $source)
      <tr><td>{{ $source['branch'] ?? '-' }}</td><td>{{ $source['number'] ?? '-' }}</td></tr>
    @endforeach
  </table>
  <small>Hanya verifikasi dokumen internal Mitra Sehat Payroll; bukan bukti potong PPh 21 resmi atau bukti transfer bank.</small>
@endif
</main></body></html>
