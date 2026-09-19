<?php

namespace App\Http\Controllers;

use App\Services\{AuditService, ReportService};
use App\Support\ReportWorkbook;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly AuditService $audit) {}

    public function index(Request $request)
    {
        $filters=$this->reports->normalizeFilters($request->only(['from','to']));
        $report=$this->reports->build($request->user(),$filters['from'],$filters['to']);
        return response()->view('proposal.reports',compact('report','filters'))->header('Cache-Control','no-store, private');
    }

    public function export(Request $request)
    {
        $filters=$this->reports->normalizeFilters($request->only(['from','to']));
        $report=$this->reports->build($request->user(),$filters['from'],$filters['to']);
        // The workbook receives aggregates only, never the authorized on-screen record list.
        unset($report['recentCases']);
        $contents=ReportWorkbook::contents($report);
        $actor=$request->user()->fresh();
        $this->audit->log('report.exported',$actor,null,[
            'role'=>$actor->role,'from'=>$filters['from'],'to'=>$filters['to'],
            'case_count'=>$report['counts']['requests'],'referral_count'=>$report['counts']['referrals'],
        ]);
        $filename='consulta-report-'.$filters['from'].'-to-'.$filters['to'].'.xlsx';
        return response($contents,200,[
            'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition'=>'attachment; filename="'.$filename.'"',
            'Cache-Control'=>'no-store, private','Pragma'=>'no-cache','Expires'=>'0',
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
