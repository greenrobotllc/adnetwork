@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Campaign "{{ $campaign->name }}" Settings</h2></div>
                <div class="panel-body">
                    @include('campaigns.partials.tabs')
                    <br>
                    <form method="POST" action="{{ route('campaigns.update', $campaign) }}" class="form-horizontal">
                        @method('PUT')
                        @include('campaigns.partials.form', ['buttonText' => 'Save'])
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
