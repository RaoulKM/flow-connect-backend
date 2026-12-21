<?php

namespace App\Http\Controllers\HR;

use App\Services\Company\BillingService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ImportController
{
    private const COLUMNS = ['name', 'email', 'phone', 'category', 'site_id'];

    private const MAX_ROWS = 500;

    public function template()
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([self::COLUMNS]);
        $path = tempnam(sys_get_temp_dir(), 'flow-');
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        return response()->download($path, 'flow-employees-template.xlsx')->deleteFileAfterSend(true);
    }

    /** Tout ou rien : une ligne invalide annule l'import entier. */
    public function employees(Request $r, EmployeeController $employees, BillingService $billing)
    {
        $billing->entitled(Store::org($r), 'imports');
        $r->validate(['file' => 'required|file|mimes:csv,txt,xlsx|max:2048']);
        $rows = $this->rows($r->file('file'));
        $ids = DB::transaction(function () use ($rows, $r, $employees) {
            $ids = [];
            foreach ($rows as $row) {
                if (array_filter($row)) {
                    $ids[] = $employees->createMember($r, $this->member($row))['id'];
                }
            }

            return $ids;
        });

        return Api::ok(['count' => count($ids), 'ids' => $ids], 'created', 201);
    }

    private function rows(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $type = ['csv' => 'Csv', 'xlsx' => 'Xlsx'][$extension] ?? Api::fail('invalid_file');
        try {
            $reader = IOFactory::createReader($type);
            $reader->setReadDataOnly(true);
            $rows = $reader->load($file->getRealPath())->getActiveSheet()->toArray(null, false, false, false);
        } catch (\Throwable) {
            Api::fail('invalid_file');
        }
        if (count($rows) < 2 || count($rows) > self::MAX_ROWS + 1) {
            Api::fail('invalid_file');
        }
        $header = array_slice(array_shift($rows), 0, count(self::COLUMNS));
        if (array_map(fn ($x) => trim((string) $x), $header) !== self::COLUMNS) {
            Api::fail('invalid_file');
        }

        return $rows;
    }

    private function member(array $row): array
    {
        [$name, $email, $phone, $category, $site] = array_pad($row, count(self::COLUMNS), null);

        return validator([
            'name' => $name,
            'email' => $email ?: null,
            'phone' => $phone ? (string) $phone : null,
            'category' => $category,
            'site_ids' => [$site],
        ], [
            'name' => 'required|string|max:150',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:30',
            'category' => 'required|in:STAFF,INTERN',
            'site_ids.*' => 'required|uuid',
        ])->validate();
    }
}
