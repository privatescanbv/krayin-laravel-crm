<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Models\InsuranceAuditLog;
use App\Services\Insurance\InsuranceAuditLogger;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\User\Models\User;

/**
 * The audit log of insurance data is only for the existing audit role (global admins); viewing it is logged too.
 */
class InsuranceAuditLogController extends Controller
{
    public function index(InsuranceAuditLogger $auditLogger): View
    {
        abort_unless((bool) auth()->guard('user')->user()?->isGlobalAdmin(), 403);

        $auditLogger->record(InsuranceAuditLogger::ACTION_AUDIT_VIEWED, InsuranceAuditLogger::SUBJECT_AUDIT_LOG, null);

        $entries = InsuranceAuditLog::orderByDesc('sequence')->paginate(50);

        return view('adminc.health_insurers.audit', [
            'entries' => $entries,
            'actors'  => User::findMany($entries->getCollection()->pluck('actor_id')->filter()->unique())->keyBy('id'),
        ]);
    }
}
