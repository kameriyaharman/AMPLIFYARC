<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Locality;
use App\Models\Property;
use App\Models\User;
use App\Services\Exporter;
use App\Services\Reports;
use App\Support\ReportFilters;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index()
    {
        abort_unless($this->me()->allowsAny('reports.own', 'reports.all', 'reports.finance'), 403);

        return view('admin.reports.index', ['groups' => collect(Reports::CATALOG)->map(fn ($g) => array_filter($g['reports'], fn ($k) => Reports::allowed($this->me(), $k), ARRAY_FILTER_USE_KEY))->filter()]);
    }

    public function show(Request $request, string $report, Reports $reports, Exporter $exporter)
    {
        $info = Reports::info($report) ?? abort(404);
        abort_unless(Reports::allowed($this->me(), $report), 403);
        $f = ReportFilters::fromRequest($request);
        $onlyOwn = $report === 'performance' && ! $this->me()->allows('reports.all');
        if ($onlyOwn) {
            $f->employee = $this->me()->id;
        }
        $result = $reports->run($report, $f);

        if (in_array($request->input('format'), ['csv', 'xlsx', 'pdf', 'print'], true)) {
            return $exporter->download($request->input('format'), $info['title'], $result['columns'], $result['rows'], $result['totals'], $f->label());
        }

        return view('admin.reports.show', $result + [
            'key' => $report, 'info' => $info, 'f' => $f, 'onlyOwn' => $onlyOwn,
            'people' => User::orderBy('name')->pluck('name', 'id'), 'localities' => Locality::options(), 'properties' => Property::whereNull('archived_at')->orderBy('id')->get(['id', 'code', 'title'])->mapWithKeys(fn ($p) => [$p->id => "$p->code · $p->title"]),
        ]);
    }
}
