<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\QaBoard\StoreReplyRequest;
use App\Http\Requests\QaBoard\UpdateReplyRequest;
use App\Models\QaReply;
use App\Models\QaThread;
use App\UseCases\QaBoard\StoreReplyAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class QaReplyController extends Controller
{
    public function store(QaThread $thread, StoreReplyRequest $request, StoreReplyAction $action): RedirectResponse
    {
        $action($request->user(), $thread, $request->validated());

        return redirect()->route('qa-board.show', $thread)->with('success', '回答を投稿しました。');
    }

    public function edit(QaThread $thread, QaReply $reply): View
    {
        $this->authorize('update', $reply);

        return view('qa-thread.reply-edit', compact('thread', 'reply'));
    }

    public function update(QaThread $thread, QaReply $reply, UpdateReplyRequest $request): RedirectResponse
    {
        $reply->update($request->validated());

        return redirect()->route('qa-board.show', $thread)->with('success', '回答を更新しました。');
    }

    public function destroy(QaThread $thread, QaReply $reply): RedirectResponse
    {
        $this->authorize('delete', $reply);
        $reply->delete();

        return redirect()->route(request()->routeIs('admin.*') ? 'admin.qa-board.show' : 'qa-board.show', $thread)->with('success', '回答を削除しました。');
    }
}
