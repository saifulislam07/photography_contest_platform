<a href="{{ route('admin.dashboard') }}"
   @class([
       'block rounded px-3 py-2 hover:bg-white/10',
       'bg-white/10 text-white' => request()->routeIs('admin.dashboard'),
   ])>Dashboard</a>
{{-- Later phases add their menu items here. --}}
