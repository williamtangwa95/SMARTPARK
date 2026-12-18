@php
  $currentNavLayout = $navLayout ?? 'top';
  $nextNavLayout = $currentNavLayout === 'sidebar' ? 'top' : 'sidebar';
  $isDropup = $dropup ?? false;
@endphp
<div class="{{ $isDropup ? 'dropup w-100' : 'dropdown mt-2 mt-lg-0' }}">
  <a href="#" class="sp-user-pill d-inline-flex align-items-center gap-2 text-decoration-none text-dark dropdown-toggle {{ $isDropup ? 'w-100' : '' }}" data-bs-toggle="dropdown" aria-expanded="false">
    <span class="sp-user-avatar">
      {{ collect(explode(' ', trim(auth()->user()->name)))->filter()->map(fn($p) => strtoupper(substr($p, 0, 1)))->take(2)->implode('') ?: 'U' }}
    </span>
    <div class="text-start small lh-sm pe-1 text-truncate">
      <div class="fw-semibold text-truncate">{{ auth()->user()->name }}</div>
      <div class="text-muted text-truncate" style="font-size:.72rem;">{{ auth()->user()->getRoleNames()->first() }}</div>
    </div>
  </a>
  <ul class="dropdown-menu {{ $isDropup ? 'w-100 mb-2' : 'dropdown-menu-end mt-2' }} sp-user-menu">
    <li><a class="dropdown-item small py-2" href="{{ route('profile.show') }}"><i class="bi bi-person-circle me-2 text-primary"></i>My Profile</a></li>
    @if(auth()->user()->can('manage business profile') || auth()->user()->can('manage businesses'))
    <li><a class="dropdown-item small py-2" href="{{ route('business.edit') }}"><i class="bi bi-building-gear me-2 text-primary"></i>Business Profile</a></li>
    @endif
    <li><a class="dropdown-item small py-2" href="{{ route('profile.show') }}#password-section"><i class="bi bi-shield-lock me-2 text-primary"></i>Change Password</a></li>
    @if(auth()->user()->isSuperAdmin())
    <li><hr class="dropdown-divider my-1"></li>
    <li>
      <form method="POST" action="{{ route('settings.navigation-layout') }}">
        @csrf
        <input type="hidden" name="layout" value="{{ $nextNavLayout }}">
        <button type="submit" class="dropdown-item small py-2 text-primary fw-semibold">
          <i class="bi {{ $nextNavLayout === 'sidebar' ? 'bi-layout-sidebar' : 'bi-layout-navbar' }} me-2"></i>
          {{ $nextNavLayout === 'sidebar' ? 'Switch to Left Sidebar' : 'Switch to Top Navbar' }}
        </button>
      </form>
    </li>
    @endif
    <li><hr class="dropdown-divider my-1"></li>
    <li>
      <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="dropdown-item small py-2 text-danger"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</button>
      </form>
    </li>
  </ul>
</div>
