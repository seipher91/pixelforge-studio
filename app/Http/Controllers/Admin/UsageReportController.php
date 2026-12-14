<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UsageReportRequest;
use App\Services\Billing\UsageReport;
use Inertia\Inertia;
use Inertia\Response;

class UsageReportController extends Controller
{
    public function __invoke(UsageReportRequest $request, UsageReport $report): Response
    {
        $startDate = $request->startDate();
        $endDate = $request->endDate();

        return Inertia::render('admin/Report', [
            'startDate' => $startDate->toDateString(),
            'endDate' => $endDate->toDateString(),
            'maxDays' => UsageReportRequest::MAX_DAYS,
            ...$report->build($startDate, $endDate),
        ]);
    }
}
