<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CertificationStatus;
use App\Enums\QaThreadStatus;
use App\Http\Requests\QaBoard\IndexRequest;
use App\Http\Requests\QaBoard\StoreThreadRequest;
use App\Http\Requests\QaBoard\UpdateThreadRequest;
use App\Models\QaThread;
use App\Services\QaBoardAccess;
use App\UseCases\QaBoard\DestroyThreadAction;
use App\UseCases\QaBoard\IndexAction;
use App\UseCases\QaBoard\StoreThreadAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class QaThreadController extends Controller
{
    public function index(IndexRequest $request, IndexAction $action, QaBoardAccess $access): View
    {
        $filters = array_replace(['certification_id' => '', 'status' => '', 'keyword' => ''], array_filter($request->validated(), fn ($value) => $value !== null));

        return view('qa-thread.index', [
            'threads' => $action($request->user(), $filters),
            'filters' => $filters,
            'certifications' => $access->certifications($request->user())->orderBy('name')->get(),
            'publishedStatus' => CertificationStatus::Published,
        ]);
    }

    public function create(QaBoardAccess $access): View
    {
        $this->authorize('create', QaThread::class);

        return view('qa-thread.create', ['certifications' => $access->certifications(auth()->user())->orderBy('name')->get()]);
    }

    public function store(StoreThreadRequest $request, StoreThreadAction $action): RedirectResponse
    {
        $thread = $action($request->user(), $request->validated());

        return redirect()->route('qa-board.show', $thread)->with('success', '質問を投稿しました。');
    }

    public function show(QaThread $thread): View
    {
        $this->authorize('view', $thread);
        $thread->load(['user', 'certification', 'replies' => fn ($query) => $query->with('user')->orderBy('created_at')->orderBy('id')])->loadCount('replies');

        return view('qa-thread.show', ['thread' => $thread, 'publishedStatus' => CertificationStatus::Published]);
    }

    public function edit(QaThread $thread): View
    {
        $this->authorize('update', $thread);

        return view('qa-thread.edit', ['thread' => $thread->load('certification')]);
    }

    public function update(QaThread $thread, UpdateThreadRequest $request): RedirectResponse
    {
        $thread->update($request->validated());

        return redirect()->route('qa-board.show', $thread)->with('success', '質問を更新しました。');
    }

    public function destroy(QaThread $thread, DestroyThreadAction $action): RedirectResponse
    {
        $action(auth()->user(), $thread);

        return redirect()->route(request()->routeIs('admin.*') ? 'admin.qa-board.index' : 'qa-board.index')->with('success', '質問を削除しました。');
    }

    public function resolve(QaThread $thread): RedirectResponse
    {
        $this->authorize('resolve', $thread);
        $thread->update(['status' => QaThreadStatus::Resolved, 'resolved_at' => now()]);

        return redirect()->route('qa-board.show', $thread)->with('success', '質問を解決済にマークしました。');
    }

    public function unresolve(QaThread $thread): RedirectResponse
    {
        $this->authorize('unresolve', $thread);
        $thread->update(['status' => QaThreadStatus::Open, 'resolved_at' => null]);

        return redirect()->route('qa-board.show', $thread)->with('success', '質問を未解決に戻しました。');
    }
}
