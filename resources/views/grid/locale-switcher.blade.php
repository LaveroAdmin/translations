<div class="lvt-grid-locale-switcher" role="group" aria-label="{{ trans('lavero-admin-translations::translatable.content_language') }}">
    @foreach($locales as $code => $item)
        <a href="{{ $item['url'] }}"
           class="lvt-grid-locale-btn {{ $item['active'] ? 'active' : '' }}"
           title="{{ $item['label'] }}">
            @if(!empty($item['flag_emoji']))
                <span aria-hidden="true">{{ $item['flag_emoji'] }}</span>
            @endif
            <span>{{ $item['short'] }}</span>
        </a>
    @endforeach
</div>
