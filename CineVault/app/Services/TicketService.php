<?php

namespace App\Services;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Sprint 4 (FR-06): QR rendering and the hand-built PDF 1.4 ticket.
 * QR content is the ticket's qr_token (what the usher scans); the
 * ticket_code is also printable/typeable for manual entry.
 */
class TicketService
{
    /** Inline SVG markup for a token, ECC level M per PRD. */
    public function qrSvg(string $token): string
    {
        $options = new QROptions([
            'eccLevel'       => QRCode::ECC_M,
            'outputType'     => QRCode::OUTPUT_MARKUP_SVG,
            'imageBase64'    => false,
            'svgAddXmlHeader' => false,
        ]);

        return (new QRCode($options))->render($token);
    }

    /**
     * Minimal valid PDF 1.4 (single page, Helvetica core font, no
     * library) containing every identity field a human needs to read
     * or type at the door.
     */
    public function ticketPdf(array $ticket): string
    {
        $lines = [
            'CineVault E-Ticket',
            'Film: ' . ($ticket['movie_title'] ?? '-'),
            'Jadwal: ' . ($ticket['show_date'] ?? '-') . ' ' . substr((string) ($ticket['start_time'] ?? ''), 0, 5),
            'Studio: ' . ($ticket['studio_name'] ?? '-') . ' - ' . ($ticket['branch_name'] ?? ''),
            'Kursi: ' . ($ticket['seat_code'] ?? '-'),
            'Kode Tiket: ' . ($ticket['ticket_code'] ?? '-'),
            'Kode QR (token): ' . ($ticket['qr_token'] ?? '-'),
            'Atas Nama: ' . ($ticket['attendee_name'] ?? '-'),
            'Email: ' . ($ticket['attendee_email'] ?? '-'),
            'Status: ' . ($ticket['status'] ?? '-'),
            'Booking: ' . ($ticket['booking_code'] ?? '-'),
        ];

        $textOps = 'BT /F1 13 Tf 56 760 Td 18 TL ';
        foreach ($lines as $i => $line) {
            if ($i === 0) {
                $textOps .= '/F1 20 Tf (' . self::pdfEscape($line) . ') Tj T* /F1 13 Tf ';
            } else {
                $textOps .= '(' . self::pdfEscape($line) . ') Tj T* ';
            }
        }
        $textOps .= 'ET';

        $objects = [
            '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj',
            '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj',
            '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] '
                . '/Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >> endobj',
            '4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >> endobj',
            '5 0 obj << /Length ' . strlen($textOps) . ' >> stream' . "\n" . $textOps . "\n" . 'endstream endobj',
        ];

        $pdf    = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $object) {
            $offsets[] = strlen($pdf);
            $pdf .= $object . "\n";
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer << /Size 6 /Root 1 0 R >>\nstartxref\n" . $xrefPos . "\n%%EOF\n";

        return $pdf;
    }

    private static function pdfEscape(string $text): string
    {
        // Core fonts use WinAnsi; keep ticket text ASCII-safe and escape
        // the three PDF string delimiters.
        $ascii = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
    }
}
