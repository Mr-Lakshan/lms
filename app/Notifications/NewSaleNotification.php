<?php

namespace App\Notifications;

use App\Models\Payment;

class NewSaleNotification extends LmsNotification
{
    public function __construct(public Payment $payment)
    {
    }

    public function type(): string { return 'sale'; }

    public function icon(): string { return 'card'; }

    public function title(): string
    {
        return ($this->payment->user->name ?? 'A student') . ' paid ' . $this->payment->formattedTotal();
    }

    public function body(): ?string
    {
        return $this->payment->description;
    }

    public function url(): string
    {
        return route('admin.payments.index');
    }
}
