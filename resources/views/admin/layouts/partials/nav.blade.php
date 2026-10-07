@php
    $link = function (string|array $pattern): string {
        $base = 'group relative flex items-center gap-3 rounded-lg px-3 py-2 font-medium transition-colors';

        return request()->routeIs($pattern)
            ? "{$base} bg-accent/[0.08] text-accent"
            : "{$base} text-gray-600 hover:bg-gray-100 hover:text-ink";
    };
    $heading = 'px-3 pb-1 pt-5 text-[11px] font-semibold uppercase tracking-wider text-gray-400 collapsed:lg:hidden';
@endphp

<a href="{{ route('admin.dashboard') }}" class="{{ $link('admin.dashboard') }}" title="Dashboard">
    <x-admin::icon name="dashboard" /><span class="collapsed:lg:hidden">Dashboard</span>
</a>

@can('editions.view')
    <a href="{{ route('admin.editions.index') }}" class="{{ $link('admin.editions.index') }}" title="Editions">
        <x-admin::icon name="editions" /><span class="collapsed:lg:hidden">Editions</span>
    </a>
@endcan

@if ($current = current_edition())
    <p class="{{ $heading }} truncate">{{ $current->name }}</p>
    @can('categories.view')
        <a href="{{ route('admin.editions.categories.index', $current->id) }}" class="{{ $link('admin.editions.categories.*') }}" title="Categories">
            <x-admin::icon name="categories" /><span class="collapsed:lg:hidden">Categories</span>
        </a>
        <a href="{{ route('admin.editions.prizes.index', $current->id) }}" class="{{ $link('admin.editions.prizes.*') }}" title="Prizes">
            <x-admin::icon name="prizes" /><span class="collapsed:lg:hidden">Prizes</span>
        </a>
    @endcan
    @can('editions.view')
        <a href="{{ route('admin.editions.fees.edit', $current->id) }}" class="{{ $link('admin.editions.fees.*') }}" title="Entry fees">
            <x-admin::icon name="money" /><span class="collapsed:lg:hidden">Entry fees</span>
        </a>
    @endcan
    @can('coupons.view')
        <a href="{{ route('admin.editions.coupons.index', $current->id) }}" class="{{ $link('admin.editions.coupons.*') }}" title="Coupons">
            <x-admin::icon name="subscribers" /><span class="collapsed:lg:hidden">Coupons</span>
        </a>
    @endcan
    @can('judging.view')
        <a href="{{ route('admin.editions.jury.index', $current->id) }}" class="{{ $link('admin.editions.jury.*') }}" title="Jury profiles">
            <x-admin::icon name="jury" /><span class="collapsed:lg:hidden">Jury profiles</span>
        </a>
        <a href="{{ route('admin.editions.judges.index', $current->id) }}" class="{{ $link('admin.editions.judges.*') }}" title="Judges">
            <x-admin::icon name="users" /><span class="collapsed:lg:hidden">Judges</span>
        </a>
        <a href="{{ route('admin.editions.rounds.index', $current->id) }}" class="{{ $link(['admin.editions.rounds.*', 'admin.editions.conflicts.*']) }}" title="Judging rounds">
            <x-admin::icon name="check" /><span class="collapsed:lg:hidden">Judging rounds</span>
        </a>
    @endcan
    @can('sponsors.view')
        <a href="{{ route('admin.editions.sponsors.index', $current->id) }}" class="{{ $link(['admin.editions.sponsors.*', 'admin.sponsors.*']) }}" title="Sponsors">
            <x-admin::icon name="subscribers" /><span class="collapsed:lg:hidden">Sponsors</span>
        </a>
    @endcan
    @can('results.view')
        <a href="{{ route('admin.editions.results.index', $current->id) }}" class="{{ $link('admin.editions.results.*') }}" title="Results & awards">
            <x-admin::icon name="prizes" /><span class="collapsed:lg:hidden">Results &amp; awards</span>
        </a>
    @endcan
@endif

@canany(['entries.view', 'users.view'])
    <p class="{{ $heading }}">Submissions</p>
