(() => {
    'use strict';

    const root = document.documentElement;
    const currentTheme = () => (root.getAttribute('data-bs-theme') === 'light' ? 'light' : 'dark');

    // --- Motyw jasny / ciemny (zapamiętywany na rok) -------------------------

    document.querySelectorAll('.js-theme-toggle').forEach((button) => {
        button.addEventListener('click', () => {
            const next = currentTheme() === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-bs-theme', next);
            document.cookie = `theme=${next}; path=/; max-age=31536000; SameSite=Lax`;
            document.dispatchEvent(new CustomEvent('elo:themechange'));
        });
    });

    // --- Formularze: potwierdzenia i ochrona przed podwójnym wysłaniem --------

    const postForms = document.querySelectorAll('form[method="post"]');

    postForms.forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = event.submitter?.dataset.confirm;
            if (message && !window.confirm(message)) {
                event.preventDefault();
                return;
            }
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }
            form.dataset.submitting = '1';
            form.querySelectorAll('button[type="submit"]').forEach((button) => {
                button.disabled = true;
            });
        });
    });

    // Po powrocie przyciskiem „Wstecz” strona może wrócić z pamięci podręcznej z zablokowanymi przyciskami.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) {
            return;
        }
        postForms.forEach((form) => {
            delete form.dataset.submitting;
            form.querySelectorAll('button[type="submit"]').forEach((button) => {
                button.disabled = false;
            });
        });
    });

    const winner = document.getElementById('winner');
    const loser = document.getElementById('loser');
    if (winner && loser) {
        const validatePair = () => {
            loser.setCustomValidity(
                winner.value !== '' && winner.value === loser.value
                    ? 'Zwycięzca i przegrany muszą być różnymi graczami.'
                    : '',
            );
        };
        winner.addEventListener('change', validatePair);
        loser.addEventListener('change', validatePair);
    }

    // --- Wykres historii rankingu ----------------------------------------------

    const canvas = document.getElementById('elo-chart');
    const dataElement = document.getElementById('elo-chart-data');
    if (!canvas || !dataElement || typeof window.Chart === 'undefined') {
        return;
    }

    // Paleta kategoryczna sprawdzona pod kątem daltonizmu, osobno dla każdego motywu.
    // Kolor przypisuje się graczowi przy zaznaczeniu i nie zmienia się, gdy odznaczasz innych.
    const PALETTE = {
        light: ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'],
        dark: ['#338ced', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23', '#9887ef', '#eb6263'],
    };
    const CHROME = {
        light: { text: '#191919', muted: '#666666', grid: '#e7e7e7', axis: '#c2c2c2', surface: '#ffffff' },
        dark: { text: '#efefef', muted: '#9c9c9c', grid: '#343a40', axis: '#495057', surface: '#212529' },
    };
    const FONT_FAMILY = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
    const LABEL_FONT = `12px ${FONT_FAMILY}`;
    const DIRECT_LABEL_MAX = 4;

    const payload = JSON.parse(dataElement.textContent);
    const seriesById = new Map(payload.series.map((series) => [String(series.id), series]));
    const maxSelected = Math.min(payload.maxSelected, PALETTE.light.length);
    /** id gracza => numer koloru w palecie */
    const slots = new Map();

    const freeSlot = () => {
        const used = new Set(slots.values());
        for (let slot = 0; slot < maxSelected; slot++) {
            if (!used.has(slot)) {
                return slot;
            }
        }
        return null;
    };

    // Przy 2–4 liniach nazwa gracza stoi przy końcu jego linii (oprócz legendy).
    const directLabels = {
        id: 'eloDirectLabels',
        afterDatasetsDraw(chart) {
            const count = chart.data.datasets.length;
            if (count < 2 || count > DIRECT_LABEL_MAX) {
                return;
            }
            const items = chart.data.datasets
                .map((dataset, index) => {
                    const points = chart.getDatasetMeta(index).data;
                    const last = points[points.length - 1];
                    return last ? { x: last.x, y: last.y, label: dataset.label, color: dataset.borderColor } : null;
                })
                .filter(Boolean)
                .sort((a, b) => a.y - b.y);

            const minGap = 16;
            for (let i = 1; i < items.length; i++) {
                items[i].y = Math.max(items[i].y, items[i - 1].y + minGap);
            }

            const { ctx } = chart;
            ctx.save();
            ctx.font = LABEL_FONT;
            ctx.textBaseline = 'middle';
            items.forEach((item) => {
                ctx.fillStyle = item.color;
                ctx.beginPath();
                ctx.arc(item.x + 10, item.y, 4, 0, Math.PI * 2);
                ctx.fill();
                ctx.fillStyle = CHROME[currentTheme()].text;
                ctx.fillText(item.label, item.x + 18, item.y);
            });
            ctx.restore();
        },
    };

    const measureContext = document.createElement('canvas').getContext('2d');
    const labelWidth = (labels) => {
        measureContext.font = LABEL_FONT;
        return Math.max(0, ...labels.map((label) => measureContext.measureText(label).width));
    };

    window.Chart.defaults.font.family = FONT_FAMILY;

    const chart = new window.Chart(canvas, {
        type: 'line',
        data: { labels: payload.labels, datasets: [] },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 200 },
            interaction: { mode: 'index', intersect: false },
            layout: { padding: { right: 8 } },
            elements: {
                line: { borderWidth: 2, tension: 0 },
                point: { radius: 0, hoverRadius: 4, hitRadius: 12, hoverBorderWidth: 2 },
            },
            plugins: {
                legend: { display: false, position: 'top', align: 'start', labels: { usePointStyle: true, boxHeight: 8 } },
                tooltip: {
                    callbacks: {
                        title: (items) => payload.titles[items[0].dataIndex] ?? '',
                    },
                    itemSort: (a, b) => b.parsed.y - a.parsed.y,
                },
            },
            scales: {
                x: { ticks: { autoSkip: true, maxRotation: 0 }, grid: { display: false } },
                y: { ticks: { precision: 0 } },
            },
        },
        plugins: [directLabels],
    });

    const toggles = Array.from(document.querySelectorAll('.js-series-toggle'));

    const render = () => {
        const theme = currentTheme();
        const chrome = CHROME[theme];
        const palette = PALETTE[theme];
        const selected = Array.from(slots.entries()).sort((a, b) => a[1] - b[1]);

        chart.data.datasets = selected.map(([id, slot]) => {
            const series = seriesById.get(id);
            return {
                label: series.name,
                data: series.data,
                borderColor: palette[slot],
                backgroundColor: palette[slot],
                pointHoverBackgroundColor: palette[slot],
                pointHoverBorderColor: chrome.surface,
            };
        });

        const count = chart.data.datasets.length;
        const options = chart.options;
        options.plugins.legend.display = count >= 2;
        options.plugins.legend.labels.color = chrome.muted;
        options.layout.padding.right = count >= 2 && count <= DIRECT_LABEL_MAX
            ? Math.ceil(labelWidth(chart.data.datasets.map((d) => d.label))) + 28
            : 8;
        options.scales.x.ticks.color = chrome.muted;
        options.scales.x.border = { color: chrome.axis };
        options.scales.y.ticks.color = chrome.muted;
        options.scales.y.grid = { color: chrome.grid };
        options.scales.y.border = { display: false };
        chart.update();

        // Zaznaczony checkbox ma kolor linii gracza, więc służy też za legendę.
        toggles.forEach((toggle) => {
            const slot = slots.get(toggle.value);
            const color = slot === undefined ? '' : palette[slot];
            toggle.style.backgroundColor = color;
            toggle.style.borderColor = color;
            toggle.checked = slot !== undefined;
            toggle.disabled = slot === undefined && slots.size >= maxSelected;
        });
    };

    payload.series.filter((series) => series.selected).forEach((series) => {
        const slot = freeSlot();
        if (slot !== null) {
            slots.set(String(series.id), slot);
        }
    });

    toggles.forEach((toggle) => {
        toggle.addEventListener('change', () => {
            if (toggle.checked) {
                const slot = freeSlot();
                if (slot !== null) {
                    slots.set(toggle.value, slot);
                }
            } else {
                slots.delete(toggle.value);
            }
            render();
        });
    });

    document.addEventListener('elo:themechange', render);
    render();
})();
