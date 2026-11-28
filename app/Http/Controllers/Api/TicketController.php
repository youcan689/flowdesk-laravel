<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketCommentedNotification;
use App\Notifications\TicketCreatedNotification;
use App\Notifications\TicketStatusChangedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class TicketController extends Controller
{
    private function member(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->hasCurrentRole('owner', 'agent', 'customer'), 403);

        return $user;
    }

    public function index(Request $request)
    {
        $user = $this->member($request);
        $data = $request->validate(['status' => 'nullable|in:open,in_progress,waiting,resolved']);

        return Ticket::query()->visibleTo($user)
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->with(['requester', 'assignee'])
            ->latest()
            ->paginate(15);
    }

    public function store(Request $request)
    {
        $user = $this->member($request);
        $data = $request->validate([
            'subject' => 'required|string|max:180',
            'description' => 'required|string|max:10000',
            'priority' => 'sometimes|in:low,normal,high,urgent',
            'category' => 'sometimes|in:general,technical,billing,account,feature',
        ]);
        $ticket = $user->organization->tickets()->create($data + [
            'requester_id' => $user->id,
            'number' => 'TK-'.Str::upper(Str::random(8)),
            'status' => 'open',
            'priority' => 'normal',
            'category' => 'general',
        ]);

        $team = $user->organization->members()
            ->wherePivotIn('role', ['owner', 'agent'])
            ->where('users.id', '!=', $user->id)
            ->get();
        if ($team->isNotEmpty()) {
            Notification::send($team, new TicketCreatedNotification($ticket));
        }

        return response()->json($ticket, 201);
    }

    public function show(Request $request, int $ticket)
    {
        $user = $this->member($request);

        return Ticket::query()->visibleTo($user)
            ->with(['requester', 'assignee', 'comments.user'])
            ->findOrFail($ticket);
    }

    public function update(Request $request, int $ticket)
    {
        $user = $this->member($request);
        abort_unless($user->hasCurrentRole('owner', 'agent'), 403);
        $ticket = Ticket::query()->visibleTo($user)->findOrFail($ticket);
        $data = $request->validate([
            'status' => 'sometimes|in:open,in_progress,waiting,resolved',
            'priority' => 'sometimes|in:low,normal,high,urgent',
            'assignee_id' => 'sometimes|nullable|integer',
        ]);
        if (! empty($data['assignee_id'])) {
            abort_unless($user->organization->members()->wherePivotIn('role', ['owner', 'agent'])
                ->where('users.id', $data['assignee_id'])->exists(), 422, 'Assignee must be a support member of this workspace.');
        }
        $oldStatus = $ticket->status;
        $ticket->update($data);
        if ($oldStatus !== $ticket->status && $ticket->requester_id !== $user->id) {
            $ticket->requester->notify(new TicketStatusChangedNotification($ticket));
        }

        return $ticket->fresh(['requester', 'assignee']);
    }

    public function comment(Request $request, int $ticket)
    {
        $user = $this->member($request);
        $ticket = Ticket::query()->visibleTo($user)->with(['requester', 'assignee', 'organization'])->findOrFail($ticket);
        $data = $request->validate(['body' => 'required|string|max:5000']);
        $comment = $ticket->comments()->create(['user_id' => $user->id, 'body' => $data['body']]);

        if ($ticket->requester_id === $user->id) {
            $team = $ticket->organization->members()->wherePivotIn('role', ['owner', 'agent'])
                ->where('users.id', '!=', $user->id)->get();
            if ($team->isNotEmpty()) {
                Notification::send($team, new TicketCommentedNotification($ticket, $user));
            }
        } else {
            $recipients = collect([$ticket->requester, $ticket->assignee])->filter()->unique('id')->reject(fn (User $recipient) => $recipient->id === $user->id);
            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, new TicketCommentedNotification($ticket, $user));
            }
        }

        return response()->json($comment->load('user'), 201);
    }
}
