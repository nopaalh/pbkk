/* CineVault interactive helpers:
 * - Live seat-price preview & selected seat chips (server always recomputes)
 * - Pending booking 15-minute countdown
 * - "/" keyboard shortcut for sidebar movie search */
(function () {
    'use strict';

    function rupiah(value) {
        return 'Rp' + Math.round(value).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    // Keyboard "/" focuses the sidebar search bar (Oyenza-style)
    document.addEventListener('keydown', function (event) {
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }
        var tag = (event.target && event.target.tagName) ? event.target.tagName.toLowerCase() : '';
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || (event.target && event.target.isContentEditable)) {
            return;
        }
        var searchInput = document.querySelector('.cv-side-search input');
        if (searchInput) {
            event.preventDefault();
            searchInput.focus();
            searchInput.select();
        }
    });

    var seatmap = document.getElementById('cv-seatmap');
    if (seatmap) {
        var maxSeats = parseInt(seatmap.getAttribute('data-max-seats') || '6', 10);
        var feePerSeat = parseInt(seatmap.getAttribute('data-fee-per-seat') || '4000', 10);
        var codesEl = document.getElementById('cv-selected-codes');
        var countEl = document.getElementById('cv-seat-count-label');
        var subtotalEl = document.getElementById('cv-subtotal');
        var feeEl = document.getElementById('cv-fee');
        var totalEl = document.getElementById('cv-total');
        var warningEl = document.getElementById('cv-price-warning');
        var submitEl = document.getElementById('cv-reserve-submit');

        function refresh() {
            var checked = seatmap.querySelectorAll('input[type="checkbox"]:checked');
            var selected = [];
            var subtotal = 0;

            checked.forEach(function (box) {
                selected.push({
                    code: box.getAttribute('data-seat-code') || '',
                    tier: box.getAttribute('data-seat-tier') || ''
                });
                subtotal += parseInt(box.getAttribute('data-unit-price') || '0', 10) || 0;
                var label = box.closest('.cv-seat-choice');
                if (label) { label.classList.add('is-selected'); }
            });

            seatmap.querySelectorAll('.cv-seat-choice.is-selected').forEach(function (label) {
                var box = label.querySelector('input[type="checkbox"]');
                if (box && !box.checked) { label.classList.remove('is-selected'); }
            });

            var fee = feePerSeat * checked.length;
            if (codesEl) {
                if (selected.length === 0) {
                    codesEl.textContent = 'belum ada';
                } else {
                    codesEl.innerHTML = '';
                    selected.forEach(function (item) {
                        var chip = document.createElement('span');
                        chip.className = 'cv-seat-chip';
                        chip.textContent = item.tier ? (item.code + ' · ' + item.tier) : item.code;
                        codesEl.appendChild(chip);
                    });
                }
            }
            if (countEl) {
                countEl.textContent = checked.length > 0 ? (checked.length + '× Kursi') : 'Subtotal kursi';
            }
            if (subtotalEl) { subtotalEl.textContent = rupiah(subtotal); }
            if (feeEl) { feeEl.textContent = rupiah(fee); }
            if (totalEl) { totalEl.textContent = rupiah(subtotal + fee); }

            var warning = '';
            if (checked.length === 0) {
                warning = 'Pilih minimal satu kursi untuk reservasi.';
            } else if (checked.length > maxSeats) {
                warning = 'Maksimal ' + maxSeats + ' kursi per pesanan.';
            }
            if (warningEl) { warningEl.textContent = warning; }
            if (submitEl) { submitEl.disabled = warning !== ''; }
        }

        seatmap.addEventListener('change', function (event) {
            if (event.target && event.target.type === 'checkbox') {
                refresh();
            }
        });
        refresh();
    }

    // Countdowns for Pending booking deadlines ("Sisa waktu: 12m 30d").
    var countdowns = document.querySelectorAll('.cv-countdown[data-expires-at]');
    if (countdowns.length) {
        function tick() {
            var now = new Date();
            countdowns.forEach(function (el) {
                var expiry = new Date(el.getAttribute('data-expires-at').replace(' ', 'T'));
                if (isNaN(expiry.getTime())) { return; }
                var seconds = Math.floor((expiry - now) / 1000);
                if (seconds <= 0) {
                    el.textContent = 'Tenggat sudah lewat, kursi dilepas saat halaman dimuat ulang.';
                    return;
                }
                var minutes = Math.floor(seconds / 60);
                var rest = seconds % 60;
                el.textContent = 'Sisa waktu: ' + minutes + 'm ' + rest + 'd';
            });
        }
        tick();
        setInterval(tick, 1000);
    }
})();
