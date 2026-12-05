<?php

declare(strict_types=1);

namespace Tests\Feature\Middleware;

use App\Http\Middleware\EnsureActiveLearning;
use App\Models\Enrollment;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * EnsureActiveLearning Middleware の検証。
 *
 * 受講中(in_progress)以外のユーザー(invited / graduated / withdrawn)を 403 で弾き、
 * 未認証アクセスは Authenticate middleware で先に弾かれることを確認する。
 *
 * テスト用ルートを動的に登録して Middleware の挙動だけを切り出して検証する。
 */
class EnsureActiveLearningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['auth', EnsureActiveLearning::class])
            ->get('/__test/ensure-active-learning', fn () => 'ok')
            ->name('__test.ensure-active-learning');
    }

    public function test_in_progress_student_passes(): void
    {
        $user = User::factory()->student()->inProgress()->create();

        $this->actingAs($user)
            ->get('/__test/ensure-active-learning')
            ->assertOk()
            ->assertSee('ok');
    }

    public function test_in_progress_coach_passes(): void
    {
        $user = User::factory()->coach()->inProgress()->create();

        $this->actingAs($user)
            ->get('/__test/ensure-active-learning')
            ->assertOk();
    }

    public function test_in_progress_admin_passes(): void
    {
        $user = User::factory()->admin()->inProgress()->create();

        $this->actingAs($user)
            ->get('/__test/ensure-active-learning')
            ->assertOk();
    }

    public function test_graduated_user_is_forbidden(): void
    {
        $user = User::factory()->student()->graduated()->create();

        $this->actingAs($user)
            ->get('/__test/ensure-active-learning')
            ->assertForbidden();
    }

    public function test_withdrawn_user_is_forbidden(): void
    {
        $user = User::factory()->student()->withdrawn()->create();

        $this->actingAs($user)
            ->get('/__test/ensure-active-learning')
            ->assertForbidden();
    }

    public function test_invited_user_is_forbidden(): void
    {
        $user = User::factory()->student()->invited()->create();

        $this->actingAs($user)
            ->get('/__test/ensure-active-learning')
            ->assertForbidden();
    }

    public function test_unauthenticated_request_is_redirected_to_login(): void
    {
        $this->get('/__test/ensure-active-learning')
            ->assertRedirect('/login');
    }

    public static function planPages(): array
    {
        return [
            'certification catalog' => ['certifications.index', false],
            'content search' => ['contents.search', false],
            'learning entry' => ['learning.index', false],
            'learning enrollment' => ['learning.enrollments.show', true],
            'question drill' => ['quiz.drills.index', true],
            'quiz history' => ['quiz.history.index', true],
            'quiz stats' => ['quiz.stats.index', true],
            'mock exam catalog' => ['mock-exam.catalog.index', true],
            'mock exam sessions' => ['mock-exam-sessions.index', false],
            'meeting list' => ['meetings.index', false],
            'meeting booking' => ['meetings.create', true],
            'chat' => ['chat.index', false],
            'meeting quota' => ['meeting-quota.history', false],
        ];
    }

    #[DataProvider('planPages')]
    public function test_graduated_student_cannot_open_plan_pages(string $route, bool $needsEnrollment): void
    {
        $student = User::factory()->student()->graduated()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $params = $needsEnrollment ? ['enrollment' => $enrollment] : [];

        $this->actingAs($student)->get(route($route, $params))->assertForbidden();
    }

    public function test_graduated_student_cannot_view_or_cancel_meeting(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $enrollment = Enrollment::factory()->for($student)->learning()->create();
        $meeting = Meeting::factory()->forStudent($student)->for($enrollment)->reserved()->create();

        $this->actingAs($student)->get(route('meetings.show', $meeting))->assertForbidden();
        $this->actingAs($student)->post(route('meetings.cancel', $meeting))->assertForbidden();
        $this->assertNull($meeting->fresh()->canceled_at);
    }

    public function test_graduated_student_can_still_view_dashboard_and_enrollments(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $enrollment = Enrollment::factory()->for($student)->passed()->create();

        $this->actingAs($student)->get(route('dashboard.index'))
            ->assertOk()->assertViewIs('dashboard.graduated');
        $this->actingAs($student)->get(route('enrollments.index'))->assertOk();
        $this->actingAs($student)->get(route('enrollments.show', $enrollment))->assertOk();
    }
}
