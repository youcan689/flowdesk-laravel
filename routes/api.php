<?php

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::middleware('auth:sanctum')->prefix('v1')->group(function () {
    Route::get('/me', fn (Request $request) => $request->user()->only('id', 'name', 'email', 'organization_id'));
    Route::get('/tickets', function (Request $request) {
        $q = Ticket::where('organization_id', $request->user()->organization_id)->with('requester');
        if ($request->filled('status')) {
            $q->where('status', $request->string('status'));
        }

return $q->latest()->paginate(15);
    });
    Route::post('/tickets', function (Request $request) {
        $data = $request->validate(['subject' => 'required|string|max:180', 'description' => 'required|string|max:10000', 'priority' => 'sometimes|in:low,normal,high,urgent', 'category' => 'sometimes|string|max:80']);
        $org = $request->user()->organization;
        $ticket = $org->tickets()->create($data + ['requester_id' => $request->user()->id, 'number' => 'TK-'.Str::upper(Str::random(6))]);

        return response()->json($ticket, 201);
    });
    Route::get('/tickets/{ticket}', fn (Request $request, int $ticket) => Ticket::where('organization_id', $request->user()->organization_id)->with(['requester', 'comments.user'])->findOrFail($ticket));
});
