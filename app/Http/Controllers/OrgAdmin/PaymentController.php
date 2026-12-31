<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Student\CheckoutController;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Payments\GatewayFactory;
use App\Services\PaymentService;
use App\Support\Money;
use App\Support\Regional;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Admin → Payments: revenue, payment list, refunds, plans and payment settings. */
class PaymentController extends Controller
{
    private function org()
    {
        return auth()->user()->organization;
    }

    /* ---------------- Revenue & payments ---------------- */

    public function index(Request $request)
    {
        $org = $this->org();
        $status = in_array($request->query('status'), ['paid', 'refunded', 'failed', 'pending', 'all'], true) ? $request->query('status') : 'paid';
        $purpose = in_array($request->query('type'), ['course', 'plan'], true) ? $request->query('type') : null;
        $search = trim((string) $request->query('q', ''));

        $payments = $this->filtered($request, $status, $purpose, $search)
            ->with(['user:id,name,email', 'invoice:id,payment_id,number'])
            ->latest('id')->paginate(25)->withQueryString();

        $paid = fn () => Payment::where('organization_id', $org->id)->where('status', 'paid');
        $sum = fn ($q) => (float) $q->sum('total');

        $stats = [
            'this_month' => $sum($paid()->where('paid_at', '>=', now()->startOfMonth())),
            'last_month' => $sum($paid()->whereBetween('paid_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->startOfMonth()])),
            'last_30' => $sum($paid()->where('paid_at', '>=', now()->subDays(30))),
            'all_time' => $sum($paid()),
            'refunded' => $sum(Payment::where('organization_id', $org->id)->where('status', 'refunded')),
            'courses' => $sum($paid()->where('purpose', 'course')),
            'plans' => $sum($paid()->where('purpose', 'plan')),
            'subscribers' => Subscription::where('organization_id', $org->id)->active()->distinct()->count('user_id'),
        ];

        // Last 12 months, for the chart.
        $start = now()->startOfMonth()->subMonthsNoOverflow(11);
        $rows = $paid()->where('paid_at', '>=', $start)->get(['paid_at', 'total', 'purpose']);
        $months = collect(range(0, 11))->map(function ($i) use ($start, $rows) {
            $m = $start->copy()->addMonthsNoOverflow($i);
            $in = $rows->filter(fn ($r) => $r->paid_at->format('Y-m') === $m->format('Y-m'));

            return [
                'label' => Regional::format($m, 'M Y'),
                'courses' => round((float) $in->where('purpose', 'course')->sum('total'), 2),
                'plans' => round((float) $in->where('purpose', 'plan')->sum('total'), 2),
            ];
        });

        $topCourses = Payment::where('organization_id', $org->id)->where('status', 'paid')->where('purpose', 'course')
            ->whereNotNull('course_id')->selectRaw('course_id, COUNT(*) as sales, SUM(total) as revenue')
            ->groupBy('course_id')->orderByDesc('revenue')->limit(5)->get()
            ->map(fn ($r) => ['course' => Course::find($r->course_id)?->title ?? 'Deleted course', 'sales' => (int) $r->sales, 'revenue' => (float) $r->revenue]);

        return view('orgadmin.payments.index', [
            'payments' => $payments, 'stats' => $stats, 'months' => $months, 'topCourses' => $topCourses,
            'status' => $status, 'purpose' => $purpose, 'search' => $search,
            'from' => $request->query('from'), 'to' => $request->query('to'),
            'currency' => $org->currencyCode(), 'setUp' => (bool) GatewayFactory::for($org),
        ]);
    }

    private function filtered(Request $request, string $status, ?string $purpose, string $search)
    {
        // Phase 15: a typed-in date that can't be read is ignored instead of breaking the page.
        $date = function (string $key) use ($request) {
            try {
                return $request->filled($key) ? \Illuminate\Support\Carbon::parse((string) $request->query($key)) : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $from = $date('from');
        $to = $date('to');

        return Payment::where('organization_id', $this->org()->id)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($purpose, fn ($q) => $q->where('purpose', $purpose))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->startOfDay()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->endOfDay()))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('description', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                ->orWhereHas('invoice', fn ($i) => $i->where('number', 'like', "%{$search}%"))));
    }

    public function export(Request $request)
    {
        $status = in_array($request->query('status'), ['paid', 'refunded', 'failed', 'pending', 'all'], true) ? $request->query('status') : 'paid';
        $purpose = in_array($request->query('type'), ['course', 'plan'], true) ? $request->query('type') : null;
        $rows = $this->filtered($request, $status, $purpose, trim((string) $request->query('q', '')))
            ->with(['user:id,name,email', 'invoice:id,payment_id,number'])->latest('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Invoice', 'Student', 'Email', 'Item', 'Type', 'Amount', 'Tax', 'Total', 'Currency', 'Gateway', 'Gateway payment ID', 'Status']);
            foreach ($rows as $p) {
                // Phase 15: names starting with = + - @ can't run as spreadsheet formulas.
                fputcsv($out, array_map([\App\Services\ReportExporter::class, 'safeText'], [
                    Regional::datetime($p->paid_at ?? $p->created_at), $p->invoice?->number, $p->user?->name, $p->user?->email,
                    $p->description, $p->purpose, $p->amount, $p->tax, $p->total, $p->currency, $p->gatewayName(), $p->gateway_payment_id, $p->statusLabel(),
                ]));
            }
            fclose($out);
        }, 'payments-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function refund(Payment $payment, PaymentService $service)
    {
        abort_unless($payment->organization_id === $this->org()->id, 404);
        $service->refund($payment);
        \App\Support\ActivityLog::record('payment.refunded', $payment, 'Refunded ' . $payment->formattedTotal() . ' to ' . ($payment->user?->name ?? 'a student') . " ({$payment->description})");

        return back()->with('success', 'Refund of ' . $payment->formattedTotal() . ' sent through ' . $payment->gatewayName() . '. '
            . ($payment->purpose === 'course' ? 'The student was removed from the course.' : 'The plan period was taken off.'));
    }

