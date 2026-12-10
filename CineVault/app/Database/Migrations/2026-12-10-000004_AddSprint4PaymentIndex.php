<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Sprint 4: index for the admin pending/review payment queues
 * (lookup by status, oldest first). Index only, reversible. The
 * payment's booking_id is already reached through the booking row,
 * and payment_reference is UNIQUE, so no further indexes are needed.
 */
class AddSprint4PaymentIndex extends Migration
{
    public function up(): void
    {
        $this->forge->addKey(['payment_status', 'created_at'], false, false, 'idx_payments_status_created');
        $this->forge->processIndexes('payments');
    }

    public function down(): void
    {
        // Index name was created verbatim (no DB prefix), so do not
        // let forge prepend the connection prefix in dropKey().
        $this->forge->dropKey('payments', 'idx_payments_status_created', false);
    }
}
