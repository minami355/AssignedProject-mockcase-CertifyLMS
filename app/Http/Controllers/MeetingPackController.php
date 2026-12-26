<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\MeetingPackStatus;
use App\Http\Requests\MeetingPack\IndexRequest;
use App\Http\Requests\MeetingPack\StoreRequest;
use App\Http\Requests\MeetingPack\UpdateRequest;
use App\Models\MeetingPack;
use App\UseCases\MeetingPack\ChangeStatusAction;
use App\UseCases\MeetingPack\DestroyAction;
use App\UseCases\MeetingPack\IndexAction;
use App\UseCases\MeetingPack\StoreAction;
use App\UseCases\MeetingPack\UpdateAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MeetingPackController extends Controller
{
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $filters = $request->validated();

        return view('meeting-pack.management.index', [
            'plans' => $action($filters['keyword'] ?? null, $filters['status'] ?? null),
            'keyword' => $filters['keyword'] ?? '',
            'status' => $filters['status'] ?? '',
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', MeetingPack::class);

        return view('meeting-pack.management.create');
    }

    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $plan = $action($request->user(), $request->validated());

        return redirect()->route('admin.meeting-packs.show', $plan)->with('success', '面談パックを作成しました。');
    }

    public function show(MeetingPack $plan): View
    {
        $this->authorize('view', $plan);

        return view('meeting-pack.management.show', ['plan' => $plan->load(['createdBy', 'updatedBy'])]);
    }

    public function edit(MeetingPack $plan): View
    {
        $this->authorize('update', $plan);

        return view('meeting-pack.management.edit', compact('plan'));
    }

    public function update(MeetingPack $plan, UpdateRequest $request, UpdateAction $action): RedirectResponse
    {
        $action($plan, $request->user(), $request->validated());

        return redirect()->route('admin.meeting-packs.show', $plan)->with('success', '面談パックを更新しました。');
    }

    public function destroy(MeetingPack $plan, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $plan);
        $action($plan);

        return redirect()->route('admin.meeting-packs.index')->with('success', '面談パックを削除しました。');
    }

    public function publish(MeetingPack $plan, Request $request, ChangeStatusAction $action): RedirectResponse
    {
        $this->authorize('publish', $plan);
        $action($plan, $request->user(), MeetingPackStatus::Published);

        return redirect()->route('admin.meeting-packs.show', $plan)->with('success', '面談パックを公開しました。');
    }

    public function archive(MeetingPack $plan, Request $request, ChangeStatusAction $action): RedirectResponse
    {
        $this->authorize('archive', $plan);
        $action($plan, $request->user(), MeetingPackStatus::Archived);

        return redirect()->route('admin.meeting-packs.show', $plan)->with('success', '面談パックをアーカイブしました。');
    }

    public function unarchive(MeetingPack $plan, Request $request, ChangeStatusAction $action): RedirectResponse
    {
        $this->authorize('unarchive', $plan);
        $action($plan, $request->user(), MeetingPackStatus::Draft);

        return redirect()->route('admin.meeting-packs.show', $plan)->with('success', '面談パックを下書きへ戻しました。');
    }
}
