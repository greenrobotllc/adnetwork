<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyWidgetReport;
use App\Services\AdAccounting;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * GET /api/publisher_reports?date=YYYY-MM-DD
 *
 * CSV of the authenticated publisher's per-widget numbers for one day.
 * Authenticated by the publisher.api middleware.
 */
class PublisherReportController extends Controller
{
    public const COLUMNS = [
        'report_date', 'widget_id', 'widget_name', 'site_id', 'site_name', 'platform', 'impressions', 'clicks', 'revenue',
    ];

    public function __invoke(Request $request, AdAccounting $accounting): Response
    {
        $validator = Validator::make($request->query(), ['date' => ['required', 'date_format:Y-m-d']]);

        if ($validator->fails()) {
            return response("error: date parameter (YYYY-MM-DD) is required\n", 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $date = $validator->validated()['date'];

        $rows = DailyWidgetReport::query()
            ->join('widgets', 'widgets.id', '=', 'daily_widget_reports.widget_id')
            ->join('sites', 'sites.id', '=', 'widgets.site_id')
            ->where('daily_widget_reports.publisher_user_id', $request->user()->id)
            ->where('daily_widget_reports.report_date', $date)
            ->groupBy('daily_widget_reports.report_date', 'daily_widget_reports.widget_id', 'widgets.name', 'widgets.site_id', 'sites.name', 'sites.platform')
            ->orderBy('widgets.name')
            ->selectRaw('daily_widget_reports.report_date as report_date, daily_widget_reports.widget_id as widget_id, widgets.name as widget_name, widgets.site_id as site_id, sites.name as site_name, sites.platform as platform, SUM(daily_widget_reports.impressions) as impressions, SUM(daily_widget_reports.clicks) as clicks, SUM(daily_widget_reports.total_revenue) as gross')
            ->toBase()
            ->get();

        $out = fopen('php://temp', 'r+');
        fputcsv($out, self::COLUMNS, escape: '');

        foreach ($rows as $row) {
            fputcsv($out, [
                $row->report_date,
                $row->widget_id,
                $this->cell($row->widget_name),
                $row->site_id,
                $this->cell($row->site_name),
                $row->platform,
                (int) $row->impressions,
                (int) $row->clicks,
                Money::plain($accounting->publisherShareOf($row->gross)),
            ], escape: '');
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="publisher-report-'.$date.'.csv"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Neutralise spreadsheet formula injection in user supplied names.
     */
    private function cell(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }
}
