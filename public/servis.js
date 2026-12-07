const intake = document.querySelector('[data-intake]');
const menuButton = document.querySelector('[data-menu-toggle]');
const login = document.querySelector('[data-login]');
const printButton = document.querySelector('[data-print]');

if (menuButton) {
    document.body.classList.add('menu-ready');
    menuButton.hidden = false;

    function showMenu(visible) {
        document.body.classList.toggle('menu-open', visible);
        menuButton.setAttribute('aria-expanded', String(visible));
    }

    menuButton.addEventListener('click', () => showMenu(menuButton.getAttribute('aria-expanded') !== 'true'));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && menuButton.getAttribute('aria-expanded') === 'true') {
            showMenu(false);
            menuButton.focus();
        }
    });
}

if (login) {
    const password = login.elements.password;
    const toggle = login.querySelector('[data-password-toggle]');
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        const visible = password.type === 'password';
        password.type = visible ? 'text' : 'password';
        toggle.textContent = visible ? 'Skrij' : 'Prikaži';
        toggle.setAttribute('aria-pressed', String(visible));
    });

    const demo = document.querySelector('[data-demo-password]');
    if (demo) {
        demo.hidden = false;
        for (const button of demo.querySelectorAll('[data-demo-email]')) {
            button.addEventListener('click', () => {
                login.elements.email.value = button.dataset.demoEmail;
                password.value = demo.dataset.demoPassword;
                login.querySelector('[type="submit"]').focus();
            });
        }
    }
}

if (printButton) {
    printButton.hidden = false;
    printButton.addEventListener('click', () => window.print());
}

const filterToggle = document.querySelector('[data-queue-filter-toggle]');
if (filterToggle) {
    const filterOptions = document.getElementById(filterToggle.getAttribute('aria-controls'));

    function showFilters(visible) {
        filterOptions.hidden = !visible;
        filterToggle.setAttribute('aria-expanded', String(visible));
    }

    showFilters(filterOptions.dataset.activeFilters === 'true');
    filterToggle.hidden = false;
    filterToggle.addEventListener('click', () => showFilters(filterOptions.hidden));
}

const bike = intake?.querySelector('[name="bicycle_id"]');

if (bike) {
    const newBike = intake.querySelector('[data-new-bike]');
    const bikeName = newBike.querySelector('input');

    function updateBikeField() {
        newBike.hidden = bike.value !== '';
        bikeName.disabled = newBike.hidden;
        bikeName.required = !newBike.hidden;
    }

    bike.addEventListener('change', updateBikeField);
    updateBikeField();
}

const estimate = document.querySelector('[data-estimate]');

if (estimate) {
    const items = estimate.querySelector('[data-items]');
    const template = estimate.querySelector('[data-item-template]');
    const addItem = estimate.querySelector('[data-add-item]');
    const total = estimate.querySelector('[data-estimate-total]');
    const currency = new Intl.NumberFormat('sl-SI', { style: 'currency', currency: 'EUR' });

    function refreshEstimate() {
        let cents = 0;
        const rows = items.querySelectorAll('[data-estimate-item]');

        for (const [index, row] of rows.entries()) {
            for (const field of row.querySelectorAll('[data-field]')) {
                field.name = 'items[' + index + '][' + field.dataset.field + ']';
            }

            const quantity = Number(row.querySelector('[data-field="quantity"]').value);
            const price = row.querySelector('[data-field="price"]').value.trim();
            if (Number.isInteger(quantity) && quantity >= 1 && quantity <= 99 && /^\d{1,5}([,.]\d{1,2})?$/.test(price)) {
                const [euros, fraction = ''] = price.replace(',', '.').split('.');
                cents += quantity * (Number(euros) * 100 + Number(fraction.padEnd(2, '0')));
            }
            row.querySelector('[data-remove-item]').hidden = rows.length === 1;
        }

        addItem.disabled = rows.length >= 12;
        total.value = currency.format(cents / 100);
    }

    addItem.hidden = false;
    addItem.addEventListener('click', () => {
        items.append(template.content.cloneNode(true));
        refreshEstimate();
        items.lastElementChild.querySelector('[data-field="description"]').focus();
    });
    items.addEventListener('click', event => {
        if (event.target.matches('[data-remove-item]')) {
            event.target.closest('[data-estimate-item]').remove();
            refreshEstimate();
            addItem.focus();
        }
    });
    items.addEventListener('input', refreshEstimate);
    refreshEstimate();
}
