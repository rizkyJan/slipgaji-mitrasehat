@extends('layouts.app')
@section('title','Detail Slip Gabungan')
@section('content')
@php $snapshot=(array)$combined->source_snapshot; $rupiah=fn($n)=>'Rp '.number_format((int)$n,0,',','.'); @endphp
<div class="page-head"><div><p class="eyebrow">DOKUMEN REKAP RESMI INTERNAL</p><h1 class="page-title">Slip Honor Dokter Gabungan</h1><p class="page-sub">{{ $snapshot['doctor_name'] ?? '-' }} · {{ $combined->period }}</p></div><a class="btn btn-outline" href="{{ route('doctors.combined.index',['period'=>$combined->period]) }}">Kembali</a></div>
<div class="card"><div class="card-pad">
<p><strong>Nomor slip gabungan:</strong> {{ $combined->slip_number }}</p>
<p><strong>NIP:</strong> {{ $snapshot['nip'] ?? '-' }} &nbsp; <strong>Periode:</strong> {{ $combined->period }}</p>
<a class="btn btn-primary" target="_blank" rel="noopener" href="{{ route('doctors.combined.pdf',$combined) }}">Lihat / Cetak PDF Gabungan</a>
<p style="font-size:12px;color:#64748b;margin-top:12px">Sumber dan nominal telah dibekukan dari slip unit yang disetujui. Tidak mengubah atau menggantikan slip asal.</p>
</div></div>
@foreach($snapshot['sources'] ?? [] as $source)
<div class="card" style="margin-top:14px"><div class="card-pad">
<h3 style="margin:0 0 8px">{{ $source['branch'] }}</h3>
<p>Slip asal: <a href="{{ route('doctors.show',$source['payroll_id']) }}">{{ $source['number'] }}</a></p>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px">
<div>Penerimaan<br><strong>{{ $rupiah($source['gross']) }}</strong></div>
<div>PPh 21<br><strong>{{ $rupiah($source['pph21']) }}</strong></div>
<div>Total potongan<br><strong>{{ $rupiah($source['deduction']) }}</strong></div>
<div>Honor bersih<br><strong>{{ $rupiah($source['net']) }}</strong></div>
<div>Cash<br><strong>{{ $rupiah($source['cash']) }}</strong></div>
<div>Transfer<br><strong>{{ $rupiah($source['transfer']) }}</strong></div>
</div>
</div></div>
@endforeach
<div class="card" style="margin-top:14px"><div class="card-pad"><h3>Rekap Gabungan</h3><p><strong>Penerimaan:</strong> {{ $rupiah($combined->gross_total) }} &nbsp; <strong>PPh 21:</strong> {{ $rupiah($combined->pph21_total) }} &nbsp; <strong>Total Potongan:</strong> {{ $rupiah($combined->deduction_total) }}</p><p><strong>Honor bersih:</strong> {{ $rupiah($combined->net_total) }} &nbsp; <strong>Cash:</strong> {{ $rupiah($combined->cash_total) }} &nbsp; <strong>Transfer:</strong> {{ $rupiah($combined->transfer_total) }}</p></div></div>
<p style="font-size:12px;color:#64748b;margin-top:14px">Nomor ini untuk administrasi internal. Bukti potong pajak resmi mengikuti ketentuan DJP.</p>
@endsection
