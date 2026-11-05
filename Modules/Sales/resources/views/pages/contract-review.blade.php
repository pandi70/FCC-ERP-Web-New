@extends('layouts.app', ['title' => 'Contract review '.$workOrder->wo_no])

@section('content')
    <livewire:sales.contract-review-form :work-order="$workOrder" />
@endsection