@endcanany
@can('entries.view')
    <a href="{{ route('admin.entries.index') }}" class="{{ $link('admin.entries.*') }}" title="Entries">
        <x-admin::icon name="photo" /><span class="collapsed:lg:hidden">Entries</span>
    </a>
    <a href="{{ route('admin.duplicates.index') }}" class="{{ $link('admin.duplicates.*') }}" title="Duplicates">
        <x-admin::icon name="warning" /><span class="collapsed:lg:hidden">Duplicates</span>
        @if ($flags = \App\Models\UploadDuplicate::query()->whereNull('reviewed_at')->count())
            <span class="ml-auto rounded-full bg-amber-500 px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white collapsed:lg:absolute collapsed:lg:top-1 collapsed:lg:right-1">{{ $flags }}</span>
        @endif
    </a>
@endcan
@can('entries.view')
    <a href="{{ route('admin.verification.index') }}" class="{{ $link('admin.verification.*') }}" title="Verification">
        <x-admin::icon name="check" /><span class="collapsed:lg:hidden">Verification</span>
        @if ($toDecide = \App\Models\VerificationRequest::query()->whereIn('status', ['submitted', 'expired'])->count())
            <span class="ml-auto rounded-full bg-violet-600 px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white collapsed:lg:absolute collapsed:lg:top-1 collapsed:lg:right-1">{{ $toDecide }}</span>
        @endif
    </a>
    <a href="{{ route('admin.appeals.index') }}" class="{{ $link('admin.appeals.*') }}" title="Appeals">
        <x-admin::icon name="terms" /><span class="collapsed:lg:hidden">Appeals</span>
        @if ($appealsPending = \App\Models\Appeal::query()->where('status', 'pending')->count())
            <span class="ml-auto rounded-full bg-amber-500 px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white collapsed:lg:absolute collapsed:lg:top-1 collapsed:lg:right-1">{{ $appealsPending }}</span>
        @endif
    </a>
@endcan
@can('users.view')
    <a href="{{ route('admin.users.index') }}" class="{{ $link('admin.users.*') }}" title="Users">
        <x-admin::icon name="users" /><span class="collapsed:lg:hidden">Users</span>
    </a>
@endcan

@canany(['orders.view', 'reports.view', 'payouts.view'])
    <p class="{{ $heading }}">Sales</p>
@endcanany
@can('orders.view')
    <a href="{{ route('admin.orders.index') }}" class="{{ $link('admin.orders.*') }}" title="Orders">
        <x-admin::icon name="money" /><span class="collapsed:lg:hidden">Orders</span>
    </a>
@endcan
@can('payouts.view')
    <a href="{{ route('admin.payouts.index') }}" class="{{ $link('admin.payouts.*') }}" title="Prize payouts">
        <x-admin::icon name="money" /><span class="collapsed:lg:hidden">Prize payouts</span>
        @if ($toPay = \App\Models\PrizePayout::query()->where('status', 'details_received')->count())
            <span class="ml-auto rounded-full bg-emerald-600 px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white collapsed:lg:absolute collapsed:lg:top-1 collapsed:lg:right-1">{{ $toPay }}</span>
        @endif
    </a>
@endcan
@can('reports.view')
    <a href="{{ route('admin.reports.index') }}" class="{{ $link('admin.reports.*') }}" title="Reports">
        <x-admin::icon name="chart" /><span class="collapsed:lg:hidden">Reports</span>
    </a>
    <a href="{{ route('admin.analytics.index') }}" class="{{ $link('admin.analytics.*') }}" title="Analytics">
        <x-admin::icon name="analytics" /><span class="collapsed:lg:hidden">Analytics</span>
    </a>
@endcan

@can('marketing.view')
    <p class="{{ $heading }}">Marketing</p>
    <a href="{{ route('admin.campaigns.index') }}" class="{{ $link('admin.campaigns.*') }}" title="Campaigns">
        <x-admin::icon name="mail" /><span class="collapsed:lg:hidden">Campaigns</span>
    </a>
    <a href="{{ route('admin.referrals.index') }}" class="{{ $link('admin.referrals.*') }}" title="Referrals">
        <x-admin::icon name="users" /><span class="collapsed:lg:hidden">Referrals</span>
    </a>
    <a href="{{ route('admin.ambassadors.index') }}" class="{{ $link('admin.ambassadors.*') }}" title="Ambassadors">
        <x-admin::icon name="user" /><span class="collapsed:lg:hidden">Ambassadors</span>
    </a>
