<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Services\FirestoreService;
use App\Services\ReportFields;

class PatientReportController extends Controller
{
    protected FirestoreService $firestore;

    public function __construct(FirestoreService $firestore)
    {
        $this->firestore = $firestore;
    }

    public function index()
    {
        $uid = current_user()['uid'];

        $result = $this->firestore->query(
            'second_opinion_reports',
            [
                ['field' => 'patientId', 'op' => '=', 'value' => $uid],
                ['field' => 'status',     'op' => '=', 'value' => 'published'],
            ],
            50, null, 'published_at', 'DESC'
        );

        $reports = $result['documents'] ?? [];

        return view('patient.reports', compact('reports'));
    }

    public function show(string $id)
    {
        $report = $this->findForPatient($id);

        $report = app(ReportFields::class)->fill($report);

        return view('patient.report-detail', compact('report'));
    }

    public function pdf(string $id)
    {
        $report = $this->findForPatient($id);

        $report = app(ReportFields::class)->fill($report);

        return view('doctor.reports.pdf', compact('report'));
    }

    /**
     * The report, if it is the logged-in patient's and has been published.
     *
     * - The report's doctor (e.g. opening the patient's notification link)
     *   is sent to their own preview of it.
     * - Anyone else gets a 404, so another patient's report IDs reveal
     *   nothing.
     * - The patient's own unpublished report sends them back to their list
     *   with a message rather than an error page.
     */
    private function findForPatient(string $id): array
    {
        $report = $this->firestore->find('second_opinion_reports', $id);

        if (! $report) {
            abort(404);
        }

        $uid = current_user()['uid'];

        if (($report['patientId'] ?? null) !== $uid) {
            if (($report['doctorId'] ?? null) === $uid) {
                abort(redirect()->route('doctor.reports.pdf', $id));
            }

            abort(404);
        }

        if (($report['status'] ?? null) !== 'published') {
            abort(redirect()->route('patient.reports')
                ->withErrors(['report' => __('app.flash.report_not_published')]));
        }

        return $report;
    }
}
