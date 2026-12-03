<ul class="nav nav-tabs">
    <li role="presentation" @class(['active' => request()->routeIs('sites.show')])>
        <a href="{{ route('sites.show', $site) }}">Performance</a>
    </li>
    <li role="presentation" @class(['active' => request()->routeIs('sites.settings')])>
        <a href="{{ route('sites.settings', $site) }}">Settings</a>
    </li>
    <li role="presentation" @class(['active' => request()->routeIs('sites.content')])>
        <a href="{{ route('sites.content', $site) }}">Content</a>
    </li>
    <li role="presentation" @class(['active' => request()->routeIs('sites.targeting')])>
        <a href="{{ route('sites.targeting', $site) }}">Targeting</a>
    </li>
</ul>
