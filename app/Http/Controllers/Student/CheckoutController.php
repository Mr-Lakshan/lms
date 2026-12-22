<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Payments\GatewayFactory;
use App\Services\PaymentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Students: buy a course or a plan, pay, and see their payments, plans and invoices. */
class CheckoutController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
    }

    public function buyCourse(Request $request, Course $course)
    {
        $payment = $this->payments->startCourse($request->user(), $course);

        return redirect()->route('payments.checkout', $payment);
    }

    public function buyPlan(Request $request, SubscriptionPlan $plan)
    {
        $payment = $this->payments->startPlan($request->user(), $plan);

        return redirect()->route('payments.checkout', $payment);
    }

    public function enrollWithPlan(Request $request, Course $course)
    {
        $this->payments->enrollWithPlan($request->user(), $course);

        return redirect()->route('student.courses.show', $course)->with('success', "You're enrolled in {$course->title} with your plan. Enjoy!");
    }

    /* ---------------- Paying ---------------- */

    private function own(Request $request, Payment $payment): void
    {
        abort_unless($payment->user_id === $request->user()->id, 404);
    }

    /** Razorpay: our page with the Razorpay popup. Stripe: straight to Stripe's page. */
    public function checkout(Request $request, Payment $payment)
    {
        $this->own($request, $payment);
        if ($payment->status !== 'pending') {
            return redirect()->route('payments.done', $payment);
        }

        $result = $this->payments->begin($payment);
        if ($result['redirect_url']) {
            return redirect()->away($result['redirect_url']);
        }

        $gateway = GatewayFactory::for($payment->organization);

        return view('payments.razorpay', [
            'payment' => $payment->fresh(['organization', 'user']),
            'keyId' => $gateway->publicKey(),
        ]);
    }

    /** Razorpay popup success: check the signature. */
    public function razorpay(Request $request, Payment $payment, PaymentService $service)
    {
        $this->own($request, $payment);
        $gateway = GatewayFactory::for($payment->organization, 'razorpay');
        $paymentId = $gateway?->confirmReturn($payment, $request);

        if (! $paymentId) {
            $service->fail($payment, 'The payment could not be verified.');

            return redirect()->route('payments.done', $payment)->with('error', 'We could not verify this payment. If money was taken, it will be confirmed automatically within a few minutes, or contact your school.');
        }
        $service->complete($payment, $paymentId);

        return redirect()->route('payments.done', $payment);
    }

    /** Back from Stripe's page. */
    public function return(Request $request, Payment $payment, PaymentService $service)
    {
        $this->own($request, $payment);
        if ($payment->status === 'pending') {
            $gateway = GatewayFactory::for($payment->organization, $payment->gateway);
            if ($paymentId = $gateway?->confirmReturn($payment, $request)) {
                $service->complete($payment, $paymentId);
            }
        }

        return redirect()->route('payments.done', $payment);
    }

    public function cancel(Request $request, Payment $payment)
    {
        $this->own($request, $payment);

        return redirect()->to($this->backUrl($payment))->with('error', 'Payment cancelled. You have not been charged.');
    }

    /** Result page: paid / waiting / failed. */
    public function done(Request $request, Payment $payment)
    {
        $this->own($request, $payment);

        return view('payments.done', ['payment' => $payment->fresh(['course', 'plan', 'invoice', 'subscription'])]);
    }

    /** Polled by the result page while a payment is still being confirmed. */
    public function status(Request $request, Payment $payment)
    {
        $this->own($request, $payment);

        return response()->json(['status' => $payment->fresh()->status]);
    }

    private function backUrl(Payment $payment): string
    {
        return $payment->purpose === 'course' && $payment->course_id
            ? route('student.courses.show', $payment->course_id)
            : route('student.plans');
    }

    /* ---------------- Plans & billing ---------------- */

    public function plans(Request $request)
    {
        $user = $request->user();

        return view('student.billing.plans', [
            'plans' => SubscriptionPlan::where('organization_id', $user->organization_id)->where('is_active', true)
                ->withCount('courses')->with('courses:id,title')->orderBy('sort')->orderBy('price')->get(),
            'active' => $user->subscriptions()->active()->get()->keyBy('subscription_plan_id'),
            'canPay' => (bool) GatewayFactory::for($user->organization),
            'courseCount' => Course::where('organization_id', $user->organization_id)->where('status', 'published')->count(),
        ]);
    }

    public function billing(Request $request)
    {
        $user = $request->user();

        return view('student.billing.index', [
            'subscriptions' => $user->subscriptions()->with('plan')->latest('ends_at')->get(),
            'payments' => $user->payments()->whereIn('status', ['paid', 'refunded'])->with('invoice')->latest('paid_at')->paginate(20),
        ]);
    }

    public function invoice(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->user_id === $request->user()->id, 404);

        return self::invoicePdf($invoice);
    }

    public static function invoicePdf(Invoice $invoice)
    {
        $pdf = Pdf::loadView('payments.invoice-pdf', ['invoice' => $invoice->load('payment', 'organization')])
            ->setPaper('a4')->setOption('isFontSubsettingEnabled', true);

        return $pdf->download('invoice-' . str($invoice->number)->slug() . '.pdf');
    }
}
