<?php

namespace App\Http\Controllers\HR;

use App\Services\HR\AttendanceExportService;
use App\Support\Api;
use App\Support\Store;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReportController
{
    public function __construct(private AttendanceExportService $exports) {}

    public function index(Request $r)
    {
        return Api::ok(Store::page($this->exports->query($r)));
    }

    public function events(Request $r)
    {
        return Api::ok(Store::page(Store::scoped($r, 'attendance_events')));
    }

    public function export(Request $r)
    {
        $id = $this->exports->create($r);

        return Api::ok(['id' => $id, 'download_url' => url('api/v1/company/exports/'.$id)], 'created', 201);
    }

    public function download(Request $r, string $id)
    {
        $export = Store::get($r, 'exports', $id);
        if ($export->account_id !== Store::actor($r)->id || CarbonImmutable::parse($export->expires_at)->isPast()) {
            Api::fail('not_found', 404);
        }

        return Storage::disk('local')->download($export->path, 'flow-attendance.'.$export->format);
    }
}
