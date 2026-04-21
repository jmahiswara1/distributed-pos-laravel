<?php

namespace App\Http\Controllers;

use App\Services\Reports\ReportService;
use App\Support\PosContext;
use App\Support\Reports\ReportExportFormatter;
use App\Support\Spreadsheet\SimpleXlsxWriter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function branch(Request $request, PosContext $context, ReportService $reports): Response
    {
        $branch = $context->currentBranch($request->user());
        abort_unless($branch !== null, 403);

        return Inertia::render('Reports/Branch', [
            'report' => $reports->branchOverview($branch, $request->string('from')->toString(), $request->string('to')->toString()),
        ]);
    }

    public function central(Request $request, ReportService $reports): Response
    {
        return Inertia::render('Reports/Central', [
            'report' => $reports->centralOverview($request->string('from')->toString(), $request->string('to')->toString()),
        ]);
    }

    public function exportBranch(
        string $format,
        Request $request,
        PosContext $context,
        ReportService $reports,
        ReportExportFormatter $formatter,
        SimpleXlsxWriter $xlsxWriter,
    )
    {
        $branch = $context->currentBranch($request->user());
        abort_unless($branch !== null, 403);

        $report = $reports->branchOverview($branch, $request->string('from')->toString(), $request->string('to')->toString());

        return $this->export($format, 'laporan-cabang-'.$branch->code, $report, $formatter, $xlsxWriter);
    }

    public function exportCentral(
        string $format,
        Request $request,
        ReportService $reports,
        ReportExportFormatter $formatter,
        SimpleXlsxWriter $xlsxWriter,
    )
    {
        $report = $reports->centralOverview($request->string('from')->toString(), $request->string('to')->toString());

        return $this->export($format, 'laporan-pusat', $report, $formatter, $xlsxWriter);
    }

    private function export(
        string $format,
        string $filename,
        array $report,
        ReportExportFormatter $formatter,
        SimpleXlsxWriter $xlsxWriter,
    )
    {
        return match ($format) {
            'excel' => $this->streamWorkbook($filename.'.xlsx', $formatter->workbookSheets($filename, $report), $xlsxWriter),
            'pdf' => Pdf::loadView('reports.print', $formatter->viewData($filename, $report))
                ->setPaper('a4')
                ->stream($filename.'.pdf'),
            default => abort(404),
        };
    }

    private function streamWorkbook(string $filename, array $sheets, SimpleXlsxWriter $xlsxWriter): StreamedResponse
    {
        $path = $xlsxWriter->store($sheets);

        return response()->streamDownload(function () use ($path): void {
            $handle = fopen($path, 'rb');

            if ($handle !== false) {
                fpassthru($handle);
                fclose($handle);
            }

            @unlink($path);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
