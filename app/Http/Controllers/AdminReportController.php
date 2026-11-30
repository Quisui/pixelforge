<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportRangeRequest;
use App\Pixelforge\OutcomeUnknown;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeRejected;
use App\Reports\AdminReport;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminReportController extends Controller
{
    public function index(ReportRangeRequest $request, AdminReport $report, PixelforgeClient $client): Response
    {
        $data = $report->build($request->start(), $request->end(), $this->usage($request, $client));

        return Inertia::render('admin/Report', [
            'range' => ['start' => $request->start()->toDateString(), 'end' => $request->end()->toDateString(),
                'days' => count($data['daily']['rows'])],
            'today' => CarbonImmutable::today('UTC')->toDateString(),
            ...$data,
        ]);
    }

    public function export(ReportRangeRequest $request, AdminReport $report, PixelforgeClient $client): StreamedResponse
    {
        $table = $request->string('table')->toString();
        $data = $report->build($request->start(), $request->end(), $table === 'daily' ? $this->usage($request, $client) : null);
        $filename = 'pixelforge-report-'.$table.'-'.$request->start()->toDateString().'_'.$request->end()->toDateString().'.csv';

        return response()->streamDownload(function () use ($table, $data): void {
            $stream = fopen('php://output', 'w');
            if ($stream === false) {
                throw new RuntimeException('Could not open CSV output.');
            }
            $headers = $table === 'daily'
                ? ['date', 'generations', 'charged_cents', 'charged_usd', 'provider_cost_usd', 'profit_usd', 'pixelforge_cost_usd', 'difference_usd']
                : ['user_id', 'name', 'email', 'generations', 'charged_cents', 'charged_usd', 'provider_cost_usd', 'profit_usd'];
            fputcsv($stream, $headers, escape: '', eol: "\r\n");
            $section = $data[$table === 'daily' ? 'daily' : 'users'];
            foreach ([...$section['rows'], $section['total']] as $row) {
                $money = [$row['generations'], $row['charged_cents'], $row['charged_label'], $row['provider_label'], $row['profit_label']];
                $cells = array_key_exists('date', $row)
                    ? [$row['date'], ...$money, $row['reported_label'], $row['difference_label']]
                    : [$row['user_id'] ?? 'total', $this->csvCell($row['label'] ?? ''), $this->csvCell($row['email'] ?? ''), ...$money];
                fputcsv($stream, $cells, escape: '', eol: "\r\n");
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, int>|null */
    private function usage(ReportRangeRequest $request, PixelforgeClient $client): ?array
    {
        try {
            return $client->usage($request->start(), $request->end());
        } catch (OutcomeUnknown|PixelforgeRejected) {
            return null;
        }
    }

    private function csvCell(string $value): string
    {
        return preg_match('/\A[\x00-\x20]*[=+\-@]/', $value) ? "'".$value : $value;
    }
}
