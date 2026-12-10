<?php

namespace App\Services;

use App\Models\BookingSeatModel;
use App\Models\ETicketModel;
use App\Models\PaymentModel;
use App\Models\ShowtimeModel;
use Config\Database;
use InvalidArgumentException;

/**
 * Sprint 5 (FR-08): the single source of every report number.
 *
 * Dashboard KPIs, the per-film chart, the /admin/reports page and
 * both exports (CSV/PDF) all read the dataset built by report(), so
 * the numbers can never disagree between screen and download.
 *
 * Two date bases are used on purpose and are explained in the UI and
 * in both exports:
 *  - Revenue, tickets sold, check-in ratio and the transaction list
 *    follow the PAYMENT date: payments.paid_at inside the period
 *    (Asia/Jakarta calendar days, inclusive), payment_status Paid
 *    only. Review/Pending/Failed never count, even though a Review
 *    payment also carries a paid_at.
 *  - Occupancy follows the SHOW date: every Sold seat on scheduled,
 *    not-deleted showtimes whose show_date falls in the period,
 *    including seats paid before the period, divided by the summed
 *    capacity_snapshot of all those showtimes (empty ones included).
 *
 * Scope always comes from the session actor, never from the request:
 * admin is global; a cinema_manager only sees showtimes whose
 * historical showtimes.manager_id equals their id. Customer/usher
 * actors are rejected here as a second line behind the route filter.
 * Paid history survives later archival/soft-deletion of the movie or
 * showtime because the joins never filter those rows out. Buyer
 * identity is never selected.
 */
class ReportService
{
    public const TIMEZONE = 'Asia/Jakarta';
    public const DEFAULT_DAYS = 30;

