/* The page of a client: opens the Paystack window for a pending online request, and shows the bank details only while "bank transfer" is chosen. */
(function () {
    'use strict';
    var box = document.getElementById('aiu-pay');
    if (box && window.PaystackPop) {
        var go = function () {
            new window.PaystackPop().newTransaction({
                key: box.dataset.key,
                email: box.dataset.email,
                amount: parseInt(box.dataset.amount, 10),
                currency: box.dataset.currency,
                ref: box.dataset.ref,
                onSuccess: function () { window.location.href = box.dataset.done; },
                onCancel: function () { window.location.href = box.dataset.back + '#aiu-mytopups'; }
            });
        };
        go();
    }
    var form = document.getElementById('aiu-buyform');
    var transfer = document.getElementById('aiu-transfer');
    if (form && transfer) {
        var sync = function () {
            var chosen = form.querySelector('input[name="method"]:checked');
            transfer.hidden = !chosen || chosen.value !== 'transfer';
        };
        form.addEventListener('change', sync);
        sync();
    }
})();
