<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use Illuminate\Http\Request;

/**
 * Public certificate check: anyone with the link or code can confirm a certificate is genuine.
 */
class CertificateVerificationController extends Controller
{
    public function form(Request $request)
    {
        if ($request->filled('code')) {
            return redirect()->route('certificates.verify', trim($request->input('code')));
        }

        return view('certificates.verify', ['certificate' => null, 'code' => null]);
    }

    public function show(string $code)
    {
        $code = strtolower(trim($code));

        $certificate = Certificate::with('organization')
            ->where('verification_code', $code)
            ->orWhere('certificate_number', strtoupper($code))
            ->first();

        return view('certificates.verify', compact('certificate', 'code'));
    }
}