    public function invoice(Invoice $invoice)
    {
        abort_unless($invoice->organization_id === $this->org()->id, 404);

        return CheckoutController::invoicePdf($invoice);
    }

    /* ---------------- Settings ---------------- */

    public function settings()
    {
        $org = $this->org();

        return view('orgadmin.payments.settings', [
            'org' => $org,
            'c' => $org->paymentConfig(),
            'webhooks' => [
                'razorpay' => route('payments.webhook', ['gateway' => 'razorpay', 'organization' => $org->id]),
                'stripe' => route('payments.webhook', ['gateway' => 'stripe', 'organization' => $org->id]),
            ],
        ]);
    }

    public function updateSettings(Request $request)
    {
        $org = $this->org();
        $data = $request->validate([
            'currency' => ['required', Rule::in(array_keys(Money::CURRENCIES))],
            'payment_gateway' => ['nullable', 'in:razorpay,stripe'],
            'razorpay_key_id' => ['nullable', 'string', 'max:100', 'regex:/^rzp_(test|live)_[A-Za-z0-9]+$/'],
            'razorpay_key_secret' => ['nullable', 'string', 'max:200'],
            'razorpay_webhook_secret' => ['nullable', 'string', 'max:200'],
            'stripe_publishable_key' => ['nullable', 'string', 'max:200', 'regex:/^pk_(test|live)_/'],
            'stripe_secret_key' => ['nullable', 'string', 'max:200', 'regex:/^(sk|rk)_(test|live)_/'],
            'stripe_webhook_secret' => ['nullable', 'string', 'max:200', 'regex:/^whsec_/'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_label' => ['nullable', 'string', 'max:20'],
            'prices_include_tax' => ['boolean'],
            'business_name' => ['nullable', 'string', 'max:150'],
            'business_address' => ['nullable', 'string', 'max:500'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'invoice_prefix' => ['nullable', 'string', 'max:15', 'regex:/^[A-Za-z0-9\\/_-]*$/'],
            'invoice_footer' => ['nullable', 'string', 'max:500'],
        ], [
            'razorpay_key_id.regex' => 'The Razorpay Key ID starts with rzp_test_ or rzp_live_.',
            'stripe_publishable_key.regex' => 'The Stripe publishable key starts with pk_test_ or pk_live_.',
            'stripe_secret_key.regex' => 'The Stripe secret key starts with sk_test_ or sk_live_.',
            'stripe_webhook_secret.regex' => 'The Stripe webhook signing secret starts with whsec_.',
        ]);

        $c = $org->paymentConfig();
        // Secrets: an empty field keeps the saved value ("remove" checkboxes clear them).
        foreach (['razorpay_key_secret', 'razorpay_webhook_secret', 'stripe_secret_key', 'stripe_webhook_secret'] as $secret) {
            if (! empty($data[$secret])) {
                $c[$secret] = $data[$secret];
            } elseif ($request->boolean('clear_' . $secret)) {
                unset($c[$secret]);
            }
        }
        foreach (['razorpay_key_id', 'stripe_publishable_key', 'tax_label', 'business_name', 'business_address', 'tax_id', 'invoice_prefix', 'invoice_footer'] as $plain) {
            $c[$plain] = $data[$plain] ?? null;
        }
        $c['tax_rate'] = (float) ($data['tax_rate'] ?? 0);
        $c['prices_include_tax'] = $request->boolean('prices_include_tax');
        $c['invoice_prefix'] = $c['invoice_prefix'] ?: 'INV-';

        $org->forceFill(['currency' => $data['currency'], 'payment_gateway' => $data['payment_gateway'] ?? null, 'payment_settings' => $c])->save();

        $message = 'Payment settings saved.';
        if ($org->payment_gateway && ! GatewayFactory::for($org)) {
            $message .= ' Add the ' . ($org->payment_gateway === 'razorpay' ? 'Razorpay Key ID and Key Secret' : 'Stripe secret key') . ' to start taking payments.';
        }

        return redirect()->route('admin.payments.settings')->with('success', $message);
    }

    public function testConnection()
    {
        $gateway = GatewayFactory::for($this->org());
        if (! $gateway) {
            return back()->with('error', 'Choose a payment gateway and save its keys first.');
        }
        [$ok, $message] = $gateway->testConnection();

        return back()->with($ok ? 'success' : 'error', $message);
    }

    /* ---------------- Plans ---------------- */

    public function plans()
    {
        $org = $this->org();

        return view('orgadmin.payments.plans', [
            'plans' => SubscriptionPlan::where('organization_id', $org->id)->with('courses:id,title')
                ->withCount(['subscriptions as active_count' => fn ($q) => $q->active()])
                ->orderBy('sort')->orderBy('price')->get(),
            'courses' => Course::where('organization_id', $org->id)->where('status', '!=', 'archived')->orderBy('title')->get(['id', 'title', 'price']),
            'currency' => $org->currencyCode(),
        ]);
    }

    public function storePlan(Request $request)
    {
        $data = $this->validatePlan($request);
        $plan = SubscriptionPlan::create(collect($data)->except('course_ids')->all() + ['organization_id' => $this->org()->id]);
        $plan->courses()->sync($data['access'] === 'selected' ? ($data['course_ids'] ?? []) : []);

        return redirect()->route('admin.payments.plans')->with('success', 'Plan created. Students can buy it from the Plans page.');
    }

    public function updatePlan(Request $request, SubscriptionPlan $plan)
    {
        abort_unless($plan->organization_id === $this->org()->id, 404);
        $data = $this->validatePlan($request);
        $plan->update(collect($data)->except('course_ids')->all());
        $plan->courses()->sync($data['access'] === 'selected' ? ($data['course_ids'] ?? []) : []);

        return redirect()->route('admin.payments.plans')->with('success', 'Plan updated. Changes apply to current subscribers too.');
    }

    public function destroyPlan(SubscriptionPlan $plan)
    {
        abort_unless($plan->organization_id === $this->org()->id, 404);
        if ($plan->subscriptions()->active()->exists()) {
            return back()->with('error', 'Students are on this plan right now. Switch it off instead: they keep access until their period ends.');
        }
        $plan->delete();

        return redirect()->route('admin.payments.plans')->with('success', 'Plan deleted.');
    }

    private function validatePlan(Request $request): array
    {
        $courseIds = Course::where('organization_id', $this->org()->id)->pluck('id')->all();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'interval_months' => ['required', Rule::in(array_keys(SubscriptionPlan::INTERVALS))],
            'access' => ['required', 'in:all,selected'],
            'course_ids' => ['nullable', 'array', 'required_if:access,selected'],
            'course_ids.*' => [Rule::in($courseIds)],
            'is_active' => ['boolean'],
        ], ['course_ids.required_if' => 'Pick at least one course for this plan.']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
