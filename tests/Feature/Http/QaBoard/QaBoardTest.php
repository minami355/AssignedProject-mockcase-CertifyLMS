<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Enums\QaThreadStatus;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Database\Seeders\QaBoardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class QaBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_post_view_and_reply_without_enrollment(): void
    {
        $student = User::factory()->create();
        $certification = Certification::factory()->published()->create();
        $this->actingAs($student)->get(route('qa-board.create'))->assertOk();
        $this->post(route('qa-board.store'), [
            'certification_id' => $certification->id, 'title' => '質問', 'body' => '<script>alert(1)</script>',
            'user_id' => User::factory()->create()->id, 'status' => 'resolved',
        ])->assertRedirect()->assertSessionHas('success', '質問を投稿しました。');
        $thread = QaThread::sole();
        $this->assertSame($student->id, $thread->user_id);
        $this->assertSame(QaThreadStatus::Open, $thread->status);
        $this->get(route('qa-board.show', $thread))->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->post(route('qa-board.replies.store', $thread), ['body' => '回答'])
            ->assertSessionHas('success', '回答を投稿しました。');
        $this->assertSame($student->id, QaReply::sole()->user_id);
    }

    public function test_coach_scope_filters_and_direct_links_are_enforced(): void
    {
        $coach = User::factory()->coach()->create();
        $assigned = Certification::factory()->published()->create();
        $assigned->coaches()->attach($coach, ['id' => (string) Str::ulid(), 'assigned_at' => now(), 'assigned_by_user_id' => User::factory()->admin()->create()->id]);
        $thread = QaThread::factory()->create(['certification_id' => $assigned->id]);
        $outside = QaThread::factory()->create();
        $this->actingAs($coach)->get(route('qa-board.index'))->assertOk()
            ->assertViewHas('threads', fn ($threads) => $threads->pluck('id')->all() === [$thread->id]);
        $this->get(route('qa-board.show', $thread))->assertOk();
        $this->post(route('qa-board.replies.store', $thread), ['body' => 'コーチ回答'])->assertRedirect();
        $reply = QaReply::sole();
        $this->patch(route('qa-board.replies.update', [$thread, $reply]), ['body' => '回答を更新'])->assertSessionHas('success', '回答を更新しました。');
        $this->get(route('qa-board.show', $outside))->assertForbidden();
        $this->delete(route('qa-board.replies.destroy', [$thread, $reply]))->assertSessionHas('success', '回答を削除しました。');
        $this->get(route('qa-board.create'))->assertForbidden();
        $this->postJson(route('qa-board.store'), [])->assertForbidden();
        $this->get(route('qa-board.show', $outside))->assertForbidden();
        $this->get(route('qa-board.index', ['certification_id' => $outside->certification_id]))->assertForbidden();
        $this->postJson(route('qa-board.replies.store', $outside), ['body' => '不可'])->assertForbidden();
        $assigned->coaches()->updateExistingPivot($coach->id, ['unassigned_at' => now()]);
        $this->get(route('qa-board.show', $thread))->assertForbidden();
    }

    public function test_unpublished_threads_are_hidden_except_for_admin(): void
    {
        $student = User::factory()->create();
        foreach (['draft', 'archived'] as $state) {
            $certification = Certification::factory()->$state()->create();
            $thread = QaThread::factory()->create(['certification_id' => $certification->id]);
            $this->actingAs($student)->get(route('qa-board.show', $thread))->assertForbidden();
            $this->postJson(route('qa-board.store'), ['certification_id' => $certification->id, 'title' => '題', 'body' => '文'])
                ->assertUnprocessable()->assertJsonValidationErrors('certification_id');
        }
        $this->get(route('qa-board.index'))->assertOk()->assertViewHas('threads', fn ($threads) => $threads->total() === 0);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.qa-board.index'))->assertOk()->assertViewHas('threads', fn ($threads) => $threads->total() === 2);
        $this->get(route('admin.qa-board.show', $thread))->assertOk();
    }

    public function test_inactive_and_expired_users_are_blocked_on_board_only(): void
    {
        $thread = QaThread::factory()->create();
        foreach ([UserStatus::Graduated, UserStatus::Invited, UserStatus::Withdrawn] as $status) {
            $user = User::factory()->create(['status' => $status]);
            $this->actingAs($user)->get(route('qa-board.index'))->assertForbidden();
            $this->get(route('qa-board.show', $thread))->assertForbidden();
            $this->postJson(route('qa-board.replies.store', $thread), ['body' => '回答'])->assertForbidden();
        }
        $expired = User::factory()->create(['plan_expires_at' => now()->subSecond()]);
        $this->actingAs($expired)->get(route('qa-board.index'))->assertForbidden();
        $this->postJson(route('qa-board.store'), [])->assertForbidden();
        $this->get(route('enrollments.index'))->assertOk();
        $valid = User::factory()->create(['plan_expires_at' => now()->addDay()]);
        $this->actingAs($valid)->get(route('qa-board.index'))->assertOk();
    }

    public function test_owner_edit_resolve_and_delete_rules_and_flash_messages(): void
    {
        $thread = QaThread::factory()->create();
        $this->actingAs($thread->user)->get(route('qa-board.edit', $thread))->assertOk();
        $this->patch(route('qa-board.update', $thread), ['title' => '更新', 'body' => '更新本文'])->assertSessionHas('success', '質問を更新しました。');
        $this->assertSame('更新', $thread->fresh()->title);
        $this->patchJson(route('qa-board.update', $thread), ['title' => '題', 'body' => '文', 'certification_id' => $thread->certification_id])
            ->assertUnprocessable()->assertJsonValidationErrors('certification_id');
        $this->post(route('qa-board.resolve', $thread))->assertSessionHas('success', '質問を解決済にマークしました。');
        $this->assertSame(QaThreadStatus::Resolved, $thread->fresh()->status);
        $this->assertNotNull($thread->fresh()->resolved_at);
        $this->post(route('qa-board.replies.store', $thread), ['body' => '解決後も回答可'])->assertRedirect();
        $reply = QaReply::sole();
        $this->from(route('qa-board.show', $thread))->delete(route('qa-board.destroy', $thread))
            ->assertRedirect(route('qa-board.show', $thread))->assertSessionHas('error', '回答が付いているスレッドは削除できません。');
        $this->assertModelExists($thread);
        $this->post(route('qa-board.unresolve', $thread))->assertSessionHas('success', '質問を未解決に戻しました。');
        $this->assertNull($thread->fresh()->resolved_at);
        $this->get(route('qa-board.replies.edit', [$thread, $reply]))->assertOk();
        $this->patch(route('qa-board.replies.update', [$thread, $reply]), ['body' => '回答更新'])->assertSessionHas('success', '回答を更新しました。');
        $this->delete(route('qa-board.replies.destroy', [$thread, $reply]))->assertSessionHas('success', '回答を削除しました。');
        $this->assertModelMissing($reply);
        $this->delete(route('qa-board.destroy', $thread))->assertSessionHas('success', '質問を削除しました。');
        $this->assertModelMissing($thread);
    }

    public function test_other_students_cannot_modify_contents_or_resolution(): void
    {
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->create(['qa_thread_id' => $thread->id, 'user_id' => $thread->user_id]);
        $this->actingAs(User::factory()->create());
        $this->patchJson(route('qa-board.update', $thread), ['title' => '改変', 'body' => '改変'])->assertForbidden();
        $this->deleteJson(route('qa-board.destroy', $thread))->assertForbidden();
        $this->post(route('qa-board.resolve', $thread))->assertForbidden();
        $this->post(route('qa-board.unresolve', $thread))->assertForbidden();
        $this->get(route('qa-board.replies.edit', [$thread, $reply]))->assertForbidden();
        $this->patchJson(route('qa-board.replies.update', [$thread, $reply]), ['body' => '改変'])->assertForbidden();
        $this->deleteJson(route('qa-board.replies.destroy', [$thread, $reply]))->assertForbidden();
    }

    public function test_admin_can_only_moderate_and_thread_deletion_cascades(): void
    {
        $thread = QaThread::factory()->create();
        $replies = QaReply::factory()->count(2)->create(['qa_thread_id' => $thread->id]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->postJson(route('qa-board.replies.store', $thread), ['body' => '不可'])->assertForbidden();
        $this->patchJson(route('qa-board.update', $thread), ['title' => '不可', 'body' => '不可'])->assertForbidden();
        $this->post(route('qa-board.resolve', $thread))->assertForbidden();
        $this->assertFalse($admin->can('create', QaThread::class));
        $this->delete(route('admin.qa-board.replies.destroy', [$thread, $replies[0]]))->assertSessionHas('success', '回答を削除しました。');
        $this->delete(route('admin.qa-board.destroy', $thread))->assertSessionHas('success', '質問を削除しました。');
        $this->assertModelMissing($thread);
        $this->assertModelMissing($replies[1]);
        $this->get(route('admin.qa-board.show', $thread))->assertNotFound();
    }

    public function test_reply_must_belong_to_requested_thread_even_for_admin(): void
    {
        $reply = QaReply::factory()->create();
        $other = QaThread::factory()->create();
        $this->actingAs($reply->user)->patchJson(route('qa-board.replies.update', [$other, $reply]), ['body' => '改変'])->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->delete(route('admin.qa-board.replies.destroy', [$other, $reply]))->assertNotFound();
        $this->assertModelExists($reply);
    }

    public function test_text_limits_and_unicode_whitespace_validation(): void
    {
        $student = User::factory()->create();
        $cert = Certification::factory()->published()->create();
        $thread = QaThread::factory()->create(['user_id' => $student->id, 'certification_id' => $cert->id]);
        $this->actingAs($student);
        foreach (['', '   ', '　　', "\t\n　", str_repeat('あ', 5001)] as $invalid) {
            $this->postJson(route('qa-board.store'), ['certification_id' => $cert->id, 'title' => '題', 'body' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('body');
            $this->postJson(route('qa-board.replies.store', $thread), ['body' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('body');
        }
        foreach (['　', str_repeat('あ', 201)] as $invalid) {
            $this->patchJson(route('qa-board.update', $thread), ['title' => $invalid, 'body' => '文'])->assertUnprocessable()->assertJsonValidationErrors('title');
        }
        $this->patch(route('qa-board.update', $thread), ['title' => str_repeat('あ', 200), 'body' => str_repeat('あ', 5000)])->assertSessionHasNoErrors();
        $this->assertSame(200, mb_strlen($thread->fresh()->title));
        $this->postJson(route('qa-board.store'), ['title' => '題', 'body' => '文'])->assertUnprocessable()->assertJsonValidationErrors('certification_id');
    }

    public function test_search_matches_replies_and_combines_filters_without_scope_leaks(): void
    {
        $student = User::factory()->create();
        $cert = Certification::factory()->published()->create();
        $matched = QaThread::factory()->resolved()->create(['certification_id' => $cert->id, 'title' => '通常タイトル', 'body' => '通常本文']);
        QaReply::factory()->create(['qa_thread_id' => $matched->id, 'body' => '回答だけに検索語']);
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '検索語']);
        QaThread::factory()->resolved()->create(['title' => '検索語']);
        $filters = ['certification_id' => $cert->id, 'status' => 'resolved', 'keyword' => '検索語'];
        $this->actingAs($student)->get(route('qa-board.index', $filters))->assertOk()
            ->assertViewHas('threads', fn ($threads) => $threads->pluck('id')->all() === [$matched->id]);
        $this->get(route('qa-board.index', ['keyword' => '%']))->assertOk()->assertViewHas('threads', fn ($threads) => $threads->total() === 0);
        $this->get(route('qa-board.index', ['keyword' => '検索語']))->assertOk()->assertViewHas('threads', fn ($threads) => $threads->total() === 3);
        $this->get(route('qa-board.index', ['keyword' => '通常本文']))->assertOk()->assertViewHas('threads', fn ($threads) => $threads->pluck('id')->all() === [$matched->id]);
        $this->getJson(route('qa-board.index', ['status' => 'invalid']))->assertUnprocessable();
    }

    public function test_newest_first_pagination_and_oldest_first_replies(): void
    {
        $student = User::factory()->create();
        $cert = Certification::factory()->published()->create();
        $threads = QaThread::factory()->count(21)->create(['certification_id' => $cert->id, 'user_id' => $student->id, 'created_at' => now()->subDay(), 'title' => 'ページ確認']);
        $expected = $threads->sortByDesc('id')->pluck('id')->all();
        $this->actingAs($student)->get(route('qa-board.index', ['keyword' => 'ページ確認']))->assertOk()
            ->assertViewHas('threads', fn ($rows) => $rows->count() === 20 && $rows->total() === 21 && $rows->pluck('id')->all() === array_slice($expected, 0, 20) && str_contains($rows->nextPageUrl(), 'keyword='));
        $thread = $threads->first();
        $late = QaReply::factory()->create(['qa_thread_id' => $thread->id, 'created_at' => now()]);
        $early = QaReply::factory()->create(['qa_thread_id' => $thread->id, 'created_at' => now()->subDay()]);
        $this->get(route('qa-board.show', $thread))->assertOk()->assertViewHas('thread', fn ($row) => $row->replies->pluck('id')->all() === [$early->id, $late->id]);
    }

    public function test_listing_query_count_does_not_grow_per_thread(): void
    {
        $student = User::factory()->create();
        $cert = Certification::factory()->published()->create();
        QaThread::factory()->create(['certification_id' => $cert->id, 'user_id' => $student->id]);
        $this->actingAs($student)->get(route('qa-board.index'))->assertOk();
        DB::enableQueryLog();
        $this->get(route('qa-board.index'))->assertOk();
        $small = count(DB::getQueryLog());
        QaThread::factory()->count(19)->create(['certification_id' => $cert->id, 'user_id' => $student->id]);
        DB::flushQueryLog();
        $this->get(route('qa-board.index'))->assertOk();
        $large = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame($small, $large);
    }

    public function test_seed_data_covers_published_certifications_and_is_repeatable(): void
    {
        User::factory()->create(['email' => 'student@certify-lms.test']);
        $certifications = Certification::factory()->published()->count(5)->create();
        Certification::factory()->archived()->create();
        $this->seed(QaBoardSeeder::class);
        $this->seed(QaBoardSeeder::class);
        $this->assertSame(25, QaThread::count());
        foreach ($certifications as $certification) {
            $threads = QaThread::where('certification_id', $certification->id)->withCount('replies')->get();
            $this->assertCount(2, $threads->pluck('status')->unique());
            $this->assertTrue($threads->contains('replies_count', 0));
            $this->assertTrue($threads->contains('replies_count', 2));
        }
    }

    public function test_guest_and_non_admin_cannot_access_moderation_routes(): void
    {
        $thread = QaThread::factory()->create();
        $this->get(route('qa-board.index'))->assertRedirect('/login');
        $this->get(route('admin.qa-board.index'))->assertRedirect('/login');
        foreach ([User::factory()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.qa-board.index'))->assertForbidden();
            $this->deleteJson(route('admin.qa-board.destroy', $thread))->assertForbidden();
        }
        $this->assertModelExists($thread);
    }
}
