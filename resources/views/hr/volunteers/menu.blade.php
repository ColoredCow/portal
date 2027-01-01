<ul class="nav nav-pills">
    <li class="nav-item">
        <a class="nav-item nav-link {{ Request::is('hr/volunteers/opportunities*') ? 'active' : '' }}" href="{{ route('volunteer.opportunities') }}"><i class="fa fa-list-ul"></i>&nbsp;Projects</a>
    </li>
    <li class="nav-item">
        <a class="nav-item nav-link {{ Request::is('hr/applications/volunteer*') ? 'active' : '' }}" href="{{ route('applications.volunteer.index') }}"><i class="fa fa-users"></i>&nbsp;Applications</a>
    </li>
    @can('hr_volunteers_reports.view')
    <li class="nav-item">
        <a class="nav-item nav-link {{ Request::is('hr/volunteers/reports*') ? 'active' : '' }}" href="{{ route('volunteers.reports') }}"><i class="fa fa-pie-chart"></i>&nbsp;Reports</a>
    </li>
    @endcan
    @can('hr_volunteers_campaigns.view')
    <li class="nav-item">
        <a class="nav-item nav-link {{ Request::is('hr/volunteers/campaigns*') ? 'active' : '' }}" href="{{ route('volunteers.campaigns') }}"><i class="fa fa-envelope"></i>&nbsp;Campaigns</a>
    </li>
    @endcan
</ul>
