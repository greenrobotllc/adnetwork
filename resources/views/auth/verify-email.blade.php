@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h4>Confirm your email</h4></div>
                <div class="panel-body">
                    <p>We sent a link to <strong>{{ $email }}</strong>. Open it to start using {{ config('app.name') }}.
                        It can take a minute to arrive; check your spam folder too.</p>

                    <form method="POST" action="{{ route('verification.send') }}">
                        @csrf
                        <button type="submit" class="btn btn-primary">Send the link again</button>
                    </form>

                    <hr>

                    <h5>Wrong address?</h5>
                    <form method="POST" action="{{ route('account.email') }}" class="form-horizontal">
                        @csrf
                        @method('PUT')
                        <div class="form-group">
                            <label for="email" class="col-sm-3 control-label">Correct email</label>
                            <div class="col-sm-9">
                                <input id="email" type="email" name="email" class="form-control" maxlength="255" value="{{ old('email') }}" required autocomplete="email">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="current_password" class="col-sm-3 control-label">Your password</label>
                            <div class="col-sm-9">
                                <input id="current_password" type="password" name="current_password" class="form-control" required autocomplete="current-password">
                            </div>
                        </div>
                        <div class="form-group">
                            <div class="col-sm-offset-3 col-sm-9">
                                <button type="submit" class="btn btn-default">Change address and resend</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
