(() => {
    'use strict';

    const tabs = document.querySelector('[data-report-tabs]');
    if (!tabs) return;

    const heading = tabs.querySelector('[data-report-range-heading]');
    const basis = tabs.querySelector('[data-report-date-basis]');
    const unfiltered = tabs.querySelector('[data-report-unfiltered]');

    function updateDateScope(event) {
        if (!event.target.closest('[data-report-tab]')) return;

        const isHistory = tabs.querySelector('[data-report-tab="history"]').getAttribute('aria-selected') === 'true';
        heading.textContent = isHistory ? 'Order placement date range' : 'Payment date range';
        basis.textContent = isHistory ? 'Order placement dates' : 'Payment dates';
        if (unfiltered) unfiltered.textContent = isHistory ? 'All orders' : 'All payments';
    }

    tabs.addEventListener('click', updateDateScope);
    tabs.addEventListener('keydown', updateDateScope);
})();
