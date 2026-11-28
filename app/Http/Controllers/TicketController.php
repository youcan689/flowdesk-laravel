<?php

namespace App\Http\Controllers;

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
    private function authorizeMember(User $user): void
    {
        abort_unless($user->hasCurrentRole('owner', 'agent', 'customer'), 403);
    }

    private function authorizeStaff(User $user): void
    {
        abort_unless($user->hasCurrentRole('owner', 'agent'), 403);
    }

    private function scoped(Request $request)
    {
        return Ticket::query()->visibleTo($request->user());
    }

    private function notifySupportTeam(Ticket $ticket, User $except, bool $reply = false): void
    {
        $recipients = $ticket->organization->members()
            ->wherePivotIn('role', ['owner', 'agent'])
            ->where('users.id', '!=', $except->id)
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, $reply
                ? new TicketCommentedNotification($ticket, $except)
                : new TicketCreatedNotification($ticket));
        }
    }

    public function index(Request $request)
    {
        $this->authorizeMember($request->user());
        $data = $request->validate(['status' => 'nullable|in:open,in_progress,waiting,resolved', 'q' => 'nullable|string|max:120']);
        $query = $this->scoped($request)->with(['requester', 'assignee']);

        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (! empty($data['q'])) {
            $query->where(fn ($builder) => $builder
                ->where('subject', 'like', '%'.$data['q'].'%')
                ->orWhere('number', 'like', '%'.$data['q'].'%'));
        }

        return view('tickets.index', ['tickets' => $query->latest()->paginate(10)->withQueryString()]);
    }

    public function create(Request $request)
    {
        $this->authorizeMember($request->user());

        return view('tickets.create');
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $this->authorizeMember($user);
        $data = $request->validate([
            'subject' => 'required|string|max:180',
            'description' => 'required|string|max:10000',
            'priority' => 'required|in:low,normal,high,urgent',
            'category' => 'required|in:general,technical,billing,account,feature',
        ]);
        $ticket = $user->organization->tickets()->create($data + [
            'requester_id' => $user->id,
            'number' => 'TK-'.Str::upper(Str::random(8)),
        ]);

        $this->notifySupportTeam($ticket, $user);

        return redirect()->route('tickets.show', $ticket)->with('success', '工單已建立');
    }

    public function show(Request $request, int $ticket)
    {
        $this->authorizeMember($request->user());
        $ticket = $this->scoped($request)->with(['requester', 'assignee', 'comments.user'])->findOrFail($ticket);

        return view('tickets.show', compact('ticket'));
    }

    public function edit(Request $request, int $ticket)
    {
        $this->authorizeStaff($request->user());
        $ticket = $this->scoped($request)->with('organization.members')->findOrFail($ticket);

        return view('tickets.edit', compact('ticket'));
    }

    public function update(Request $request, int $ticket)
    {
        $this->authorizeStaff($request->user());
        $ticket = $this->scoped($request)->findOrFail($ticket);
        $data = $request->validate([
            'subject' => 'required|string|max:180',
            'description' => 'required|string|max:10000',
            'priority' => 'required|in:low,normal,high,urgent',
            'status' => 'required|in:open,in_progress,waiting,resolved',
            'category' => 'required|in:general,technical,billing,account,feature',
            'assignee_id' => 'nullable|integer',
        ]);

        if (! empty($data['assignee_id'])) {
            abort_unless($ticket->organization->members()
                ->wherePivotIn('role', ['owner', 'agent'])
                ->where('users.id', $data['assignee_id'])
                ->exists(), 422, '指派對象必須是此工作區的客服成員。');
        }

        $oldStatus = $ticket->status;
        $ticket->update($data);

        if ($oldStatus !== $ticket->status && $ticket->requester_id !== $request->user()->id) {
            $ticket->requester->notify(new TicketStatusChangedNotification($ticket));
        }

        return redirect()->route('tickets.show', $ticket)->with('success', '工單已更新');
    }

    public function comment(Request $request, int $ticket)
    {
        $user = $request->user();
        $this->authorizeMember($user);
        $ticket = $this->scoped($request)->with(['requester', 'assignee', 'organization'])->findOrFail($ticket);
        $data = $request->validate(['body' => 'required|string|max:5000']);
        $ticket->comments()->create(['user_id' => $user->id, 'body' => $data['body']]);

        if ($ticket->requester_id === $user->id) {
            $this->notifySupportTeam($ticket, $user, true);
        } else {
            $recipients = collect([$ticket->requester, $ticket->assignee])
                ->filter()
                ->unique('id')
                ->reject(fn (User $recipient) => $recipient->id === $user->id);
            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, new TicketCommentedNotification($ticket, $user));
            }
        }

        return back()->with('success', '回覆已新增');
    }
}
