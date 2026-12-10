<?php

namespace App\Controllers;

use App\Models\ETicketModel;
use App\Services\TicketService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Sprint 4 customer e-tickets (FR-06): list, detail with QR (ECC M),
 * and PDF 1.4 download. Every action is owner-scoped server-side;
 * someone else's code answers 404 exactly like an unknown code.
 */
class TicketController extends BaseController
{
    public function index(): string
    {
        return view('tickets/index', [
            'title'   => 'E-Tiket Saya',
            'tickets' => (new ETicketModel())->forUser((int) session('user_id')),
        ]);
    }

    public function show(string $code): string
    {
        $ticket = $this->ownedTicketOr404($code);

        return view('tickets/show', [
            'title'  => 'E-Tiket ' . $ticket['ticket_code'],
            'ticket' => $ticket,
            'qrSvg'  => (new TicketService())->qrSvg((string) $ticket['qr_token']),
        ]);
    }

    public function pdf(string $code)
    {
        $ticket = $this->ownedTicketOr404($code);
        $pdf    = (new TicketService())->ticketPdf($ticket);

        return $this->response
            ->setContentType('application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $ticket['ticket_code'] . '.pdf"')
            ->setBody($pdf);
    }

    private function ownedTicketOr404(string $code): array
    {
        $ticket = (new ETicketModel())->findOwnedByCode($code, (int) session('user_id'));
        if ($ticket === null) {
            throw PageNotFoundException::forPageNotFound('E-tiket tidak ditemukan.');
        }

        return $ticket;
    }
}
