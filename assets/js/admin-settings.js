/* Progressive enhancement: native selects remain the submitted source of truth. */
(() => {
    function init() {
        if (!document.querySelector('.admin-workspace, .settings-page')) return;
        document.querySelectorAll('.admin-workspace .overflow-x-auto').forEach(region => {
            if (!region.querySelector('table')) return;
            region.tabIndex = 0;
            region.setAttribute('role', 'region');
            if (!region.hasAttribute('aria-label')) region.setAttribute('aria-label', 'Scrollable data table');
        });
        let closeCurrent = () => {};
        document.querySelectorAll('#admin-main-content select').forEach((select, index) => {
            if (select.multiple || select.size > 1 || select.dataset.uiEnhanced || select.closest('#wp-toolbar')) return;
            select.dataset.uiEnhanced = 'true';
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'settings-select-trigger';
            const label = document.createElement('span');
            const chevron = document.createElement('span');
            chevron.className = 'settings-select-chevron';
            chevron.setAttribute('aria-hidden', 'true');
            trigger.append(label, chevron);
            const panel = document.createElement('div');
            panel.className = 'settings-select-panel';
            panel.hidden = true;
            const list = document.createElement('div');
            list.id = `settings-options-${index}`;
            list.setAttribute('role', 'listbox');
            const fieldLabel = select.labels?.[0]?.textContent.trim() || 'Select an option';
            list.setAttribute('aria-label', fieldLabel);
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');
            trigger.setAttribute('aria-controls', list.id);
            const search = document.createElement('input');
            search.type = 'search';
            search.className = 'settings-select-search';
            search.placeholder = 'Search options…';
            search.setAttribute('aria-label', `Search ${fieldLabel}`);
            search.hidden = select.options.length < 8;
            const empty = document.createElement('p');
            empty.className = 'settings-select-empty';
            empty.textContent = 'No matching options';
            empty.setAttribute('role', 'status');
            empty.hidden = true;
            panel.append(search, list, empty);
            document.body.append(panel);
            select.after(trigger);
            function sync() {
                label.textContent = select.selectedOptions[0]?.textContent || 'Choose an option';
                trigger.disabled = select.disabled;
                trigger.setAttribute('aria-label', `${fieldLabel}: ${label.textContent}`);
            }
            function close(focus = false) {
                panel.hidden = true;
                trigger.setAttribute('aria-expanded', 'false');
                if (focus) trigger.focus();
            }
            function render() {
                list.replaceChildren();
                Array.from(select.options).forEach(option => {
                    if (option.hidden || !option.textContent.toLowerCase().includes(search.value.toLowerCase())) return;
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.className = 'settings-select-option';
                    item.setAttribute('role', 'option');
                    item.setAttribute('aria-selected', String(option.selected));
                    item.tabIndex = -1;
                    item.disabled = option.disabled;
                    item.textContent = option.textContent;
                    item.addEventListener('click', () => {
                        select.value = option.value;
                        sync();
                        close(true);
                        select.dispatchEvent(new Event('change', {bubbles:true}));
                    });
                    list.append(item);
                });
                empty.hidden = list.children.length !== 0;
            }
            function open() {
                closeCurrent();
                closeCurrent = close;
                sync();
                search.value = '';
                render();
                const rect = trigger.getBoundingClientRect();
                panel.style.width = `${Math.min(rect.width, innerWidth - 24)}px`;
                panel.style.left = `${Math.max(12, Math.min(rect.left, innerWidth - rect.width - 12))}px`;
                const below = innerHeight - rect.bottom - 16;
                const above = below < 180 && rect.top > below;
                panel.style.maxHeight = `${Math.max(80, Math.min(320, above ? rect.top - 16 : below))}px`;
                panel.style.top = above ? 'auto' : `${rect.bottom + 6}px`;
                panel.style.bottom = above ? `${innerHeight - rect.top + 6}px` : 'auto';
                panel.hidden = false;
                trigger.setAttribute('aria-expanded', 'true');
                (search.hidden ? list.querySelector('[aria-selected=true]:not(:disabled)') || list.querySelector('button:not(:disabled)') : search)?.focus();
            }
            trigger.addEventListener('click', () => panel.hidden ? open() : close());
            trigger.addEventListener('keydown', event => {
                if (['ArrowDown','ArrowUp'].includes(event.key)) { event.preventDefault(); open(); }
            });
            panel.addEventListener('keydown', event => {
                const options = Array.from(list.querySelectorAll('button:not(:disabled)'));
                const current = options.indexOf(document.activeElement);
                if (event.key === 'Escape') { event.preventDefault(); close(true); }
                else if (event.key === 'Tab') close(true);
                else if (['ArrowDown','ArrowUp','Home','End'].includes(event.key) && options.length) {
                    event.preventDefault();
                    let next = event.key === 'ArrowUp' ? current - 1 : current + 1;
                    if (event.key === 'Home') next = 0;
                    if (event.key === 'End') next = options.length - 1;
                    options[(next + options.length) % options.length].focus();
                }
            });
            search.addEventListener('input', render);
            select.addEventListener('change', sync);
            select.addEventListener('invalid', event => { event.preventDefault(); open(); });
            select.form?.addEventListener('reset', () => setTimeout(sync, 0));
            // Edit dialogs assign select.value before opening; reflect that value
            // without firing a change event or submitting an automatic-save form.
            const dialog = select.closest('[role="dialog"], .fixed');
            if (dialog) new MutationObserver(sync).observe(dialog, {attributes:true, attributeFilter:['class','style']});
            new MutationObserver(sync).observe(select, {subtree:true, childList:true, attributes:true, attributeFilter:['disabled','selected','value']});
            trigger.addEventListener('focus', sync);
            select.labels?.forEach(element => element.addEventListener('click', event => { event.preventDefault(); trigger.focus(); }));
            document.addEventListener('pointerdown', event => { if (!panel.contains(event.target) && !trigger.contains(event.target)) close(); });
            window.addEventListener('resize', () => close());
            document.addEventListener('scroll', event => { if (!panel.contains(event.target)) close(); }, true);
            sync();
            select.hidden = true;
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
    else init();
})();
