@extends('layouts.app')
@section('title', '通知')
@section('crumb', '通知')
@section('content')
<div class="pagehead"><div><div class="muted">工單動態與團隊訊息</div><h1>通知</h1></div><form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="btn">全部標示為已讀</button></form></div>
<div class="panel">@forelse($notifications as $notification)<div style="padding:17px 20px;border-bottom:1px solid #edf0f4;{{ $notification->read_at ? '' : 'background:#f6f8ff' }}"><strong>{{ $notification->data['title'] ?? 'Flowdesk 通知' }}</strong><div class="muted">{{ $notification->data['message'] ?? '' }}</div>@if(!empty($notification->data['url']))<a class="btn" style="margin-top:10px" href="{{ $notification->data['url'] }}">查看</a>@endif<div class="muted" style="font-size:12px;margin-top:6px">{{ $notification->created_at->diffForHumans() }}</div></div>@empty<div class="empty">目前沒有通知</div>@endforelse<div class="pagination">{{ $notifications->links() }}</div></div>
@endsection
