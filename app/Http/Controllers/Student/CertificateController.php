<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Services\CertificateService;

class CertificateController extends Controller
{
    public function index()
    {
        $certificates = auth()->user()->certificates()->valid()->with('course')->latest('issued_at')->get();

        return view('student.certificates.index', compact('certificates'));
    }

    public function show(Certificate $certificate)
    {
        abort_unless($certificate->user_id === auth()->id(), 404);

        return view('student.certificates.show', compact('certificate'));
    }

    public function download(Certificate $certificate, CertificateService $service)
    {
        abort_unless($certificate->user_id === auth()->id() && $certificate->isValid(), 404);

        return $service->pdf($certificate)->download($service->filename($certificate));
    }
}
