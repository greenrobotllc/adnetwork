{{-- Report date range filter. Expects $range (App\Support\DateRange). --}}
<form method="GET" class="form-inline date-range pull-right">
    <label class="sr-only" for="start">Start</label>
    <input type="date" class="form-control input-sm" id="start" name="start" value="{{ $range->startString() }}">
    &ndash;
    <label class="sr-only" for="end">End</label>
    <input type="date" class="form-control input-sm" id="end" name="end" value="{{ $range->endString() }}">
    <button type="submit" class="btn btn-default btn-sm">Update</button>
</form>
