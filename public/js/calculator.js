(function () {
    var rates = JSON.parse(document.getElementById('rates-data').textContent);
    var marketplace = document.getElementById('marketplace');
    var category = document.getElementById('category');
    var commission = document.getElementById('commission_percent');
    var fields = ['price', 'cost', 'commission_percent', 'logistics', 'storage', 'ads_percent', 'tax_percent'];

    var categoryFilter = document.getElementById('category-filter');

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
            commission.value = selected.dataset.percent;
        }
        render();
    }

    function amount(id) {
        var value = document.getElementById(id).value.replace(/\s/g, '').replace(',', '.');
        var number = parseFloat(value);
        return isNaN(number) ? 0 : number;
    }

    function money(value) {
        return value.toFixed(2);
    }

    function render() {
        var price = amount('price');
        var commissionSum = price * amount('commission_percent') / 100;
        var ads = price * amount('ads_percent') / 100;
        var tax = price * amount('tax_percent') / 100;
        var profit = price - amount('cost') - commissionSum - amount('logistics') - amount('storage') - ads - tax;
        var margin = price > 0 ? profit / price * 100 : 0;
        var result = {
            commission: money(commissionSum) + ' ₽',
            ads: money(ads) + ' ₽',
            tax: money(tax) + ' ₽',
            profit: money(profit) + ' ₽',
            margin: money(margin) + '%'
        };

        Object.keys(result).forEach(function (key) {
            var node = document.querySelector('[data-field="' + key + '"]');
            node.textContent = result[key];
            if (key === 'profit' || key === 'margin') {
                node.classList.toggle('text-danger', profit < 0);
                node.classList.toggle('text-success', profit >= 0);
            }
        });
        document.getElementById('affiliate-link').classList.toggle('d-none', price <= 0);
    }

    marketplace.addEventListener('change', function () {
        categoryFilter.value = '';
        fillCategories(false);
    });
    categoryFilter.addEventListener('input', function () {
        fillCategories(true);
    });
    category.addEventListener('change', applyCommission);
    fields.forEach(function (id) {
        document.getElementById(id).addEventListener('input', render);
    });

    document.getElementById('download').addEventListener('click', download);
    fillCategories(commission.value !== '');

    function cell(value) {
        var text = String(value);
        if (/[;"\r\n]/.test(text)) {
            return '"' + text.replace(/"/g, '""') + '"';
        }
        return text;
    }

    function download() {
        var price = amount('price');
        if (price <= 0 || !category.options.length) {
            return;
        }
        var commissionSum = price * amount('commission_percent') / 100;
        var ads = price * amount('ads_percent') / 100;
        var tax = price * amount('tax_percent') / 100;
        var profit = price - amount('cost') - commissionSum - amount('logistics') - amount('storage') - ads - tax;
        var margin = price > 0 ? profit / price * 100 : 0;
        var rows = [
            ['Маркетплейс', marketplace.options[marketplace.selectedIndex].text],
            ['Категория', category.value],
            ['Цена продажи, ₽', money(price)],
            ['Себестоимость, ₽', money(amount('cost'))],
            ['Комиссия, %', money(amount('commission_percent'))],
            ['Комиссия, ₽', money(commissionSum)],
            ['Логистика, ₽', money(amount('logistics'))],
            ['Хранение, ₽', money(amount('storage'))],
            ['Реклама, %', money(amount('ads_percent'))],
            ['Реклама, ₽', money(ads)],
            ['Налог, %', money(amount('tax_percent'))],
            ['Налог, ₽', money(tax)],
            ['Прибыль, ₽', money(profit)],
            ['Маржа, %', money(margin)]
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
})();
