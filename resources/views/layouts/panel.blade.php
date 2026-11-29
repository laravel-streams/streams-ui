<!DOCTYPE html>
<html lang="en" class="ui h-full bg-gray-100 overflow-x-hidden">

<head>
    @include('ui::layouts.partials.head')
</head>

@php
View::share('topNavigation', $topNavigation = false);
@endphp

<body class="h-full" x-data="{
    sidebar_collapsed: $persist(false),
}" @toggle-sidebar.window="sidebar_collapsed=!sidebar_collapsed">

    @include('ui::layouts.partials.sidebar')

    <div class="{{ $topNavigation ? '' : 'lg:pl-72' }} h-full flex flex-col">

        @include('ui::layouts.partials.topbar')

        <main class="flex-grow">
            {!! $slot !!}
        </main>

        @include('ui::layouts.partials.footer')

    </div>

    {{--
        Modals and messages render inside the page view (x-ui::page), not here.
        They call back into the Livewire component with $this, which is only
        bound while the component's own view renders. Rendering them from a
        page layout — done after the component view, by Livewire's
        SupportPageComponents — dies with "Using $this when not in object
        context" and 500s every panel page.
    --}}

    @include('ui::layouts.partials.assets')

</body>

</html>
