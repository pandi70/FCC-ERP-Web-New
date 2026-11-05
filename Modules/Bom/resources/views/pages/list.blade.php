@extends('layouts.app', ['title' => $title])

@section('content')
    <livewire:bom.master-list :master="$master" />
@endsection
