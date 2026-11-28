<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TicketController extends Controller
{
    private function scoped(Request $request)
    {
        return Ticket::where('organization_id', $request->user()->organization_id);
    }

    public function index(Request $request)
    {
        $q = $this->scoped($request)->with('requester');
        if ($request->filled('status')) {
            $q->where('status', $request->string('status'));
        } if ($request->filled('q')) {
            $q->where(fn ($w) => $w->where('subject', 'like', '%'.$request->q.'%')->orWhere('number', 'like', '%'.$request->q.'%'));
        }

return view('tickets.index', ['tickets' => $q->latest()->paginate(10)->withQueryString()]);
    }

    public function create()
    {
        return view('tickets.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['subject' => 'required|string|max:180', 'description' => 'required|string|max:10000', 'priority' => 'required|in:low,normal,high,urgent', 'category' => 'required|string|max:80']);
        $org = $request->user()->organization;
        $ticket = $org->tickets()->create($data + ['requester_id' => $request->user()->id, 'number' => 'TK-'.Str::upper(Str::random(6))]);

        return redirect()->route('tickets.show', $ticket)->with('success', '工單已建立');
    }

    public function show(Request $request, int $ticket)
    {
        $ticket = $this->scoped($request)->with(['requester', 'assignee', 'comments.user'])->findOrFail($ticket);

        return view('tickets.show', compact('ticket'));
    }

    public function edit(Request $request, int $ticket)
    {
        $ticket = $this->scoped($request)->findOrFail($ticket);

        return view('tickets.edit', compact('ticket'));
    }

    public function update(Request $request, int $ticket)
    {
        $ticket = $this->scoped($request)->findOrFail($ticket);
        $data = $request->validate(['subject' => 'required|string|max:180', 'description' => 'required|string|max:10000', 'priority' => 'required|in:low,normal,high,urgent', 'status' => 'required|in:open,in_progress,waiting,resolved', 'category' => 'required|string|max:80']);
        $ticket->update($data);

        return redirect()->route('tickets.show', $ticket)->with('success', '工單已更新');
    }

    public function comment(Request $request, int $ticket)
    {
        $ticket = $this->scoped($request)->findOrFail($ticket);
        $data = $request->validate(['body' => 'required|string|max:5000']);
        $ticket->comments()->create(['user_id' => $request->user()->id, 'body' => $data['body']]);

        return back()->with('success','回覆已新增');
    }
}
