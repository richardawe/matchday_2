<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <!-- Social Meta Tags -->
        <x-social-meta :content="$content ?? null" />

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @if(\App\Support\SiteStyle::cartoon())@vite('resources/css/cartoon.css')@endif
        @include('partials.clarity')
    </head>
    <body class="font-sans antialiased matchday-shell {{ \App\Support\SiteStyle::bodyClass() }}">
        <div class="min-h-screen matchday-canvas">
            <!-- Public Navigation -->
            <nav x-data="{ open: false }" class="matchday-nav bg-white border-b border-gray-100">
                <!-- Primary Navigation Menu -->
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div class="flex justify-between h-16">
                        <div class="flex">
                            <!-- Logo -->
                            <div class="shrink-0 flex items-center">
                                <x-app-back />
                                <a href="{{ route('home') }}" class="matchday-wordmark flex items-center">
                                    <span class="matchday-monogram">MD</span><span>MATCHDAY<small>AFRICA</small></span>
                                </a>
                            </div>

                            <!-- Navigation Links: the six places fans go most, the rest under More. -->
                            <div class="hidden whitespace-nowrap space-x-6 xl:-my-px xl:ms-8 2xl:ms-10 xl:flex">
                                <x-nav-link :href="route('matches.index')" :active="request()->routeIs('matches.*')">{{ __('Matches') }}</x-nav-link>
                                <x-nav-link :href="route('reels.index')" :active="request()->routeIs('reels.*')">{{ __('Reels') }}</x-nav-link>
                                @if(\App\Support\StreamLink::enabled())<x-nav-link :href="\App\Support\StreamLink::url()" :active="request()->routeIs('stream.*')" class="md-nav-live">{{ __('Watch live') }}</x-nav-link>@endif
                                <x-nav-link :href="\App\Services\Griot\GriotChallengeService::url()" :active="request()->routeIs('predictions.*', 'griot.*')">{{ \App\Services\Griot\GriotChallengeService::ready() ? __('Beat the Griot') : __('Predict') }}</x-nav-link>
                                <x-nav-link :href="\App\Support\WarLinks::home()" :active="request()->routeIs('war.*')">{{ __('War') }}</x-nav-link>
                                @if(\App\Models\RadioBulletin::available())<x-nav-link :href="route('radio.index')" :active="request()->routeIs('radio.*')">Listen</x-nav-link>@endif
                                <div class="inline-flex items-center">
                                    <x-dropdown align="left" width="48">
                                        <x-slot name="trigger">
                                            <button type="button" class="inline-flex items-center px-1 pt-1 text-sm font-medium leading-5 text-gray-500 hover:text-gray-700 focus:outline-none">
                                                {{ __('More') }}
                                                <svg class="ms-1 fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                                            </button>
                                        </x-slot>
                                        <x-slot name="content">
                                            <x-dropdown-link :href="route('discovery.index')">{{ __('African players') }}</x-dropdown-link>
                                            <x-dropdown-link :href="route('teams.index')">{{ __('Teams') }}</x-dropdown-link>
                                            <x-dropdown-link :href="route('leagues.index')">{{ __('Leagues') }}</x-dropdown-link>
                                            <x-dropdown-link :href="route('blogs.index')">{{ __('Articles') }}</x-dropdown-link>
                                            <x-dropdown-link :href="route('community')">{{ __('Community') }}</x-dropdown-link>
                                            <x-dropdown-link :href="route('shop.index')">{{ __('Shop') }}</x-dropdown-link>
                                            <x-dropdown-link :href="route('premium.index')">{{ __('Premium') }}</x-dropdown-link>
                                        </x-slot>
                                    </x-dropdown>
                                </div>
                            </div>
                        </div>

                        <!-- Authentication Links -->
                        <div class="hidden xl:flex xl:items-center xl:ms-4 shrink-0">
                            @auth
                                <x-inbox-bell />
                                <!-- User is logged in -->
                                <x-dropdown align="right" width="48">
                                    <x-slot name="trigger">
                                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                                            <div>{{ Auth::user()->name }}</div>

                                            <div class="ms-1">
                                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                                </svg>
                                            </div>
                                        </button>
                                    </x-slot>

                                    <x-slot name="content">
                                        <x-dropdown-link :href="route('dashboard')">
                                            {{ __('Dashboard') }}
                                        </x-dropdown-link>
                                        <x-dropdown-link :href="route('profile.edit')">
                                            {{ __('Profile') }}
                                        </x-dropdown-link>
                                        @if(app(\App\Services\Alerts\Alerts::class)->ready())<x-dropdown-link :href="route('notifications.index')">{{ __('Inbox & alerts') }}</x-dropdown-link>@endif
                                        <x-dropdown-link :href="route('notification-settings')">{{ __('Alerts & digest') }}</x-dropdown-link>
                                        <x-dropdown-link :href="route('library.index')">{{ __('Digital library') }}</x-dropdown-link>

                                        <!-- Authentication -->
                                        <form method="POST" action="{{ route('logout') }}">
                                            @csrf
                                            <x-dropdown-link :href="route('logout')"
                                                    onclick="event.preventDefault();
                                                                this.closest('form').submit();">
                                                {{ __('Log Out') }}
                                            </x-dropdown-link>
                                        </form>
                                    </x-slot>
                                </x-dropdown>
                            @else
                                <!-- User is not logged in -->
                                <div class="md-nav-auth flex flex-nowrap items-center gap-3 shrink-0 whitespace-nowrap">
                                    <a href="{{ route('login') }}" class="text-gray-500 hover:text-gray-700 px-3 py-2 text-sm font-medium">
                                        {{ __('Login') }}
                                    </a>
                                    <a href="{{ route('register') }}" class="bg-blue-500 hover:bg-blue-700 text-white px-4 py-2 rounded text-sm font-medium">
                                        {{ __('Register') }}
                                    </a>
                                </div>
                            @endauth
                        </div>

                        <!-- Hamburger -->
                        <div class="-me-2 flex items-center xl:hidden">
                            @auth<x-inbox-bell />@endauth
                            <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                                    <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                                    <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Responsive Navigation Menu -->
                <div :class="{'block': open, 'hidden': ! open}" class="hidden xl:hidden">
                    <div class="pt-2 pb-3 space-y-1">
                        <x-responsive-nav-link :href="route('home')" :active="request()->routeIs('home')">{{ __('Home') }}</x-responsive-nav-link>
                        <x-responsive-nav-link :href="route('matches.index')" :active="request()->routeIs('matches.*')">{{ __('Matches') }}</x-responsive-nav-link>
                        <x-responsive-nav-link :href="route('reels.index')" :active="request()->routeIs('reels.*')">{{ __('Reels') }}</x-responsive-nav-link>
                        @if(\App\Support\StreamLink::enabled())<x-responsive-nav-link :href="\App\Support\StreamLink::url()" :active="request()->routeIs('stream.*')">{{ __('Watch live') }}</x-responsive-nav-link>@endif
                        <x-responsive-nav-link :href="\App\Services\Griot\GriotChallengeService::url()" :active="request()->routeIs('predictions.*', 'griot.*')">{{ \App\Services\Griot\GriotChallengeService::ready() ? __('Beat the Griot') : __('Predict') }}</x-responsive-nav-link>
                        <x-responsive-nav-link :href="\App\Support\WarLinks::home()" :active="request()->routeIs('war.*')">{{ __('War') }}</x-responsive-nav-link>
                        @if(\App\Models\RadioBulletin::available())<x-responsive-nav-link :href="route('radio.index')" :active="request()->routeIs('radio.*')">Listen</x-responsive-nav-link>@endif
                    </div>
                    <details class="md-nav-more border-t border-gray-200">
                        <summary class="block pl-3 pr-4 py-2 text-base font-medium text-gray-600 cursor-pointer">{{ __('More') }}</summary>
                        <div class="pb-2 space-y-1">
                            <x-responsive-nav-link :href="route('discovery.index')" :active="request()->routeIs('discovery.*')">{{ __('African players') }}</x-responsive-nav-link>
                            <x-responsive-nav-link :href="route('teams.index')" :active="request()->routeIs('teams.*')">{{ __('Teams') }}</x-responsive-nav-link>
                            <x-responsive-nav-link :href="route('leagues.index')" :active="request()->routeIs('leagues.*')">{{ __('Leagues') }}</x-responsive-nav-link>
                            <x-responsive-nav-link :href="route('blogs.index')" :active="request()->routeIs('blogs.*')">{{ __('Articles') }}</x-responsive-nav-link>
                            <x-responsive-nav-link :href="route('community')" :active="request()->routeIs('community')">{{ __('Community') }}</x-responsive-nav-link>
                            <x-responsive-nav-link :href="route('shop.index')" :active="request()->routeIs('shop.*')">{{ __('Shop') }}</x-responsive-nav-link>
                            <x-responsive-nav-link :href="route('premium.index')" :active="request()->routeIs('premium.*')">{{ __('Premium') }}</x-responsive-nav-link>
                        </div>
                    </details>

                    <div class="px-4 py-3 border-t border-gray-200"><x-social-follow /></div>

                    <!-- Responsive Authentication Links -->
                    <div class="pt-4 pb-1 border-t border-gray-200">
                        @auth
                            <div class="px-4">
                                <div class="font-medium text-base text-gray-800">{{ Auth::user()->name }}</div>
                                <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
                            </div>

                            <div class="mt-3 space-y-1">
                                <x-responsive-nav-link :href="route('dashboard')">
                                    {{ __('Dashboard') }}
                                </x-responsive-nav-link>
                                <x-responsive-nav-link :href="route('profile.edit')">
                                    {{ __('Profile') }}
                                </x-responsive-nav-link>
                                @if(app(\App\Services\Alerts\Alerts::class)->ready())<x-responsive-nav-link :href="route('notifications.index')">{{ __('Inbox & alerts') }}</x-responsive-nav-link>@endif

                                <!-- Authentication -->
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <x-responsive-nav-link :href="route('logout')"
                                            onclick="event.preventDefault();
                                                        this.closest('form').submit();">
                                        {{ __('Log Out') }}
                                    </x-responsive-nav-link>
                                </form>
                            </div>
                        @else
                            <div class="mt-3 space-y-1">
                                <x-responsive-nav-link :href="route('login')">
                                    {{ __('Login') }}
                                </x-responsive-nav-link>
                                <x-responsive-nav-link :href="route('register')">
                                    {{ __('Register') }}
                                </x-responsive-nav-link>
                            </div>
                        @endauth
                    </div>
                </div>
            </nav>

            <!-- Page Heading -->
            @isset($header)
                <header class="matchday-page-header bg-white shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <!-- Page Content -->
            <main>
                @yield('content')
            </main>
        </div>

        <!-- Footer -->
        <x-footer />
        @unless(request()->routeIs('app.install'))@include('partials.install-banner')@endunless
        @guest @unless(request()->routeIs('login', 'register', 'password.*'))@include('partials.signup-nudge')@endunless @endguest
        
        @stack('scripts')
        <script>
        (()=>{let id=document.cookie.match(/md_visitor=([^;]+)/)?.[1];if(!id){id=(crypto.randomUUID?.()||Date.now()+'-'+Math.random());document.cookie='md_visitor='+id+';path=/;max-age=31536000;SameSite=Lax'}
        const track=(event,properties={})=>fetch('{{ route('analytics.track') }}',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:JSON.stringify({event,path:location.pathname,properties}),keepalive:true}).catch(()=>{});
        const tagShare=(url,network,campaign)=>{try{const u=new URL(url,location.origin);['utm_source','utm_medium','utm_campaign'].forEach(k=>u.searchParams.delete(k));u.searchParams.set('utm_source',network);u.searchParams.set('utm_medium','share');u.searchParams.set('utm_campaign',campaign);return u.toString()}catch(err){return url}};
        track('page_view');document.addEventListener('click',e=>{const net=e.target.closest('[data-share-network]');if(net){track('share_click',{network:net.dataset.shareNetwork,campaign:net.closest('[data-share-campaign]')?.dataset.shareCampaign});}const wa=e.target.closest('[data-wa-channel]');if(wa){track('whatsapp_channel_click',{context:wa.dataset.waChannel});}const follow=e.target.closest('[data-follow]');if(follow){track('follow_click',{network:follow.dataset.follow});}if(e.target.closest('.md-copy-link'))return;const share=e.target.closest('.md-share');if(share){const network=navigator.share?'native':'copy';const campaign=share.dataset.shareCampaign||(new URLSearchParams(location.search).has('moment')?'moment':'match');const url=tagShare(share.dataset.shareUrl||location.href,network,campaign);const data={title:share.dataset.shareTitle,text:share.dataset.shareText,url};track('share_started',{title:data.title,network,campaign});navigator.share?navigator.share(data):navigator.clipboard.writeText(url).then(()=>{share.textContent='Link copied'})}});})();
        </script>
        @guest
        <script>
        // Signup nudge: after the 3rd page or the first reel play, at most every 3 days, and not for
        // a week after "Not now". Counts live in localStorage (md_nudge), never sent anywhere.
        (()=>{const box=document.getElementById('md-nudge');if(!box)return;const KEY='md_nudge',DAY=864e5;
        let s={};try{s=JSON.parse(localStorage.getItem(KEY)||'{}')||{}}catch(e){return}
        const save=()=>{try{localStorage.setItem(KEY,JSON.stringify(s))}catch(e){}};
        const track=(event,properties={})=>fetch('{{ route('analytics.track') }}',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:JSON.stringify({event,path:location.pathname,properties}),keepalive:true}).catch(()=>{});
        s.views=(s.views||0)+1;save();
        const quiet=()=>(s.dismissed&&Date.now()-s.dismissed<7*DAY)||(s.shown&&Date.now()-s.shown<3*DAY);
        const show=(why)=>{if(!box.hidden||quiet())return;box.hidden=false;s.shown=Date.now();save();track('nudge_shown',{reason:why,views:s.views})};
        if(s.views>=3)setTimeout(()=>show('pages'),4000);
        document.addEventListener('play',e=>{if(e.target.tagName==='VIDEO')setTimeout(()=>show('reel'),2500)},true);
        box.addEventListener('click',e=>{if(e.target.closest('[data-nudge-dismiss]')){box.hidden=true;s.dismissed=Date.now();save();track('nudge_dismissed')}const cta=e.target.closest('[data-nudge-cta]');if(cta)track('nudge_clicked',{method:cta.dataset.nudgeCta})});
        document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!box.hidden){box.hidden=true;s.dismissed=Date.now();save()}});})();
        </script>
        @endguest
    </body>
</html>
