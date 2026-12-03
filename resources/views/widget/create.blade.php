@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Create Ad Unit</h2></div>
                <div class="panel-body">
                    <form method="POST" action="{{ route('widgets.store') }}" class="form-horizontal">
                        <input type="hidden" name="sid" value="{{ $site->id }}">
                        @include('widget.partials.form', ['buttonText' => 'Create Ad Unit'])
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
