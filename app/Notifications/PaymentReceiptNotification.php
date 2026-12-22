<?php

namespace App\Notifications;

use App\Models\Payment;

class PaymentReceiptNotification extends LmsNotification
{
    public function __construct(public Payment $payment)
    {
    }

    public function type(): string { return 'payment'; }

    public function icon(): string { return 'card'; }

    public function title(): string
    {
        return 'Payment received: ' . $this->payment->formattedTotal();
    }

    public function body(): ?string
    {
        return $this->payment->description . ($this->payment->invoice ? ' · Invoice ' . $this->payment->invoice->number : '');
    }

    public function url(): string
    {
        return route('student.billing') . '#payments';
    }

    public function mailLines(object $notifiable): array
    {
        $lines = [$this->payment->description, 'Amount: ' . $this->payment->formattedTotal() . ' via ' . $this->payment->gatewayName()];
        if ($this->payment->invoice) {
            $lines[] = 'Invoice number: ' . $this->payment->invoice->number . ' (download it from Payments & invoices).';
        }

        return $lines;
    }

    public function actionText(): string { return 'View payments & invoices'; }
}
