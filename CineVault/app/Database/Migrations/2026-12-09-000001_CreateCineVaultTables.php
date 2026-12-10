<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Sprint 1: create all 15 CineVault tables (PRD §4.2).
 *
 * Sprint 1 decision: studios.manager_id -> users.id makes studio ownership
 * explicit, so cinema_manager rows can be scoped to their own studios.
 * Written with portable forge types so the same migration runs on
 * MySQL 8 and on SQLite3 (PHPUnit).
 */
class CreateCineVaultTables extends Migration
{
    private function timestamps(): array
    {
        return [
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ];
    }

    private function id(): array
    {
        return ['id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true]];
    }

    public function up(): void
    {
        // 1. roles
        $this->forge->addField(array_merge($this->id(), [
            'role_name'   => ['type' => 'VARCHAR', 'constraint' => 50],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('role_name');
        $this->forge->createTable('roles', true);

        // 2. users
        $this->forge->addField(array_merge($this->id(), [
            'role_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'name'             => ['type' => 'VARCHAR', 'constraint' => 150],
            'email'            => ['type' => 'VARCHAR', 'constraint' => 190],
            'password'         => ['type' => 'VARCHAR', 'constraint' => 255],
            'phone'            => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'active'],
            'reset_token'      => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true],
            'reset_expires_at' => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'       => ['type' => 'DATETIME', 'null' => true],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('email');
        $this->forge->addForeignKey('role_id', 'roles', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('users', true);

        // 3. genres
        $this->forge->addField(array_merge($this->id(), [
            'genre_name'  => ['type' => 'VARCHAR', 'constraint' => 100],
            'slug'        => ['type' => 'VARCHAR', 'constraint' => 120],
            'description' => ['type' => 'TEXT', 'null' => true],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('genre_name');
        $this->forge->addUniqueKey('slug');
        $this->forge->createTable('genres', true);

        // 4. studios (manager_id added by Sprint 1 decision)
        $this->forge->addField(array_merge($this->id(), [
            'studio_name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'branch_name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'studio_type' => ['type' => 'VARCHAR', 'constraint' => 50, 'default' => 'Regular'],
            'rows_count'  => ['type' => 'INT', 'constraint' => 11, 'default' => 6],
            'cols_count'  => ['type' => 'INT', 'constraint' => 11, 'default' => 8],
            'manager_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'status'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'active'],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('manager_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('studios', true);

        // 5. movies
        $this->forge->addField(array_merge($this->id(), [
            'manager_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'genre_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'title'            => ['type' => 'VARCHAR', 'constraint' => 200],
            'slug'             => ['type' => 'VARCHAR', 'constraint' => 220],
            'synopsis'         => ['type' => 'TEXT', 'null' => true],
            'duration_minutes' => ['type' => 'INT', 'constraint' => 11, 'default' => 120],
            'age_rating'       => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '13+'],
            'director'         => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'poster'           => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'release_date'     => ['type' => 'DATE', 'null' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'coming_soon'],
            'deleted_at'       => ['type' => 'DATETIME', 'null' => true],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('slug');
        $this->forge->addForeignKey('manager_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('genre_id', 'genres', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('movies', true);

        // 6. studio_seats
        $this->forge->addField(array_merge($this->id(), [
            'studio_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'seat_code'      => ['type' => 'VARCHAR', 'constraint' => 10],
            'row_label'      => ['type' => 'VARCHAR', 'constraint' => 5],
            'col_number'     => ['type' => 'INT', 'constraint' => 11],
            'seat_tier'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Regular'],
            'price_modifier' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'is_active'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['studio_id', 'seat_code']);
        $this->forge->addForeignKey('studio_id', 'studios', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('studio_seats', true);

        // 7. studio_ushers
        $this->forge->addField(array_merge($this->id(), [
            'studio_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'usher_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'assigned_at' => ['type' => 'DATETIME', 'null' => true],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['studio_id', 'usher_id']);
        $this->forge->addForeignKey('studio_id', 'studios', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('usher_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('studio_ushers', true);

        // 8. showtimes
        $this->forge->addField(array_merge($this->id(), [
            'movie_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'studio_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'manager_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'show_date'           => ['type' => 'DATE'],
            'start_time'          => ['type' => 'TIME'],
            'end_time'            => ['type' => 'TIME'],
            'base_price'          => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'max_seats_per_order' => ['type' => 'INT', 'constraint' => 11, 'default' => 6],
            'status'              => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'scheduled'],
            'deleted_at'          => ['type' => 'DATETIME', 'null' => true],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('movie_id', 'movies', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('studio_id', 'studios', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('manager_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('showtimes', true);

        // 9. bookings
        $this->forge->addField(array_merge($this->id(), [
            'booking_code'    => ['type' => 'VARCHAR', 'constraint' => 40],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'showtime_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'subtotal'        => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'convenience_fee' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'discount'        => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'total_amount'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Pending'],
            'expired_at'      => ['type' => 'DATETIME', 'null' => true],
            'customer_name'   => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'customer_email'  => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'customer_phone'  => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('booking_code');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('showtime_id', 'showtimes', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('bookings', true);

        // 10. booking_seats
        $this->forge->addField(array_merge($this->id(), [
            'booking_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'showtime_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'studio_seat_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'seat_code'      => ['type' => 'VARCHAR', 'constraint' => 10],
            'seat_tier'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Regular'],
            'unit_price'     => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'seat_status'    => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Reserved'],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('booking_id', 'bookings', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('showtime_id', 'showtimes', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('studio_seat_id', 'studio_seats', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('booking_seats', true);

        // 11. payments
        $this->forge->addField(array_merge($this->id(), [
            'booking_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'payment_reference' => ['type' => 'VARCHAR', 'constraint' => 60],
            'payment_method'   => ['type' => 'VARCHAR', 'constraint' => 40],
            'amount'           => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'payment_status'   => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Pending'],
            'proof_file'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'paid_at'          => ['type' => 'DATETIME', 'null' => true],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('payment_reference');
        $this->forge->addForeignKey('booking_id', 'bookings', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('payments', true);

        // 12. payment_logs (payment_id nullable so invalid webhooks can be logged in Sprint 4)
        $this->forge->addField(array_merge($this->id(), [
            'payment_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'gateway_event_id' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'payload'         => ['type' => 'TEXT', 'null' => true],
            'signature_valid' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'processed_at'    => ['type' => 'DATETIME', 'null' => true],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('gateway_event_id');
        $this->forge->addForeignKey('payment_id', 'payments', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('payment_logs', true);

        // 13. e_tickets
        $this->forge->addField(array_merge($this->id(), [
            'booking_seat_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'ticket_code'     => ['type' => 'VARCHAR', 'constraint' => 40],
            'seat_code'       => ['type' => 'VARCHAR', 'constraint' => 10],
            'attendee_name'   => ['type' => 'VARCHAR', 'constraint' => 150],
            'attendee_email'  => ['type' => 'VARCHAR', 'constraint' => 190],
            'qr_token'        => ['type' => 'VARCHAR', 'constraint' => 64],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Valid'],
            'issued_at'       => ['type' => 'DATETIME', 'null' => true],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('booking_seat_id');
        $this->forge->addUniqueKey('ticket_code');
        $this->forge->addUniqueKey('qr_token');
        $this->forge->addForeignKey('booking_seat_id', 'booking_seats', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('e_tickets', true);

        // 14. check_ins
        $this->forge->addField(array_merge($this->id(), [
            'e_ticket_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'usher_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'checkin_time'  => ['type' => 'DATETIME', 'null' => true],
            'status'        => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'CheckedIn'],
        ], $this->timestamps()));
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('e_ticket_id', 'e_tickets', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('usher_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('check_ins', true);

        // 15. activity_logs
        $this->forge->addField(array_merge($this->id(), [
            'user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'activity'    => ['type' => 'VARCHAR', 'constraint' => 120],
            'description' => ['type' => 'TEXT', 'null' => true],
            'ip_address'  => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]));
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('activity_logs', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('activity_logs', true);
        $this->forge->dropTable('check_ins', true);
        $this->forge->dropTable('e_tickets', true);
        $this->forge->dropTable('payment_logs', true);
        $this->forge->dropTable('payments', true);
        $this->forge->dropTable('booking_seats', true);
        $this->forge->dropTable('bookings', true);
        $this->forge->dropTable('showtimes', true);
        $this->forge->dropTable('studio_ushers', true);
        $this->forge->dropTable('studio_seats', true);
        $this->forge->dropTable('movies', true);
        $this->forge->dropTable('studios', true);
        $this->forge->dropTable('genres', true);
        $this->forge->dropTable('users', true);
        $this->forge->dropTable('roles', true);
    }
}
