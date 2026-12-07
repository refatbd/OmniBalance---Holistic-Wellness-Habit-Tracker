<style nonce="{{ $cspNonce ?? '' }}">
    .omni-select-host {
        position: relative;
        display: block;
        width: 100%;
        min-width: 0;
    }
    .omni-select-host.omni-select-host--inline {
        display: inline-block;
    }
    .omni-native-select {
        position: absolute !important;
        inset: 0 !important;
        width: 100% !important;
        height: 100% !important;
        opacity: 0 !important;
        pointer-events: none !important;
        margin: 0 !important;
        z-index: 0 !important;
    }
    .omni-select-trigger {
        position: relative;
        z-index: 1;
        width: 100%;
        min-height: 46px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 14px;
        border-radius: 12px;
        border: 1px solid #d1d5db;
        background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        color: #111827;
        font-size: 14px;
        font-weight: 500;
        line-height: 1.35;
        text-align: left;
        cursor: pointer;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        transition: border-color 150ms ease, box-shadow 150ms ease, background-color 150ms ease, transform 120ms ease;
    }
    .omni-select-trigger:hover:not(:disabled) {
        border-color: #9ca3af;
        background: #ffffff;
    }
    .omni-select-trigger:focus-visible,
    .omni-select-trigger[aria-expanded="true"] {
        outline: none;
        border-color: #10b981;
        background: #ffffff;
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.16), 0 4px 12px rgba(15, 23, 42, 0.06);
    }
    .omni-select-trigger:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }
    .omni-select-trigger--sm {
        min-height: 32px;
        padding: 5px 9px;
        border-radius: 8px;
        font-size: 12px;
        gap: 6px;
        line-height: 1.25;
    }
    .omni-select-trigger-text {
        flex: 1 1 auto;
        min-width: 0;
        white-space: normal;
        word-break: break-word;
    }
    .omni-select-trigger--sm .omni-select-trigger-text {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .omni-select-trigger-text.is-placeholder {
        color: #6b7280;
        font-weight: 400;
    }
    .omni-select-chevron {
        flex: 0 0 auto;
        width: 16px;
        height: 16px;
        color: #6b7280;
        transition: transform 180ms cubic-bezier(0.16, 1, 0.3, 1), color 150ms ease;
    }
    .omni-select-trigger--sm .omni-select-chevron {
        width: 14px;
        height: 14px;
    }
    .omni-select-trigger[aria-expanded="true"] .omni-select-chevron {
        transform: rotate(180deg);
        color: #10b981;
    }

    /* Dark Mode Trigger */
    html.dark .omni-select-trigger {
        border-color: #4b5563;
        background: linear-gradient(180deg, rgba(55, 65, 81, 0.85) 0%, rgba(31, 41, 55, 0.92) 100%);
        color: #f9fafb;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.22);
    }
    html.dark .omni-select-trigger:hover:not(:disabled) {
        border-color: #6b7280;
        background: rgba(55, 65, 81, 0.95);
    }
    html.dark .omni-select-trigger:focus-visible,
    html.dark .omni-select-trigger[aria-expanded="true"] {
        border-color: #10b981;
        background: #1f2937;
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22), 0 6px 16px rgba(0, 0, 0, 0.35);
    }
    html.dark .omni-select-trigger-text.is-placeholder {
        color: #9ca3af;
    }
    html.dark .omni-select-chevron {
        color: #9ca3af;
    }

    /* Portal Popover Menu */
    .omni-select-popover {
        position: fixed;
        z-index: 9999;
        display: flex;
        flex-direction: column;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #0f172a;
        box-shadow: 0 20px 44px -12px rgba(15, 23, 42, 0.22), 0 6px 18px -6px rgba(15, 23, 42, 0.1);
        overflow: hidden;
        opacity: 0;
        transform: translateY(-4px) scale(0.985);
        transition: opacity 140ms ease, transform 160ms cubic-bezier(0.16, 1, 0.3, 1);
    }
    .omni-select-popover.is-open {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
    .omni-select-popover.is-above {
        transform: translateY(4px) scale(0.985);
    }
    .omni-select-popover.is-above.is-open {
        transform: translateY(0) scale(1);
    }
    html.dark .omni-select-popover {
        border-color: #374151;
        background: #1f2937;
        color: #f8fafc;
        box-shadow: 0 24px 48px -12px rgba(0, 0, 0, 0.6), 0 8px 20px -6px rgba(0, 0, 0, 0.45);
    }

    .omni-select-search-wrap {
        position: relative;
        padding: 8px;
        border-bottom: 1px solid #f1f5f9;
        background: #f8fafc;
    }
    html.dark .omni-select-search-wrap {
        border-bottom-color: #374151;
        background: #111827;
    }
    .omni-select-search-icon {
        position: absolute;
        left: 18px;
        top: 50%;
        transform: translateY(-50%);
        width: 15px;
        height: 15px;
        color: #94a3b8;
        pointer-events: none;
    }
    .omni-select-search {
        width: 100%;
        padding: 7px 10px 7px 32px;
        border-radius: 9px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #0f172a;
        font-size: 13px;
        outline: none;
        transition: border-color 140ms ease, box-shadow 140ms ease;
    }
    .omni-select-search:focus {
        border-color: #10b981;
        box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.18);
    }
    html.dark .omni-select-search {
        border-color: #4b5563;
        background: #1f2937;
        color: #f8fafc;
    }

    .omni-select-list {
        max-height: 260px;
        overflow-y: auto;
        padding: 6px;
        display: flex;
        flex-direction: column;
        gap: 2px;
        scrollbar-width: thin;
        scrollbar-color: #cbd5e1 transparent;
    }
    html.dark .omni-select-list {
        scrollbar-color: #4b5563 transparent;
    }
    .omni-select-option {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 9px 11px;
        border-radius: 10px;
        border: 1px solid transparent;
        background: transparent;
        color: #1e293b;
        font-size: 13.5px;
        font-weight: 500;
        line-height: 1.38;
        text-align: left;
        cursor: pointer;
        transition: background-color 120ms ease, color 120ms ease, border-color 120ms ease;
    }
    .omni-select-option:hover:not(:disabled),
    .omni-select-option.is-active:not(:disabled) {
        background: #f1f5f9;
        color: #0f172a;
    }
    .omni-select-option.is-selected {
        background: #ecfdf5;
        border-color: rgba(16, 185, 129, 0.28);
        color: #047857;
        font-weight: 600;
    }
    .omni-select-option:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }
    .omni-select-option-label {
        flex: 1 1 auto;
        min-width: 0;
        white-space: normal;
        word-break: break-word;
    }
    .omni-select-check {
        flex: 0 0 auto;
        width: 16px;
        height: 16px;
        color: #10b981;
        opacity: 0;
        transform: scale(0.8);
        transition: opacity 120ms ease, transform 120ms ease;
    }
    .omni-select-option.is-selected .omni-select-check {
        opacity: 1;
        transform: scale(1);
    }

    html.dark .omni-select-option {
        color: #e5e7eb;
    }
    html.dark .omni-select-option:hover:not(:disabled),
    html.dark .omni-select-option.is-active:not(:disabled) {
        background: rgba(255, 255, 255, 0.07);
        color: #ffffff;
    }
    html.dark .omni-select-option.is-selected {
        background: rgba(16, 185, 129, 0.16);
        border-color: rgba(52, 211, 153, 0.35);
        color: #34d399;
    }

    .omni-select-empty {
        padding: 14px 12px;
        text-align: center;
        font-size: 12.5px;
        color: #64748b;
    }
    html.dark .omni-select-empty {
        color: #9ca3af;
    }