@endcan

@can('cms.view')
    <p class="{{ $heading }}">Content</p>
    <a href="{{ route('admin.pages.index') }}" class="{{ $link('admin.pages.*') }}" title="Pages">
        <x-admin::icon name="pages" /><span class="collapsed:lg:hidden">Pages</span>
    </a>
    <a href="{{ route('admin.posts.index') }}" class="{{ $link('admin.posts.*') }}" title="News">
        <x-admin::icon name="news" /><span class="collapsed:lg:hidden">News</span>
    </a>
    <a href="{{ route('admin.faqs.index') }}" class="{{ $link('admin.faqs.*') }}" title="FAQ">
        <x-admin::icon name="faq" /><span class="collapsed:lg:hidden">FAQ</span>
    </a>
    <a href="{{ route('admin.terms.index') }}" class="{{ $link('admin.terms.*') }}" title="Terms & policies">
        <x-admin::icon name="terms" /><span class="collapsed:lg:hidden">Terms &amp; policies</span>
    </a>
    <a href="{{ route('admin.contact-messages.index') }}" class="{{ $link('admin.contact-messages.*') }}" title="Contact inbox">
        <x-admin::icon name="inbox" /><span class="collapsed:lg:hidden">Contact inbox</span>
        @if ($unread = \App\Models\ContactMessage::query()->whereNull('handled_at')->count())
            <span class="ml-auto rounded-full bg-accent px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white collapsed:lg:absolute collapsed:lg:top-1 collapsed:lg:right-1">{{ $unread }}</span>
        @endif
    </a>
@endcan
@can('press.view')
    <a href="{{ route('admin.press.requests.index') }}" class="{{ $link('admin.press.*') }}" title="Press">
        <x-admin::icon name="globe" /><span class="collapsed:lg:hidden">Press</span>
        @if ($pressWaiting = \App\Models\PressRequest::query()->where('status', 'pending')->count())
            <span class="ml-auto rounded-full bg-accent px-1.5 py-0.5 text-[10px] font-semibold leading-none text-white collapsed:lg:absolute collapsed:lg:top-1 collapsed:lg:right-1">{{ $pressWaiting }}</span>
        @endif
    </a>
@endcan

@canany(['emails.view', 'settings.view', 'activity.view', 'privacy.view', 'operations.view'])
    <p class="{{ $heading }}">System</p>
@endcanany
@can('privacy.view')
    <a href="{{ route('admin.privacy.index') }}" class="{{ $link('admin.privacy.*') }}" title="Privacy requests">
        <x-admin::icon name="terms" /><span class="collapsed:lg:hidden">Privacy requests</span>
    </a>
@endcan
@can('activity.view')
    <a href="{{ route('admin.activity.index') }}" class="{{ $link('admin.activity.*') }}" title="Activity log">
        <x-admin::icon name="activity" /><span class="collapsed:lg:hidden">Activity log</span>
    </a>
@endcan
@can('emails.view')
    <a href="{{ route('admin.emails.templates.index') }}" class="{{ $link('admin.emails.*') }}" title="Emails">
        <x-admin::icon name="mail" /><span class="collapsed:lg:hidden">Emails</span>
    </a>
@endcan
@can('operations.view')
    <a href="{{ route('admin.operations.edit') }}" class="{{ $link('admin.operations.*') }}" title="Operations">
        <x-admin::icon name="signal" /><span class="collapsed:lg:hidden">Operations</span>
    </a>
@endcan
@can('settings.view')
    <a href="{{ route('admin.settings.general') }}" class="{{ $link('admin.settings.*') }}" title="Settings">
        <x-admin::icon name="settings" /><span class="collapsed:lg:hidden">Settings</span>
    </a>
@endcan

{{-- Later phases add their menu items here. --}}