    /**
     * Validate a from/to pair. Missing bounds fall back to the
     * default 30-day inclusive window ending today (Jakarta):
     * from = today - 29 days, to = today.
     *
     * @return array{0: string, 1: string} [from date, to date] as Y-m-d
     *
     * @throws InvalidArgumentException with a user-facing message
     */
    public function parsePeriod(?string $from, ?string $to, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE));

        $from = ($from === null || trim($from) === '') ? $now->modify('-29 days')->format('Y-m-d') : trim($from);
        $to   = ($to === null || trim($to) === '') ? $now->format('Y-m-d') : trim($to);

        foreach (['Tanggal mulai' => $from, 'Tanggal akhir' => $to] as $label => $value) {
            $obj = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
            if ($obj === false || $obj->format('Y-m-d') !== $value) {
                throw new InvalidArgumentException(
                    $label . " '" . $value . "' tidak valid. Gunakan format ISO YYYY-MM-DD (tanggal kalender nyata)."
                );
            }
        }
        if ($from > $to) {
            throw new InvalidArgumentException(
                'Tanggal mulai (' . $from . ') tidak boleh sesudah tanggal akhir (' . $to . ').'
            );
        }

        return [$from, $to];
    }

    /**
     * One dataset for dashboard, chart, report page and exports.
     *
     * @return array{
     *     from: string, to: string,
     *     revenue: int, tickets_sold: int,
     *     tickets_issued: int, tickets_used: int, checkin_ratio: float,
     *     occupancy_sold: int, occupancy_capacity: int, occupancy_ratio: float,
     *     per_film: array<int, array{movie_id: int, title: string, revenue: int, transactions: int}>,
     *     transactions: array<int, array<string, mixed>>,
     *     recent_transactions: array<int, array<string, mixed>>
     * }
     */
    public function report(int $userId, string $roleName, ?string $from = null, ?string $to = null): array
    {
        if ($roleName !== 'admin' && $roleName !== 'cinema_manager') {
            throw new InvalidArgumentException('Laporan hanya untuk admin dan cinema_manager.');
        }
        [$fromDate, $toDate] = $this->parsePeriod($from, $to);
        $paidFrom = $fromDate . ' 00:00:00';
        $paidTo   = $toDate . ' 23:59:59';

        $db = Database::connect();
        // Raw (unescaped) SELECT fragments below must carry the real
        // table names: the SQLite test connection prefixes them
        // (db_payments, ...), production MySQL uses an empty prefix.
        // Escaped fragments (where/order/join conditions) are prefixed
        // by the builder itself, so only these strings need $pre.
        $pre = $db->getPrefix();

        // --- Revenue + transaction rows (payment-date basis) ---
        $txBuilder = (new PaymentModel())
            ->select($pre . 'payments.id AS payment_id, ' . $pre . 'payments.payment_reference, '
                . $pre . 'payments.payment_method, ' . $pre . 'payments.amount, ' . $pre . 'payments.paid_at, '
                . $pre . 'bookings.id AS booking_id, ' . $pre . 'bookings.booking_code, '
                . $pre . 'showtimes.movie_id AS movie_id, ' . $pre . 'movies.title AS movie_title, '
                . $pre . 'studios.studio_name AS studio_name, '
                . $pre . 'showtimes.show_date, ' . $pre . 'showtimes.start_time', false)
            ->join('bookings', 'bookings.id = payments.booking_id')
            ->join('showtimes', 'showtimes.id = bookings.showtime_id')
            ->join('movies', 'movies.id = showtimes.movie_id', 'left')
            ->join('studios', 'studios.id = showtimes.studio_id', 'left')
            ->where('payments.payment_status', 'Paid')
            ->where('payments.paid_at >=', $paidFrom)
            ->where('payments.paid_at <=', $paidTo);
        $this->applyScope($txBuilder, $userId, $roleName);
        $transactions = $txBuilder->orderBy('payments.paid_at', 'DESC')
            ->orderBy('payments.id', 'DESC')
            ->findAll();

        $revenue = 0;
        foreach ($transactions as $tx) {
            $revenue += (int) $tx['amount'];
        }

        // Seat codes/count per booking (Sold seats of Paid bookings).
        if ($transactions !== []) {
            $bookingIds = array_map(static fn ($tx) => (int) $tx['booking_id'], $transactions);
            $seatRows = $db->table('booking_seats')
                ->select('booking_id, seat_code, seat_status')
                ->whereIn('booking_id', $bookingIds)
                ->orderBy('seat_code', 'ASC')
                ->get()->getResultArray();
            $soldByBooking = [];
            foreach ($seatRows as $seat) {
                if ($seat['seat_status'] === 'Sold') {
                    $soldByBooking[(int) $seat['booking_id']][] = (string) $seat['seat_code'];
                }
            }
            foreach ($transactions as &$tx) {
                $codes = $soldByBooking[(int) $tx['booking_id']] ?? [];
                $tx['seat_count'] = count($codes);
                $tx['seat_codes'] = implode(',', $codes);
                $tx['movie_title'] = (string) ($tx['movie_title'] ?? ('Film #' . $tx['movie_id']));
                $tx['studio_name'] = (string) ($tx['studio_name'] ?? '-');
            }
            unset($tx);
        }

        // --- Tickets sold (payment-date basis, same Paid group) ---
        $soldBuilder = (new BookingSeatModel())
            ->select('COUNT(DISTINCT ' . $pre . 'booking_seats.id) AS total', false)
            ->join('bookings', 'bookings.id = booking_seats.booking_id')
            ->join('payments', 'payments.booking_id = bookings.id')
            ->join('showtimes', 'showtimes.id = bookings.showtime_id')
            ->where('booking_seats.seat_status', 'Sold')
            ->where('payments.payment_status', 'Paid')
            ->where('payments.paid_at >=', $paidFrom)
            ->where('payments.paid_at <=', $paidTo);
        $this->applyScope($soldBuilder, $userId, $roleName);
        $ticketsSold = (int) $soldBuilder->first()['total'];

        // --- Check-in ratio over the same Paid group ---
        $issued = 0;
        $used = 0;
        $ticketBuilder = (new ETicketModel())
            ->select($pre . 'e_tickets.status AS status, COUNT(DISTINCT ' . $pre . 'e_tickets.id) AS total', false)
            ->join('booking_seats', 'booking_seats.id = e_tickets.booking_seat_id')
            ->join('bookings', 'bookings.id = booking_seats.booking_id')
            ->join('payments', 'payments.booking_id = bookings.id')
            ->join('showtimes', 'showtimes.id = bookings.showtime_id')
            ->whereIn('e_tickets.status', ['Valid', 'Used'])
            ->where('payments.payment_status', 'Paid')
            ->where('payments.paid_at >=', $paidFrom)
            ->where('payments.paid_at <=', $paidTo);
        $this->applyScope($ticketBuilder, $userId, $roleName);
        foreach ($ticketBuilder->groupBy('e_tickets.status')->findAll() as $row) {
            $issued += (int) $row['total'];
            if ($row['status'] === 'Used') {
                $used = (int) $row['total'];
            }
        }

        // --- Per-film revenue for the chart (grouped by movie_id) ---
        $filmBuilder = (new PaymentModel())
            ->select($pre . 'showtimes.movie_id AS movie_id, ' . $pre . 'movies.title AS movie_title, '
                . 'COALESCE(SUM(' . $pre . 'payments.amount), 0) AS revenue, COUNT(' . $pre . 'payments.id) AS transactions', false)
            ->join('bookings', 'bookings.id = payments.booking_id')
            ->join('showtimes', 'showtimes.id = bookings.showtime_id')
            ->join('movies', 'movies.id = showtimes.movie_id', 'left')
            ->where('payments.payment_status', 'Paid')
            ->where('payments.paid_at >=', $paidFrom)
            ->where('payments.paid_at <=', $paidTo);
        $this->applyScope($filmBuilder, $userId, $roleName);
        $perFilm = [];
        foreach ($filmBuilder->groupBy('showtimes.movie_id')->orderBy('revenue', 'DESC')->orderBy('movie_title', 'ASC')
            ->findAll() as $row) {
            $perFilm[] = [
                'movie_id'     => (int) $row['movie_id'],
                'title'        => (string) ($row['movie_title'] ?? ('Film #' . $row['movie_id'])),
                'revenue'      => (int) $row['revenue'],
                'transactions' => (int) $row['transactions'],
            ];
        }

        // --- Occupancy (show-date basis) ---
        $occBuilder = (new ShowtimeModel())
            ->select($pre . 'showtimes.id, ' . $pre . 'showtimes.studio_id, ' . $pre . 'showtimes.capacity_snapshot', false)
            ->where('showtimes.status', 'scheduled')
            ->where('showtimes.deleted_at', null)
            ->where('showtimes.show_date >=', $fromDate)
            ->where('showtimes.show_date <=', $toDate);
        $this->applyScope($occBuilder, $userId, $roleName);
        $occShowtimes = $occBuilder->findAll();

        $occupancyCapacity = 0;
        $occupancySold = 0;
        if ($occShowtimes !== []) {
            $showtimeIds = array_map(static fn ($s) => (int) $s['id'], $occShowtimes);
            $soldRows = $db->table('booking_seats')
                ->select('showtime_id, COUNT(*) AS total', false)
                ->whereIn('showtime_id', $showtimeIds)
                ->where('seat_status', 'Sold')
                ->groupBy('showtime_id')
                ->get()->getResultArray();
            $soldByShowtime = [];
            foreach ($soldRows as $row) {
                $soldByShowtime[(int) $row['showtime_id']] = (int) $row['total'];
            }

            // Fallback capacity for legacy rows whose snapshot is 0
            // (created before the Sprint 5 backfill, or inserted via
            // the raw query builder): the studio's currently active
            // seats, but never less than the seats actually Sold.
            // This mirrors the migration backfill and is an estimate.
            $activeByStudio = [];
            foreach ($occShowtimes as $showtime) {
                $sold = $soldByShowtime[(int) $showtime['id']] ?? 0;
                $occupancySold += $sold;
                $capacity = (int) ($showtime['capacity_snapshot'] ?? 0);
                if ($capacity <= 0) {
                    $studioId = (int) $showtime['studio_id'];
                    if (! isset($activeByStudio[$studioId])) {
                        $activeByStudio[$studioId] = $db->table('studio_seats')
                            ->where('studio_id', $studioId)->where('is_active', 1)
                            ->countAllResults();
                    }
                    $capacity = max($activeByStudio[$studioId], $sold);
                }
                $occupancyCapacity += $capacity;
            }
        }

        return [
            'from' => $fromDate,
            'to' => $toDate,
            'revenue' => $revenue,
            'tickets_sold' => $ticketsSold,
            'tickets_issued' => $issued,
            'tickets_used' => $used,
            'checkin_ratio' => $issued > 0 ? $used / $issued : 0.0,
            'occupancy_sold' => $occupancySold,
            'occupancy_capacity' => $occupancyCapacity,
            'occupancy_ratio' => $occupancyCapacity > 0 ? $occupancySold / $occupancyCapacity : 0.0,
            'per_film' => $perFilm,
            'transactions' => $transactions,
            'recent_transactions' => array_slice($transactions, 0, 10),
        ];
    }

    /** Admin: no filter. Manager: historical showtimes.manager_id. */
    private function applyScope(object $builder, int $userId, string $roleName): void
    {
        if ($roleName === 'cinema_manager') {
            $builder->where('showtimes.manager_id', $userId);
        }
    }

    /**
     * CSV export: UTF-8 BOM, one header row, one row per Paid payment
     * (payment-date basis), a TOTAL row, then KPI/basis notes. Text
     * cells that a spreadsheet would read as a formula are prefixed
     * with a single quote so titles such as "=2+5" stay inert text.
     */
    public function toCsv(array $report, string $scopeLabel): string
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, "\xEF\xBB\xBF");

        $put = static function (array $cells) use ($stream): void {
            $safe = array_map(static function ($cell) {
                if (is_int($cell) || is_float($cell)) {
                    return $cell;
                }
                $text = (string) $cell;
                if ($text !== '' && preg_match('/^[\s]*[=+\-@\t\r]/', $text) === 1) {
                    return "'" . $text;
                }

                return $text;
            }, $cells);
            fputcsv($stream, $safe, ',', '"', '\\');
        };

        $put([
            'paid_at', 'payment_reference', 'booking_code', 'payment_method',
            'movie_id', 'movie_title', 'studio_name', 'show_date', 'start_time',
            'jumlah_kursi_sold', 'kode_kursi', 'amount',
        ]);

        $seatTotal = 0;
        foreach ($report['transactions'] as $tx) {
            $seatTotal += (int) ($tx['seat_count'] ?? 0);
            $put([
                substr((string) $tx['paid_at'] ?? '', 0, 19),
                (string) $tx['payment_reference'],
                (string) $tx['booking_code'],
                (string) $tx['payment_method'],
                (int) $tx['movie_id'],
                (string) $tx['movie_title'],
                (string) $tx['studio_name'],
                (string) $tx['show_date'],
                substr((string) $tx['start_time'], 0, 5),
                (int) ($tx['seat_count'] ?? 0),
                (string) ($tx['seat_codes'] ?? ''),
                (int) $tx['amount'],
            ]);
        }

        $put(['TOTAL', '', '', '', '', '', '', '', '', $seatTotal, '', (int) $report['revenue']]);
        $put([]);
        $put(['Ringkasan', $scopeLabel]);
        $put([
            'Catatan basis tanggal',
            'Pendapatan, kursi terjual, rasio check-in, dan baris transaksi memakai tanggal bayar '
            . '(paid_at, Asia/Jakarta) dalam periode. Okupansi memakai tanggal tayang (show_date) '
            . 'dalam periode yang sama: semua kursi Sold pada jadwal scheduled yang belum dihapus, '
            . 'termasuk yang dibayar sebelum periode, dibagi total capacity_snapshot seluruh jadwal itu.',
        ]);
        $put(['Periode', $report['from'] . ' s.d. ' . $report['to']]);
        $put(['Pendapatan bruto Paid (termasuk biaya)', (int) $report['revenue']]);
        $put(['Kursi Sold (basis pembayaran)', (int) $report['tickets_sold']]);
        $put(['Tiket diterbitkan (Valid+Used)', (int) $report['tickets_issued']]);
        $put(['Tiket Used / check-in', (int) $report['tickets_used']]);
        $put(['Rasio check-in', self::percent($report['checkin_ratio'])]);
        $put(['Okupansi Sold (basis tanggal tayang)', (int) $report['occupancy_sold']]);
        $put(['Okupansi kapasitas (capacity_snapshot)', (int) $report['occupancy_capacity']]);
        $put(['Okupansi', self::percent($report['occupancy_ratio'])]);

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv === false ? '' : $csv;
    }

    /**
     * Paginated PDF 1.4 summary: KPIs, per-film revenue and every
     * transaction row, flowing over as many pages as needed with a
     * running header/footer. Same dataset as the screen and the CSV.
     */
    public function toPdf(array $report, string $scopeLabel): string
    {
        $lines = [];
        $lines[] = 'CineVault - Laporan Penjualan (Sprint 5)';
        $lines[] = 'Periode: ' . $report['from'] . ' s.d. ' . $report['to'] . ' (Asia/Jakarta)';
        $lines[] = 'Lingkup: ' . $scopeLabel;
        $lines[] = 'Basis 1 - Pendapatan, tiket terjual, check-in, transaksi: tanggal bayar (paid_at, Paid saja).';
        $lines[] = 'Basis 2 - Okupansi: tanggal tayang (show_date), kursi Sold pada jadwal scheduled belum dihapus,';
        $lines[] = 'termasuk yang dibayar sebelum periode, dibagi capacity_snapshot semua jadwal dalam periode.';
        $lines[] = '';
        $lines[] = 'RINGKASAN';
        $lines[] = 'Pendapatan bruto Paid (Rp): ' . number_format((int) $report['revenue'], 0, ',', '.');
        $lines[] = 'Kursi Sold (basis pembayaran): ' . (int) $report['tickets_sold'];
        $lines[] = 'Tiket Used / diterbitkan: ' . (int) $report['tickets_used'] . ' / ' . (int) $report['tickets_issued']
            . ' (' . self::percent($report['checkin_ratio']) . ')';
        $lines[] = 'Okupansi (basis tanggal tayang): ' . (int) $report['occupancy_sold'] . ' / '
            . (int) $report['occupancy_capacity'] . ' (' . self::percent($report['occupancy_ratio']) . ')';
        $lines[] = '';
        $lines[] = 'PENDAPATAN PER FILM';
        if ($report['per_film'] === []) {
            $lines[] = '(tidak ada pembayaran Paid dalam periode)';
        }
        foreach ($report['per_film'] as $film) {
            $lines[] = '- [Film #' . $film['movie_id'] . '] ' . $film['title']
                . ': Rp ' . number_format((int) $film['revenue'], 0, ',', '.')
                . ' (' . (int) $film['transactions'] . ' transaksi)';
        }
        $lines[] = '';
        $lines[] = 'TRANSAKSI PAID';
        if ($report['transactions'] === []) {
            $lines[] = '(tidak ada transaksi)';
        }
        foreach ($report['transactions'] as $tx) {
            $lines[] = ($tx['paid_at'] ?? '-') . ' | ' . $tx['payment_reference'] . ' | ' . $tx['booking_code'];
            $lines[] = ($tx['payment_method'] ?? '') . ' | Film #' . $tx['movie_id'] . ' ' . ($tx['movie_title'] ?? '')
                . ' | Studio: ' . ($tx['studio_name'] ?? '-');
            $lines[] = ($tx['show_date'] ?? '') . ' ' . substr((string) ($tx['start_time'] ?? ''), 0, 5)
                . ' | kursi ' . ($tx['seat_count'] ?? 0) . ' (' . ($tx['seat_codes'] ?? '') . ')'
                . ' | Rp ' . number_format((int) $tx['amount'], 0, ',', '.');
            $lines[] = '';
        }

        return $this->buildPaginatedPdf($lines, 'CineVault Laporan Penjualan ' . $report['from'] . ' s.d. ' . $report['to']);
    }

    private static function percent(float $ratio): string
    {
        return number_format($ratio * 100, 2, ',', '.') . '%';
    }

    /** Hand-built PDF 1.4 (same approach as TicketService), multi-page. */
    private function buildPaginatedPdf(array $lines, string $runningHeader): string
    {
        $perPage = 42;
        // Courier at 10 pt uses 6 pt per character. 83 columns fit between 48 pt margins on A4.
        $wrappedLines = [];
        foreach ($lines as $line) {
            $plainText = preg_replace('/[^\x20-\x7E]/u', '?', $line) ?? preg_replace('/[^\x20-\x7E]/', '?', $line);
            array_push($wrappedLines, ...explode("\n", wordwrap($plainText, 83, "\n", true)));
        }
        $pages = array_chunk($wrappedLines, $perPage);
        if ($pages === []) {
            $pages = [['']];
        }
        $totalPages = count($pages);

        // Object map: 1 catalog, 2 pages, 3 font, then page/content pairs.
        $pageObjIds = [];
        $contentObjIds = [];
        $nextId = 4;
        foreach ($pages as $i => $pageLines) {
            $pageObjIds[$i] = $nextId++;
            $contentObjIds[$i] = $nextId++;
        }

        $objects = [];
        $objects[1] = '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj';
        $kids = implode(' ', array_map(static fn ($id) => $id . ' 0 R', $pageObjIds));
        $objects[2] = '2 0 obj << /Type /Pages /Kids [' . $kids . '] /Count ' . $totalPages . ' >> endobj';
        $objects[3] = '3 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >> endobj';

        foreach ($pages as $i => $pageLines) {
            $ops = 'BT /F1 13 Tf 48 806 Td 16 TL (' . self::pdfEscape($runningHeader) . ') Tj T* ';
            $ops .= '/F1 10 Tf ';
            foreach ($pageLines as $line) {
                $ops .= '(' . self::pdfEscape($line) . ') Tj T* ';
            }
            $ops .= 'ET ';
            $footer = 'Halaman ' . ($i + 1) . ' dari ' . $totalPages;
            $ops .= 'BT /F1 9 Tf 48 36 Td (' . self::pdfEscape($footer) . ') Tj ET';

            $objects[$pageObjIds[$i]] = $pageObjIds[$i] . ' 0 obj << /Type /Page /Parent 2 0 R '
                . '/MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> '
                . '/Contents ' . $contentObjIds[$i] . ' 0 R >> endobj';
            $objects[$contentObjIds[$i]] = $contentObjIds[$i] . ' 0 obj << /Length ' . strlen($ops)
                . ' >> stream' . "\n" . $ops . "\n" . 'endstream endobj';
        }

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $object . "\n";
        }
        $size = max(array_keys($objects)) + 1;
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($id = 1; $id < $size; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }
        $pdf .= "trailer << /Size {$size} /Root 1 0 R >>\nstartxref\n" . $xrefPos . "\n%%EOF\n";

        return $pdf;
    }

    private static function pdfEscape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
