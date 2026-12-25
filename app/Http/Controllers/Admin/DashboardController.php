<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $studentCount = User::query()->where('role', User::ROLE_STUDENT)->count();
        $examCount = Exam::query()->count();
        $activeSessions = ExamSession::query()->where('status', ExamSession::STATUS_IN_PROGRESS)->count();
        $completedSessions = ExamSession::query()
            ->whereIn('status', [ExamSession::STATUS_SUBMITTED, ExamSession::STATUS_FORCE_SUBMITTED])
            ->count();

        $exams = Exam::query()
            ->withCount([
                'questions',
                'sessions as active_count' => fn ($q) => $q->where('status', ExamSession::STATUS_IN_PROGRESS),
                'sessions as submitted_count' => fn ($q) => $q->whereIn('status', [ExamSession::STATUS_SUBMITTED, ExamSession::STATUS_FORCE_SUBMITTED]),
            ])
            ->orderByDesc('starts_at')
            ->limit(10)
            ->get();

        return view('admin.dashboard', [
            'studentCount' => $studentCount,
            'examCount' => $examCount,
            'activeSessions' => $activeSessions,
            'completedSessions' => $completedSessions,
            'exams' => $exams,
        ]);
    }
}
