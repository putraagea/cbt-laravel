<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CbtFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_student_can_login_take_exam_sync_answers_and_get_graded(): void
    {
        $student = User::query()->where('username', '2026001')->firstOrFail();
        $exam = Exam::query()->where('token', 'CBT202')->firstOrFail();

        // Login
        $this->post('/login', [
            'username' => '2026001',
            'password' => 'siswa123',
        ])->assertRedirect(route('student.exams.index'));

        // Reject wrong token
        $this->post(route('student.exams.start', $exam), ['token' => 'WRONGG'])
            ->assertSessionHasErrors('token');

        // Start with valid token
        $startRes = $this->post(route('student.exams.start', $exam), ['token' => 'CBT202']);
        $session = ExamSession::query()->where('exam_id', $exam->id)->where('user_id', $student->id)->firstOrFail();
        $startRes->assertRedirect(route('student.sessions.take', $session));

        // Ensure answer key is NEVER leaked in the JSON question payload sent to students
        $takeRes = $this->get(route('student.sessions.take', $session));
        $takeRes->assertOk();
        $takeRes->assertDontSee('"correct_option":', false);
        $this->assertEquals(1, preg_match('/const QUESTIONS = (\[.*?\]);/s', $takeRes->getContent(), $m));
        $payloadQuestions = json_decode($m[1], true);
        $this->assertCount(12, $payloadQuestions);
        foreach ($payloadQuestions as $pq) {
            $this->assertArrayNotHasKey('correct_option', $pq);
        }

        // Answer all MCQ questions correctly (10 x 8 = 80 points out of 100 total including 2 x 10 essays)
        $mcqQuestions = $exam->questions()->where('type', Question::TYPE_MCQ)->get();
        $essayQuestion = $exam->questions()->where('type', Question::TYPE_ESSAY)->firstOrFail();

        $batch = [];
        foreach ($mcqQuestions as $q) {
            $batch[] = [
                'question_id' => $q->id,
                'selected_option' => $q->correct_option,
                'is_flagged' => false,
            ];
        }
        $batch[] = [
            'question_id' => $essayQuestion->id,
            'essay_answer' => 'LocalStorage menjaga jawaban tetap aman saat koneksi terputus.',
            'is_flagged' => true,
        ];

        $this->withHeader('X-Device-Token', $session->active_token)
            ->postJson(route('student.sessions.sync', $session), ['answers' => $batch])
            ->assertOk()
            ->assertJson(['ok' => true, 'answered_count' => 11]);

        // Submit exam
        $this->post(route('student.sessions.submit', $session))
            ->assertRedirect(route('student.sessions.result', $session));

        $session->refresh();
        $this->assertEquals(ExamSession::STATUS_SUBMITTED, $session->status);
        $this->assertEquals(80.00, (float) $session->score_mcq);
        $this->assertEquals(80.00, (float) $session->score_total);

        // Proctor grades essay with 10 points -> final becomes 90.00
        $proctor = User::query()->where('username', 'pengawas')->firstOrFail();
        $this->actingAs($proctor)
            ->post(route('admin.sessions.essay.save', $session), [
                'scores' => [$essayQuestion->id => 10],
            ])
            ->assertRedirect(route('admin.exams.monitor', $exam));

        $this->assertEquals(90.00, (float) $session->fresh()->score_total);
    }

    public function test_violation_limit_triggers_auto_force_submit(): void
    {
        $student = User::query()->where('username', '2026002')->firstOrFail();
        $exam = Exam::query()->where('token', 'CBT202')->firstOrFail();

        $this->actingAs($student)
            ->post(route('student.exams.start', $exam), ['token' => 'CBT202']);

        $session = ExamSession::query()->where('exam_id', $exam->id)->where('user_id', $student->id)->firstOrFail();

        $this->actingAs($student)->postJson(route('student.sessions.violation', $session), ['type' => 'tab_switch'])->assertOk()->assertJson(['force_submitted' => false]);
        $this->actingAs($student)->postJson(route('student.sessions.violation', $session), ['type' => 'tab_switch'])->assertOk()->assertJson(['force_submitted' => false]);
        $this->actingAs($student)->postJson(route('student.sessions.violation', $session), ['type' => 'tab_switch'])->assertOk()->assertJson(['force_submitted' => true]);

        $this->assertEquals(ExamSession::STATUS_FORCE_SUBMITTED, $session->fresh()->status);
    }

    public function test_single_device_lock_and_proctor_reset(): void
    {
        $student = User::query()->where('username', '2026003')->firstOrFail();
        $exam = Exam::query()->where('token', 'CBT202')->firstOrFail();

        $this->actingAs($student)
            ->post(route('student.exams.start', $exam), ['token' => 'CBT202']);

        $session = ExamSession::query()->where('exam_id', $exam->id)->where('user_id', $student->id)->firstOrFail();

        // Simulate second device with wrong device token
        $this->withHeader('X-Device-Token', 'other-device-token')
            ->postJson(route('student.sessions.sync', $session), ['answers' => []])
            ->assertStatus(423);

        // Proctor resets login lock
        $proctor = User::query()->where('username', 'pengawas')->firstOrFail();
        $this->actingAs($proctor)
            ->post(route('admin.sessions.reset-login', $session))
            ->assertSessionHas('status');

        $this->assertNull($session->fresh()->active_token);
    }

    public function test_role_access_and_csv_import_export(): void
    {
        $student = User::query()->where('username', '2026001')->firstOrFail();
        $proctor = User::query()->where('username', 'pengawas')->firstOrFail();
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $exam = Exam::query()->where('token', 'CBT202')->firstOrFail();

        // Student blocked from admin
        $this->actingAs($student)->get(route('admin.dashboard'))->assertForbidden();

        // Proctor allowed on monitor, blocked from admin-only exam list
        $this->actingAs($proctor)->get(route('admin.exams.monitor', $exam))->assertOk();
        $this->actingAs($proctor)->get(route('admin.exams.index'))->assertForbidden();

        // Admin CSV import participants
        $csv = "username,name,classroom,password,role\n2026901,Ahmad Fauzi,XII-IPA-3,pass123,student\n2026902,Dewi Lestari,XII-IPA-3,pass123,student\n";
        $file = UploadedFile::fake()->createWithContent('peserta.csv', $csv);
        $this->actingAs($admin)
            ->post(route('admin.participants.import'), ['csv_file' => $file])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('users', ['username' => '2026901', 'classroom' => 'XII-IPA-3']);
        $this->assertDatabaseHas('users', ['username' => '2026902', 'classroom' => 'XII-IPA-3']);

        // Admin CSV export returns UTF-8 CSV stream
        $export = $this->actingAs($admin)->get(route('admin.exams.export', $exam));
        $export->assertOk();
        $this->assertStringContainsString('text/csv', (string) $export->headers->get('content-type'));

        // Cached monitor stats endpoint works
        $this->actingAs($admin)
            ->getJson(route('admin.exams.monitor.stats', $exam))
            ->assertOk()
            ->assertJsonStructure(['total_sessions', 'in_progress', 'submitted', 'online_now', 'total_violations', 'avg_score']);
    }
}
