{{-- The welcome card: the dashboard's first card, and the top of the driver's home (whose "add a trip" button it carries). --}}
<div class="card h-100 db-welcome overflow-hidden">
  <div class="card-body d-flex justify-content-between gap-4 position-relative">
    <div class="db-welcome-text">
      <div class="avatar avatar-md mb-3">
        <span class="avatar-initial rounded bg-label-primary"><i class="ti ti-users ti-26px"></i></span>
      </div>
      <h4 class="db-welcome-name mb-1">{{ __('Welcome back') }} {{ auth()->user()->name }}</h4>
      <p class="db-welcome-role mb-2">{{ auth()->user()->roleLabel() }} &mdash; {{ auth()->user()->tenant->name }}</p>
      <a href="{{ route('pages-account-settings-account') }}" class="db-welcome-profile d-inline-flex align-items-center gap-1">
        <i class="ti ti-user-edit"></i><span>{{ __('Manage your profile') }}</span>
      </a>
    </div>
    {{-- FRD §1.14: the driver creates his trips from his dashboard. --}}
    @can('createAsDriver', \App\Models\Trip::class)
      <a href="{{ route('app-driver-trip-add') }}" class="btn btn-outline-primary db-add-trip flex-column flex-shrink-0 align-self-center">
        <img src="{{ asset('assets/img/dashboard/add-trip.png') }}" alt="" class="db-add-trip-img">
        <span>{{ __('Add a new trip') }}</span>
      </a>
    @endcan
  </div>
  {{-- a still decoration, not data (ق4) --}}
  <svg class="db-wave" viewBox="0 0 400 60" preserveAspectRatio="none" aria-hidden="true">
    <defs>
      <linearGradient id="db-wave-fill" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" stop-color="currentColor" stop-opacity="0.22" />
        <stop offset="1" stop-color="currentColor" stop-opacity="0.02" />
      </linearGradient>
    </defs>
    <path d="M0,30 C30,30 40,52 70,50 C100,48 105,18 130,18 C160,18 170,40 200,38 C230,36 240,26 265,28 C295,30 300,48 330,46 C360,44 370,10 400,8 L400,60 L0,60 Z" fill="url(#db-wave-fill)" />
    <path d="M0,30 C30,30 40,52 70,50 C100,48 105,18 130,18 C160,18 170,40 200,38 C230,36 240,26 265,28 C295,30 300,48 330,46 C360,44 370,10 400,8" fill="none" stroke="currentColor" stroke-width="1.6" vector-effect="non-scaling-stroke" />
  </svg>
</div>
