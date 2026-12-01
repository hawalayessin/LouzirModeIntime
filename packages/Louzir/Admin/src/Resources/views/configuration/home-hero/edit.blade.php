<x-admin::layouts>
    <x-slot:title>
        @lang('admin::home-hero.title')
    </x-slot>

    @push('styles')
        @include('admin::configuration.home-hero.styles')
    @endpush

    <v-home-hero>
        <div class="shimmer mt-3.5 h-10 w-full"></div>
        <div class="shimmer mt-6 h-64 w-full"></div>
    </v-home-hero>

    @pushOnce('scripts')
        @include('admin::configuration.home-hero.template')
        @include('admin::configuration.home-hero.script')
    @endPushOnce
</x-admin::layouts>
