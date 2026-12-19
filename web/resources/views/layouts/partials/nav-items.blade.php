<li class="nav-item">
  <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
    <i class="bi bi-speedometer2"></i><span>Dashboard</span>
  </a>
</li>
@if(auth()->user()->can('register vehicle entry') || auth()->user()->can('process vehicle exit'))
<li class="nav-item">
  <a class="nav-link {{ request()->routeIs('gate.*') ? 'active' : '' }}" href="{{ route('gate.scan') }}">
    <i class="bi bi-upc-scan"></i><span>Scan</span>
  </a>
</li>
@endif
<li class="nav-item">
  <a class="nav-link {{ request()->routeIs('locations.*') ? 'active' : '' }}" href="{{ route('locations.index') }}">
    <i class="bi bi-geo-alt"></i><span>Locations</span>
  </a>
</li>
@if(auth()->user()->isSuperAdmin())
<li class="nav-item">
  <a class="nav-link {{ request()->routeIs('cameras.*') ? 'active' : '' }}" href="{{ route('cameras.index') }}">
    <i class="bi bi-camera-video"></i><span>Cameras</span>
  </a>
</li>
@endif
@if(auth()->user()->can('manage rates') || auth()->user()->can('manage vehicle categories'))
<li class="nav-item">
  <a class="nav-link {{ request()->routeIs('catalog.*') ? 'active' : '' }}" href="{{ route('catalog.index') }}">
    <i class="bi bi-sliders"></i><span>Rates &amp; Capacity</span>
  </a>
</li>
@endif
@if(auth()->user()->can('manage attendants') || auth()->user()->can('manage managers'))
<li class="nav-item">
  <a class="nav-link {{ request()->routeIs('staff.*') ? 'active' : '' }}" href="{{ route('staff.index') }}">
    <i class="bi bi-people"></i><span>Staff</span>
  </a>
</li>
@endif
@if(auth()->user()->can('view location reports') || auth()->user()->can('view consolidated reports'))
<li class="nav-item">
  <a class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}">
    <i class="bi bi-file-earmark-bar-graph"></i><span>Reports</span>
  </a>
</li>
@endif
@if(auth()->user()->isSuperAdmin())
<li class="nav-item">
  <a class="nav-link {{ request()->routeIs('settings.*') ? 'active' : '' }}" href="{{ route('settings.index') }}">
    <i class="bi bi-gear"></i><span>Settings</span>
  </a>
</li>
@endif
