<?php

namespace App\Models;

use CodeIgniter\Model;

class PaymentLogModel extends Model
{
    protected $table            = 'payment_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['payment_id', 'gateway_event_id', 'payload', 'signature_valid', 'processed_at'];
    protected $useTimestamps    = true;
    protected $skipValidation = true;

    /**
     * Append one webhook log row. Payloads stored by callers are already
     * reduced to the fields needed for review (reference, event id,
     * status, amount); secrets and signature headers are never stored.
     */
    public function record(?int $paymentId, ?string $gatewayEventId, ?string $payload, bool $signatureValid, string $processedAt): int
    {
        return (int) $this->insert([
            'payment_id'       => $paymentId,
            'gateway_event_id' => $gatewayEventId,
            'payload'          => $payload,
            'signature_valid'  => $signatureValid ? 1 : 0,
            'processed_at'     => $processedAt,
        ], true);
    }

    public function findByEventId(string $gatewayEventId): ?array
    {
        return $this->where('gateway_event_id', $gatewayEventId)->first();
    }
}
