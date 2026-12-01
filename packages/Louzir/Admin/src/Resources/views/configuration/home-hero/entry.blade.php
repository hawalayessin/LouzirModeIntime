<div class="box-shadow mt-6 flex items-center justify-between gap-4 rounded bg-white p-4 dark:bg-gray-900 max-sm:flex-wrap">
    <div class="grid gap-1">
        <p class="text-base font-semibold text-gray-800 dark:text-white">@lang('admin::home-hero.title')</p>

        <p class="text-gray-600 dark:text-gray-300">@lang('admin::home-hero.entry-info')</p>
    </div>

    <a
        href="{{ route('admin.configuration.home_hero.edit', ['channel' => $currentChannel->code]) }}"
        class="primary-button"
    >
        @lang('admin::home-hero.entry-button')
    </a>
</div>
