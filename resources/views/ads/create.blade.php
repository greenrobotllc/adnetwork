@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Create Ad</h2></div>
                <div class="panel-body">
                    <form method="POST" action="{{ route('ads.store') }}" enctype="multipart/form-data" class="form-horizontal">
                        <input type="hidden" name="campaign_id" value="{{ $campaign->id }}">
                        @include('ads.partials.form', ['buttonText' => 'Create Ad'])
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
