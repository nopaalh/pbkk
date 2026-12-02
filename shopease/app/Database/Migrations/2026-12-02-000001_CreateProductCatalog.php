<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateProductCatalog extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INT', 'unsigned' => true];
        $description = ['type' => 'TEXT', 'null' => true];
        $timestamps = [
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ];

        $this->forge->addField([
            'id_category' => $id + ['auto_increment' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'slug' => ['type' => 'VARCHAR', 'constraint' => 120],
            'description' => $description,
        ] + $timestamps);
        $this->forge->addKey('id_category', true);
        $this->forge->addUniqueKey('slug');
        $this->forge->createTable('categories', true);

        $this->forge->addField([
            'id_product' => $id + ['auto_increment' => true],
            'id_category' => $id,
            'name' => ['type' => 'VARCHAR', 'constraint' => 150],
            'slug' => ['type' => 'VARCHAR', 'constraint' => 180],
            'description' => $description,
            'price' => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'stock' => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'status' => ['type' => 'ENUM', 'constraint' => ['tersedia', 'tidak_tersedia'], 'default' => 'tersedia'],
        ] + $timestamps);
        $this->forge->addKey('id_product', true);
        $this->forge->addUniqueKey('slug');
        $this->forge->addKey('id_category');
        $this->forge->addForeignKey('id_category', 'categories', 'id_category', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('products', true);

        $this->forge->addField([
            'id_image' => $id + ['auto_increment' => true],
            'id_product' => $id,
            'filename' => ['type' => 'VARCHAR', 'constraint' => 100],
            'demo_frame' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'is_primary' => ['type' => 'TINYINT', 'null' => true],
        ] + $timestamps);
        $this->forge->addKey('id_image', true);
        // Only primary images carry 1. Multiple NULLs are allowed for the other images.
        $this->forge->addUniqueKey(['id_product', 'is_primary']);
        $this->forge->addForeignKey('id_product', 'products', 'id_product', 'CASCADE', 'CASCADE');
        $this->forge->createTable('product_images', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('product_images', true);
        $this->forge->dropTable('products', true);
        $this->forge->dropTable('categories', true);
    }
}
