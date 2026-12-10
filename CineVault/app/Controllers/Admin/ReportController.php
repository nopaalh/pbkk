<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\ReportService;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

/**
 * Sprint 5 (FR-08): /admin/reports and its CSV/PDF exports.
 * Role enforcement comes from the route filter (admin,
 * cinema_manager); the data scope always comes from the session
 * actor inside ReportService, never from request parameters.
 */
class ReportController extends BaseController
{
    use ActorTrait;

    public function index()
    {
        try {
            $report = (new ReportService())->report(
                $this->actorId(),
                $this->actorRole(),
                $this->request->getGet('from'),
                $this->request->getGet('to')
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->route('admin_reports')->with('error', $e->getMessage());
        }

        return view('admin/reports/index', [
            'title' => 'Laporan Penjualan',
            'report' => $report,
            'isAdmin' => $this->isAdminActor(),
        ]);
    }

    public function exportCsv()
    {
        return $this->export('csv');
    }

    public function exportPdf()
    {
        return $this->export('pdf');
    }

    private function export(string $format): ResponseInterface
    {
        $service = new ReportService();
        try {
            $report = $service->report(
                $this->actorId(),
                $this->actorRole(),
                $this->request->getGet('from'),
                $this->request->getGet('to')
            );
        } catch (InvalidArgumentException $e) {
            // An invalid/reversed range must never produce a file
            // that looks like an (empty) report.
            return $this->response
                ->setStatusCode(400)
                ->setContentType('text/plain', 'UTF-8')
                ->setBody($e->getMessage());
        }

        $scopeLabel = $this->isAdminActor() ? 'Semua studio (admin)' : 'Studio saya (cinema_manager)';
        $base = 'laporan-cinevault-' . $report['from'] . '-' . $report['to'];

        if ($format === 'csv') {
            return $this->response
                ->setContentType('text/csv', 'UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $base . '.csv"')
                ->setBody($service->toCsv($report, $scopeLabel));
        }

        return $this->response
            ->setContentType('application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $base . '.pdf"')
            ->setBody($service->toPdf($report, $scopeLabel));
    }
}
