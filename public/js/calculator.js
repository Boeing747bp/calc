(function () {
    var rates = JSON.parse(document.getElementById('rates-data').textContent);
    var subjectData = document.getElementById('subject-data');
    var subject = subjectData ? JSON.parse(subjectData.textContent) : null;
    var form = document.getElementById('calc-form');
    var marketplace = document.getElementById('marketplace');
    var category = document.getElementById('category');
    var commission = document.getElementById('commission_percent');
    var categoryFilter = document.getElementById('category-filter');
    var price = document.getElementById('price');
    var ozonLowPrice = document.getElementById('ozon-low-price');
    var fashion = document.getElementById('fashion');
    var fashionBox = document.getElementById('fashion-box');
    var affiliate = document.getElementById('affiliate');
    var affiliateLink = document.getElementById('affiliate-link');
    var costWarning = document.getElementById('cost-warning');
    var taxMode = document.getElementById('tax_mode');
    var taxPercent = document.getElementById('tax_percent');
    var taxHint = document.getElementById('tax-hint');
    var vatPercent = document.getElementById('vat_percent');
    var targetHint = document.getElementById('target-hint');
    var shareDone = document.getElementById('share-done');
    var schemeBox = document.getElementById('scheme-box');
    var schemeHint = document.getElementById('scheme-hint');
    var schemeInputs = document.querySelectorAll('input[name="scheme"]');
    var fields = ['price', 'cost', 'commission_percent', 'logistics', 'reverse_logistics', 'buyout_percent', 'storage', 'ads_percent', 'acquiring_percent', 'tax_percent', 'target_margin'];
    var taxDefaults = {income: 6, income_expense: 15};
    var taxHints = {
        income: 'Процент от цены продажи без НДС.',
        income_expense: 'Процент от цены без НДС за вычетом себестоимости, комиссии, логистики, хранения, рекламы и эквайринга.'
    };

    var METRIKA_ID = 115101312;
    var OZON_TIERS = [{upTo: 100, percent: 17}, {upTo: 300, percent: 23}];
    var OZON_FASHION_PERCENT = 27;
    var OZON_FASHION_CATEGORIES = ['Одежда', 'Обувь', 'Галантерея и аксессуары'];
    var SCHEME_KEYS = {fbo: 'percent', fbs: 'percent_fbs', dbs: 'percent_dbs', edbs: 'percent_edbs', cc: 'percent_cc'};
    var SCHEME_LABELS = {fbo: 'FBO', fbs: 'FBS', dbs: 'DBS', edbs: 'EDBS', cc: 'C&C'};
    var SCHEME_HINTS = {
        dbs: 'При DBS товар хранится у вас, и доставку организуете вы. Логистику и хранение оплачивает продавец — впишите свои расходы в поля выше или в себестоимость.',
        edbs: 'При EDBS вы доставляете заказ быстро, обычно в день покупки. Доставку и хранение оплачивает продавец — добавьте эти расходы в логистику или себестоимость.',
        cc: 'При C&C покупатель сам забирает заказ из вашей точки. Доставки нет, но хранение и расходы точки продаж лучше заложить в себестоимость.'
    };
    var display = new Intl.NumberFormat('ru-RU', {minimumFractionDigits: 2, maximumFractionDigits: 2});

    // The commission follows the category and the Ozon price tier until the user types their own rate.
    var commissionTouched = commission.value !== '';

    function pretty(value) {
        return String(parseFloat(value)).replace('.', ',');
    }

    function goal(name) {
        if (typeof window.ym === 'function') {
            window.ym(METRIKA_ID, 'reachGoal', name);
        }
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
        if (!keepCommission) {
            commissionTouched = false;
        }
        applyCommission();
    }

    function isOzon() {
        return marketplace.value === 'ozon';
    }

    function isFashionCategory() {
        return isOzon() && OZON_FASHION_CATEGORIES.indexOf(category.value) !== -1;
    }

    /** The subject of a subject page, while the form still points at its category. */
    function activeSubject() {
        return subject && subject.marketplace === marketplace.value && subject.category === category.value ? subject : null;
    }

    function activeScheme() {
        if (!schemeBox) {
            return null;
        }
        var checked = document.querySelector('input[name="scheme"]:checked');

        return checked ? checked.value : null;
    }

    function updateSchemeHint() {
        if (!schemeHint) {
            return;
        }
        var value = activeScheme();
        var text = value ? (SCHEME_HINTS[value] || '') : '';
        schemeHint.textContent = text;
        schemeHint.classList.toggle('d-none', text === '');
    }

    function categoryPercent() {
        var current = activeSubject();
        if (current) {
            var scheme = activeScheme();
            var key = scheme ? SCHEME_KEYS[scheme] : null;
            var rate = key ? current[key] : null;
            if (rate !== null && rate !== undefined && parseFloat(rate) === parseFloat(rate)) {
                return parseFloat(rate);
            }

            return parseFloat(current.percent);
        }
        var selected = category.options[category.selectedIndex];
        return selected && selected.dataset.percent ? parseFloat(selected.dataset.percent) : null;
    }

    /** Rates of the cheap Ozon tiers: the subject's own ones or the common 17% and 23%. */
    function tierPercent(index, percent) {
        var current = activeSubject();
        var own = current ? current[index === 0 ? 'percent_100' : 'percent_300'] : null;

        return own !== null && own !== undefined ? parseFloat(own) : Math.min(percent, OZON_TIERS[index].percent);
    }

    function suggestedCommission(forPrice) {
        var percent = categoryPercent();
        if (percent === null || !isOzon()) {
            return percent;
        }
        var fashionRate = isFashionCategory() && fashion.checked;
        if (fashionRate) {
            percent = Math.min(percent, OZON_FASHION_PERCENT);
        }
        var value = forPrice === undefined ? amount('price') : forPrice;
        for (var i = 0; i < OZON_TIERS.length; i++) {
            if (value > 0 && value <= OZON_TIERS[i].upTo) {
                var tier = tierPercent(i, percent);
                return fashionRate ? Math.min(tier, percent) : tier;
            }
        }

        return percent;
    }

    /** Ozon price ranges as [from, to] pairs, the last one open-ended. */
    function ozonRanges() {
        var ranges = [];
        var from = 0;
        OZON_TIERS.forEach(function (tier) {
            ranges.push([from, tier.upTo]);
            from = tier.upTo;
        });
        ranges.push([from, Infinity]);

        return ranges;
    }

    function applyCommission() {
        fashionBox.classList.toggle('d-none', !isFashionCategory());
        var suggested = suggestedCommission();
        if (!commissionTouched && suggested !== null) {
            commission.value = pretty(suggested);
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
        var vatRate = parseFloat(vatPercent.value) || 0;
        var vatShare = vatRate / (100 + vatRate);
        var buyout = input.buyout_percent > 0 ? Math.min(input.buyout_percent, 100) : 100;
        var buyoutRate = buyout / 100;
        var logistics = kopecks((input.logistics + input.reverse_logistics * (1 - buyoutRate)) / buyoutRate);
        var commissionSum = kopecks(input.price * input.commission_percent / 100);
        var ads = kopecks(input.price * input.ads_percent / 100);
        var acquiring = kopecks(input.price * input.acquiring_percent / 100);
        var vat = kopecks(input.price * vatShare);
        var spent = kopecks(input.cost + commissionSum + logistics + input.storage + ads + acquiring);
        var incomeWithoutVat = input.price - vat;
        var taxBase = taxMode.value === 'income_expense' ? Math.max(0, incomeWithoutVat - spent) : incomeWithoutVat;
        var tax = kopecks(taxBase * input.tax_percent / 100);
        var profit = kopecks(input.price - vat - spent - tax);

        return {
            input: input,
            buyout: buyout,
            logistics: logistics,
            commission: commissionSum,
            acquiring: acquiring,
            ads: ads,
            vat: vat,
            vatRate: vatRate,
            tax: tax,
            profit: profit,
            margin: input.price > 0 ? profit / input.price * 100 : 0,
            breakeven: priceFor(input, logistics, vatShare, 0),
            targetPrice: priceFor(input, logistics, vatShare, input.target_margin / 100)
        };
    }

    /**
     * Price at which profit equals the given share of the price, or null if it cannot be reached.
     * While the Ozon rate follows the price, the answer has to land in the tier whose rate it was computed with.
     */
    function priceFor(input, logistics, vatShare, margin) {
        if (!isOzon() || commissionTouched || categoryPercent() === null) {
            return priceAtCommission(input, logistics, vatShare, margin, input.commission_percent);
        }
        var ranges = ozonRanges();
        for (var i = 0; i < ranges.length; i++) {
            var rate = suggestedCommission(ranges[i][1] === Infinity ? ranges[i][0] + 1 : ranges[i][1]);
            var candidate = priceAtCommission(input, logistics, vatShare, margin, rate);
            if (candidate !== null && candidate > ranges[i][0] && candidate <= ranges[i][1]) {
                return candidate;
            }
        }

        return null;
    }

    /** Percent costs (commission, ads, acquiring, VAT, tax) scale with the price; cost, logistics and storage do not. */
    function priceAtCommission(input, logistics, vatShare, margin, commissionPercent) {
        var fixed = input.cost + logistics + input.storage;
        var percents = (commissionPercent + input.ads_percent + input.acquiring_percent) / 100;
        var tax = input.tax_percent / 100;
        var price;

        if (taxMode.value === 'income_expense') {
            var left = (1 - tax) * (1 - vatShare - percents) - margin;
            price = left > 0 ? (1 - tax) * fixed / left : null;
        } else {
            var rest = 1 - percents - vatShare - tax * (1 - vatShare) - margin;
            price = rest > 0 ? fixed / rest : null;
        }

        return price !== null && fixed > 0 ? Math.ceil(price) : null;
    }

    function render() {
        var result = calculate();
        taxHint.textContent = taxHints[taxMode.value] || taxHints.income;
        var shown = {
            cost: display.format(result.input.cost) + ' ₽',
            commission: display.format(result.commission) + ' ₽',
            logistics: display.format(result.logistics) + ' ₽',
            storage: display.format(result.input.storage) + ' ₽',
            acquiring: display.format(result.acquiring) + ' ₽',
            ads: display.format(result.ads) + ' ₽',
            vat: display.format(result.vat) + ' ₽',
            tax: display.format(result.tax) + ' ₽',
            profit: display.format(result.profit) + ' ₽',
            margin: display.format(result.margin) + ' %',
            breakeven: result.breakeven !== null ? display.format(result.breakeven) + ' ₽' : '—',
            target_price: result.targetPrice !== null ? display.format(result.targetPrice) + ' ₽' : '—'
        };

        Object.keys(shown).forEach(function (key) {
            var node = document.querySelector('[data-field="' + key + '"]');
            if (!node) {
                return;
            }
            node.textContent = shown[key];
            if (key === 'profit' || key === 'margin') {
                node.classList.toggle('text-danger', result.profit < 0);
                node.classList.toggle('text-success', result.profit >= 0);
            }
        });

        var profitTile = document.getElementById('profit-tile');
        if (profitTile) {
            profitTile.classList.toggle('is-loss', result.profit < 0);
            profitTile.classList.toggle('is-profit', result.profit >= 0);
        }
        var marginMeter = document.getElementById('margin-meter-fill');
        if (marginMeter) {
            marginMeter.style.width = Math.max(0, Math.min(100, result.margin * 2)) + '%';
            marginMeter.classList.toggle('is-loss', result.profit < 0);
        }

        var priced = result.input.price > 0;
        var noCost = priced && result.input.cost <= 0;
        costWarning.classList.toggle('d-none', !noCost);
        document.querySelector('[data-field="margin"]').classList.toggle('opacity-50', noCost);
        document.querySelector('[data-field="profit"]').classList.toggle('opacity-50', noCost);

        if (result.input.cost <= 0) {
            targetHint.textContent = 'Чтобы посчитать цену, укажите себестоимость.';
        } else if (result.targetPrice === null) {
            targetHint.textContent = 'Такую маржу не получить: процентные расходы и маржа вместе не меньше 100% цены.';
        } else {
            targetHint.textContent = isOzon() && !commissionTouched
                ? 'Ставка Ozon подобрана под ступень, в которую попадает эта цена.'
                : 'При текущей комиссии, логистике, хранении и налоге.';
        }

        ozonLowPrice.classList.toggle('d-none', !(isOzon() && priced && result.input.price <= OZON_TIERS[OZON_TIERS.length - 1].upTo));
        if (affiliate) {
            affiliate.classList.toggle('d-none', !priced);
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

    function validate() {
        if (amount('price') <= 0) {
            price.setCustomValidity('Укажите цену продажи');
            form.reportValidity();
            return false;
        }
        if (!category.options.length) {
            categoryFilter.setCustomValidity('Ничего не найдено — выберите категорию');
            form.reportValidity();
            return false;
        }

        return true;
    }

    function download() {
        if (!validate()) {
            return;
        }
        var result = calculate();
        var input = result.input;
        var rows = [
            ['Маркетплейс', marketplace.options[marketplace.selectedIndex].text],
            ['Категория', category.value]
        ];
        var scheme = activeScheme();
        if (scheme) {
            rows.push(['Схема продаж', SCHEME_LABELS[scheme] || scheme.toUpperCase()]);
        }
        rows.push(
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
            ['НДС, %', csvNumber(result.vatRate)],
            ['НДС, ₽', csvNumber(result.vat)],
            ['Налог', taxMode.options[taxMode.selectedIndex].text],
            ['Ставка налога, %', csvNumber(input.tax_percent)],
            ['Налог, ₽', csvNumber(result.tax)],
            ['Прибыль, ₽', csvNumber(result.profit)],
            ['Маржа, %', csvNumber(result.margin)],
            ['Цена безубыточности, ₽', result.breakeven !== null ? csvNumber(result.breakeven) : ''],
            ['Цена под маржу ' + pretty(input.target_margin) + '%, ₽', result.targetPrice !== null ? csvNumber(result.targetPrice) : '']
        );
        var csv = rows.map(function (row) {
            return row.map(cell).join(';');
        }).join('\r\n');
        var blob = new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'});
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'raschet.csv';
        link.click();
        URL.revokeObjectURL(link.href);
        goal('download');
    }

    function shareUrl() {
        var params = new URLSearchParams();
        params.set('marketplace', marketplace.value);
        params.set('category', category.value);
        fields.forEach(function (id) {
            var value = document.getElementById(id).value.trim();
            if (value !== '') {
                params.set(id, value.replace(',', '.'));
            }
        });
        params.set('tax_mode', taxMode.value);
        if (vatPercent.value !== '0') {
            params.set('vat_percent', vatPercent.value);
        }
        if (isFashionCategory() && fashion.checked) {
            params.set('fashion', '1');
        }

        return location.origin + '/?' + params.toString();
    }

    function share() {
        if (!validate()) {
            return;
        }
        var url = shareUrl();
        var done = function () {
            shareDone.classList.remove('d-none');
            setTimeout(function () {
                shareDone.classList.add('d-none');
            }, 2500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(url).then(done, function () {
                window.prompt('Скопируйте ссылку', url);
            });
        } else {
            window.prompt('Скопируйте ссылку', url);
        }
        goal('share');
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
    category.addEventListener('change', function () {
        commissionTouched = false;
        applyCommission();
    });
    fashion.addEventListener('change', function () {
        commissionTouched = false;
        applyCommission();
    });
    commission.addEventListener('input', function () {
        commissionTouched = commission.value.trim() !== '';
    });
    schemeInputs.forEach(function (input) {
        input.addEventListener('change', function () {
            commissionTouched = false;
            updateSchemeHint();
            applyCommission();
        });
    });
    taxMode.addEventListener('change', function () {
        var next = taxDefaults[taxMode.value];
        var previous = taxMode.value === 'income' ? taxDefaults.income_expense : taxDefaults.income;
        if (amount('tax_percent') === previous) {
            taxPercent.value = String(next);
        }
        render();
    });
    vatPercent.addEventListener('change', render);
    fields.forEach(function (id) {
        document.getElementById(id).addEventListener('input', id === 'price' ? applyCommission : render);
    });
    price.addEventListener('input', function () {
        price.setCustomValidity('');
    });
    form.addEventListener('submit', function (event) {
        event.preventDefault();
    });
    document.getElementById('download').addEventListener('click', download);
    document.getElementById('share').addEventListener('click', share);
    if (affiliateLink) {
        affiliateLink.addEventListener('click', function () {
            goal('affiliate_click');
        });
    }

    // Delegated: the field sits after this script in the page, and "search" covers the clear button
    // of type="search", which fires no "input" in some browsers.
    document.addEventListener('input', filterSubjects);
    document.addEventListener('search', filterSubjects);

    function filterSubjects(event) {
        if (!event.target || event.target.id !== 'subject-filter') {
            return;
        }
        var query = event.target.value.trim().toLowerCase();
        document.querySelectorAll('#subject-list .subject-group').forEach(function (group) {
            var visible = 0;
            group.querySelectorAll('li').forEach(function (item) {
                var text = item.textContent.toLowerCase();
                var match = !query || text.indexOf(query) !== -1 || translit(text).indexOf(query) !== -1;
                item.classList.toggle('d-none', !match);
                visible += match ? 1 : 0;
            });
            group.classList.toggle('d-none', visible === 0);
        });
    }

    var TRANSLIT = {
        а: 'a', б: 'b', в: 'v', г: 'g', д: 'd', е: 'e', ё: 'e', ж: 'zh', з: 'z', и: 'i',
        й: 'y', к: 'k', л: 'l', м: 'm', н: 'n', о: 'o', п: 'p', р: 'r', с: 's', т: 't',
        у: 'u', ф: 'f', х: 'h', ц: 'ts', ч: 'ch', ш: 'sh', щ: 'sch', ъ: '', ы: 'y', ь: '',
        э: 'e', ю: 'yu', я: 'ya'
    };

    function translit(text) {
        return text.replace(/[а-яё]/g, function (letter) {
            return TRANSLIT[letter];
        });
    }

    updateSchemeHint();
    fillCategories(commissionTouched);
})();
