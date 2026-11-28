@extends('layouts.app')
@section('title', '團隊成員')
@section('crumb', '團隊')
@section('content')
<div class="pagehead"><div><div class="muted">管理客服與客戶存取</div><h1>團隊成員</h1></div></div>
<form class="form" method="post" action="{{ route('team.invitations.store') }}">
    @csrf
    <h3>邀請新成員</h3>
    <div class="field"><label>Email</label><input type="email" name="email" value="{{ old('email') }}" required>@error('email')<div class="errors">{{ $message }}</div>@enderror</div>
    <div class="field"><label>角色</label><select name="role"><option value="agent">客服人員</option><option value="customer">客戶</option></select></div>
    <button class="btn primary">寄送七天有效邀請</button>
</form>
<div class="panel"><div class="panel-title">目前成員</div><table class="table"><thead><tr><th>姓名</th><th>Email</th><th>角色</th></tr></thead><tbody>@foreach($members as $member)<tr><td>{{ $member->name }}</td><td>{{ $member->email }}</td><td><span class="badge">{{ $member->pivot->role }}</span></td></tr>@endforeach</tbody></table></div>
<div class="panel"><div class="panel-title">待接受邀請</div>@forelse($invitations as $invitation)<div style="padding:14px 20px;border-bottom:1px solid #edf0f4">{{ $invitation->email }} · {{ $invitation->role }} · 到期 {{ $invitation->expires_at->format('Y/m/d H:i') }}</div>@empty<div class="empty">目前沒有待接受邀請</div>@endforelse</div>
@endsection
