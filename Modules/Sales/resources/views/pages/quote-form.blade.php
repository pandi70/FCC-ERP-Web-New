@extends('layouts.app', ['title' => $quote ? 'Quote '.$quote->displayNo() : 'New quote'])

@section('content')
    <livewire:sales.quote-form :quote="$quote" />
@endsection
