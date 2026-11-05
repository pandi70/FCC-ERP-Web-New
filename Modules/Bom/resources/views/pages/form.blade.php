@extends('layouts.app', ['title' => $title])

@section('content')
    <livewire:bom.master-form :master="$master" :record-id="$id" />
@endsection