</style>

<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    if (window.__omniModernSelectInit) return;
    window.__omniModernSelectInit = true;

    const chevronSvg = '<svg class="omni-select-chevron" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 8l4 4 4-4"/></svg>';
    const checkSvg = '<svg class="omni-select-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 10.5l3.2 3.2L15 7"/></svg>';
    const searchSvg = '<svg class="omni-select-search-icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8.5 3.5a5 5 0 100 10 5 5 0 000-10zM15.5 15.5l-3-3"/></svg>';

    let activePopover = null;
    let activeHost = null;
    let activeTrigger = null;
    let activeSelect = null;

    function getSelectedOption(select) {
        if (select.selectedIndex >= 0 && select.options[select.selectedIndex]) {
            return select.options[select.selectedIndex];
        }
        return select.options[0] || null;
    }

    function syncTrigger(select) {
        const ref = select.__omniSelect;
        if (!ref) return;
        const opt = getSelectedOption(select);
        const label = opt ? opt.text.trim() : '';
        ref.labelEl.textContent = label || 'Select';
        ref.labelEl.classList.toggle('is-placeholder', !opt || opt.value === '');
        ref.trigger.disabled = !!select.disabled;
    }

    function closePopover(restoreFocus) {
        if (!activePopover) return;
        const popoverToRemove = activePopover;
        const triggerToReset = activeTrigger;
        activePopover = null;
        activeHost = null;
        activeTrigger = null;
        activeSelect = null;

        if (triggerToReset) {
            triggerToReset.setAttribute('aria-expanded', 'false');
            if (restoreFocus) {
                triggerToReset.focus({ preventScroll: true });
            }
        }
        popoverToRemove.classList.remove('is-open');
        setTimeout(function () {
            if (popoverToRemove.parentNode) popoverToRemove.parentNode.removeChild(popoverToRemove);
        }, 120);
    }

    function positionPopover(popover, trigger, isCompact) {
        const rect = trigger.getBoundingClientRect();
        if (rect.width === 0 && rect.height === 0) {
            closePopover(false);
            return;
        }
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const margin = 8;
        const minWidth = isCompact ? Math.max(rect.width, 168) : rect.width;
        const width = Math.min(minWidth, vw - margin * 2);

        let left = rect.left;
        if (left + width > vw - margin) {
            left = Math.max(margin, vw - margin - width);
        }
        if (left < margin) left = margin;

        popover.style.width = width + 'px';
        popover.style.left = left + 'px';

        const spaceBelow = vh - rect.bottom - margin;
        const spaceAbove = rect.top - margin;
        const maxPopHeight = 320;
        const openAbove = spaceBelow < 210 && spaceAbove > spaceBelow;

        popover.classList.toggle('is-above', openAbove);
        if (openAbove) {
            popover.style.top = 'auto';
            popover.style.bottom = (vh - rect.top + 6) + 'px';
            popover.style.maxHeight = Math.min(maxPopHeight, Math.max(140, spaceAbove - 6)) + 'px';
        } else {
            popover.style.bottom = 'auto';
            popover.style.top = (rect.bottom + 6) + 'px';
            popover.style.maxHeight = Math.min(maxPopHeight, Math.max(140, spaceBelow - 6)) + 'px';
        }
    }

    function openPopover(select) {
        if (select.disabled) return;
        const ref = select.__omniSelect;
        if (!ref) return;

        if (activeSelect === select) {
            closePopover(true);
            return;
        }
        closePopover(false);

        const popover = document.createElement('div');
        popover.className = 'omni-select-popover';
        popover.setAttribute('role', 'listbox');

        const options = Array.from(select.options);
        const showSearch = options.length > 8;
        let searchInput = null;

        if (showSearch) {
            const searchWrap = document.createElement('div');
            searchWrap.className = 'omni-select-search-wrap';
            searchWrap.innerHTML = searchSvg;
            searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'omni-select-search';
            searchInput.placeholder = 'Search options...';
            searchInput.autocomplete = 'off';
            searchWrap.appendChild(searchInput);
            popover.appendChild(searchWrap);
        }

        const list = document.createElement('div');
        list.className = 'omni-select-list';
        popover.appendChild(list);

        const emptyEl = document.createElement('div');
        emptyEl.className = 'omni-select-empty';
        emptyEl.textContent = 'No matching option found';
        emptyEl.style.display = 'none';
        list.appendChild(emptyEl);

        let highlightedIndex = -1;
        const buttons = [];

        function setHighlight(idx) {
            buttons.forEach(function (b) { b.classList.remove('is-active'); });
            if (idx >= 0 && buttons[idx]) {
                highlightedIndex = idx;
                buttons[idx].classList.add('is-active');
                buttons[idx].scrollIntoView({ block: 'nearest' });
            }
        }

        function commitSelection(index) {
            const changed = select.selectedIndex !== index;
            select.selectedIndex = index;
            syncTrigger(select);
            closePopover(true);
            if (changed) {
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        options.forEach(function (opt, idx) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'omni-select-option';
            btn.setAttribute('role', 'option');
            btn.disabled = !!opt.disabled;
            const isSelected = idx === select.selectedIndex;
            if (isSelected) {
                btn.classList.add('is-selected');
                btn.setAttribute('aria-selected', 'true');
            } else {
                btn.setAttribute('aria-selected', 'false');
            }

            const span = document.createElement('span');
            span.className = 'omni-select-option-label';
            span.textContent = opt.text.trim();
            btn.appendChild(span);
            btn.insertAdjacentHTML('beforeend', checkSvg);

            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (opt.disabled) return;
                commitSelection(idx);
            });

            list.appendChild(btn);
            buttons.push(btn);
        });

        function visibleButtons() {
            return buttons.filter(function (b) { return b.style.display !== 'none' && !b.disabled; });
        }

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                const q = searchInput.value.trim().toLowerCase();
                let visibleCount = 0;
                buttons.forEach(function (btn) {
                    const txt = btn.textContent.toLowerCase();
                    const match = !q || txt.indexOf(q) !== -1;
                    btn.style.display = match ? '' : 'none';
                    if (match) visibleCount++;
                });
                emptyEl.style.display = visibleCount === 0 ? 'block' : 'none';
                highlightedIndex = -1;
            });
        }

        popover.addEventListener('keydown', function (e) {
            const vis = visibleButtons();
            if (!vis.length) return;
            const curVisIdx = highlightedIndex >= 0 ? vis.indexOf(buttons[highlightedIndex]) : vis.indexOf(buttons[select.selectedIndex]);

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                const nextBtn = vis[(curVisIdx + 1) % vis.length];
                setHighlight(buttons.indexOf(nextBtn));
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                const prevBtn = vis[(curVisIdx - 1 + vis.length) % vis.length];
                setHighlight(buttons.indexOf(prevBtn));
            } else if (e.key === 'Enter' && document.activeElement !== searchInput) {
                if (highlightedIndex >= 0 && !buttons[highlightedIndex].disabled) {
                    e.preventDefault();
                    commitSelection(highlightedIndex);
                }
            } else if (e.key === 'Enter' && document.activeElement === searchInput) {
                if (highlightedIndex >= 0 && !buttons[highlightedIndex].disabled) {
                    e.preventDefault();
                    commitSelection(highlightedIndex);
                } else if (vis.length === 1) {
                    e.preventDefault();
                    commitSelection(buttons.indexOf(vis[0]));
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closePopover(true);
            }
        });

        document.body.appendChild(popover);
        positionPopover(popover, ref.trigger, ref.isCompact);

        ref.trigger.setAttribute('aria-expanded', 'true');
        activePopover = popover;
        activeHost = ref.host;
        activeTrigger = ref.trigger;
        activeSelect = select;

        requestAnimationFrame(function () {
            popover.classList.add('is-open');
            const selectedBtn = buttons[select.selectedIndex];
            if (selectedBtn) selectedBtn.scrollIntoView({ block: 'nearest' });
            if (searchInput && window.innerWidth >= 640) {
                searchInput.focus({ preventScroll: true });
            }
        });
    }

    function enhanceSelect(select) {
        if (!select || select.__omniSelect || select.multiple || select.hasAttribute('data-native-select')) return;

        const host = document.createElement('div');
        const isInline = select.classList.contains('inline') || select.classList.contains('inline-block');
        host.className = 'omni-select-host' + (isInline ? ' omni-select-host--inline' : '');

        if (select.classList.contains('mt-1')) host.classList.add('mt-1');
        if (select.classList.contains('mt-2')) host.classList.add('mt-2');
        if (select.classList.contains('mb-2')) host.classList.add('mb-2');
        if (select.classList.contains('mb-3')) host.classList.add('mb-3');

        const isCompact = select.classList.contains('text-xs') || select.classList.contains('p-1') || select.classList.contains('p-1.5');

        const parent = select.parentNode;
        if (!parent) return;
        parent.insertBefore(host, select);
        host.appendChild(select);
        select.classList.add('omni-native-select');
        select.tabIndex = -1;

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'omni-select-trigger' + (isCompact ? ' omni-select-trigger--sm' : '');
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        if (select.id) trigger.setAttribute('data-omni-for', select.id);
        if (select.name) trigger.setAttribute('data-omni-name', select.name);

        const labelEl = document.createElement('span');
        labelEl.className = 'omni-select-trigger-text';
        trigger.appendChild(labelEl);
        trigger.insertAdjacentHTML('beforeend', chevronSvg);

        host.appendChild(trigger);

        select.__omniSelect = { host: host, trigger: trigger, labelEl: labelEl, isCompact: isCompact };
        syncTrigger(select);

        trigger.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openPopover(select);
        });

        trigger.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === ' ' || e.key === 'Enter') {
                e.preventDefault();
                openPopover(select);
            }
        });

        select.addEventListener('change', function () {
            syncTrigger(select);
        });

        const obs = new MutationObserver(function () {
            syncTrigger(select);
        });
        obs.observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });
    }

    // Patch native HTMLSelectElement.value & selectedIndex so programmatic updates stay synced
    if (!window.__omniSelectProtoPatched) {
        window.__omniSelectProtoPatched = true;
        const valDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
        if (valDesc && valDesc.set && valDesc.get) {
            Object.defineProperty(HTMLSelectElement.prototype, 'value', {
                configurable: true,
                get: function () { return valDesc.get.call(this); },
                set: function (v) {
                    valDesc.set.call(this, v);
                    if (this.__omniSelect) syncTrigger(this);
                }
            });
        }
        const idxDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
        if (idxDesc && idxDesc.set && idxDesc.get) {
            Object.defineProperty(HTMLSelectElement.prototype, 'selectedIndex', {
                configurable: true,
                get: function () { return idxDesc.get.call(this); },
                set: function (i) {
                    idxDesc.set.call(this, i);
                    if (this.__omniSelect) syncTrigger(this);
                }
            });
        }
    }

    function initAll() {
        document.querySelectorAll('select').forEach(enhanceSelect);
    }

    document.addEventListener('click', function (e) {
        if (!activePopover) return;
        if (activePopover.contains(e.target) || (activeTrigger && activeTrigger.contains(e.target))) return;
        closePopover(false);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && activePopover) {
            closePopover(true);
        }
    });

    window.addEventListener('resize', function () {
        if (activePopover && activeTrigger && activeSelect && activeSelect.__omniSelect) {
            positionPopover(activePopover, activeTrigger, activeSelect.__omniSelect.isCompact);
        }
    });

    window.addEventListener('scroll', function (e) {
        if (!activePopover || !activeTrigger || !activeSelect || !activeSelect.__omniSelect) return;
        if (activePopover.contains(e.target)) return;
        positionPopover(activePopover, activeTrigger, activeSelect.__omniSelect.isCompact);
    }, true);

    document.addEventListener('reset', function () {
        setTimeout(function () {
            document.querySelectorAll('select').forEach(syncTrigger);
        }, 0);
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }

    window.OmniModernSelect = { init: initAll, sync: syncTrigger };
})();
</script>
