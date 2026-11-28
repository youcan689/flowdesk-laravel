<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $tickets = Ticket::where('organization_id', $request->user()->organization_id);

        return view('dashboard', ['stats' => ['total' => (clone $tickets)->count(), 'open' => (clone $tickets)->whereIn('status', ['open', 'in_progress'])->count(), 'urgent' => (clone $tickets)->where('priority', 'urgent')->whereNot('status', 'resolved')->count(), 'resolved' => (clone $tickets)->where('status', 'resolved')->count()], 'recent' => (clone $tickets)->with('requester')->latest()->limit(6)->get()]);
    }
}
