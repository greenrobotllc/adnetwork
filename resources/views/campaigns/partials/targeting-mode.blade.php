<form method="POST" action="{{ route('campaigns.targeting.update', $campaign) }}" class="form-inline">
    @csrf
    <p>You can either blacklist certain sites or only target certain sites.</p>
    <select name="blacklist_or_targetonly" class="form-control" aria-label="Targeting mode">
        <option value="blacklist" @selected($mode === 'blacklist')>Blacklist</option>
        <option value="targetonly" @selected($mode === 'targetonly')>Target Only</option>
    </select>
    <button type="submit" class="btn btn-default">Save</button>
</form>
<br>
