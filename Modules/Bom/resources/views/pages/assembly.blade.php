@extends('layouts.app', ['title' => $title])

@section('content')
    @livewire($component, $params)
@endsection
