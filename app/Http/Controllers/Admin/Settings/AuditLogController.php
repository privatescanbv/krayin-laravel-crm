<?php

namespace App\Http\Controllers\Admin\Settings;

use App\DataGrids\Settings\AuditLogDataGrid;
use App\Services\Anamnesis\GvlAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;

/**
 * Logboek of the whole system. It holds restricted audit records (insurance, lost reasons, form deadlines), so it is
 * only for global admins. Reading it is only recorded during an impersonation session, with both actor ids
 * (GvlAuditLogger decides); outside such a session it is deliberately not recorded.
 */
class AuditLogController extends Controller
{
    public function index(GvlAuditLogger $auditLogger): View|JsonResponse
    {
        abort_unless((bool) auth()->guard('user')->user()?->isGlobalAdmin(), 403);

        if (request()->ajax()) {
            // The rows (including the deadline history) are sent here, not with the page itself.
            $auditLogger->deadlineHistoryViewed(GvlAuditLogger::SUBJECT_AUDIT_LOG);

            return datagrid(AuditLogDataGrid::class)->process();
        }

        return view('admin::settings.audit-log.index');
    }
}
