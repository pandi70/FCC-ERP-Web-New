@extends('layouts.app', ['title' => $customer ? 'Customer '.$customer->code : 'New customer'])

@section('content')
    <livewire:core.customer-form :customer="$customer" />
@endsection
