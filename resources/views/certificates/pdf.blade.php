<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Certificate {{ $certificate->certificate_number }}</title>
<style>
    /* dompdf: no box-sizing / calc support, so every box has fixed mm sizes (A4 landscape = 297 x 210mm). */
    @page { margin: 0; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #1f2937; }
    .outer { position: absolute; top: 8mm; left: 8mm; width: 275mm; height: 188mm; border: 3mm solid {{ $primary }}; }
    .inner { position: absolute; top: 13mm; left: 13mm; width: 233.8mm; height: 165.8mm; padding: 17mm 18mm 0; border: 0.6mm solid {{ $secondary }}; text-align: center; }
    .logo { height: 18mm; margin-bottom: 3mm; }
    .org { font-size: 13pt; font-weight: bold; color: {{ $primary }}; letter-spacing: 1px; }
    .kicker { margin-top: 7mm; font-size: 11pt; letter-spacing: 6px; text-transform: uppercase; color: {{ $primary }}; }
    .title { font-size: 30pt; font-weight: bold; margin: 1mm 0 0; color: #111827; }
    .lead { margin-top: 9mm; font-size: 11pt; color: #6b7280; }
    .name { margin-top: 2mm; font-size: 28pt; font-weight: bold; color: #111827; }
    .rule { width: 120mm; margin: 2mm auto 0; border-top: 0.4mm solid {{ $secondary }}; }
    .course { margin-top: 2mm; font-size: 18pt; font-weight: bold; color: #111827; }
    .score { margin-top: 2mm; font-size: 10pt; color: #6b7280; }
    /* Footer is positioned on the page (dompdf ignores nested absolute offsets). */
    table.footer { position: absolute; top: 170mm; left: 31.6mm; width: 233.8mm; border-collapse: collapse; }
    table.footer td { width: 33%; vertical-align: bottom; font-size: 9.5pt; color: #374151; }
    .line { border-top: 0.3mm solid #9ca3af; padding-top: 1.5mm; margin: 0 6mm; }
    .small { font-size: 8pt; color: #6b7280; }
</style>
</head>
<body>
<div class="outer"></div>
        <div class="inner">
            @if($logo)
                <img src="{{ $logo }}" class="logo" alt="">
            @endif
            <div class="org">{{ $certificate->organization_name }}</div>

            <div class="kicker">Certificate</div>
            <div class="title">of Completion</div>

            <div class="lead">This certifies that</div>
            <div class="name">{{ $certificate->student_name }}</div>
            <div class="rule"></div>

            <div class="lead">has successfully completed the course</div>
            <div class="course">{{ $certificate->course_title }}</div>
            @if($certificate->score !== null)
                <div class="score">with an average quiz score of {{ rtrim(rtrim(number_format((float) $certificate->score, 1), '0'), '.') }}%</div>
            @endif


        </div>
            <table class="footer">
                <tr>
                    <td style="text-align: left;">
                        <div class="line">
                            {{ \App\Support\Regional::format($certificate->issued_at, 'F j, Y') }}<br>
                            <span class="small">Date of issue</span>
                        </div>
                    </td>
                    <td style="text-align: center;">
                        <div class="small">Certificate no.</div>
                        <div style="font-weight: bold;">{{ $certificate->certificate_number }}</div>
                        <div class="small" style="margin-top: 1.5mm;">Verify at {{ $certificate->verify_url }}</div>
                    </td>
                    <td style="text-align: right;">
                        <div class="line">
                            {{ $organization?->certificate_signatory_name ?: $certificate->organization_name }}<br>
                            <span class="small">{{ $organization?->certificate_signatory_title ?: 'Authorised signatory' }}</span>
                        </div>
                    </td>
                </tr>
            </table>
</body>
</html>
