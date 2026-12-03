@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Add Site or App</h2></div>
                <div class="panel-body">
                    <form method="POST" action="{{ route('sites.store') }}" class="form-horizontal">
                        @include('sites.partials.form', ['buttonText' => 'Add Site'])
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
