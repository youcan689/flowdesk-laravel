<p class="muted">邀請寄至 {{ $invitation->email }}，角色：{{ $invitation->role }}。邀請有效至 {{ $invitation->expires_at->format('Y/m/d H:i') }}。</p>
<form method="post" action="{{ route('invitations.accept', $token) }}">@csrf
    @unless(auth()->check())
        <div class="field"><label>姓名</label><input name="name" value="{{ old('name') }}" required>@error('name')<div class="errors">{{ $message }}</div>@enderror</div>
        <div class="field"><label>設定密碼（至少 8 字元）</label><input type="password" name="password" required>@error('password')<div class="errors">{{ $message }}</div>@enderror</div>
        <div class="field"><label>再次輸入密碼</label><input type="password" name="password_confirmation" required></div>
    @endunless
    <button class="btn primary">接受邀請</button>
</form>
