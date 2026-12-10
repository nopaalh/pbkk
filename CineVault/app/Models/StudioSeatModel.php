<?php

namespace App\Models;

use CodeIgniter\Model;

class StudioSeatModel extends Model
{
    protected $table            = 'studio_seats';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['studio_id', 'seat_code', 'row_label', 'col_number', 'seat_tier', 'price_modifier', 'is_active'];
    protected $useTimestamps    = true;
    protected $skipValidation   = true;

    /**
     * Tier for a 1-based row number in a layout with $rowsCount rows:
     * last row VIP (+25000) when there are at least 2 rows, the row
     * before it Sweetbox (+15000) when there are at least 3 rows,
     * everything else Regular (+0).
     *
     * @return array{0: string, 1: int} [seat_tier, price_modifier]
     */
    public static function tierForRow(int $row, int $rowsCount): array
    {
        if ($rowsCount >= 2 && $row === $rowsCount) {
            return ['VIP Sweetbox', 25000];
        }
        if ($rowsCount >= 3 && $row === $rowsCount - 1) {
            return ['Sweetbox', 15000];
        }

        return ['Regular', 0];
    }

    public static function seatCode(int $row, int $col): string
    {
        // Rows are labelled A, B, C, ... (controllers cap rows at 26).
        return chr(64 + $row) . $col;
    }

    /**
     * Make the seat rows of a studio match a rows x cols layout.
     * Existing seat codes keep their row id: codes inside the new layout
     * are (re)activated with the tier recomputed for the new layout,
     * codes outside it are deactivated (never deleted), and missing
     * codes are inserted. Caller owns the transaction.
     */
    public function syncLayout(int $studioId, int $rowsCount, int $colsCount): void
    {
        $existing = [];
        foreach ($this->where('studio_id', $studioId)->findAll() as $seat) {
            $existing[(string) $seat['seat_code']] = $seat;
        }

        $inLayout = [];
        for ($row = 1; $row <= $rowsCount; $row++) {
            [$tier, $modifier] = self::tierForRow($row, $rowsCount);
            $label             = chr(64 + $row);
            for ($col = 1; $col <= $colsCount; $col++) {
                $code              = self::seatCode($row, $col);
                $inLayout[$code]   = true;
                $data              = [
                    'row_label'      => $label,
                    'col_number'     => $col,
                    'seat_tier'      => $tier,
                    'price_modifier' => $modifier,
                    'is_active'      => 1,
                ];
                if (isset($existing[$code])) {
                    $this->update((int) $existing[$code]['id'], $data);
                } else {
                    $this->insert(['studio_id' => $studioId, 'seat_code' => $code] + $data);
                }
            }
        }

        foreach ($existing as $code => $seat) {
            if (! isset($inLayout[$code]) && (int) $seat['is_active'] === 1) {
                $this->update((int) $seat['id'], ['is_active' => 0]);
            }
        }
    }

    /** All seats of a studio (active and inactive) in layout order. */
    public function seatsForStudio(int $studioId): array
    {
        return $this->where('studio_id', $studioId)
            ->orderBy('row_label', 'ASC')
            ->orderBy('col_number', 'ASC')
            ->findAll();
    }
}
