<div class="lvt-grid-locale-switcher" role="group" aria-label="{{ trans('lavero-admin-translations::translatable.content_language') }}">
    @foreach($locales as $code => $item)
        <a href="{{ $item['url'] }}"
           class="lvt-grid-locale-btn {{ $item['active'] ? 'active' : '' }}"
           title="{{ $item['label'] }}">
            <span>{{ $item['short'] }}</span>
        </a>
    @endforeach
</div>
