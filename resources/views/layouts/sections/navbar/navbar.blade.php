@php
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
$containerNav = ($configData['contentLayout'] === 'compact') ? 'container-xxl' : 'container-fluid';
$navbarDetached = ($navbarDetached ?? '');
$navbarUserPhotoUrl = (Auth::check() && Auth::user() instanceof \App\Models\User && Auth::user()->photo)
  ? Storage::disk('public')->url(Auth::user()->photo)
  : asset('assets/img/avatars/1.png');
@endphp

<!-- Navbar -->
@if(isset($navbarDetached) && $navbarDetached == 'navbar-detached')
<nav class="layout-navbar {{$containerNav}} navbar navbar-expand-xl {{$navbarDetached}} align-items-center bg-navbar-theme" id="layout-navbar">
  @endif
  @if(isset($navbarDetached) && $navbarDetached == '')
  <nav class="layout-navbar navbar navbar-expand-xl align-items-center bg-navbar-theme" id="layout-navbar">
    <div class="{{$containerNav}}">
      @endif

      <!--  Brand demo (display only for navbar-full and hide on below xl) -->
      @if(isset($navbarFull))
        <div class="navbar-brand app-brand demo d-none d-xl-flex py-0 me-4">
          <a href="{{url('/')}}" class="app-brand-link">
            @include('_partials.brand')
          </a>
          @if(isset($menuHorizontal))
            <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto d-xl-none">
              <i class="ti ti-x ti-md align-middle"></i>
            </a>
          @endif
        </div>
      @endif

      <!-- ! Not required for layout-without-menu -->
      @if(!isset($navbarHideToggle))
        <div class="layout-menu-toggle navbar-nav align-items-xl-center me-3 me-xl-0{{ isset($menuHorizontal) ? ' d-xl-none ' : '' }} {{ isset($contentNavbar) ?' d-xl-none ' : '' }}">
          <a class="nav-item nav-link px-0 me-xl-4" href="javascript:void(0)">
            <i class="ti ti-menu-2 ti-md"></i>
          </a>
        </div>
      @endif

      <div class="navbar-nav-right d-flex align-items-center" id="navbar-collapse">

        <!-- Current date & time — pinned to the opposite end of the bar from the icon cluster (client preference; the FRD just lists it first) -->
        <small class="gcm-navbar-datetime text-nowrap"><i class="ti ti-calendar-time" aria-hidden="true"></i><span id="navbar-datetime"></span></small>

       <ul class="navbar-nav flex-row align-items-center ms-auto">
          <!-- Language -->
          <li class="nav-item dropdown-language dropdown">
            <a class="nav-link btn btn-text-secondary btn-icon rounded-pill dropdown-toggle hide-arrow" href="javascript:void(0);" data-bs-toggle="dropdown">
              <i class='ti ti-language rounded-circle ti-md'></i>
            </a>
            <ul class="dropdown-menu dropdown-menu-end">
              <li>
                <a class="dropdown-item {{ app()->getLocale() === 'en' ? 'active' : '' }}" href="{{url('lang/en')}}" data-language="en" data-text-direction="ltr">
                  <span>English</span>
                </a>
              </li>
              <li>
                <a class="dropdown-item {{ app()->getLocale() === 'ar' ? 'active' : '' }}" href="{{url('lang/ar')}}" data-language="ar" data-text-direction="rtl">
                  <span>Arabic</span>
                </a>
              </li>
            </ul>
          </li>
          <!--/ Language -->

          @if($configData['hasCustomizer'] == true)
            <!-- Style Switcher -->
            <li class="nav-item dropdown-style-switcher dropdown">
              <a class="nav-link btn btn-text-secondary btn-icon rounded-pill dropdown-toggle hide-arrow" href="javascript:void(0);" data-bs-toggle="dropdown">
                <i class='ti ti-md'></i>
              </a>
              <ul class="dropdown-menu dropdown-menu-end dropdown-styles">
                <li>
                  <a class="dropdown-item" href="javascript:void(0);" data-theme="light">
                    <span class="align-middle"><i class='ti ti-sun ti-md me-3'></i>Light</span>
                  </a>
                </li>
                <li>
                  <a class="dropdown-item" href="javascript:void(0);" data-theme="dark">
                    <span class="align-middle"><i class="ti ti-moon-stars ti-md me-3"></i>Dark</span>
                  </a>
                </li>
                <li>
                  <a class="dropdown-item" href="javascript:void(0);" data-theme="system">
                    <span class="align-middle"><i class="ti ti-device-desktop-analytics ti-md me-3"></i>System</span>
                  </a>
                </li>
              </ul>
            </li>
            <!-- / Style Switcher -->
          @endif

          {{--
            Notification bell (part 8.2): for a tenant user it is live — the latest five notifications and how many are
            unread, from /api/v1/notifications/latest (resources/js/gcm-notifications.js; ordinary notifications, not
            instant ones). The Platform (Super Admin) has none, so it keeps the empty state.
          --}}
          @php
            $bellLive = Auth::check() && Auth::user() instanceof \App\Models\User;
          @endphp
          <li class="nav-item dropdown-notifications navbar-dropdown dropdown me-3 me-xl-2" @if ($bellLive) id="gcm-bell" @endif>
            <a class="nav-link btn btn-text-secondary btn-icon rounded-pill dropdown-toggle hide-arrow" href="javascript:void(0);" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="{{ __('Notifications') }}">
              <span class="position-relative">
                <i class="ti ti-bell ti-md"></i>
                @if ($bellLive)
                  <span class="badge rounded-pill bg-danger badge-dot badge-notifications d-none" id="gcm-bell-dot"></span>
                @endif
              </span>
            </a>
            <ul class="dropdown-menu dropdown-menu-end p-0">
              <li class="dropdown-menu-header border-bottom">
                <div class="dropdown-header d-flex align-items-center py-3">
                  <h6 class="mb-0 me-auto">{{ __('Notifications') }}</h6>
                  @if ($bellLive)
                    <span class="badge bg-label-primary me-2 d-none" id="gcm-bell-count"></span>
                    <a href="javascript:void(0);" class="small d-none" id="gcm-bell-read-all">{{ __('Mark all as read') }}</a>
                  @endif
                </div>
              </li>
              <li class="dropdown-notifications-list" @if ($bellLive) id="gcm-bell-list" style="max-height: 24rem; overflow-y: auto" @endif>
                <div class="text-center text-muted py-6 px-4">
                  <i class="ti ti-bell-off ti-lg mb-2 d-block"></i>
                  <small>{{ __('No notifications yet.') }}</small>
                </div>
              </li>
              @if ($bellLive)
                <li class="border-top">
                  <div class="d-grid p-3">
                    <a class="btn btn-primary btn-sm" href="{{ route('app-notifications') }}">{{ __('View all notifications') }}</a>
                  </div>
                </li>
              @endif
            </ul>
          </li>
          <!--/ Notification -->

          <!-- User -->
          <li class="nav-item navbar-dropdown dropdown-user dropdown">
            <a class="nav-link dropdown-toggle hide-arrow p-0" href="javascript:void(0);" data-bs-toggle="dropdown">
              <div class="avatar avatar-online">
                <img src="{{ $navbarUserPhotoUrl }}" alt class="rounded-circle">
              </div>
            </a>
            <ul class="dropdown-menu dropdown-menu-end">
              <li>
                @php
                  // Platform (Super Admin) has no profile page of its own yet
                  // — this link is tenant-user-only, see navbar's other
                  // instanceof checks below for the same distinction.
                  $isTenantUser = Auth::check() && Auth::user() instanceof \App\Models\User;
                @endphp
                <a class="dropdown-item mt-0" href="{{ $isTenantUser ? route('pages-account-settings-account') : '#' }}">
                  <div class="d-flex align-items-center">
                    <div class="flex-shrink-0 me-2">
                      <div class="avatar avatar-online">
                        <img src="{{ $navbarUserPhotoUrl }}" alt class="rounded-circle">
                      </div>
                    </div>
                    <div class="flex-grow-1">
                      <h6 class="mb-0">
                        @if (Auth::check())
                          {{ Auth::user()->name }}
                        @else
                          John Doe
                        @endif
                      </h6>
                      <small class="text-muted">
                        @if (Auth::check() && Auth::user() instanceof \App\Models\User)
                          {{ Auth::user()->tenant->name }} &mdash; {{ Auth::user()->roleLabel() }}
                        @elseif (Auth::check() && Auth::user() instanceof \App\Models\PlatformAdmin)
                          Super Admin &mdash; Platform
                        @else
                          Admin
                        @endif
                      </small>
                    </div>
                  </div>
                </a>
              </li>
              <li>
                <div class="dropdown-divider my-1 mx-n2"></div>
              </li>
              @if ($isTenantUser)
                <li>
                  <a class="dropdown-item" href="{{ route('pages-account-settings-account') }}">
                    <i class="ti ti-user me-3 ti-md"></i><span class="align-middle">My Profile</span>
                  </a>
                </li>
              @endif
              <li>
                <div class="dropdown-divider my-1 mx-n2"></div>
              </li>
              @if (Auth::check() && Auth::user() instanceof \App\Models\PlatformAdmin)
                {{-- Platform (Super Admin) stays on classic form-post logout — web-only, not API-driven. --}}
                <li>
                  <div class="d-grid px-2 pt-2 pb-1">
                    <a class="btn btn-sm btn-danger d-flex" href="{{ route('platform.logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                      <small class="align-middle">Logout</small>
                      <i class="ti ti-logout ms-2 ti-14px"></i>
                    </a>
                  </div>
                </li>
                <form method="POST" id="logout-form" action="{{ route('platform.logout') }}">
                  @csrf
                </form>
              @elseif (Auth::check())
                {{-- Tenant users log out via the API (see resources/js/app.js) — same endpoint the mobile app will use later. --}}
                <li>
                  <div class="d-grid px-2 pt-2 pb-1">
                    <a class="btn btn-sm btn-danger d-flex" href="javascript:void(0);" id="api-logout-link">
                      <small class="align-middle">Logout</small>
                      <i class="ti ti-logout ms-2 ti-14px"></i>
                    </a>
                  </div>
                </li>
              @else
                <li>
                  <div class="d-grid px-2 pt-2 pb-1">
                    <a class="btn btn-sm btn-danger d-flex" href="{{ Route::has('login') ? route('login') : url('auth/login-basic') }}">
                      <small class="align-middle">Login</small>
                      <i class="ti ti-login ms-2 ti-14px"></i>
                    </a>
                  </div>
                </li>
              @endif
            </ul>
          </li>
          <!--/ User -->
        </ul>
      </div>

      @if(isset($navbarDetached) && $navbarDetached == '')
    </div>
    @endif
  </nav>
  <!-- / Navbar -->
