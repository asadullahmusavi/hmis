<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\BedBoardService;
use App\Support\{Auth, ValidationException, View};

final class BedBoardController
{
    private BedBoardService $service;

    public function __construct()
    {
        $this->service = new BedBoardService();
    }

    private function positiveId(mixed $value): int
    {
        return is_string($value) && ctype_digit($value) ? max(0, (int)$value) : 0;
    }

    public function index(): void
    {
        $board = $this->service->snapshot();
        $wardFilter = $this->positiveId($_GET['ward'] ?? null);
        $states = ['available','occupied','cleaning','out_of_service','unavailable'];
        $stateFilter = is_string($_GET['state'] ?? null) && in_array($_GET['state'], $states, true)
            ? $_GET['state'] : '';

        $boardView = ($_GET['view'] ?? '') === 'list' ? 'list' : 'map';
        $search = is_string($_GET['q'] ?? null) ? trim(substr($_GET['q'], 0, 120)) : '';

        $admissionId = $this->positiveId($_GET['admission'] ?? null);
        $bedId = $this->positiveId($_GET['bed'] ?? null);
        $selection = null;
        $selectionError = null;

        if ($admissionId > 0 || $bedId > 0) {
            Auth::require('admissions.write');
            Auth::require('admissions.view');
            Auth::require('patients.view');

            try {
                $selection = $this->service->selection($board, $admissionId, $bedId);
                // A drag can originate on an older page. Reject a changed source
                // rather than presenting a different patient/bed as the move.
                if (isset($_GET['source']) || isset($_GET['version'])) {
                    if ($this->positiveId($_GET['source'] ?? null) !== $selection['source']['id']
                        || $this->positiveId($_GET['version'] ?? null) !== (int)$selection['source']['admission_version']) {
                        throw new ValidationException(['The source admission changed. Select the patient again.']);
                    }
                }
            } catch (ValidationException $error) {
                $selection = null;
                $selectionError = implode(' ', $error->errors);
            }
        }

        View::render('bed-board', compact('board','wardFilter','stateFilter','boardView','search','selection','selectionError') + [
            'title'=>'Bed board', 'active'=>'bed-board',
        ]);
    }

    public function transfer(): void
    {
        // Check permissions outside the recoverable business-error handler.
        Auth::require('beds.view');
        Auth::require('admissions.view');
        Auth::require('patients.view');
        Auth::require('admissions.write');

        try {
            $this->service->transfer($_POST);
            $_SESSION['flash'] = 'Bed transfer recorded. The previous bed now requires cleaning.';
        } catch (ValidationException $error) {
            $_SESSION['errors'] = $error->errors;
        }
        // Reload authoritative state; never report a move optimistically.
        redirect('/bed-board');
    }
}
