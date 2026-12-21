@extends('layouts.app')
@section('title','Slip Honor Gabungan Dokter')
@section('content')
<div class="page-head"><div><p class="eyebrow">MODUL DOKTER - REKAP ADMINISTRASI</p><h1 class="page-title">Slip Honor Gabungan</h1><p class="page-sub">Satu nomor slip gabungan per dokter dan periode; honor dan PPh 21 tetap terpisah per unit.</p></div><a href="{{ route('doctors.index',['period'=>$period]) }}" class="btn btn-outline">Kembali ke Honor Dokter</a></div>
@if(session('error'))<div class="card card-pad" style="margin-bottom:16px;color:#b42318">{{ session('error') }}</div>@endif
@if($errors->any())<div class="card card-pad" style="margin-bottom:16px;color:#b42318">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-pad">
<form method="GET" action="{{ route('doctors.combined.index') }}" style="display:flex;align-items:end;gap:12px;flex-wrap:wrap"><div class="field"><label>Periode gajian</label><input class="input" type="month" name="period" value="{{ $period }}" required></div><button class="btn btn-primary">Tampilkan</button></form>
<p style="color:#64748b;margin-top:12px">Hanya slip dari dokter yang sama (ID karyawan sama), periode sama, dan minimal dua unit berbeda yang dapat digabung. Dokumen sumber harus berstatus disetujui dan lolos verifikasi integritas.</p>
</div></div>
@forelse($groups as $employeeId => $items)
@php $person=$items->first()->assignment->employee; $done=$existing->get($employeeId); $allApproved=$items->every(fn($x)=>$x->status==='approved'); $branchNames=$items->map(fn($x)=>mb_strtolower(trim((string)$x->assignment->branch)))->unique(); $validCount=$branchNames->count()===$items->count(); @endphp
<div class="card" style="margin-top:14px"><div class="card-pad">
<h3 style="margin:0 0 10px">{{ $person->name }} <small style="color:#64748b">({{ $person->employee_code }})</small></h3>
<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr><th style="text-align:left;padding:8px">Unit</th><th style="text-align:left;padding:8px">Nomor slip asli</th><th style="text-align:left;padding:8px">Status</th><th style="text-align:right;padding:8px">Penerimaan</th><th style="text-align:right;padding:8px">PPh/potongan</th></tr></thead><tbody>
@foreach($items as $p)
<tr><td style="padding:8px">{{ $p->assignment->branch }}</td><td style="padding:8px">{{ $p->slip_number ?: 'Belum diterbitkan' }}</td><td style="padding:8px">{{ $p->status }}</td><td style="padding:8px;text-align:right">Rp {{ number_format($p->gross_total,0,',','.') }}</td><td style="padding:8px;text-align:right">Rp {{ number_format($p->deduction_total,0,',','.') }}</td></tr>
@endforeach
</tbody></table></div>
<div style="margin-top:16px">
@if($done)
<a class="btn btn-primary" href="{{ route('doctors.combined.show',$done) }}">Lihat Slip Gabungan {{ $done->slip_number }}</a>
@elseif($allApproved && $validCount && $items->count() <= 10)
<form method="POST" action="{{ route('doctors.combined.store') }}" onsubmit="return confirm('Buat satu slip gabungan dari semua slip unit yang disetujui? Nomor gabungan akan permanen.')">@csrf<input type="hidden" name="employee_id" value="{{ $employeeId }}"><input type="hidden" name="period" value="{{ $period }}"><button class="btn btn-primary">Buat Slip Gabungan</button></form>
@else
<span style="color:#b42318">Belum dapat digabung: semua slip harus approved dan unit tidak boleh berulang (maksimal 10 slip).</span>
@endif
</div></div></div>
@empty
<div class="card card-pad" style="margin-top:14px">Tidak ditemukan dokter dengan dua atau lebih slip unit untuk periode ini.</div>
@endforelse
<p style="font-size:12px;color:#64748b;margin-top:14px">Nomor slip gabungan adalah nomor dokumen internal, bukan nomor bukti potong PPh 21 dari DJP/Coretax.</p>
@endsection
