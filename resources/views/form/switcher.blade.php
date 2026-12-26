@php
    $configJson = json_encode([
        'uid'            => $uid,
        'inputKey'       => $inputKey,
        'deleteKey'      => $deleteKey,
        'activeLocale'   => $activeLocale,
        'defaultLocale'  => $defaultLocale,
        'fallbackLocale' => $fallbackLocale,
        'locales'        => $locales,
        'fields'         => $fields,
        'requiredFields' => $requiredFields,
        'values'         => $values,
        'showFieldBadge' => $showFieldBadge,
        'mountTarget'    => $mountTarget ?? '',
        'i18n'           => $translations,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    $activeMeta = $locales[$activeLocale] ?? reset($locales);
    $isInitialMissing = ($activeMeta['status'] ?? 'missing') === 'missing';
    $summaryText = str_replace(
        [':filled', ':total'],
        [(string) $completedCount, (string) $totalLocales],
        $translations['completed_summary']
    );
@endphp

<div id="{{ $uid }}"
     class="lavero-translatable-switcher"
     data-translatable-root="1"
     data-translatable-mode="single"
     data-mount-target="{{ $mountTarget ?? '' }}"
     data-active-locale="{{ $activeLocale }}">

    <div class="lvt-toolbar">
        <div class="lvt-left">
            <span class="lvt-title">
                <i class="icon-globe lvt-title-icon"></i>
                <span class="lvt-title-text">{{ $translations['content_language'] }}</span>
            </span>

            <div class="lvt-locales" role="tablist" aria-label="{{ $translations['content_language'] }}">
                @foreach($locales as $code => $meta)
                    @php
                        $statusClass = 'lvt-status-' . $meta['status'];
                        $isActive = $code === $activeLocale;
                        $statusLabel = $translations['status_' . $meta['status']] ?? $meta['status'];
                        $tooltip = $meta['native_name'] . ' — ' . $statusLabel . ' (' . $meta['filled'] . '/' . $meta['total'] . ')';
                    @endphp
                    <button type="button"
                            role="tab"
                            aria-selected="{{ $isActive ? 'true' : 'false' }}"
                            class="lvt-locale-btn {{ $isActive ? 'active' : '' }} {{ $statusClass }} {{ $meta['has_errors'] ? 'has-error' : '' }}"
                            data-lvt-locale="{{ $code }}"
                            title="{{ $tooltip }}">
                        <span class="lvt-dot" data-lvt-dot></span>
                        <span class="lvt-code">{{ $meta['short'] }}</span>
                        @if(!empty($meta['native_name']) && strtoupper($meta['native_name']) !== $meta['short'])
                            <span class="lvt-native">{{ $meta['native_name'] }}</span>
                        @endif
                        <span class="lvt-count" data-lvt-count>{{ $meta['filled'] }}/{{ $meta['total'] }}</span>
                        @if($meta['has_errors'])
                            <span class="lvt-error-dot" aria-label="Validation error">!</span>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>

        <div class="lvt-actions">
            <span class="lvt-summary" data-lvt-summary>{{ $summaryText }}</span>

            <div class="dropdown lvt-copy-dropdown">
                <button type="button"
                        class="btn btn-sm lvt-copy-btn dropdown-toggle"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        data-lvt-copy-toggle>
                    <i class="icon-copy"></i>
                    <span>{{ $translations['copy_from'] }}</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end lvt-copy-menu" data-lvt-copy-menu>
                    <li class="dropdown-item-text text-muted small">{{ $translations['no_source_translations'] }}</li>
                </ul>
            </div>

            <button type="button"
                    class="btn btn-sm lvt-clear-btn"
                    data-lvt-clear-btn
                    title="{{ $translations['delete_translation'] }}"
                    aria-label="{{ $translations['delete_translation'] }}">
                <i class="icon-eraser"></i>
            </button>
        </div>
    </div>

    <div class="lvt-empty-state {{ $isInitialMissing ? '' : 'd-none' }}" data-lvt-empty-state>
        <div class="lvt-empty-state-text">
            <i class="icon-info-circle me-1"></i>
            <span data-lvt-empty-text>
                {{ str_replace(':locale', strtoupper($activeLocale), $translations['translation_not_created']) }}
            </span>
        </div>
        <div class="lvt-empty-state-actions" data-lvt-empty-copy-actions></div>
    </div>

    <div class="lvt-notice d-none" data-lvt-notice role="status"></div>

    <div class="lvt-store d-none" data-lvt-store>
        @foreach($locales as $code => $meta)
            @foreach($fields as $col => $fMeta)
                <input type="hidden"
                       name="{{ $inputKey }}[{{ $code }}][{{ $col }}]"
                       value="{{ is_array($values[$code][$col] ?? null) ? json_encode($values[$code][$col]) : ($values[$code][$col] ?? '') }}"
                       data-lvt-store-locale="{{ $code }}"
                       data-lvt-store-field="{{ $col }}">
            @endforeach
        @endforeach
        <input type="hidden" name="{{ $deleteKey }}" value="" data-lvt-delete-input>
    </div>

    <div class="d-none" data-lvt-config aria-hidden="true">{!! $configJson !!}</div>
</div>
