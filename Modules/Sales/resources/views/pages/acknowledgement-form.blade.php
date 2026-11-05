@extends('layouts.app', ['title' => $workOrder ? 'Order acknowledgement '.$workOrder->wo_no : 'New order acknowledgement'])

@section('content')
    <livewire:sales.acknowledgement-form :work-order="$workOrder" />
@endsection
