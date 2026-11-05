@extends('layouts.app', ['title' => $title])

@section('content')
    <livewire:bom.master-view :master="$master" :record-id="$id" />
@endsection
