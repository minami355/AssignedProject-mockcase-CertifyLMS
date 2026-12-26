<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ManagementTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => '追加面談パック',
            'meeting_count' => 5,
            'price' => 15000,
        ], $overrides);
    }

    public function test_admin_can_open_all_provided_screens_with_empty_purchase_history(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $plan = MeetingPack::factory()->create();

        $this->get(route('admin.meeting-packs.index'))->assertOk()->assertSee($plan->name);
        $this->get(route('admin.meeting-packs.create'))->assertOk();
        $this->get(route('admin.meeting-packs.edit', $plan))->assertOk()->assertSee($plan->name);
        $this->get(route('admin.meeting-packs.show', $plan))->assertOk()->assertSee('購入履歴');
    }

    public function test_create_forces_draft_and_records_admin_and_default_sort_order(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->payload([
            'status' => 'published',
            'created_by_user_id' => $other->id,
            'updated_by_user_id' => $other->id,
            'sort_order' => '',
            'price' => 0,
        ]));
        $plan = MeetingPack::sole();

        $response->assertRedirect(route('admin.meeting-packs.show', $plan))
            ->assertSessionHas('success', '面談パックを作成しました。');
        $this->assertSame(MeetingPackStatus::Draft, $plan->status);
        $this->assertSame(0, $plan->price);
        $this->assertSame(0, $plan->sort_order);
        $this->assertSame($admin->id, $plan->created_by_user_id);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_published_pack_can_be_edited_without_changing_status_or_creator(): void
    {
        $plan = MeetingPack::factory()->published()->create();
        $admin = User::factory()->admin()->create();
        $creator = $plan->created_by_user_id;

        $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $plan), $this->payload([
            'meeting_count' => 100,
            'price' => 1000000,
            'status' => 'draft',
            'created_by_user_id' => $admin->id,
        ]))->assertRedirect(route('admin.meeting-packs.show', $plan))
            ->assertSessionHas('success', '面談パックを更新しました。');

        $plan->refresh();
        $this->assertSame(MeetingPackStatus::Published, $plan->status);
        $this->assertSame(100, $plan->meeting_count);
        $this->assertSame(1000000, $plan->price);
        $this->assertSame($creator, $plan->created_by_user_id);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
        $this->assertSame(0, $plan->sort_order);
    }

    /** @dataProvider invalidInputs */
    public function test_invalid_values_are_rejected_on_both_create_and_update(string $field, mixed $value): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $plan = MeetingPack::factory()->create();
        $original = $plan->fresh()->getRawOriginal();
        $payload = $this->payload([$field => $value]);

        $this->post(route('admin.meeting-packs.store'), $payload)->assertSessionHasErrors($field);
        $this->patch(route('admin.meeting-packs.update', $plan), $payload)->assertSessionHasErrors($field);
        $this->assertDatabaseCount('meeting_packs', 1);
        $this->assertSame($original, $plan->fresh()->getRawOriginal());
    }

    public static function invalidInputs(): array
    {
        return [
            'missing name' => ['name', ''],
            'long name' => ['name', str_repeat('あ', 101)],
            'long description' => ['description', str_repeat('あ', 2001)],
            'long price id' => ['stripe_price_id', str_repeat('a', 256)],
            'missing count' => ['meeting_count', null],
            'zero count' => ['meeting_count', 0],
            'large count' => ['meeting_count', 101],
            'fraction count' => ['meeting_count', 1.5],
            'missing price' => ['price', null],
            'negative price' => ['price', -1],
            'large price' => ['price', 1000001],
            'fraction price' => ['price', 1.5],
            'negative order' => ['sort_order', -1],
            'fraction order' => ['sort_order', 1.5],
            'order exceeds column' => ['sort_order', '4294967296'],
        ];
    }

    public function test_string_limits_and_optional_duplicate_price_ids_are_accepted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $payload = $this->payload([
            'name' => str_repeat('あ', 100),
            'description' => str_repeat('あ', 2000),
            'stripe_price_id' => str_repeat('x', 255),
            'meeting_count' => 1,
            'sort_order' => 4294967295,
        ]);

        $this->post(route('admin.meeting-packs.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('admin.meeting-packs.store'), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('meeting_packs', 2);
    }

    public function test_lifecycle_returns_archived_pack_to_draft_before_publishing_again(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $plan = MeetingPack::factory()->create(['stripe_price_id' => null]);

        foreach ([
            ['publish', MeetingPackStatus::Published, '面談パックを公開しました。'],
            ['archive', MeetingPackStatus::Archived, '面談パックをアーカイブしました。'],
            ['unarchive', MeetingPackStatus::Draft, '面談パックを下書きへ戻しました。'],
            ['publish', MeetingPackStatus::Published, '面談パックを公開しました。'],
        ] as [$operation, $status, $message]) {
            $response = $this->post(route('admin.meeting-packs.'.$operation, $plan));
            $response->assertRedirect(route('admin.meeting-packs.show', $plan))->assertSessionHas('success', $message);
            $this->assertSame($status, $plan->refresh()->status);
            $this->assertSame($admin->id, $plan->updated_by_user_id);
            $this->followRedirects($response)->assertOk()->assertSee($message);
        }
    }

    /** @dataProvider invalidTransitions */
    public function test_invalid_state_transitions_do_not_change_data(string $status, string $operation, string $message): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $plan = MeetingPack::factory()->create(['status' => $status]);
        $url = route('admin.meeting-packs.show', $plan);
        $original = $plan->fresh()->getRawOriginal();

        $this->from($url)->post(route('admin.meeting-packs.'.$operation, $plan))
            ->assertRedirect($url)->assertSessionHas('error', $message);
        $this->postJson(route('admin.meeting-packs.'.$operation, $plan))
            ->assertStatus(409)->assertJsonPath('message', $message);
        $this->assertSame($original, $plan->fresh()->getRawOriginal());
    }

    public static function invalidTransitions(): array
    {
        return [
            ['published', 'publish', '下書きの面談パックのみ公開できます。'],
            ['archived', 'publish', '下書きの面談パックのみ公開できます。'],
            ['draft', 'archive', '公開中の面談パックのみアーカイブできます。'],
            ['archived', 'archive', '公開中の面談パックのみアーカイブできます。'],
            ['draft', 'unarchive', 'アーカイブ済みの面談パックのみ下書きへ戻せます。'],
            ['published', 'unarchive', 'アーカイブ済みの面談パックのみ下書きへ戻せます。'],
        ];
    }

    public function test_draft_and_archived_packs_can_be_physically_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach ([MeetingPackStatus::Draft, MeetingPackStatus::Archived] as $status) {
            $plan = MeetingPack::factory()->create(['status' => $status]);
            $this->delete(route('admin.meeting-packs.destroy', $plan))
                ->assertRedirect(route('admin.meeting-packs.index'))
                ->assertSessionHas('success', '面談パックを削除しました。');
            $this->assertModelMissing($plan);
        }
    }

    public function test_published_delete_is_rejected_and_button_is_hidden(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $plan = MeetingPack::factory()->published()->create();
        $url = route('admin.meeting-packs.show', $plan);

        $this->get($url)->assertOk()->assertDontSee('name="_method" value="DELETE"', false);
        $this->from($url)->delete(route('admin.meeting-packs.destroy', $plan))->assertRedirect($url)
            ->assertSessionHas('error', '公開中の面談パックは削除できません。先に下書きに戻すか、アーカイブしてください。');
        $this->assertModelExists($plan);
    }

    public function test_index_prioritizes_published_then_sort_order_then_newest(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $draft = MeetingPack::factory()->draft()->create(['sort_order' => 0]);
        $archived = MeetingPack::factory()->archived()->create(['sort_order' => 1]);
        $old = MeetingPack::factory()->published()->create(['sort_order' => 5, 'created_at' => now()->subDays(2)]);
        $new = MeetingPack::factory()->published()->create(['sort_order' => 5, 'created_at' => now()->subDay()]);
        $first = MeetingPack::factory()->published()->create(['sort_order' => 4]);

        $response = $this->get(route('admin.meeting-packs.index'))->assertOk();
        $this->assertSame([$first->id, $new->id, $old->id, $draft->id, $archived->id], $response->viewData('plans')->pluck('id')->all());
    }

    public function test_filters_combine_and_pagination_preserves_them(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        MeetingPack::factory()->published()->count(21)->create(['name' => '検索対象']);
        MeetingPack::factory()->draft()->create(['name' => '検索対象']);
        MeetingPack::factory()->published()->create(['name' => '別の名前']);
        $filters = ['keyword' => '対象', 'status' => 'published'];

        $response = $this->get(route('admin.meeting-packs.index', $filters))->assertOk();
        $plans = $response->viewData('plans');
        $this->assertSame(21, $plans->total());
        $this->assertCount(20, $plans);
        parse_str(parse_url($plans->nextPageUrl(), PHP_URL_QUERY), $query);
        $this->assertSame('対象', $query['keyword']);
        $this->assertSame('published', $query['status']);
        $this->get($plans->nextPageUrl())->assertOk()->assertViewHas('plans', fn ($page) => $page->count() === 1);

        foreach (MeetingPackStatus::cases() as $status) {
            $this->get(route('admin.meeting-packs.index', ['status' => $status->value]))->assertOk()
                ->assertViewHas('plans', fn ($page) => $page->every(fn ($plan) => $plan->status === $status));
        }
        $this->get(route('admin.meeting-packs.index', ['keyword' => '存在しない']))
            ->assertOk()->assertSee('該当する面談パックがありません');
    }

    public function test_search_treats_wildcards_as_literal_and_only_searches_name(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $match = MeetingPack::factory()->create(['name' => '100%_パック']);
        MeetingPack::factory()->create(['name' => '100AAパック', 'description' => '100%_パック']);
        $this->get(route('admin.meeting-packs.index', ['keyword' => '100%_']))->assertOk()
            ->assertViewHas('plans', fn ($plans) => $plans->pluck('id')->all() === [$match->id]);
    }

    public function test_malformed_filters_are_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson(route('admin.meeting-packs.index', ['status' => 'invalid']))
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson(route('admin.meeting-packs.index', ['keyword' => ['invalid']]))
            ->assertUnprocessable()->assertJsonValidationErrors('keyword');
    }

    public function test_other_roles_are_forbidden_on_every_endpoint_and_policy(): void
    {
        $plan = MeetingPack::factory()->create();
        foreach ([User::factory()->student()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user);
            foreach ([
                ['GET', 'index', []], ['GET', 'create', []], ['POST', 'store', []],
                ['GET', 'show', [$plan]], ['GET', 'edit', [$plan]], ['PATCH', 'update', [$plan]],
                ['DELETE', 'destroy', [$plan]], ['POST', 'publish', [$plan]],
                ['POST', 'archive', [$plan]], ['POST', 'unarchive', [$plan]],
            ] as [$method, $route, $parameters]) {
                $this->call($method, route('admin.meeting-packs.'.$route, $parameters), $this->payload())->assertForbidden();
            }
            foreach (['viewAny', 'create'] as $ability) {
                $this->assertFalse(Gate::forUser($user)->allows($ability, MeetingPack::class));
            }
            foreach (['view', 'update', 'delete', 'publish', 'archive', 'unarchive'] as $ability) {
                $this->assertFalse(Gate::forUser($user)->allows($ability, $plan));
            }
        }
        $this->assertDatabaseCount('meeting_packs', 1);
        $this->assertSame(MeetingPackStatus::Draft, $plan->refresh()->status);
    }

    public function test_guest_is_redirected_and_unknown_pack_returns_404_for_admin(): void
    {
        $this->get(route('admin.meeting-packs.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/meeting-packs/01AAAAAAAAAAAAAAAAAAAAAAAA')->assertNotFound();
    }
}
