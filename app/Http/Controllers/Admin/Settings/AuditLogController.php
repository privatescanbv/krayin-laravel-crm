<?php

namespace App\Http\Controllers\Admin\Settings;

use App\DataGrids\Settings\AuditLogDataGrid;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;

/**
 * Logboek of the whole system. It holds restricted audit records (insurance, lost reasons), so it is only for
 * global admins. Opening it is deliberately not recorded.
 */
class AuditLogController extends Controller
{
    public function index(): View|JsonResponse
    {
        abort_unless((bool) auth()->guard('user')->user()?->isGlobalAdmin(), 403);

        if (request()->ajax()) {
            return datagrid(AuditLogDataGrid::class)->process();
        }

        return view('admin::settings.audit-log.index');
    }
}
