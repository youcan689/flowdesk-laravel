<?php

namespace App\Http\Controllers;

use App\Models\OrganizationInvitation;
use App\Notifications\TeamInvitationNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class TeamController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->hasCurrentRole('owner'), 403);
        $organization = $request->user()->organization;

        return view('team.index', [
            'members' => $organization->members()->orderBy('name')->get(),
            'invitations' => $organization->invitations()->whereNull('accepted_at')->latest()->get(),
        ]);
    }

    public function invite(Request $request)
    {
        abort_unless($request->user()->hasCurrentRole('owner'), 403);
        $data = $request->validate([
            'email' => 'required|email|max:255|unique:users,email',
            'role' => 'required|in:agent,customer',
        ]);
        $organization = $request->user()->organization;
        $existing = $organization->invitations()
            ->where('email', $data['email'])
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->exists();
        if ($existing) {
            return back()->withErrors(['email' => '此 Email 已有尚未使用的邀請。'])->withInput();
        }

        $token = Str::random(64);
        $invitation = OrganizationInvitation::create([
            'organization_id' => $organization->id,
            'invited_by_id' => $request->user()->id,
            'email' => $data['email'],
            'role' => $data['role'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
        ]);

        Notification::route('mail', $invitation->email)
            ->notify(new TeamInvitationNotification($invitation, $token));

        return back()->with('success', '邀請信已排入寄送佇列，有效期限為 7 天。');
    }
}
