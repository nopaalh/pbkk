<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddProductVersion extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('products', [
            'version' => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('products', 'version');
    }
}
