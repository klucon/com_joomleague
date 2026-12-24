(() => {
    'use strict';
    const initialise = () => {
        document.querySelectorAll('.mod-joomleague-form').forEach(root => {
            if (root.dataset.jlFormReady) return;
            root.dataset.jlFormReady = '1';
            let active = null;
            let closeTimer = null;
            const close = () => {
                clearTimeout(closeTimer);
                if (active) active.tooltip.hidden = true;
                active = null;
            };
            const scheduleClose = () => { closeTimer = setTimeout(close, 150); };
            const position = () => {
                if (!active) return;
                const {trigger, tooltip} = active;
                const anchor = trigger.getBoundingClientRect();
                if (anchor.bottom < 0 || anchor.top > innerHeight) { close(); return; }
                const box = tooltip.getBoundingClientRect();
                tooltip.style.left = Math.max(12, Math.min(innerWidth - box.width - 12, anchor.left + anchor.width / 2 - box.width / 2)) + 'px';
                tooltip.style.top = Math.max(12, anchor.top >= box.height + 12 ? anchor.top - box.height - 8 : Math.min(innerHeight - box.height - 12, anchor.bottom + 8)) + 'px';
            };
            const show = trigger => {
                clearTimeout(closeTimer);
                const tooltip = document.getElementById(trigger.getAttribute('aria-describedby'));
                if (!tooltip || !root.contains(tooltip)) return;
                close();
                tooltip.hidden = false;
                active = {trigger, tooltip};
                position();
            };
            root.querySelectorAll('[data-jl-form-trigger]').forEach(trigger => {
                const tooltip = document.getElementById(trigger.getAttribute('aria-describedby'));
                if (!tooltip) return;
                trigger.addEventListener('pointerenter', event => { if (event.pointerType !== 'touch') show(trigger); });
                trigger.addEventListener('pointerleave', scheduleClose);
                trigger.addEventListener('focus', () => show(trigger));
                trigger.addEventListener('blur', close);
                if (trigger.tagName === 'BUTTON') trigger.addEventListener('click', () => show(trigger));
                tooltip.addEventListener('pointerenter', () => clearTimeout(closeTimer));
                tooltip.addEventListener('pointerleave', scheduleClose);
            });
            document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
            document.addEventListener('pointerdown', event => { if (!root.contains(event.target)) close(); });
            document.addEventListener('scroll', position, {passive:true, capture:true});
            window.addEventListener('resize', position, {passive:true});
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialise, {once:true});
    else initialise();
})();
