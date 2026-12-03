@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Site "{{ $site->name }}" Settings</h2></div>
                <div class="panel-body">
                    @include('sites.partials.tabs')
                    <br>
                    <form method="POST" action="{{ route('sites.update', $site) }}" class="form-horizontal">
                        @method('PUT')
                        @include('sites.partials.form', ['buttonText' => 'Save'])
                    </form>

                    <hr>
                    <form method="POST" action="{{ route('sites.destroy', $site) }}" data-confirm="Delete this site and all of its widgets?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">Delete site</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
