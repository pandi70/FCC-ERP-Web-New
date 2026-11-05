@extends('layouts.app', ['title' => $quoteCustomer ? 'Quote customer '.$quoteCustomer->code : 'New quote customer'])

@section('content')
    <livewire:sales.quote-customer-form :quote-customer="$quoteCustomer" />
@endsection
