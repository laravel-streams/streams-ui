{{-- Default PanelPage view. Renders whatever the page composes through
     getComponents(), so an ADR 0019 (rule 1) page needs no view of its own
     and no `vendor:publish --tag=ui`. --}}

@php
    $pageClasses = ['panel-page'];

    if ($this->hasResource()) {
        $pageClasses[] = 'panel-page-'.str_replace('/', '-', $this->getResource()::getSlug());
    }
@endphp

<x-ui::page @class($pageClasses)>
    <div class="flex flex-col gap-y-6 p-4">

        @foreach ($this->getComponents() as $component)
            {{ $component }}
        @endforeach

    </div>
</x-ui::page>
