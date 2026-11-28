@extends('layouts.app')
@section('title', '接受工作區邀請')
@auth
    @section('crumb', '接受邀請')
    @section('content')<div class="form"><h1>加入 {{ $invitation->organization->name }}</h1>@include('invitations._form')</div>@endsection
@else
    @section('guest')<div class="auth"><div class="authbox"><div class="brand" style="color:#182538;padding:0"><b>F</b>flowdesk</div>@include('invitations._form')</div></div>@endsection
@endauth
