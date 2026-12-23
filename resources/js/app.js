import Alpine from 'alpinejs';

const token = () => document.querySelector('meta[name=csrf-token]').content;
const send = (url, method, body) => fetch(url, {
    method,
    headers: { 'X-CSRF-TOKEN': token(), Accept: 'application/json', 'Content-Type': 'application/json' },
    body: body ? JSON.stringify(body) : undefined,
});

// ----- Website
Alpine.store('saved', {
    codes: window.savedCodes ?? [],
    has(code) { return this.codes.includes(code); },
    async toggle(code) {
        const response = await send(`/saved/${code}`, 'POST');
        if (!response.ok) return;
        const { saved } = await response.json();
        this.codes = saved ? [...this.codes, code] : this.codes.filter((c) => c !== code);
    },
});

Alpine.data('emi', (price) => ({
    price, down: Math.round(price * 0.2), rate: 8.5, years: 20,
    get loan() { return Math.max(0, this.price - this.down); },
    get emi() {
        const r = this.rate / 1200, n = this.years * 12;
        if (!this.loan || !n) return 0;
        return r ? (this.loan * r * (1 + r) ** n) / ((1 + r) ** n - 1) : this.loan / n;
    },
    get interest() { return Math.max(0, this.emi * this.years * 12 - this.loan); },
    money(v) { return '₹' + Math.round(v).toLocaleString('en-IN'); },
}));

Alpine.data('otp', (enabled) => ({
    enabled, sent: false, busy: false, note: '',
    async request(phone) {
        this.busy = true;
        const response = await send('/otp', 'POST', { phone });
        const data = response.ok ? await response.json() : {};
        this.busy = false;
        this.sent = !!data.sent;
        this.note = data.sent ? 'Code sent by SMS.' : response.status === 429 ? 'Please wait a minute before asking again.' : 'The code could not be sent. Check the number.';
    },
}));

// Multi-step form. Each step is checked by the browser before the next one opens.
Alpine.data('steps', (total, start = 1) => ({
    step: start, total,
    valid() {
        const fields = this.$root.querySelectorAll(`[data-step="${this.step}"] :is(input, select, textarea)`);
        for (const field of fields) if (!field.disabled && !field.checkValidity()) { field.reportValidity(); return false; }
        return true;
    },
    next() { if (this.valid()) this.go(this.step + 1); },
    go(n) { this.step = Math.min(this.total, Math.max(1, n)); this.$nextTick(() => this.$root.scrollIntoView({ block: 'start' })); },
}));

// ----- Admin portal
Alpine.data('phoneLookup', (name = '', email = '') => ({
    name, email, found: null, seq: 0,
    async lookup(phone) {
        const turn = ++this.seq;
        this.found = null;
        if (phone.replace(/\D/g, '').length < 10) return;
        const data = await (await fetch(`/admin/customers/lookup?phone=${encodeURIComponent(phone)}`, { headers: { Accept: 'application/json' } })).json();
        if (turn !== this.seq || !data.found) return;
        this.found = data;
        this.name = data.name;
        if (data.email) this.email = data.email;
    },
}));

Alpine.data('matcher', (url) => ({
    html: '', loading: false, seq: 0,
    init() { this.refresh(); },
    async refresh() {
        const turn = ++this.seq;
        const form = new FormData(this.$refs.form);
        const query = new URLSearchParams();
        for (const key of ['requirement', 'category_id', 'bhk', 'budget_min', 'budget_max', 'furnishing']) if (form.get(key)) query.set(key, form.get(key));
        form.getAll('locality_ids[]').forEach((id) => query.append('locality_ids[]', id));
        this.loading = true;
        const response = await fetch(`${url}?${query}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (turn !== this.seq) return;
        this.loading = false;
        if (response.ok) this.html = await response.text();
    },
}));

Alpine.data('dealForm', (config) => ({
    ...config, out: {}, seq: 0,
    init() { this.calculate(); },
    get property() { return this.properties[this.propertyId] ?? null; },
    get lead() { return this.leads[this.leadId] ?? null; },
    async calculate() {
        const turn = ++this.seq;
        await this.$nextTick();
        const body = Object.fromEntries([...new FormData(this.$refs.form)].filter(([k, v]) => typeof v === 'string' && v !== '' && !k.startsWith('_')));
        const response = await send('/admin/deals/calculate', 'POST', body);
        if (response.ok && turn === this.seq) this.out = await response.json();
    },
    // Choosing a listed property fills in everything the listing already knows.
    pickProperty() {
        const p = this.property;
        if (p) {
            if (p.sale !== (this.type === 'sale')) this.setType(p.sale ? 'sale' : 'rent');
            Object.assign(this, { asking: p.amount, finalPrice: p.sale ? p.amount : this.finalPrice, rent: p.sale ? this.rent : p.amount, deposit: p.deposit ?? this.deposit, maintenance: p.maintenance ?? this.maintenance });
        }
        this.calculate();
    },
    setType(type) {
        this.type = type;
        Object.assign(this, type === 'sale' ? this.defaults.sale : this.defaults.rent);
        this.calculate();
    },
    needsValue(kind) { return ['percent', 'fixed', 'custom', 'months'].includes(kind); },
}));

Alpine.data('board', () => ({
    dragging: null, asking: null, reason: '',
    async drop(url, field, value) {
        const card = this.dragging;
        this.dragging = null;
        if (!card || card.closest('[data-column]').dataset.column === value) return;
        if (value === 'lost') { this.asking = { url: card.dataset.url, field, value }; return; }
        await this.save(card.dataset.url, { [field]: value });
    },
    async save(url, body) {
        const response = await send(url, 'PUT', body);
        if (!response.ok) {
            const data = await response.json().catch(() => ({}));
            sessionStorage.setItem('notice', data.message ?? 'The change could not be saved.');
        }
        location.reload();
    },
}));

window.Alpine = Alpine;
Alpine.start();

// A form can be submitted once. This stops double clicks; the server also refuses repeats.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form.method === 'get' || form.target === '_blank') return;
    if (form.dataset.sent) { event.preventDefault(); return; }
    form.dataset.sent = '1';
    if (event.submitter) event.submitter.classList.add('opacity-60');
});
window.addEventListener('pageshow', () => document.querySelectorAll('form[data-sent]').forEach((f) => delete f.dataset.sent));

const notice = sessionStorage.getItem('notice');
if (notice) {
    sessionStorage.removeItem('notice');
    const box = document.createElement('div');
    box.className = 'fixed inset-x-4 top-4 z-50 mx-auto max-w-md rounded-xl bg-red-600 px-4 py-3 text-sm font-semibold text-white shadow-lg';
    box.setAttribute('role', 'alert');
    box.textContent = notice;
    document.body.append(box);
    setTimeout(() => box.remove(), 6000);
}
