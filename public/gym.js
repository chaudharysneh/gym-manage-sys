const jquery = window.jQuery;

if (jquery?.fn.select2) {
    document.querySelectorAll('select').forEach((select, index) => {
        const field = select.closest('.field');
        const compact = select.closest('.filters') || !field;
        const width = compact ? Math.max(128, Math.min(220, Math.ceil(select.getBoundingClientRect().width))) + 'px' : '100%';
        jquery(select).select2({
            theme: 'gym',
            width,
            minimumResultsForSearch: 9,
        });

        const combobox = select.nextElementSibling.querySelector('[role="combobox"]');
        const label = field?.querySelector(':scope > label');
        if (label) {
            label.id ||= 'gym-select-label-' + index;
            label.addEventListener('click', (event) => {
                event.preventDefault();
                combobox.focus();
            });
            combobox.setAttribute('aria-labelledby', label.id + ' ' + combobox.getAttribute('aria-labelledby'));
        } else if (select.hasAttribute('aria-label')) {
            combobox.setAttribute('aria-label', select.getAttribute('aria-label'));
            combobox.removeAttribute('aria-labelledby');
        }

        select.addEventListener('invalid', () => requestAnimationFrame(() => combobox.focus()));
    });
}

const shell = document.querySelector('.shell');
const navigation = document.querySelector('[data-nav]');
if (shell && navigation) {
    const media = matchMedia('(max-width:820px)');
    const sync = () => navigation.setAttribute('aria-expanded', String(media.matches ? shell.classList.contains('drawer') : !shell.classList.contains('collapsed')));
    sync();
    media.addEventListener('change', sync);
    navigation.addEventListener('click', () => {
        shell.classList.toggle(media.matches ? 'drawer' : 'collapsed');
        sync();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && shell.classList.contains('drawer')) {
            shell.classList.remove('drawer');
            sync();
            navigation.focus();
        }
    });
    shell.addEventListener('click', (event) => {
        if (shell.classList.contains('drawer') && !event.target.closest('.sidebar,[data-nav]')) {
            shell.classList.remove('drawer');
            sync();
        }
    });
}
document.querySelectorAll('[data-confirm]').forEach((form) => form.addEventListener('submit', (event) => {
    if (!confirm(form.dataset.confirm)) event.preventDefault();
}));
const chart = document.querySelector('[data-chart]');
if (chart) {
    const canvas = chart.querySelector('canvas');
    const entries = Object.entries(JSON.parse(chart.dataset.chart));
    const draw = () => {
        const {width, height} = canvas.getBoundingClientRect();
        const scale = window.devicePixelRatio || 1;
        canvas.width = width * scale;
        canvas.height = height * scale;
        const ctx = canvas.getContext('2d');
        ctx.scale(scale, scale);
        ctx.font = '11px system-ui';
        const max = Math.max(10000, ...entries.map(([, value]) => value));
        const format = new Intl.NumberFormat(undefined, {notation: 'compact', maximumFractionDigits: 1});
        const left = 47, right = width - 12, top = 12, bottom = height - 25;
        for (let i = 0; i <= 4; i++) {
            const y = top + i * (bottom - top) / 4;
            ctx.fillStyle = '#606e64';
            ctx.fillText(chart.dataset.currency + format.format(max * (4 - i) / 400), 0, y + 3);
            ctx.strokeStyle = '#ebe6da';
            ctx.beginPath(); ctx.moveTo(left, y); ctx.lineTo(right, y); ctx.stroke();
        }
        const points = entries.map(([label, value], i) => [left + i * (right - left) / Math.max(1, entries.length - 1), bottom - (bottom - top) * value / max, label]);
        if (!points.length) return;
        const line = () => points.forEach(([x, y], i) => {
            if (!i) return ctx.moveTo(x, y);
            const [lastX, lastY] = points[i - 1];
            const middle = (lastX + x) / 2;
            ctx.bezierCurveTo(middle, lastY, middle, y, x, y);
        });
        const fill = ctx.createLinearGradient(0, top, 0, bottom);
        fill.addColorStop(0, '#b7d0b599');
        fill.addColorStop(1, '#b7d0b510');
        ctx.beginPath(); line(); ctx.lineTo(points.at(-1)[0], bottom); ctx.lineTo(points[0][0], bottom); ctx.closePath();
        ctx.fillStyle = fill; ctx.fill();
        ctx.beginPath(); line(); ctx.strokeStyle = '#37725b'; ctx.lineWidth = 2; ctx.stroke();
        points.forEach(([x, y, label], index) => {
            if (points.length === 1) {
                ctx.beginPath(); ctx.arc(x, y, 3, 0, Math.PI * 2); ctx.fillStyle = '#37725b'; ctx.fill();
            }
            if (index % Math.max(1, Math.ceil(points.length / Math.max(2, Math.floor(width / 70)))) === 0) {
                ctx.fillStyle = '#606e64';
                ctx.fillText(label, Math.min(x - 8, width - ctx.measureText(label).width), height - 5);
            }
        });
    };
    new ResizeObserver(draw).observe(chart);
}
const enrollment = document.querySelector('[data-enrollment]');
if (enrollment) {
    const plan = enrollment.elements.membership_plan_id;
    const start = enrollment.elements.start_date;
    const fees = enrollment.elements.agreed_fees;
    const amount = enrollment.elements.amount;
    const update = (resetFee = false) => {
        const option = plan.selectedOptions[0];
        if (option?.dataset.price && (resetFee || !fees.value)) fees.value = option.dataset.price;
        const date = start.value ? new Date(start.value + 'T00:00:00Z') : null;
        const duration = Number(option?.dataset.duration);
        if (date && duration) {
            if (option.dataset.unit === 'months') {
                const day = date.getUTCDate();
                date.setUTCDate(1);
                date.setUTCMonth(date.getUTCMonth() + duration);
                const end = new Date(date);
                end.setUTCMonth(end.getUTCMonth() + 1, 0);
                date.setUTCDate(Math.min(day, end.getUTCDate()) - 1);
            } else {
                date.setUTCDate(date.getUTCDate() + duration - 1);
            }
        }
        enrollment.querySelector('[data-expiry]').textContent = date && duration ? date.toISOString().slice(0, 10) : '—';
        const pending = Math.round(Number(fees.value) * 100) - Math.round(Number(amount.value) * 100);
        enrollment.querySelector('[data-pending]').textContent = Math.max(0, pending / 100).toFixed(2);
    };
    if (jquery?.fn.select2) {
        jquery(plan).on('change', () => update(true));
    } else {
        plan.addEventListener('change', () => update(true));
    }
    [start, fees, amount].forEach((input) => input.addEventListener('input', () => update()));
    update();
}
