<?php

declare(strict_types=1);

namespace Tests\Feature\Http\CoachStudent;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 統合後 `enrollments.index` のコーチ scope 観点テスト。
 * Policy + `Enrollment::scopeForUser` で担当資格の Enrollment のみが見えることを保証する。
 * admin / student の正常系・未認証拒否は `EnrollmentControllerTest` に集約済。
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    public static function listFilters(): array
    {
        return [
            'no filter' => [[], null],
            'assigned certification' => [[], 'assigned'],
            'unassigned certification' => [[], 'other'],
            'keyword matches both enrollments' => [['keyword' => 'Scope Student'], null],
            'learning status' => [['status' => 'learning'], null],
            'with trashed requested' => [['with_trashed' => 1], null],
        ];
    }

    #[DataProvider('listFilters')]
    public function test_coach_sees_only_enrollments_in_assigned_certifications(array $filters, ?string $certificationFilter): void
    {
        // Arrange
        $admin = User::factory()->admin()->create();
        $coach = User::factory()->coach()->create();
        $student = User::factory()->student()->create(['name' => 'Scope Student']);

        $assignedCert = Certification::factory()->published()->create(['name' => 'Assigned Cert']);
        $otherCert = Certification::factory()->published()->create(['name' => 'Other Cert']);

        CertificationCoachAssignment::create([
            'id' => (string) Str::ulid(),
            'certification_id' => $assignedCert->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
        ]);

        $assignedEnrollment = Enrollment::factory()->learning()->create([
            'user_id' => $student->id,
            'certification_id' => $assignedCert->id,
        ]);
        Enrollment::factory()->learning()->create([
            'user_id' => $student->id,
            'certification_id' => $otherCert->id,
        ]);

        // Act
        if ($certificationFilter !== null) {
            $filters['certification_id'] = $certificationFilter === 'assigned' ? $assignedCert->id : $otherCert->id;
        }
        $response = $this->actingAs($coach)->get(route('enrollments.index', $filters));

        // Assert
        $response->assertOk();
        $response->assertViewHas('enrollments', function ($enrollments) use ($assignedEnrollment, $certificationFilter) {
            $expected = $certificationFilter === 'other' ? [] : [$assignedEnrollment->id];

            return $enrollments->pluck('id')->all() === $expected
                && $enrollments->total() === count($expected);
        });
        $response->assertSee('Assigned Cert');
        $response->assertDontSee('Other Cert');
    }

    public function test_coach_without_active_assignments_sees_no_enrollments(): void
    {
        $coach = User::factory()->coach()->create();
        $certification = Certification::factory()->published()->create();
        Enrollment::factory()->for($certification)->create();
        Enrollment::factory()->create();

        $this->actingAs($coach)->get(route('enrollments.index'))
            ->assertOk()
            ->assertViewHas('enrollments', fn ($enrollments) => $enrollments->total() === 0);

        $assignment = CertificationCoachAssignment::create([
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => User::factory()->admin()->create()->id,
            'assigned_at' => now()->subDay(),
        ]);
        $this->actingAs($coach)->get(route('enrollments.index'))
            ->assertOk()
            ->assertViewHas('enrollments', fn ($enrollments) => $enrollments->total() === 1);

        $assignment->update(['unassigned_at' => now()]);
        $this->actingAs($coach)->get(route('enrollments.index'))
            ->assertOk()
            ->assertViewHas('enrollments', fn ($enrollments) => $enrollments->total() === 0);
    }

    public function test_guest_cannot_access(): void
    {
        // Act
        $response = $this->get(route('enrollments.index'));

        // Assert
        $response->assertRedirect(route('login'));
    }
}
