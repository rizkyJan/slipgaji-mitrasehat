<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DoctorCombinedSlip;
use App\Models\DoctorPayroll;
use App\Services\DoctorCombinedSlipBuilder;
use App\Services\DoctorCombinedSlipPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DoctorCombinedSlipController extends Controller
{
    public function index(Request $request)
    {
        $period = (string) $request->query('period', now()->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            $period = now()->format('Y-m');
        }
        $payrolls = DoctorPayroll::query()->with('assignment.employee')
            ->where('period', $period)->orderBy('id')->get();
        $groups = $payrolls->filter(fn ($p) => $p->assignment && $p->assignment->employee)
            ->groupBy(fn ($p) => (string) $p->assignment->employee_id)
            ->filter(fn ($items) => $items->count() >= 2)
            ->sortKeys();
        $existing = DoctorCombinedSlip::query()->where('period', $period)
            ->get()->keyBy('employee_id');
        return view('doctors.combined.index', compact('period', 'groups', 'existing'));
    }

    public function store(Request $request, DoctorCombinedSlipBuilder $builder)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'period' => ['required', 'date_format:Y-m'],
        ]);
        try {
            $combined = $builder->create((int)$data['employee_id'], $data['period'], (int)auth()->id());
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        AuditLog::record('doctor.combined_slip.created', $combined, [
            'number' => $combined->slip_number,
            'source_ids' => array_column((array)($combined->source_snapshot['sources'] ?? []), 'payroll_id'),
        ]);
        return redirect()->route('doctors.combined.show', $combined)->with('success', 'Slip honor gabungan berhasil dibuat tanpa menghitung ulang honor.');
    }

    public function show(DoctorCombinedSlip $combined, DoctorCombinedSlipBuilder $builder)
    {
        $builder->assertIntact($combined);
        return view('doctors.combined.show', compact('combined'));
    }

    public function pdf(DoctorCombinedSlip $combined, DoctorCombinedSlipPdf $pdf)
    {
        $content = $pdf->render($combined);
        $filename = 'slip-honor-gabungan-'.str_replace('/', '-', $combined->slip_number).'.pdf';
        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
