<?php

namespace App\Controllers;

use App\Models\ActivityLogModel;
use App\Models\StudioModel;
use App\Models\StudioUsherModel;
use App\Services\CheckInService;

/**
 * Sprint 4 usher check-in (FR-07). Route is role:usher only (Sprint 1
 * contract); inside, CheckInService additionally requires the usher to
 * be assigned to the ticket's studio before any status is revealed.
 * Camera scanning (locally stored html5-qrcode) is progressive
 * enhancement over the always-available manual code/token form.
 */
class CheckInController extends BaseController
{
    protected $helpers = ['form'];

    public function index(): string
    {
        $usherId  = (int) session('user_id');
        $studioIds = (new StudioUsherModel())->studioIdsForUsher($usherId);
        $studios   = [];
        foreach ($studioIds as $studioId) {
            $studio = (new StudioModel())->find($studioId);
            if ($studio !== null) {
                $studios[] = $studio;
            }
        }

        return view('usher/checkin', [
            'title'   => 'Check-In Studio',
            'studios' => $studios,
        ]);
    }

    public function scan()
    {
        $code = trim((string) ($this->request->getPost('code')
            ?: $this->request->getPost('ticket_code')
            ?: $this->request->getPost('qr_token')));

        $result = (new CheckInService())->scan((int) session('user_id'), $code);
        if (! $result['ok']) {
            $message = $result['error'];
            if (in_array($result['code'], [CheckInService::CODE_ALREADY_USED, CheckInService::CODE_FORBIDDEN_STUDIO], true)) {
                $message .= ' (' . $result['code'] . ')';
            }

            return redirect()->back()->withInput()->with('error', $message);
        }

        (new ActivityLogModel())->record(
            (int) session('user_id'),
            'ticket_checked_in',
            'Checked in ticket ' . ($result['ticket']['ticket_code'] ?? ''),
            $this->request->getIPAddress()
        );

        return redirect()->back()->with(
            'success',
            'Check-in berhasil untuk tiket ' . ($result['ticket']['ticket_code'] ?? '')
            . ' kursi ' . ($result['ticket']['seat_code'] ?? '') . '.'
        );
    }
}
