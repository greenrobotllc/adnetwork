@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Edit Ad Unit</h2></div>
                <div class="panel-body">
                    <form method="POST" action="{{ route('widgets.update', $widget) }}" class="form-horizontal">
                        @method('PUT')
                        @include('widget.partials.form', ['buttonText' => 'Save'])
                    </form>

                    <hr>
                    <form method="POST" action="{{ route('widgets.destroy', $widget) }}" data-confirm="Delete this widget? Its embed code will stop showing ads.">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">Delete widget</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
