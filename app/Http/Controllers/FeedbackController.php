<?php

namespace App\Http\Controllers;

use App\Models\Doctor;
use App\Models\HospitalBranch;
use App\Models\PatientFeedback;
use App\Services\FeedbackService;
use App\Support\CsvExport;
use App\Support\DateRange;
use App\Support\Permissions;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeedbackController extends BaseController
{
    public function __construct(private FeedbackService $service)
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $range = DateRange::fromRequest($request, 'last30');
        $filters = $this->filters($request);
        $query = $this->filtered($range, $filters);

        $stats = (clone $query)->where('is_hidden', false)
            ->selectRaw('COUNT(*) as n, AVG(overall_rating) as overall, AVG(doctor_rating) as doctor, AVG(staff_rating) as staff, AVG(waiting_rating) as waiting')
            ->first();

        $distribution = array_fill_keys([5, 4, 3, 2, 1], 0);
        foreach ((clone $query)->where('is_hidden', false)->selectRaw('overall_rating, COUNT(*) as n')->groupBy('overall_rating')->pluck('n', 'overall_rating') as $rating => $n) {
            $distribution[(int) $rating] = (int) $n;
        }

        $visible = (clone $query)->where('is_hidden', false)->get(['created_at', 'overall_rating', 'doctor_id', 'department']);

        $trend = $visible->groupBy(fn ($f) => $f->created_at->copy()->startOfWeek()->toDateString())
            ->sortKeys()
            ->map(fn ($g, $week) => ['label' => Carbon::parse($week)->format('j M'), 'avg' => round($g->avg('overall_rating'), 2), 'n' => $g->count()])
            ->values();

        $doctorNames = Doctor::pluck('name', 'id');
        $byDoctor = $visible->groupBy('doctor_id')->map(fn ($g, $id) => (object) [
            'name' => $doctorNames[$id] ?? 'Unknown',
            'n' => $g->count(),
            'avg' => round($g->avg('overall_rating'), 2),
            'low' => $g->where('overall_rating', '<=', 2)->count(),
        ])->sortByDesc('n')->values();

        $byDepartment = $visible->groupBy(fn ($f) => $f->department ?: 'Unassigned')->map(fn ($g, $dept) => (object) [
            'name' => $dept,
            'n' => $g->count(),
            'avg' => round($g->avg('overall_rating'), 2),
            'low' => $g->where('overall_rating', '<=', 2)->count(),
        ])->sortByDesc('n')->values();

        return view('app.feedback.index', [
            'range' => $range,
            'filters' => $filters,
            'items' => (clone $query)->with(['patient:id,name,patient_id', 'doctor:id,name'])->orderByDesc('id')->paginate(20)->withQueryString(),
            'stats' => $stats,
            'distribution' => $distribution,
            'trend' => $trend,
            'byDoctor' => $byDoctor,
            'byDepartment' => $byDepartment,
            'attention' => (clone $query)->where('needs_attention', true)->where('status', 'new')->count(),
            'doctors' => Doctor::orderBy('name')->get(['id', 'name']),
            'departments' => Doctor::query()->whereNotNull('department')->where('department', '<>', '')->distinct()->orderBy('department')->pluck('department'),
            'branches' => class_exists(HospitalBranch::class) ? HospitalBranch::orderBy('name')->get(['id', 'name']) : collect(),
            'canModerate' => Permissions::allows('feedback_moderate'),
        ]);
    }

    public function show($id)
    {
        $feedback = PatientFeedback::with(['patient:id,name,patient_id', 'doctor:id,name,department', 'appointment', 'reviewer'])->findOrFail($id);

        return view('app.feedback.show', [
            'feedback' => $feedback,
            'canModerate' => Permissions::allows('feedback_moderate'),
        ]);
    }

    public function review(Request $request, $id)
    {
        $feedback = PatientFeedback::findOrFail($id);
        $data = $request->validate([
            'is_hidden' => 'nullable|boolean',
            'moderation_note' => 'nullable|string|max:500',
        ]);

        $this->service->review($feedback, $data);

        return redirect('/feedback/' . $feedback->id)->with('success', 'Feedback marked as reviewed.');
    }

    public function export(Request $request)
    {
        $range = DateRange::fromRequest($request, 'last30');
        $rows = $this->filtered($range, $this->filters($request))
            ->with(['doctor:id,name'])
            ->orderBy('id')
            ->get()
            ->map(fn ($f) => [
                $f->id, $f->created_at->toDateTimeString(), optional($f->doctor)->name, $f->department,
                $f->overall_rating, $f->doctor_rating, $f->staff_rating, $f->waiting_rating,
                $f->needs_attention ? 'yes' : 'no', $f->status, $f->is_hidden ? 'yes' : 'no', $f->comments,
            ]);

        return CsvExport::download('patient-feedback-' . $range->fromDate() . '-to-' . $range->toDate() . '.csv',
            ['ID', 'Submitted', 'Doctor', 'Department', 'Overall', 'Doctor rating', 'Staff rating', 'Waiting rating', 'Needs attention', 'Status', 'Hidden', 'Comments'],
            $rows);
    }

    private function filters(Request $request): array
    {
        return [
            'doctor' => (string) $request->input('doctor', ''),
            'department' => (string) $request->input('department', ''),
            'branch' => (string) $request->input('branch', ''),
            'rating' => (string) $request->input('rating', ''),
            'status' => (string) $request->input('status', ''),
            'attention' => (string) $request->input('attention', ''),
        ];
    }

    private function filtered(DateRange $range, array $filters)
    {
        return PatientFeedback::query()
            ->whereBetween('created_at', [$range->from, $range->to])
            ->when($filters['doctor'] !== '', fn ($q) => $q->where('doctor_id', (int) $filters['doctor']))
            ->when($filters['department'] !== '', fn ($q) => $q->where('department', $filters['department']))
            ->when($filters['branch'] !== '', fn ($q) => $q->where('branch_id', (int) $filters['branch']))
            ->when($filters['rating'] !== '', fn ($q) => $q->where('overall_rating', (int) $filters['rating']))
            ->when(in_array($filters['status'], ['new', 'reviewed'], true), fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['status'] === 'hidden', fn ($q) => $q->where('is_hidden', true))
            ->when($filters['attention'] === '1', fn ($q) => $q->where('needs_attention', true));
    }
}
