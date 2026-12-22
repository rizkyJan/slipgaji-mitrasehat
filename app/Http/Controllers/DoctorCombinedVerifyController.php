<?php

namespace App\Http\Controllers;

use App\Models\DoctorCombinedSlip;
use App\Services\DoctorCombinedSlipBuilder;
use App\Services\DoctorCombinedVerifyToken;
use Illuminate\Http\Response;

/** Public read-only verification behind an unguessable HMAC URL. */
final class DoctorCombinedVerifyController extends Controller
{
    public function show(DoctorCombinedSlip $combined, string $token, DoctorCombinedSlipBuilder $builder, DoctorCombinedVerifyToken $tokens): Response
    {
        if (!$tokens->valid($combined, $token)) abort(404);
        try {
            $builder->assertIntact($combined);
        } catch (\Throwable $e) {
            // Document can be revoked implicitly by source alteration; do not show as valid.
            return response()->view('doctors.combined.verify', ['valid' => false, 'combined' => null, 'snapshot' => [], 'sources' => []], 409)
                ->header('Cache-Control', 'no-store, private')
                ->header('X-Robots-Tag', 'noindex, nofollow');
        }
        $snapshot = (array) $combined->source_snapshot;
        return response()->view('doctors.combined.verify', [
            'valid' => true, 'combined' => $combined, 'snapshot' => $snapshot,
            'sources' => (array) ($snapshot['sources'] ?? []),
        ])->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
