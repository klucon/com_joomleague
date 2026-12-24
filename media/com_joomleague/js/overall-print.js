(() => {
    'use strict';
    const init = () => {
        const button = document.querySelector('button[data-jl-print-control]');
        if (!button || button.dataset.jlPrintBound || typeof window.print !== 'function') return;
        button.dataset.jlPrintBound = '1';
        button.addEventListener('click', () => window.print());
        if (button.hasAttribute('data-jl-print-auto')) window.print();
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once: true});
    else init();
})();
