const printReceipt = document.querySelector('[data-receipt-print]');

printReceipt.addEventListener('click', () => window.print());
printReceipt.hidden = false;
