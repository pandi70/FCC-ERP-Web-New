@extends('layouts.app', ['title' => $user ? 'User '.$user->username : 'New user'])

@section('content')
    <livewire:core.user-form :user="$user" />
@endsection
