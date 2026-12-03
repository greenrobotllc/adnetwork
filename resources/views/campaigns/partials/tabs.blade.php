<ul class="nav nav-tabs">
    <li role="presentation" @class(['active' => request()->routeIs('campaigns.show')])>
        <a href="{{ route('campaigns.show', $campaign) }}">Performance</a>
    </li>
    <li role="presentation" @class(['active' => request()->routeIs('campaigns.settings')])>
        <a href="{{ route('campaigns.settings', $campaign) }}">Settings</a>
    </li>
    <li role="presentation" @class(['active' => request()->routeIs('campaigns.content')])>
        <a href="{{ route('campaigns.content', $campaign) }}">Content</a>
    </li>
    <li role="presentation" @class(['active' => request()->routeIs('campaigns.targeting')])>
        <a href="{{ route('campaigns.targeting', $campaign) }}">Targeting</a>
    </li>
</ul>
