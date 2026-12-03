@extends('layouts.app')

@section('content')
<div class="container">
    <h2>Ad Detail</h2>
    <p>Status: {{ $ad->status }}</p>
    @include('ads.partials.preview', ['ad' => $ad])
    <p><a href="{{ route('ads.edit', $ad) }}">Edit</a> | <a href="{{ route('campaigns.content', $ad->campaign_id) }}">Back to campaign</a></p>
</div>
@endsection
