<?php

namespace App\Http\Controllers\HR;

use App\Services\Company\BillingService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;

class ExportJobController
{
    public function create(Request $r, BillingService $billing)
    {
        $billing->entitled(Store::org($r), 'exports');
        $v = $r->validate([
            'format' => 'required|in:csv,xlsx,pdf',
            'from' => 'sometimes|date_format:Y-m-d',
            'to' => 'sometimes|date_format:Y-m-d',
            'account_id' => 'sometimes|uuid',
            'site_id' => 'sometimes|uuid',
        ]);
        $id = Store::add('export_jobs', [
            'org_id' => Store::org($r),
            'account_id' => Store::actor($r)->id,
            'format' => $v['format'],
            'filters' => json_encode($v),
            'status' => 'PENDING',
        ]);

        return Api::ok(['id' => $id, 'status' => 'PENDING'], 'created', 202);
    }

    public function show(Request $r, string $id)
    {
        $j = Store::get($r, 'export_jobs', $id);
        if ($j->account_id !== Store::actor($r)->id) {
            Api::fail('not_found', 404);
        }

        return Api::ok([
            'id' => $j->id,
            'status' => $j->status,
            'export_id' => $j->export_id,
            'download_url' => $j->export_id ? url('api/v1/company/exports/'.$j->export_id) : null,
        ]);
    }
}
