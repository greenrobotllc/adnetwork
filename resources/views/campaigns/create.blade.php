@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Create Campaign</h2></div>
                <div class="panel-body">
                    <form method="POST" action="{{ route('campaigns.store') }}" class="form-horizontal">
                        @include('campaigns.partials.form', ['buttonText' => 'Create Campaign'])
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
