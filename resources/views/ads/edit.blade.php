@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Edit Ad</h2></div>
                <div class="panel-body">
                    <p>Saving changes sends the ad back for review.</p>
                    @include('ads.partials.preview', ['ad' => $ad])
                    <form method="POST" action="{{ route('ads.update', $ad) }}" enctype="multipart/form-data" class="form-horizontal">
                        @method('PUT')
                        @include('ads.partials.form', ['buttonText' => 'Update Ad'])
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
