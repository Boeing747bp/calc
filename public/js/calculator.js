(function () {
    var rates = JSON.parse(document.getElementById('rates-data').textContent);
    var form = document.getElementById('calc-form');
    var marketplace = document.getElementById('marketplace');
    var category = document.getElementById('category');
    var commission = document.getElementById('commission_percent');
    var categoryFilter = document.getElementById('category-filter');
    var price = document.getElementById('price');
    var ozonLowPrice = document.getElementById('ozon-low-price');
    var affiliate = document.getElementById('affiliate');
    var taxMode = document.getElementById('tax_mode');
    var taxPercent = document.getElementById('tax_percent');
    var taxHint = document.getElementById('tax-hint');
    var fields = ['price', 'cost', 'commission_percent', 'logistics', 'reverse_logistics', 'buyout_percent', 'storage', 'ads_percent', 'acquiring_percent', 'tax_percent'];
    var taxDefaults = {income: 6, income_expense: 15};
    var taxHints = {
        income: 'Процент от цены продажи.',
        income_expense: 'Процент от цены за вычетом себестоимости, комиссии, логистики, хранения, рекламы и эквайринга.'
    };

    var OZON_RATE_MIN_PRICE = 300;
    var display = new Intl.NumberFormat('ru-RU', {minimumFractionDigits: 2, maximumFractionDigits: 2});

    function pretty(value) {
        return String(parseFloat(value)).replace('.', ',');
    }

    function optionLabel(item) {
        if (item.percent_max && parseFloat(item.percent_max) !== parseFloat(item.percent)) {
            return item.category + ' · ' + pretty(item.percent) + '–' + pretty(item.percent_max) + '%';
        }

        return item.category + ' · ' + pretty(item.percent) + '%';
    }

    function fillCategories(keepCommission) {
        var items = rates[marketplace.value] || [];
        var query = categoryFilter.value.trim().toLowerCase();
        var current = category.dataset.selected || category.value;
        category.innerHTML = '';
        items.forEach(function (item) {
            if (query && item.category.toLowerCase().indexOf(query) === -1 && item.category !== current) {
                return;
            }
            var option = document.createElement('option');
            option.value = item.category;
            option.textContent = optionLabel(item);
            option.dataset.percent = item.percent;
            if (item.category === current) {
                option.selected = true;
            }
            category.appendChild(option);
        });
        category.dataset.selected = '';
        if (keepCommission) {
            render();
            return;
        }
        applyCommission();
    }

    function applyCommission() {
        var selected = category.options[category.selectedIndex];
        if (selected && selected.dataset.percent) {
            commission.value = pretty(selected.dataset.percent);
        }
        render();
    }

    function amount(id) {
        var value = document.getElementById(id).value.replace(/\s/g, '').replace(',', '.');
        var number = parseFloat(value);
        return isNaN(number) ? 0 : number;
    }

    function kopecks(value) {
        return Math.round(value * 100) / 100;
    }

    function calculate() {
        var input = {};
        fields.forEach(function (id) {
            input[id] = amount(id);
        });
        var buyout = input.buyout_percent > 0 ? Math.min(input.buyout_percent, 100) : 100;
        var buyoutRate = buyout / 100;
        var logistics = kopecks((input.logistics + input.reverse_logistics * (1 - buyoutRate)) / buyoutRate);
        var commissionSum = kopecks(input.price * input.commission_percent / 100);
        var ads = kopecks(input.price * input.ads_percent / 100);
        var acquiring = kopecks(input.price * input.acquiring_percent / 100);
        var spent = kopecks(input.cost + commissionSum + logistics + input.storage + ads + acquiring);
        var taxBase = taxMode.value === 'income_expense' ? Math.max(0, input.price - spent) : input.price;
        var tax = kopecks(taxBase * input.tax_percent / 100);
        var profit = kopecks(input.price - spent - tax);

        return {
            input: input,
            buyout: buyout,
            logistics: logistics,
            commission: commissionSum,
            acquiring: acquiring,
            ads: ads,
            tax: tax,
            profit: profit,
            margin: input.price > 0 ? profit / input.price * 100 : 0
        };
    }

    function render() {
        var result = calculate();
        taxHint.textContent = taxHints[taxMode.value] || taxHints.income;
        var shown = {
            commission: display.format(result.commission) + ' ₽',
            logistics: display.format(result.logistics) + ' ₽',
            acquiring: display.format(result.acquiring) + ' ₽',
            ads: display.format(result.ads) + ' ₽',
            tax: display.format(result.tax) + ' ₽',
            profit: display.format(result.profit) + ' ₽',
            margin: display.format(result.margin) + ' %'
        };

        Object.keys(shown).forEach(function (key) {
            var node = document.querySelector('[data-field="' + key + '"]');
            node.textContent = shown[key];
            if (key === 'profit' || key === 'margin') {
                node.classList.toggle('text-danger', result.profit < 0);
                node.classList.toggle('text-success', result.profit >= 0);
            }
        });

        var cheap = result.input.price > 0 && result.input.price <= OZON_RATE_MIN_PRICE;
        ozonLowPrice.classList.toggle('d-none', !(marketplace.value === 'ozon' && cheap));
        if (affiliate) {
            affiliate.classList.toggle('d-none', result.input.price <= 0);
        }
    }

    function csvNumber(value) {
        return value.toFixed(2).replace('.', ',');
    }

    function cell(value) {
        var text = String(value);
        if (/[;"\r\n]/.test(text)) {
            return '"' + text.replace(/"/g, '""') + '"';
        }
        return text;
    }

    function download() {
        var result = calculate();
        if (result.input.price <= 0) {
            price.setCustomValidity('Укажите цену продажи');
            form.reportValidity();
            return;
        }
        if (!category.options.length) {
            categoryFilter.setCustomValidity('Ничего не найдено — выберите категорию');
            form.reportValidity();
            return;
        }
        var input = result.input;
        var rows = [
            ['Маркетплейс', marketplace.options[marketplace.selectedIndex].text],
            ['Категория', category.value],
            ['Цена продажи, ₽', csvNumber(input.price)],
            ['Себестоимость, ₽', csvNumber(input.cost)],
            ['Комиссия, %', csvNumber(input.commission_percent)],
            ['Комиссия, ₽', csvNumber(result.commission)],
            ['Логистика до покупателя, ₽', csvNumber(input.logistics)],
            ['Обратная логистика, ₽', csvNumber(input.reverse_logistics)],
            ['Выкуп, %', csvNumber(result.buyout)],
            ['Логистика на продажу, ₽', csvNumber(result.logistics)],
            ['Хранение, ₽', csvNumber(input.storage)],
            ['Реклама, %', csvNumber(input.ads_percent)],
            ['Реклама, ₽', csvNumber(result.ads)],
            ['Эквайринг, %', csvNumber(input.acquiring_percent)],
            ['Эквайринг, ₽', csvNumber(result.acquiring)],
            ['Налог', taxMode.options[taxMode.selectedIndex].text],
            ['Ставка налога, %', csvNumber(input.tax_percent)],
            ['Налог, ₽', csvNumber(result.tax)],
            ['Прибыль, ₽', csvNumber(result.profit)],
            ['Маржа, %', csvNumber(result.margin)]
        ];
        var csv = rows.map(function (row) {
            return row.map(cell).join(';');
        }).join('\r\n');
        var blob = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'raschet.csv';
        link.click();
        URL.revokeObjectURL(link.href);
    }

    marketplace.addEventListener('change', function () {
        categoryFilter.value = '';
        categoryFilter.setCustomValidity('');
        fillCategories(false);
    });
    categoryFilter.addEventListener('input', function () {
        categoryFilter.setCustomValidity('');
        fillCategories(true);
    });
    category.addEventListener('change', applyCommission);
    taxMode.addEventListener('change', function () {
        var next = taxDefaults[taxMode.value];
        var previous = taxMode.value === 'income' ? taxDefaults.income_expense : taxDefaults.income;
        if (amount('tax_percent') === previous) {
            taxPercent.value = String(next);
        }
        render();
    });
    fields.forEach(function (id) {
        document.getElementById(id).addEventListener('input', render);
    });
    price.addEventListener('input', function () {
        price.setCustomValidity('');
    });
    form.addEventListener('submit', function (event) {
        event.preventDefault();
    });
    document.getElementById('download').addEventListener('click', download);

    fillCategories(commission.value !== '');
})();
