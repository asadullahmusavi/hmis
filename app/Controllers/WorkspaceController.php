<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\WorkspaceService;
use App\Support\{Auth, View};

final class WorkspaceController
{
    public function index(): void
    {
        Auth::require('dashboard.view');
        $service = new WorkspaceService();
        $groups = $service->directory();
        $role = $service->role();
        View::render('workspace', compact('groups','role') + [
            'title'=>'Module directory',
            'active'=>'workspace',
        ]);
    }
}
