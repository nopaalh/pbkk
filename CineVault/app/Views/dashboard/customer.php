<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="cv-dash-header">
    <div>
        <h1>Dashboard Pelanggan</h1>
        <p class="cv-muted" style="margin:2px 0 0;font-size:14px">Halo, <?= esc((string) session('user_name')) ?>. Kelola reservasi dan pembayaran tiket bioskop Anda.</p>
    </div>
    <div class="cv-dash-controls">
        <a class="cv-btn secondary small" href="<?= route_to('customer_tickets') ?>">E-Tiket Saya</a>
        <a class="cv-btn small" href="<?= route_to('movies') ?>">Pesan Tiket Baru</a>
    </div>
</div>

<div class="cv-table-card">
    <h2>Reservasi Saya</h2>
    <?php if (($bookings ?? []) === []): ?>
        <p class="cv-muted" style="margin:0">Belum ada reservasi. Cari film di <a href="<?= route_to('movies') ?>">katalog</a>, lalu pilih kursi pada jadwal tayangnya.</p>
    <?php else: ?>
        <div class="cv-table-wrap">
            <table class="cv-table">
                <thead>
                    <tr>
                        <th>Kode Booking</th><th>Film</th><th>Tayangan</th><th>Kursi</th>
                        <th>Total</th><th>Status</th><th>Pembayaran</th><th>Tenggat Bayar</th><th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($bookings as $booking): ?>
                    <?php
                    $seatCodes = implode(', ', array_map(static fn ($s) => (string) $s['seat_code'], $booking['seats'] ?? []));
                    $bStatus   = (string) ($booking['status'] ?? '');
                    $bBadge    = $bStatus === 'Paid' ? 'is-paid' : ($bStatus === 'Pending' ? '' : 'is-muted');
                    ?>
                    <tr>
                        <td class="cv-mono"><strong><?= esc($booking['booking_code']) ?></strong></td>
                        <td><strong><?= esc($booking['movie_title'] ?? '-') ?></strong></td>
                        <td>
                            <span class="cv-mono"><?= esc($booking['show_date'] ?? '') ?> <?= esc(substr((string) ($booking['start_time'] ?? ''), 0, 5)) ?></span>
                            <br><span class="cv-muted" style="font-size:12px"><?= esc($booking['studio_name'] ?? '') ?> · <?= esc($booking['branch_name'] ?? '') ?></span>
                        </td>
                        <td class="cv-mono"><?= esc($seatCodes !== '' ? $seatCodes : '-') ?></td>
                        <td><strong>Rp<?= number_format((int) ($booking['total_amount'] ?? 0), 0, ',', '.') ?></strong></td>
                        <td><span class="cv-badge <?= $bBadge ?>"><?= esc($bStatus) ?></span></td>
                        <td>
                            <?php $payment = $booking['payment'] ?? null; ?>
                            <?php if ($payment !== null): ?>
                                <strong class="cv-mono" style="font-size:12px"><?= esc($payment['payment_reference']) ?></strong><br>
                                <span class="cv-muted" style="font-size:12px"><?= esc($payment['payment_method']) ?> · <?= esc($payment['payment_status']) ?></span>
                            <?php else: ?>
                                <span class="cv-muted">belum ada</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($bStatus === 'Pending' && ! empty($booking['expired_at'])): ?>
                                <span class="cv-deadline cv-mono" style="font-size:12px" data-expires-at="<?= esc((string) $booking['expired_at']) ?>">
                                    <?= esc((string) $booking['expired_at']) ?>
                                </span>
                                <br><span class="cv-muted cv-countdown" style="font-size:12px" data-expires-at="<?= esc((string) $booking['expired_at']) ?>"></span>
                            <?php elseif (! empty($booking['expired_at'])): ?>
                                <span class="cv-mono" style="font-size:12px"><?= esc((string) $booking['expired_at']) ?></span>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($bStatus === 'Pending'): ?>
                                <div style="display:flex;flex-direction:column;gap:6px;min-width:170px">
                                    <?php $payment = $booking['payment'] ?? null; ?>
                                    <?php if ($payment !== null && $payment['payment_status'] === 'Pending'): ?>
                                        <form method="post" action="<?= route_to('customer_payments.simulate', $payment['id']) ?>">
                                            <?= csrf_field() ?>
                                            <button class="cv-btn small full" type="submit">Simulasi Bayar (Sandbox)</button>
                                        </form>
                                        <span class="cv-muted" style="font-size:11.5px">Ref: <code><?= esc($payment['payment_reference']) ?></code></span>
                                    <?php else: ?>
                                        <form method="post" action="<?= route_to('customer_payments.store', $booking['id']) ?>" style="display:flex;flex-direction:column;gap:6px">
                                            <?= csrf_field() ?>
                                            <label class="cv-sr-only" for="method-<?= esc((string) $booking['id']) ?>">Metode (simulasi)</label>
                                            <select class="cv-input" style="padding:6px 10px;font-size:12.5px" id="method-<?= esc((string) $booking['id']) ?>" name="payment_method" required>
                                                <?php foreach (($methods ?? []) as $method): ?>
                                                    <option value="<?= esc($method) ?>"><?= esc($method) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="cv-btn small full" type="submit">Buat Pembayaran</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" action="<?= route_to('customer_bookings.cancel', $booking['id']) ?>">
                                        <?= csrf_field() ?>
                                        <button class="cv-btn secondary small full" type="submit">Batalkan</button>
                                    </form>
                                </div>
                            <?php elseif ($bStatus === 'Paid'): ?>
                                <a class="cv-btn small" href="<?= route_to('customer_tickets') ?>">Lihat E-Tiket</a>
                            <?php else: ?>
                                <span class="cv-muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="cv-muted" style="font-size:12.5px;margin:14px 0 0">Booking Pending ditahan 15 menit sejak dibuat. Setelah tenggat, status berubah menjadi Expired dan kursinya bebas dipesan orang lain.</p>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
