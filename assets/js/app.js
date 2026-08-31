const savedTheme = localStorage.getItem('walletx-theme');
if (savedTheme === 'dark') document.documentElement.dataset.theme = 'dark';

window.addEventListener('pageshow', event => {
    if (event.persisted && /\/(?:user|admin)\//.test(window.location.pathname)) {
        window.location.reload();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    const themeToggle = document.querySelector('[data-theme-toggle]');
    const themeLabel = document.querySelector('[data-theme-label]');
    const updateThemeLabel = () => {
        const dark = document.documentElement.dataset.theme === 'dark';
        if (themeLabel) themeLabel.textContent = dark ? 'Light mode' : 'Dark mode';
        if (themeToggle) themeToggle.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
    };
    updateThemeLabel();
    if (themeToggle) themeToggle.addEventListener('click', () => {
        const dark = document.documentElement.dataset.theme !== 'dark';
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        localStorage.setItem('walletx-theme', dark ? 'dark' : 'light');
        updateThemeLabel();
    });
    document.querySelectorAll('[data-count]').forEach(el => {
        const target = Number(el.dataset.count);
        if (!Number.isFinite(target) || target <= 0) return;
        const duration = 600;
        const start = performance.now();
        const tick = now => {
            const progress = Math.min(1, (now - start) / duration);
            el.textContent = '৳' + (target * (1 - Math.pow(1 - progress, 3))).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (progress < 1) requestAnimationFrame(tick);
        };
        el.textContent = '৳0.00';
        requestAnimationFrame(tick);
    });
    document.querySelectorAll('.toast').forEach(el => setTimeout(() => el.remove(), 4200));
    const menu = document.querySelector('.menu-toggle');
    const nav = document.querySelector('.desktop-nav');
    if (menu && nav) menu.addEventListener('click', () => {
        const open = nav.classList.toggle('open');
        menu.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.querySelectorAll('[data-toggle-balance]').forEach(btn => btn.addEventListener('click', () => {
        document.querySelectorAll('.balance-value').forEach(el => {
            el.dataset.visible = el.dataset.visible !== 'false' ? 'false' : 'true';
            el.textContent = el.dataset.visible === 'false' ? '৳ ••••••' : el.dataset.amount;
        });
    }));
    document.querySelectorAll('[data-quick-amount]').forEach(button => button.addEventListener('click', () => {
        const amountInput = document.querySelector('#bank-amount');
        if (amountInput) {
            amountInput.value = button.dataset.quickAmount;
            amountInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }));
    const demoCardForm = document.querySelector('#demo-card-form');
    if (demoCardForm) {
        const cardNumber = demoCardForm.querySelector('#card-number');
        const cardholder = demoCardForm.querySelector('#cardholder');
        const expiry = demoCardForm.querySelector('#expiry');
        const cvv = demoCardForm.querySelector('#cvv');
        const amount = demoCardForm.querySelector('#add-amount');
        const submitButton = demoCardForm.querySelector('[data-open-confirm]');
        const dialog = demoCardForm.querySelector('#demo-confirm-dialog');
        const numberPreview = demoCardForm.querySelector('[data-card-preview-number]');
        const typePreview = demoCardForm.querySelector('[data-card-preview-type]');
        const typeHelp = demoCardForm.querySelector('[data-card-type-help]');
        const namePreview = demoCardForm.querySelector('[data-card-preview-name]');
        const expiryPreview = demoCardForm.querySelector('[data-card-preview-expiry]');
        const amountPreview = demoCardForm.querySelector('[data-balance-add]');
        const balancePreview = demoCardForm.querySelector('[data-balance-new]');
        const confirmAmount = demoCardForm.querySelector('[data-confirm-amount]');
        const confirmBalance = demoCardForm.querySelector('[data-confirm-balance]');
        const confirmMethod = demoCardForm.querySelector('[data-confirm-method]');
        const currentBalance = Number(balancePreview.textContent.replace(/[^\d.]/g, '')) - 1000;
        const formatMoney = value => '৳' + Math.max(0, value).toLocaleString('en-US', { maximumFractionDigits: 0 });
        const detectCardType = digits => {
            if (/^4/.test(digits)) return { name: 'Visa', length: 16 };
            if (/^(5[1-5]|2(22[1-9]|2[3-9]\d|[3-6]\d{2}|7([01]\d|20)))/.test(digits)) return { name: 'Mastercard', length: 16 };
            if (/^3[47]/.test(digits)) return { name: 'American Express', length: 15 };
            return null;
        };
        const updateCardNumber = () => {
            const digits = cardNumber.value.replace(/\D/g, '').slice(0, 16);
            cardNumber.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
            const lastFour = digits.slice(-4);
            numberPreview.textContent = lastFour ? '•••• •••• •••• ' + lastFour : '•••• •••• •••• ••••';
            const cardType = detectCardType(digits);
            typePreview.textContent = cardType ? cardType.name.toUpperCase() : 'CARD';
            cardNumber.dataset.cardType = cardType ? cardType.name : '';
            typeHelp.textContent = cardType ? cardType.name + ' detected.' : 'Supported card type will be detected as you type.';
        };
        const update = () => {
            const value = Number(amount.value);
            const validAmount = Number.isInteger(value) && value >= 1 && value <= 50000;
            const digits = cardNumber.value.replace(/\D/g, '');
            const cardType = detectCardType(digits);
            const validCard = digits.length === 16 && cardholder.value.trim().length > 0 && /^\d{2}\/\d{2}$/.test(expiry.value) && /^\d{3,4}$/.test(cvv.value);
            const displayedAmount = validAmount ? formatMoney(value) : '৳0';
            amountPreview.textContent = displayedAmount;
            balancePreview.textContent = formatMoney(currentBalance + (validAmount ? value : 0));
            confirmAmount.textContent = displayedAmount;
            confirmBalance.textContent = formatMoney(currentBalance + (validAmount ? value : 0));
            confirmMethod.textContent = cardType && digits.length >= 4 ? cardType.name + ' ···· ' + digits.slice(-4) : 'Card ···· ••••';
            submitButton.textContent = 'Add ' + displayedAmount + ' to Wallet';
            submitButton.disabled = !(validAmount && validCard);
            document.querySelectorAll('[data-add-amount]').forEach(button => button.classList.toggle('is-selected', Number(button.dataset.addAmount) === value));
        };
        cardNumber.addEventListener('input', () => { updateCardNumber(); update(); });
        cardholder.addEventListener('input', () => {
            cardholder.value = cardholder.value.toUpperCase();
            namePreview.textContent = cardholder.value.trim() || 'CARDHOLDER NAME';
            update();
        });
        expiry.addEventListener('input', () => {
            const digits = expiry.value.replace(/\D/g, '').slice(0, 4);
            expiry.value = digits.length > 2 ? digits.slice(0, 2) + '/' + digits.slice(2) : digits;
            expiryPreview.textContent = expiry.value || 'MM/YY';
            update();
        });
        cvv.addEventListener('input', () => { cvv.value = cvv.value.replace(/\D/g, '').slice(0, 4); update(); });
        amount.addEventListener('input', update);
        demoCardForm.querySelectorAll('[data-add-amount]').forEach(button => button.addEventListener('click', () => {
            amount.value = button.dataset.addAmount;
            update();
        }));
        submitButton.addEventListener('click', () => { if (!submitButton.disabled) dialog.showModal(); });
        demoCardForm.querySelector('[data-close-confirm]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => submitButton.focus());
        demoCardForm.querySelector('[data-confirm-submit]').addEventListener('click', () => {
            demoCardForm.querySelector('#confirm-payment').value = '1';
        });
        updateCardNumber();
        namePreview.textContent = cardholder.value.toUpperCase() || 'CARDHOLDER NAME';
        update();
    }
    document.querySelectorAll('[data-user-balance-select]').forEach(select => {
        const output = document.querySelector('[data-user-balance]');
        const updateBalance = () => {
            const option = select.selectedOptions[0];
            output.textContent = option && option.dataset.balance
                ? '৳' + Number(option.dataset.balance).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                : 'Select a user';
        };
        select.addEventListener('change', updateBalance);
        updateBalance();
    });
    document.querySelectorAll('form').forEach(form => form.addEventListener('submit', event => {
        if (form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = 'true';
        const submit = form.querySelector('button[type="submit"], button:not([type])');
        if (submit) { submit.disabled = true; submit.classList.add('is-loading'); submit.setAttribute('aria-busy', 'true'); }
    }));
    document.querySelectorAll('[data-confirm]').forEach(el => el.addEventListener('click', e => { if (!confirm(el.dataset.confirm)) e.preventDefault(); }));
});