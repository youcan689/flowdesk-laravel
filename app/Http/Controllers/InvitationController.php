<?php

namespace App\Http\Controllers;

use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InvitationController extends Controller
{
    private function invitation(string $token): OrganizationInvitation
    {
        $invitation = OrganizationInvitation::with('organization')
            ->where('token_hash', hash('sha256', $token))
            ->firstOrFail();
        abort_unless($invitation->isUsable(), 410, '此邀請已過期或已使用。');

        return $invitation;
    }

    public function show(Request $request, string $token)
    {
        $invitation = $this->invitation($token);
        if ($request->user() && strcasecmp($request->user()->email, $invitation->email) !== 0) {
            abort(403, '請使用收到邀請的 Email 登入。');
        }

        return view('invitations.accept', compact('invitation', 'token'));
    }

    public function accept(Request $request, string $token)
    {
        $invitation = $this->invitation($token);
        $existing = User::where('email', $invitation->email)->first();

        if ($existing && ! $request->user()) {
            return redirect()->guest(route('login'))->with('success', '請先登入邀請所使用的帳號，再開啟邀請連結。');
        }
        if ($request->user() && strcasecmp($request->user()->email, $invitation->email) !== 0) {
            abort(403, '請使用收到邀請的 Email 登入。');
        }
        if ($existing && $existing->organization_id && (int) $existing->organization_id !== (int) $invitation->organization_id) {
            return back()->withErrors(['email' => '此 MVP 每個帳號目前只能加入一個工作區，請使用另一個 Email。']);
        }

        $data = $request->validate([
            'name' => ($existing ? 'nullable' : 'required').'|string|max:120',
            'password' => $existing ? 'nullable|string' : 'required|string|min:8|confirmed',
        ]);

        $user = DB::transaction(function () use ($existing, $data, $invitation) {
            $user = $existing ?? User::create([
                'organization_id' => $invitation->organization_id,
                'name' => $data['name'],
                'email' => $invitation->email,
                'password' => $data['password'],
            ]);
            $user->update(['organization_id' => $invitation->organization_id]);
            $user->organizations()->syncWithoutDetaching([
                $invitation->organization_id => ['role' => $invitation->role],
            ]);
            $invitation->update(['accepted_at' => now()]);

            return $user;
        });

        if (! $request->user()) {
            Auth::login($user);
        }
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', '你已加入 '.$invitation->organization->name.'。');
    }
}
