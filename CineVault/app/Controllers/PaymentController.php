<?php

namespace App\Controllers;

use App\Models\ActivityLogModel;
use App\Models\BookingModel;
use App\Models\PaymentLogModel;
use App\Models\PaymentModel;
use App\Services\BookingService;
use App\Services\PaymentService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Sprint 4 customer payment entry points (FR-05) plus the signed
 * webhook. Simulation only: the customer creates a Pending payment
 * reference from the UI, then either simulates payment, waits for
 * manual admin verification, or lets the (sandbox) gateway webhook
 * confirm the same reference. All confirmations end in the one
 * PaymentService::finalizePayment path.
 */
class PaymentController extends BaseController
{
    protected $helpers = ['form'];

    /** Create (or reuse) the Pending payment of the owner's booking. */
    public function store(int $bookingId)
    {
        $method = trim((string) $this->request->getPost('payment_method'));
        $result = (new PaymentService())->createPendingPayment(
            (int) session('user_id'),
            $bookingId,
            $method
        );
        if (! $result['ok']) {
            if ($result['code'] === 'not_found') {
                throw PageNotFoundException::forPageNotFound('Booking tidak ditemukan.');
            }

            return redirect()->route('customer_dashboard')->with('error', $result['error']);
        }

        $payment = $result['payment'];
        (new ActivityLogModel())->record(
            (int) session('user_id'),
            'payment_created',
            'Created payment ' . $payment['payment_reference'] . ' (' . $payment['payment_method'] . ')',
            $this->request->getIPAddress()
        );

        return redirect()->route('customer_dashboard')->with(
            'success',
            'Pembayaran ' . $payment['payment_reference'] . ' sebesar Rp'
            . number_format((int) $payment['amount'], 0, ',', '.')
            . ' dibuat. Selesaikan simulasi pembayaran sebelum tenggat booking berakhir.'
        );
    }

    /** Sandbox-confirm the caller's own Pending payment. */
    public function simulate(int $paymentId)
    {
        $payment = (new PaymentModel())->find($paymentId);
        $booking = $payment === null ? null : (new BookingModel())->find((int) $payment['booking_id']);
        if ($payment === null || $booking === null || (int) $booking['user_id'] !== (int) session('user_id')) {
            throw PageNotFoundException::forPageNotFound('Pembayaran tidak ditemukan.');
        }

        $result = (new PaymentService())->finalizePayment($paymentId);
        if ($result['code'] === 'not_found' || $result['code'] === 'forbidden') {
            throw PageNotFoundException::forPageNotFound('Pembayaran tidak ditemukan.');
        }
        if (! $result['ok']) {
            return redirect()->route('customer_dashboard')->with('error', $result['error']);
        }

        (new ActivityLogModel())->record(
            (int) session('user_id'),
            'payment_paid_sandbox',
            'Sandbox-paid payment ' . $payment['payment_reference'],
            $this->request->getIPAddress()
        );

        return redirect()->route('customer_tickets')->with(
            'success',
            'Pembayaran berhasil. ' . count($result['tickets']) . ' e-tiket diterbitkan untuk booking '
            . ($result['booking']['booking_code'] ?? '') . '.'
        );
    }

    /**
     * POST /webhooks/payment (the only CSRF-exempt POST). The HMAC is
     * verified over the raw body before anything is trusted; without a
     * configured secret the endpoint fails closed. Invalid signatures
     * are logged without consuming the gateway event id.
     */
    public function webhook()
    {
        $service = new PaymentService();
        $raw     = (string) ($this->request->getBody() ?? '');
        $decoded = json_decode($raw, true);
        $nowStr  = BookingService::jakartaNow()->format('Y-m-d H:i:s');

        $secret = PaymentService::webhookSecret();
        if ($secret === '') {
            $this->logWebhook(null, PaymentService::canonicalPayload($decoded), false, $nowStr);

            return $this->webhookJson(500, 'not_configured', 'Webhook belum dikonfigurasi di server.');
        }

        $given = trim($this->request->getHeaderLine('X-CineVault-Signature'));
        if (str_starts_with($given, 'sha256=')) {
            $given = substr($given, strlen('sha256='));
        }
        $expected = hash_hmac('sha256', $raw, $secret);
        if ($given === '' || ! hash_equals($expected, $given)) {
            // Event id deliberately NOT stored: an invalid attempt must
            // never burn the id of the genuine delivery.
            $this->logWebhook(null, PaymentService::canonicalPayload($decoded), false, $nowStr);

            return $this->webhookJson(401, 'invalid_signature', 'Tanda tangan webhook tidak valid.');
        }

        $result = $service->processWebhookEvent($decoded);

        return $this->webhookJson($result['http'], $result['code'], $result['error']);
    }

    private function logWebhook(?int $paymentId, string $payload, bool $signatureValid, string $nowStr): void
    {
        try {
            (new PaymentLogModel())->record($paymentId, null, $payload, $signatureValid, $nowStr);
        } catch (\Throwable) {
            // Logging must never turn a rejection into a 500; the
            // signature verdict below is the security decision.
        }
    }

    private function webhookJson(int $status, string $code, string $message)
    {
        return $this->response->setStatusCode($status)->setJSON([
            'ok'    => $status < 300,
            'code'  => $code,
            'error' => $message,
        ]);
    }
}
