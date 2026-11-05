@extends('layouts.app', ['title' => 'Manufacturing schedule '.$workOrder->wo_no])

@section('content')
    <livewire:planning.schedule-form :work-order="$workOrder" />
@endsection
