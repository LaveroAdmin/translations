/**
 * LaveroAdmin Translatable — Pure Vanilla JS Form Switcher & Field Adapter Registry.
 * Zero jQuery. Supports PJAX reloads, CKEditor 5, TipTap, Choices.js, checkboxes, radios, switches, and custom adapters.
 */
(function () {
    'use strict';

    var registry = window.LaveroTranslatable || {
        adapters: {},
        instances: {},

        registerAdapter: function (name, adapter) {
            this.adapters[name] = adapter;
        },

        getAdapter: function (name) {
            return this.adapters[name] || this.adapters.text;
        }
    };

    function isFilledValue(val) {
        if (val === null || val === undefined) return false;
        if (Array.isArray(val)) return val.length > 0;
        var s = String(val).trim();
        if (s === '') return false;
        if (s.indexOf('<') !== -1) {
            var tmp = document.createElement('div');
            tmp.innerHTML = s;
            if (tmp.querySelector('img, video, audio, iframe, svg, hr')) {
                return true;
            }
            var txt = (tmp.textContent || tmp.innerText || '').replace(/\u00a0/g, ' ').trim();
            return txt !== '';
        }
        return true;
    }

    function dispatchInputEvents(el) {
        try {
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        } catch (e) {}
    }

    // --- Built-in Field Adapters ---

    registry.registerAdapter('text', {
        get: function (el) {
            return el.value;
        },
        set: function (el, val) {
            el.value = (val === null || val === undefined) ? '' : String(val);
        },
        bind: function (el, onChange) {
            el.addEventListener('input', onChange);
            el.addEventListener('change', onChange);
        }
    });

    registry.registerAdapter('textarea', {
        get: function (el) {
            return el.value;
        },
        set: function (el, val) {
            el.value = (val === null || val === undefined) ? '' : String(val);
        },
        bind: function (el, onChange) {
            el.addEventListener('input', onChange);
            el.addEventListener('change', onChange);
        }
    });

    registry.registerAdapter('ckeditor5', {
        get: function (el) {
            var inst = window.laveroCk5Instances && window.laveroCk5Instances[el.id];
            if (inst && typeof inst.getData === 'function') {
                var data = inst.getData();
                el.value = data;
                return data;
            }
            return el.value;
        },
        set: function (el, val) {
            var str = (val === null || val === undefined) ? '' : String(val);
            el.value = str;
            var inst = window.laveroCk5Instances && window.laveroCk5Instances[el.id];
            if (inst && typeof inst.setData === 'function') {
                inst.setData(str);
            }
        },
        bind: function (el, onChange) {
            el.addEventListener('input', onChange);
            var attempts = 0;
            var timer = setInterval(function () {
                attempts++;
                var inst = window.laveroCk5Instances && window.laveroCk5Instances[el.id];
                if (inst && inst.model && inst.model.document) {
                    clearInterval(timer);
                    inst.model.document.on('change:data', function () {
                        el.value = inst.getData();
                        onChange();
                    });
                } else if (attempts > 60) {
                    clearInterval(timer);
                }
            }, 150);
        }
    });

    registry.registerAdapter('tiptap', {
        get: function (el) {
            var editorBox = document.getElementById(el.id + '_tiptap');
            var sourceBox = document.getElementById(el.id + '_source');
            if (sourceBox && !sourceBox.classList.contains('d-none')) {
                el.value = sourceBox.value;
                return sourceBox.value;
            }
            if (editorBox) {
                el.value = editorBox.innerHTML;
                return editorBox.innerHTML;
            }
            return el.value;
        },
        set: function (el, val) {
            var str = (val === null || val === undefined) ? '' : String(val);
            el.value = str;
            var editorBox = document.getElementById(el.id + '_tiptap');
            var sourceBox = document.getElementById(el.id + '_source');
            if (editorBox) {
                editorBox.innerHTML = str || '<p></p>';
            }
            if (sourceBox) {
                sourceBox.value = str;
            }
            var statsEl = document.getElementById(el.id + '_stats');
            if (statsEl && editorBox) {
                var text = (editorBox.innerText || '').trim();
                var words = text ? text.split(/\s+/).length : 0;
                statsEl.textContent = words + ' words · ' + text.length + ' chars';
            }
        },
        bind: function (el, onChange) {
            var editorBox = document.getElementById(el.id + '_tiptap');
            var sourceBox = document.getElementById(el.id + '_source');
            if (editorBox) {
                editorBox.addEventListener('input', onChange);
                editorBox.addEventListener('blur', onChange);
            }
            if (sourceBox) {
                sourceBox.addEventListener('input', onChange);
            }
            el.addEventListener('change', onChange);
        }
    });

    registry.registerAdapter('select', {
        get: function (el) {
            return el.value;
        },
        set: function (el, val) {
            var str = (val === null || val === undefined) ? '' : String(val);
            el.value = str;
            var choicesName = 'choices_' + (el.getAttribute('name') || '').replace(/[\[\]\s-]/g, '_');
            if (window[choicesName] && typeof window[choicesName].setChoiceByValue === 'function') {
                try {
                    window[choicesName].setChoiceByValue(str);
                } catch (e) {}
            }
        },
        bind: function (el, onChange) {
            el.addEventListener('change', onChange);
        }
    });

    registry.registerAdapter('select-multiple', {
        get: function (el) {
            var values = [];
            Array.from(el.selectedOptions || []).forEach(function (opt) {
                values.push(opt.value);
            });
            return JSON.stringify(values);
        },
        set: function (el, val) {
            var arr = [];
            if (Array.isArray(val)) {
                arr = val.map(String);
            } else if (typeof val === 'string' && val.trim() !== '') {
                try {
                    var parsed = JSON.parse(val);
                    arr = Array.isArray(parsed) ? parsed.map(String) : [val];
                } catch (e) {
                    arr = val.split(',').map(function (v) { return v.trim(); }).filter(Boolean);
                }
            }
            Array.from(el.options || []).forEach(function (opt) {
                opt.selected = arr.indexOf(opt.value) !== -1;
            });
        },
        bind: function (el, onChange) {
            el.addEventListener('change', onChange);
        }
    });

    registry.registerAdapter('tags', {
        get: function (el) {
            return el.value;
        },
        set: function (el, val) {
            if (Array.isArray(val)) {
                el.value = val.join(',');
            } else {
                el.value = (val === null || val === undefined) ? '' : String(val);
            }
        },
        bind: function (el, onChange) {
            el.addEventListener('change', onChange);
            el.addEventListener('input', onChange);
        }
    });

    registry.registerAdapter('switch', {
        get: function (el) {
            return el.checked ? '1' : '0';
        },
        set: function (el, val) {
            el.checked = (val === true || val === 1 || val === '1' || val === 'on' || val === 'true');
        },
        bind: function (el, onChange) {
            el.addEventListener('change', onChange);
        }
    });

    registry.registerAdapter('checkbox', {
        get: function (el) {
            var name = el.getAttribute('name');
            if (!name) return el.checked ? el.value : '';
            var group = el.closest('.form-group') || document;
            var checked = Array.from(group.querySelectorAll('input[type="checkbox"][name="' + name + '"]:checked')).map(function (c) {
                return c.value;
            });
            return checked.length === 1 ? checked[0] : JSON.stringify(checked);
        },
        set: function (el, val) {
            var name = el.getAttribute('name');
            var group = el.closest('.form-group') || document;
            var inputs = name ? group.querySelectorAll('input[type="checkbox"][name="' + name + '"]') : [el];
            var arr = [];
            if (Array.isArray(val)) arr = val.map(String);
            else if (typeof val === 'string' && val.startsWith('[')) {
                try { arr = JSON.parse(val).map(String); } catch (e) { arr = [val]; }
            } else if (val !== null && val !== undefined && val !== '') {
                arr = [String(val)];
            }
            inputs.forEach(function (inp) {
                inp.checked = arr.indexOf(String(inp.value)) !== -1;
            });
        },
        bind: function (el, onChange) {
            el.addEventListener('change', onChange);
        }
    });

    registry.registerAdapter('radio', {
        get: function (el) {
            var name = el.getAttribute('name');
            var group = el.closest('.form-group') || document;
            var checked = name ? group.querySelector('input[type="radio"][name="' + name + '"]:checked') : (el.checked ? el : null);
            return checked ? checked.value : '';
        },
        set: function (el, val) {
            var name = el.getAttribute('name');
            var group = el.closest('.form-group') || document;
            var inputs = name ? group.querySelectorAll('input[type="radio"][name="' + name + '"]') : [el];
            var str = (val === null || val === undefined) ? '' : String(val);
            inputs.forEach(function (inp) {
                inp.checked = String(inp.value) === str;
            });
        },
        bind: function (el, onChange) {
            el.addEventListener('change', onChange);
        }
    });

    // --- Switcher Controller ---

    function initRoot(rootEl) {
        if (!rootEl || rootEl.dataset.lvtInitialized === '1') {
            return;
        }

        var configScript = rootEl.querySelector('[data-lvt-config]');
        if (!configScript) {
            return;
        }

        var cfg;
        try {
            cfg = JSON.parse(configScript.textContent || '{}');
        } catch (e) {
            return;
        }

        var formEl = rootEl.closest('form');
        if (!formEl) {
            return;
        }

        rootEl.dataset.lvtInitialized = '1';

        // Move switcher to the top of card-body (above tabs / multi-column fields) so it stays visible across all tabs.
        var cardBody = formEl.querySelector('.card-body');
        var hasTabs = Boolean(formEl.querySelector('.nav-tabs-custom, .nav-tabs'));
        var insideTabs = Boolean(rootEl.closest('.tab-pane, .nav-tabs-custom'));
        if (cardBody && (cfg.mountTarget === 'card-body-top' || hasTabs || insideTabs)) {
            if (cardBody.firstChild !== rootEl) {
                cardBody.insertBefore(rootEl, cardBody.firstChild);
            }
        }

        var activeLocale = cfg.activeLocale;
        var state = {};
        var deletedLocales = {};
        var fieldElements = {};
        var isApplying = false;

        // Normalize initial state from server-rendered config.
        Object.keys(cfg.locales || {}).forEach(function (code) {
            state[code] = {};
            var src = (cfg.values && cfg.values[code]) || {};
            Object.keys(cfg.fields || {}).forEach(function (col) {
                var v = src[col];
                state[code][col] = (v === null || v === undefined) ? '' : v;
            });
        });

        // Locate live DOM controls for each translatable field.
        Object.keys(cfg.fields || {}).forEach(function (col) {
            var el = formEl.querySelector('[data-translatable-field="' + col + '"]');
            if (!el) return;

            fieldElements[col] = {
                el: el,
                meta: cfg.fields[col],
                adapter: registry.getAdapter(cfg.fields[col].adapter)
            };

            // Prevent browser native HTML5 `required` from blocking submit when hidden/switched to secondary locale.
            if (el.hasAttribute('required')) {
                el.dataset.lvtRequired = '1';
                el.removeAttribute('required');
            }

            // Append compact active-locale badge to field label.
            if (cfg.showFieldBadge) {
                var group = el.closest('.form-group');
                var label = group ? group.querySelector('label') : null;
                if (label && !label.querySelector('.lvt-field-locale-badge')) {
                    var badge = document.createElement('span');
                    badge.className = 'lvt-field-locale-badge';
                    badge.dataset.lvtFieldBadge = col;
                    badge.textContent = activeLocale.toUpperCase();
                    label.appendChild(badge);
                }
            }

            // Bind change listeners to keep hidden store and completion badges live.
            fieldElements[col].adapter.bind(el, function () {
                if (isApplying) return;
                captureActiveLocale();
                delete deletedLocales[activeLocale];
                syncHiddenInputs();
                updateUI();
            });
        });

        function captureActiveLocale() {
            if (!state[activeLocale]) state[activeLocale] = {};
            Object.keys(fieldElements).forEach(function (col) {
                var item = fieldElements[col];
                state[activeLocale][col] = item.adapter.get(item.el);
            });
        }

        function applyLocaleToFields(locale) {
            isApplying = true;
            var values = state[locale] || {};
            Object.keys(fieldElements).forEach(function (col) {
                var item = fieldElements[col];
                var val = Object.prototype.hasOwnProperty.call(values, col) ? values[col] : '';
                item.adapter.set(item.el, val);
            });
            isApplying = false;

            rootEl.dataset.activeLocale = locale;
            formEl.querySelectorAll('[data-lvt-field-badge]').forEach(function (badge) {
                badge.textContent = locale.toUpperCase();
            });
        }

        function syncHiddenInputs() {
            Object.keys(state).forEach(function (code) {
                var row = state[code] || {};
                Object.keys(cfg.fields || {}).forEach(function (col) {
                    var selector = '[data-lvt-store-locale="' + code + '"][data-lvt-store-field="' + col + '"]';
                    var hidden = rootEl.querySelector(selector);
                    if (hidden) {
                        var v = row[col];
                        hidden.value = Array.isArray(v) ? JSON.stringify(v) : (v === null || v === undefined ? '' : String(v));
                    }
                });
            });

            var deleteInput = rootEl.querySelector('[data-lvt-delete-input]');
            if (deleteInput) {
                deleteInput.value = Object.keys(deletedLocales).filter(function (k) {
                    return deletedLocales[k];
                }).join(',');
            }
        }

        function computeLocaleStatus(code) {
            var row = state[code] || {};
            var allCols = Object.keys(cfg.fields || {});
            var requiredCols = (cfg.requiredFields && cfg.requiredFields.length) ? cfg.requiredFields : allCols;

            var anyFilled = allCols.some(function (col) {
                return isFilledValue(row[col]);
            });

            var total = requiredCols.length;
            var filled = requiredCols.filter(function (col) {
                return isFilledValue(row[col]);
            }).length;

            var status = 'missing';
            if (anyFilled) {
                status = (total > 0 && filled >= total) ? 'complete' : 'partial';
            }

            return {
                status: status,
                filled: filled,
                total: total,
                anyFilled: anyFilled
            };
        }

        function showNotice(msg) {
            var notice = rootEl.querySelector('[data-lvt-notice]');
            if (!notice) return;
            notice.textContent = msg;
            notice.classList.remove('d-none');
            clearTimeout(notice._timer);
            notice._timer = setTimeout(function () {
                notice.classList.add('d-none');
            }, 4000);
        }

        function copyFromLocale(sourceCode) {
            if (!sourceCode || sourceCode === activeLocale || !state[sourceCode]) {
                return;
            }

            var currentStats = computeLocaleStatus(activeLocale);
            if (currentStats.anyFilled) {
                var confirmMsg = (cfg.i18n.copy_confirm || 'Replace :target with :source?')
                    .replace(':source', sourceCode.toUpperCase())
                    .replace(':target', activeLocale.toUpperCase());
                if (!window.confirm(confirmMsg)) {
                    return;
                }
            }

            if (!state[activeLocale]) state[activeLocale] = {};
            Object.keys(cfg.fields || {}).forEach(function (col) {
                state[activeLocale][col] = state[sourceCode][col];
            });

            delete deletedLocales[activeLocale];
            applyLocaleToFields(activeLocale);
            syncHiddenInputs();
            updateUI();

            if (window.admin && admin.form && admin.form.unsavedGuard) {
                admin.form.unsavedGuard.isDirty = true;
            }

            var notice = (cfg.i18n.copied_notice || 'Copied from :source to :target.')
                .replace(':source', sourceCode.toUpperCase())
                .replace(':target', activeLocale.toUpperCase());
            showNotice(notice);
        }

        function clearActiveLocale() {
            var confirmMsg = (cfg.i18n.clear_confirm || 'Clear all fields for :locale?')
                .replace(':locale', activeLocale.toUpperCase());
            if (!window.confirm(confirmMsg)) {
                return;
            }

            Object.keys(cfg.fields || {}).forEach(function (col) {
                state[activeLocale][col] = '';
            });
            deletedLocales[activeLocale] = true;
            applyLocaleToFields(activeLocale);
            syncHiddenInputs();
            updateUI();
        }

        function switchLocale(nextLocale) {
            if (!nextLocale || nextLocale === activeLocale || !cfg.locales[nextLocale]) {
                return;
            }

            captureActiveLocale();
            syncHiddenInputs();

            activeLocale = nextLocale;
            applyLocaleToFields(activeLocale);
            updateUI();
        }

        function updateUI() {
            var completedLocales = 0;
            var totalLocales = Object.keys(cfg.locales || {}).length;
            var sourceCandidates = [];

            Object.keys(cfg.locales || {}).forEach(function (code) {
                var stats = computeLocaleStatus(code);
                if (stats.status === 'complete') completedLocales++;
                if (stats.anyFilled && code !== activeLocale) {
                    sourceCandidates.push(code);
                }

                var btn = rootEl.querySelector('[data-lvt-locale="' + code + '"]');
                if (!btn) return;

                btn.classList.toggle('active', code === activeLocale);
                btn.setAttribute('aria-selected', code === activeLocale ? 'true' : 'false');
                btn.classList.remove('lvt-status-complete', 'lvt-status-partial', 'lvt-status-missing');
                btn.classList.add('lvt-status-' + stats.status);

                var countEl = btn.querySelector('[data-lvt-count]');
                if (countEl) {
                    countEl.textContent = stats.filled + '/' + stats.total;
                }

                var labelStatus = cfg.i18n['status_' + stats.status] || stats.status;
                btn.title = (cfg.locales[code].native_name || code.toUpperCase()) + ' — ' + labelStatus + ' (' + stats.filled + '/' + stats.total + ')';
            });

            var summaryEl = rootEl.querySelector('[data-lvt-summary]');
            if (summaryEl) {
                summaryEl.textContent = (cfg.i18n.completed_summary || 'Completed: :filled of :total')
                    .replace(':filled', String(completedLocales))
                    .replace(':total', String(totalLocales));
            }

            // Copy dropdown menu
            var copyMenu = rootEl.querySelector('[data-lvt-copy-menu]');
            if (copyMenu) {
                copyMenu.innerHTML = '';
                if (sourceCandidates.length === 0) {
                    var emptyLi = document.createElement('li');
                    emptyLi.className = 'dropdown-item-text text-muted small';
                    emptyLi.textContent = cfg.i18n.no_source_translations || 'No filled languages yet.';
                    copyMenu.appendChild(emptyLi);
                } else {
                    sourceCandidates.forEach(function (srcCode) {
                        var li = document.createElement('li');
                        var a = document.createElement('button');
                        a.type = 'button';
                        a.className = 'dropdown-item';
                        var meta = cfg.locales[srcCode];
                        a.textContent = (meta.flag_emoji ? meta.flag_emoji + ' ' : '') +
                            (cfg.i18n.copy_from_locale || 'Copy from :locale').replace(':locale', srcCode.toUpperCase()) +
                            ' (' + (meta.native_name || srcCode) + ')';
                        a.addEventListener('click', function () {
                            copyFromLocale(srcCode);
                        });
                        li.appendChild(a);
                        copyMenu.appendChild(li);
                    });
                }
            }

            // Empty state notice & quick copy buttons
            var activeStats = computeLocaleStatus(activeLocale);
            var emptyBox = rootEl.querySelector('[data-lvt-empty-state]');
            var emptyText = rootEl.querySelector('[data-lvt-empty-text]');
            var emptyCopyActions = rootEl.querySelector('[data-lvt-empty-copy-actions]');
            if (emptyBox) {
                emptyBox.classList.toggle('d-none', activeStats.anyFilled);
                if (emptyText) {
                    emptyText.textContent = (cfg.i18n.translation_not_created || 'Translation for :locale has not been created yet.')
                        .replace(':locale', activeLocale.toUpperCase());
                }
                if (emptyCopyActions) {
                    emptyCopyActions.innerHTML = '';
                    sourceCandidates.forEach(function (srcCode) {
                        var qBtn = document.createElement('button');
                        qBtn.type = 'button';
                        qBtn.className = 'lvt-empty-copy-btn';
                        qBtn.textContent = (cfg.i18n.copy_from_locale || 'Copy from :locale').replace(':locale', srcCode.toUpperCase());
                        qBtn.addEventListener('click', function () {
                            copyFromLocale(srcCode);
                        });
                        emptyCopyActions.appendChild(qBtn);
                    });
                }
            }
        }

        // Bind locale switch buttons.
        rootEl.querySelectorAll('[data-lvt-locale]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                switchLocale(btn.dataset.lvtLocale);
            });
        });

        var clearBtn = rootEl.querySelector('[data-lvt-clear-btn]');
        if (clearBtn) {
            clearBtn.addEventListener('click', clearActiveLocale);
        }

        // Sync before LaveroAdmin AJAX save & native form submit.
        var syncAll = function () {
            if (!document.body.contains(formEl)) {
                return;
            }
            captureActiveLocale();
            syncHiddenInputs();
        };

        formEl.addEventListener('submit', syncAll, true);
        if (window.admin && admin.form && typeof admin.form.addSaveCallback === 'function') {
            admin.form.addSaveCallback(syncAll);
        }

        // Initial hydration (ensure editors & inputs reflect active locale state).
        applyLocaleToFields(activeLocale);
        syncHiddenInputs();
        updateUI();

        registry.instances[cfg.uid] = {
            switchLocale: switchLocale,
            copyFromLocale: copyFromLocale,
            clearActiveLocale: clearActiveLocale,
            getState: function () {
                captureActiveLocale();
                return state;
            },
            sync: syncAll
        };
    }

    registry.initAll = function (scope) {
        var ctx = scope || document;
        ctx.querySelectorAll('[data-translatable-root="1"]').forEach(initRoot);
    };

    window.LaveroTranslatable = registry;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            registry.initAll();
        });
    } else {
        registry.initAll();
    }

    // Re-initialize after LaveroAdmin PJAX page swaps (bind listeners only once).
    if (!registry._eventsBound) {
        registry._eventsBound = true;
        document.addEventListener('pjax:end', function () {
            registry.initAll();
        });
        document.addEventListener('pjax:complete', function () {
            registry.initAll();
        });
    }
})();
