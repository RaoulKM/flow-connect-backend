<?php

namespace App\Services\HR;

use App\Services\Company\BillingService;
use App\Support\Api;
use App\Support\Store;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class AttendanceExportService
{
    private const MAX_ROWS = 10000;

    public function __construct(private BillingService $billing) {}

    /** Journées de présence filtrées, communes au rapport affiché et au fichier exporté. */
    public function query(Request $r): Builder
    {
        $v = $r->validate([
            'from' => 'sometimes|date_format:Y-m-d',
            'to' => 'sometimes|date_format:Y-m-d',
            'account_id' => 'sometimes|uuid',
            'site_id' => 'sometimes|uuid',
        ]);
        $q = Store::scoped($r, 'attendance_days');
        foreach (['account_id', 'site_id'] as $key) {
            if (isset($v[$key])) {
                $q->where($key, $v[$key]);
            }
        }
        if (isset($v['from'])) {
            $q->where('work_date', '>=', $v['from']);
        }
        if (isset($v['to'])) {
            $q->where('work_date', '<=', $v['to']);
        }

        return $q;
    }

    /** Écrit le fichier demandé et renvoie l'identifiant de l'export. */
    public function create(Request $r): string
    {
        $org = Store::org($r);
        $this->billing->entitled($org, 'exports');
        $format = $r->validate(['format' => 'required|in:csv,xlsx,pdf'])['format'];
        $rows = $this->query($r)->orderBy('work_date')->limit(self::MAX_ROWS + 1)->get();
        if ($rows->count() > self::MAX_ROWS) {
            Api::fail('limit', 422);
        }

        $path = "exports/$org/".Store::secret().'.'.$format;
        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname($path));
        $table = $this->table($r, $rows);
        match ($format) {
            'csv' => $this->writeCsv($disk->path($path), $table),
            'xlsx' => $this->writeXlsx($disk->path($path), $table),
            'pdf' => $disk->put($path, $this->pdf($table)),
        };

        $id = Store::add('exports', [
            'org_id' => $org,
            'account_id' => Store::actor($r)->id,
            'format' => $format,
            'path' => $path,
            'expires_at' => now()->addDay(),
        ]);
        Store::event($org, 'report_exported');

        return $id;
    }

    /** Lignes lisibles : noms, heures locales de l'entreprise et statuts traduits. */
    private function table(Request $r, Collection $rows): array
    {
        $people = Store::scoped($r, 'accounts')->get(['id', 'name', 'employee_no'])->keyBy('id');
        $sites = Store::scoped($r, 'sites')->pluck('name', 'id');
        $zone = DB::table('organizations')->where('id', Store::org($r))->value('timezone');
        $local = fn ($v) => $v ? CarbonImmutable::parse($v, 'UTC')->setTimezone($zone)->format('Y-m-d H:i') : '';

        $table = [array_values(__('messages.export_columns'))];
        foreach ($rows as $row) {
            $person = $people->get($row->account_id);
            $table[] = array_map($this->safe(...), [
                substr($row->work_date, 0, 10),
                $person?->employee_no,
                $person?->name,
                $sites[$row->site_id] ?? '',
                $local($row->first_in),
                $local($row->last_out),
                $row->late_minutes,
                $row->net_minutes,
                __('messages.day_status')[$row->status] ?? $row->status,
            ]);
        }

        return $table;
    }

    /** Neutralise les cellules qu'un tableur exécuterait comme une formule. */
    private function safe($value): string
    {
        $s = (string) $value;

        return preg_match('/^[=+@\-\t\r]/', $s) ? "'".$s : $s;
    }

    private function writeCsv(string $file, array $table): void
    {
        $handle = fopen($file, 'wb');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($table as $line) {
            fputcsv($handle, $line, ',', '"', '');
        }
        fclose($handle);
    }

    private function writeXlsx(string $file, array $table): void
    {
        $book = new Spreadsheet;
        foreach ($table as $ri => $line) {
            foreach ($line as $ci => $cell) {
                $book->getActiveSheet()->setCellValueExplicit([$ci + 1, $ri + 1], $cell, DataType::TYPE_STRING);
            }
        }
        IOFactory::createWriter($book, 'Xlsx')->save($file);
    }

    private function pdf(array $table): string
    {
        $html = '<style>body{font-family:DejaVu Sans;font-size:10px}</style><h1>Flow Connect</h1><table border="1" cellspacing="0" cellpadding="4">';
        foreach ($table as $line) {
            $cells = array_map(fn ($cell) => '<td>'.htmlspecialchars($cell, ENT_QUOTES, 'UTF-8').'</td>', $line);
            $html .= '<tr>'.implode('', $cells).'</tr>';
        }
        $pdf = new Dompdf;
        $pdf->loadHtml($html.'</table>');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return $pdf->output();
    }
}
