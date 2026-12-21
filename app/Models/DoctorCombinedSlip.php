<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctorCombinedSlip extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source_snapshot' => 'array',
            'issued_at' => 'datetime',
            'gross_total' => 'integer',
            'deduction_total' => 'integer',
            'pph21_total' => 'integer',
            'net_total' => 'integer',
            'cash_total' => 'integer',
            'transfer_total' => 'integer',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}
