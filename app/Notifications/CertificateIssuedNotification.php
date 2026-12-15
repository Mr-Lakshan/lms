<?php

namespace App\Notifications;

use App\Models\Certificate;

class CertificateIssuedNotification extends LmsNotification
{
    public function __construct(public Certificate $certificate)
    {
    }

    public function type(): string { return 'certificate'; }

    public function icon(): string { return 'certificate'; }

    public function title(): string
    {
        return 'Congratulations! You completed ' . $this->certificate->course_title;
    }

    public function body(): ?string
    {
        return 'Your certificate ' . $this->certificate->certificate_number . ' is ready to view and download.';
    }

    public function url(): string
    {
        return route('student.certificates.show', $this->certificate);
    }

    public function actionText(): string { return 'View certificate'; }
}
