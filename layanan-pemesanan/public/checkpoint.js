const byId = (id) => document.getElementById(id);
const config = document.body.dataset;
const money = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
const clock = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' });
const historyClock = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium', timeStyle: 'medium', timeZone: 'Asia/Jakarta',
});
const basket = new Map();
let token;
let profile;
let menu = [];
let pendingCode;
let pendingOrder;
let checkoutDraft;
let working = false;
let stockItems = [];
let stockView;
let stockBusy = false;
let restockDraft;
const lowStockLimit = 5;
let ledgerVersion = 0;
const ledgerAllDates = { query: '', label: 'Semua tanggal' };
let ledgerPeriod = ledgerAllDates;
const ledgerDate = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeZone: 'Asia/Jakarta' });
let stockHistoryVersion = 0;
const stockChange = new Intl.NumberFormat('id-ID', { signDisplay: 'exceptZero' });
const stockHistoryLabels = new Map([
    ['restok', 'Penambahan stok'],
    ['penjualan', 'Penjualan'],
    ['pembatalan', 'Pengembalian stok karena pembatalan'],
]);
let trackingTimer;
let trackingOrders = [];
let trackingMarkup = '';
let trackingRevision = 0;
let trackingActionInProgress = false;
let printableReceipt;
let titleBeforePrint;
const awaitingOperations = new Map();
const jakartaDate = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta', dateStyle: 'short' });

function html(text) {
    const element = document.createElement('span');
    element.textContent = text ?? '';
    return element.innerHTML.replaceAll('"', '&quot;').replaceAll("'", '&#39;');
}

function notice(message, type = 'info') {
    const target = byId('notice');
    target.textContent = message;
    target.className = 'notice ' + type;
    target.hidden = !message;
}

function signedOut(message) {
    token = undefined;
    clearInterval(trackingTimer);
    byId('detail').close();
    byId('receipt-dialog').close();
    printableReceipt = undefined;
    byId('account').hidden = true;
    byId('workspace').hidden = true;
    byId('login-panel').hidden = false;
    if (message) {
        byId('login-notice').textContent = message;
        byId('login-notice').hidden = false;
    }
}

async function api(url, { method = 'GET', data } = {}) {
    const headers = { Accept: 'application/json', Authorization: 'Bearer ' + token };
    if (data) headers['Content-Type'] = 'application/json';

    const res = await fetch(url, {
        method, headers, body: data ? JSON.stringify(data) : undefined,
        cache: 'no-store', signal: AbortSignal.timeout(10000),
    });
    const body = await res.json().catch(() => ({}));

    if (res.status === 401) {
        signedOut('Sesi kamu berakhir. Masuk kembali untuk melanjutkan.');
    }

    if (!res.ok) {
        throw Object.assign(new Error(body.detail || 'Permintaan gagal (HTTP ' + res.status + ').'), { status: res.status });
    }

    return body.data;
}

function explain(error) {
    if (error.status === 401) return;
    if (error.status) notice(error.message, 'error');
    else notice('Layanan belum dapat dihubungi. Coba lagi sebentar.', 'error');
}

function renderMenu() {
    const term = byId('menu-search').value.trim().toLowerCase();
    const matches = menu.filter((item) => (item.nama_menu + ' ' + item.kode_menu).toLowerCase().includes(term));

    byId('menu-count').textContent = matches.length + ' item';
    const locked = Boolean(pendingCode || checkoutDraft || working);
    byId('menu-list').innerHTML = matches.length ? matches.map((item) =>
        '<article class="menu-item"><div class="menu-name"><h3>' + html(item.nama_menu) +
        '</h3><span class="menu-code">' + html(item.kode_menu) + '</span></div>' +
        '<span class="menu-stock" aria-label="Stok ' + Number(item.stok) + '">' + Number(item.stok) + '</span>' +
        '<strong class="menu-price">' + money.format(item.harga_satuan) + '</strong>' +
        '<button type="button" class="add" data-menu="' + html(item.kode_menu) + '" aria-label="Tambah ' +
        html(item.nama_menu) + '"' + (item.stok <= 0 || locked ? ' disabled' : '') + '>Tambah</button></article>'
    ).join('') : '<p class="empty">Menu tidak ditemukan.</p>';
}

function renderCart() {
    let total = 0;
    const locked = Boolean(pendingCode || checkoutDraft || working);
    const savedItems = pendingOrder?.items ?? checkoutDraft?.items;
    const entries = savedItems
        ? savedItems.map((item) => ({ item, qty: item.jumlah }))
        : [...basket.values()];

    byId('cart-list').innerHTML = entries.map(({ item, qty }) => {
        total += item.harga_satuan * qty;
        const label = html(item.nama_menu);
        if (pendingCode || checkoutDraft) {
            return '<div class="cart-item"><div><strong>' + qty + ' × ' + label +
                '</strong><small>' + money.format(item.harga_satuan * qty) + '</small></div></div>';
        }

        return '<div class="cart-item"><div><strong>' + label + '</strong><small>' +
            money.format(item.harga_satuan * qty) + '</small></div><div class="quantity">' +
            '<button type="button" data-qty="minus" data-code="' + html(item.kode_menu) +
            '" aria-label="Kurangi ' + label + '"' + (locked ? ' disabled' : '') + '>−</button>' +
            '<span>' + qty + '</span><button type="button" data-qty="plus" data-code="' + html(item.kode_menu) +
            '" aria-label="Tambah satu ' + label + '"' + (locked ? ' disabled' : '') + '>+</button></div></div>';
    }).join('') || (pendingCode
        ? '<p class="empty">Rincian pesanan sedang dimuat atau belum tersedia.</p>'
        : '<p class="empty">Pesanan masih kosong.</p>');

    const totalText = pendingCode && !pendingOrder && entries.length === 0
        ? '—'
        : money.format(pendingOrder?.total ?? total);
    byId('cart-total').textContent = totalText;

    const quantity = entries.reduce((sum, entry) => sum + Number(entry.qty), 0);
    byId('cart-shortcut').hidden = quantity === 0 && !pendingCode && !checkoutDraft;
    byId('cart-shortcut-label').textContent = quantity
        ? 'Lihat keranjang · ' + quantity + ' item'
        : 'Lihat pesanan tertunda';
    byId('cart-shortcut-total').textContent = totalText;
    const customerField = byId('customer-name');
    const savedName = pendingOrder?.nama_pelanggan ?? checkoutDraft?.nama_pelanggan;
    if (savedName) customerField.value = savedName;
    customerField.disabled = locked;
    byId('reload-menu').disabled = working;
    byId('checkout').disabled = working || (basket.size === 0 && !pendingCode && !checkoutDraft);
    byId('checkout').textContent = pendingCode
        ? 'Lanjutkan ' + pendingCode
        : checkoutDraft ? 'Coba kirim lagi' : 'Konfirmasi pesanan';
    byId('cancel-pending').hidden = !pendingCode;
    byId('cancel-pending').disabled = working;
    renderMenu();
}

function updateBasket(code, difference) {
    if (working || pendingCode || checkoutDraft) return;
    const item = menu.find((candidate) => candidate.kode_menu === code);
    if (!item) return;

    const qty = (basket.get(code)?.qty || 0) + difference;
    if (qty <= 0) basket.delete(code);
    else basket.set(code, { item, qty });
    byId('sale-receipt').hidden = true;
    renderCart();
}

function rememberPending(code) {
    pendingCode = code;
    const key = 'jackrabbit-cp2-pending-' + profile.username;
    if (code) sessionStorage.setItem(key, code);
    else {
        sessionStorage.removeItem(key);
        pendingOrder = undefined;
    }
}

function rememberDraft(draft) {
    checkoutDraft = draft;
    const key = 'jackrabbit-cp2-checkout-' + profile.username;
    if (draft) sessionStorage.setItem(key, JSON.stringify(draft));
    else sessionStorage.removeItem(key);
}

function restoredDraft() {
    const value = sessionStorage.getItem('jackrabbit-cp2-checkout-' + profile.username);
    if (!value) return undefined;
    try {
        const draft = JSON.parse(value);
        if (draft?.checkout_id && Array.isArray(draft.items)) return draft;
    } catch {
        // Abaikan data sesi yang sudah tidak bisa dibaca.
    }
    rememberDraft(null);
}

async function loadPos() {
    working = Boolean(pendingCode);
    renderCart();

    try {
        if (pendingCode) {
            const code = pendingCode;
            const data = await api('/api/v1/pesanan/' + encodeURIComponent(code));
            if (data.status === 'menunggu') {
                pendingOrder = data;
                notice('Pesanan ' + code + ' masih menunggu. Kamu bisa melanjutkan atau membatalkannya.');
            } else {
                rememberPending(null);
                rememberDraft(null);
                notice('Pesanan ' + code + ' sudah ' + words(data.status) + '.');
            }
        } else if (checkoutDraft) {
            notice('Status pengiriman sebelumnya belum diketahui. Klik Coba kirim lagi untuk meneruskan pesanan yang sama.');
        }

        await loadMenu();
    } catch (error) {
        if (pendingCode && error.status === 404) {
            rememberPending(null);
            rememberDraft(null);
            notice('Pesanan tertunda tidak ditemukan. Muat ulang untuk memulai lagi.', 'error');
        } else {
            explain(error);
        }
    } finally {
        working = false;
        renderCart();
    }
}

async function loadMenu() {
    menu = await api(config.inventori + '/api/v1/menu');
    renderCart();
}

function showSaleReceipt(code, order) {
    const receipt = byId('sale-receipt');
    byId('receipt-code').textContent = code;
    byId('receipt-summary').hidden = order?.total == null;
    byId('receipt-customer').textContent = order?.nama_pelanggan ?? '';
    byId('receipt-total').textContent = order?.total == null ? '' : money.format(order.total);

    receipt.hidden = false;
    receipt.focus({ preventScroll: true });
    receipt.scrollIntoView({ block: 'nearest' });
}

async function submitSale(event) {
    event.preventDefault();
    if (working || (!pendingCode && !checkoutDraft && basket.size === 0)) return;

    const customerField = byId('customer-name');
    const customer = customerField.value.trim();
    if (!pendingCode && !checkoutDraft && !customer) {
        customerField.setCustomValidity('Masukkan nama pelanggan.');
        customerField.reportValidity();
        return;
    }
    working = true;
    renderCart();
    notice('Pesanan sedang diproses.');

    try {
        if (!pendingCode) {
            if (!checkoutDraft) {
                const items = [...basket.values()].map(({ item, qty }) => ({
                    kode_menu: item.kode_menu, nama_menu: item.nama_menu, jumlah: qty, harga_satuan: item.harga_satuan,
                }));
                rememberDraft({ checkout_id: crypto.randomUUID(), kanal: 'pos', nama_pelanggan: customer, items });
            }

            const data = await api('/api/v1/pesanan', { method: 'POST', data: checkoutDraft });
            if (data.status === 'dibatalkan') {
                rememberDraft(null);
                basket.clear();
                byId('sale').reset();
                notice('Pesanan ' + data.kode_pesanan + ' sudah dibatalkan.');
                return;
            }
            rememberPending(data.kode_pesanan);
            pendingOrder = data;
            rememberDraft(null);
        }

        const order = pendingCode;
        let receiptOrder = pendingOrder;
        const path = '/api/v1/pesanan/' + encodeURIComponent(order);
        try {
            await api(path + '/konfirmasi', { method: 'POST' });
        } catch (error) {
            if (error.status !== 409) throw error;
            const data = await api(path);
            if (data.status !== 'dikonfirmasi') throw error;
            receiptOrder = data;
        }

        rememberPending(null);
        basket.clear();
        byId('sale').reset();
        renderCart();
        notice('');
        showSaleReceipt(order, receiptOrder);
        awaitingOperations.set(order, {
            kode_pesanan: order,
            nama_pelanggan: receiptOrder?.nama_pelanggan ?? customer,
            status_operasional: 'sinkronisasi',
            tanggal: jakartaDate.format(new Date()),
        });
        renderTracking();
        if (!trackingOrders.length) {
            byId('tracking-message').textContent = 'Menunggu pesanan masuk ke Operasional…';
            byId('tracking-message').hidden = false;
        }
        loadTracking();
        try {
            await loadMenu();
        } catch (error) {
            if (error.status === 401) return;
            notice('Stok terbaru belum bisa dimuat. Muat ulang halaman untuk mencobanya lagi.', 'error');
        }
    } catch (error) {
        if (!pendingCode && checkoutDraft && error.status === 422) rememberDraft(null);
        if (!pendingCode && checkoutDraft && !error.status) {
            notice('Status pengiriman belum diketahui. Klik Coba kirim lagi untuk meneruskan pesanan yang sama.', 'error');
        } else {
            explain(error);
        }
    } finally {
        working = false;
        renderCart();
    }
}

async function cancelPending() {
    if (!pendingCode || working) return;
    working = true;
    renderCart();
    try {
        await api('/api/v1/pesanan/' + encodeURIComponent(pendingCode) + '/batal', { method: 'POST' });
        rememberPending(null);
        notice('Pesanan tertunda dibatalkan.');
        await loadMenu().catch((error) => {
            if (error.status !== 401) notice('Pesanan sudah dibatalkan. Stok terbaru belum bisa dimuat.');
        });
    } catch (error) {
        explain(error);
    } finally {
        working = false;
        renderCart();
    }
}

function words(value) {
    return String(value ?? '').replaceAll('_', ' ');
}

const queueActions = new Map([
    ['menunggu_diproses', ['sedang_diproses', 'Mulai proses']],
    ['sedang_diproses', ['siap_diambil', 'Tandai siap diambil']],
    ['siap_diambil', ['selesai', 'Selesaikan']],
]);

function queueActionButton(order) {
    const action = queueActions.get(order.status_operasional);
    if (!action) return '';

    const [status, label] = action;
    return `<button class="primary" type="button"
        data-queue-update="${html(order.kode_pesanan)}"
        data-next-status="${status}">${label}</button>`;
}

async function updateQueueStatus(button) {
    const reload = byId('reload-queue');
    if (reload.disabled) return;

    const code = button.dataset.queueUpdate;
    const status = button.dataset.nextStatus;
    const buttons = byId('queue-list').querySelectorAll('[data-queue-update]');
    reload.disabled = true;
    buttons.forEach((action) => { action.disabled = true; });
    notice('');

    try {
        await api(config.operasional + '/api/v1/pesanan/' + encodeURIComponent(code) + '/status', {
            method: 'PATCH',
            data: { status_operasional: status },
        });
        if (!byId('queue').hidden) {
            notice('Pesanan ' + code + ' sekarang ' + words(status) + '.');
        }
    } catch (error) {
        if (!byId('queue').hidden) explain(error);
    } finally {
        reload.disabled = false;
        buttons.forEach((action) => { action.disabled = false; });
    }

    if (token && !byId('queue').hidden) await loadQueue(false);
}

let queueOrders = null;

function renderQueue() {
    if (queueOrders === null) return;

    const term = byId('queue-search').value.trim().toLowerCase();
    const status = byId('queue-status').value;
    const matches = queueOrders.filter((order) => {
        const searchable = (order.kode_pesanan + ' ' + order.nama_pelanggan).toLowerCase();
        return searchable.includes(term) && (!status || order.status_operasional === status);
    });

    byId('queue-count').textContent = term || status
        ? matches.length + ' dari ' + queueOrders.length + ' pesanan aktif'
        : queueOrders.length + ' pesanan aktif';

    byId('queue-list').innerHTML = matches.length ? matches.map((order) => `
        <article class="queue-row">
            <div class="queue-order">
                <strong>${html(order.nama_pelanggan)}</strong>
                <p class="muted"><span class="order-code">${html(order.kode_pesanan)}</span><span class="queue-separator" aria-hidden="true"> · </span>
                    <time datetime="${html(order.received_at)}">${clock.format(new Date(order.received_at))} WIB</time>
                </p>
            </div>
            ${statusBadge(order.status_operasional)}
            <div class="queue-actions">
                <button class="quiet" type="button" data-queue-code="${html(order.kode_pesanan)}">Lihat detail</button>
                ${queueActionButton(order)}
            </div>
        </article>
    `).join('') : '<p class="empty">' +
        (queueOrders.length ? 'Tidak ada pesanan yang cocok.' : 'Antrean kosong.') + '</p>';
}

async function loadQueue(clearNotice = true) {
    const list = byId('queue-list');
    const count = byId('queue-count');
    const reload = byId('reload-queue');
    if (reload.disabled) return;

    reload.disabled = true;
    queueOrders = null;
    if (clearNotice) notice('');
    count.textContent = 'Memuat antrean…';
    list.textContent = '';

    try {
        const orders = await api(config.operasional + '/api/v1/pesanan');
        queueOrders = orders
            .filter((order) => order.status_operasional !== 'selesai')
            .sort((a, b) => Date.parse(a.received_at) - Date.parse(b.received_at));
        renderQueue();
    } catch (error) {
        queueOrders = null;
        count.textContent = '';
        list.innerHTML = '<p class="empty">Antrean belum dapat dimuat.</p>';
        if (!byId('queue').hidden) explain(error);
    } finally {
        reload.disabled = false;
    }
}

function statusBadge(status) {
    return '<span class="status-badge" data-state="' + html(status) + '">' +
        html(words(status)) + '</span>';
}

const trackingActions = new Map([
    ['siap_diambil', ['selesai', 'Konfirmasi selesai', 'primary']],
    ['selesai', ['struk', 'Cetak struk', 'quiet']],
]);

function trackingActionButton(order) {
    const action = trackingActions.get(order.status_operasional);
    if (!action) return '';

    const [operation, label, style] = action;
    return `<button class="${style}" type="button" data-tracking-action="${operation}"
        data-tracking-code="${html(order.kode_pesanan)}" ${trackingActionInProgress ? 'disabled' : ''}>${label}</button>`;
}

function renderTracking() {
    const today = jakartaDate.format(new Date());
    for (const order of trackingOrders) awaitingOperations.delete(order.kode_pesanan);
    for (const [code, order] of awaitingOperations) {
        if (order.tanggal !== today) awaitingOperations.delete(code);
    }

    const ready = trackingOrders.filter((order) => order.status_operasional === 'siap_diambil');
    const other = trackingOrders.filter((order) => order.status_operasional !== 'siap_diambil');
    const orders = [...ready, ...[...awaitingOperations.values()].reverse(), ...other];
    const markup = orders.map((order) => `
        <li class="tracking-order" data-state="${html(order.status_operasional)}">
            <div>
                <strong class="order-code">${html(order.kode_pesanan)}</strong>
                <span>${html(order.nama_pelanggan)}</span>
            </div>
            <div class="tracking-status">
                ${statusBadge(order.status_operasional)}
                ${trackingActionButton(order)}
            </div>
        </li>
    `).join('');

    if (markup !== trackingMarkup) {
        byId('tracking-list').innerHTML = markup;
        trackingMarkup = markup;
    }
}

async function loadTracking() {
    const reload = byId('reload-tracking');
    if (!token || byId('pos').hidden || document.hidden || reload.disabled || trackingActionInProgress) return;

    const revision = trackingRevision;
    reload.disabled = true;
    const message = byId('tracking-message');
    let feedback = '';
    try {
        const orders = await api(config.operasional + '/api/v1/pantau-pesanan');
        if (revision !== trackingRevision || !token) return;
        trackingOrders = orders;
        renderTracking();
        if (!trackingOrders.length && !awaitingOperations.size) feedback = 'Belum ada pesanan POS hari ini.';
    } catch (error) {
        if (error.status === 401 || revision !== trackingRevision) return;
        feedback = 'Status terbaru belum dapat dimuat. Coba muat ulang.';
    } finally {
        reload.disabled = false;
    }

    if (message.textContent !== feedback) message.textContent = feedback;
    message.hidden = !feedback;
}

function printReceiptMarkup(receipt) {
    const formatTime = (value) => historyClock.format(new Date(value)) + ' WIB';
    const finishTime = receipt.waktu_selesai
        ? `<div><dt>Selesai</dt><dd>${formatTime(receipt.waktu_selesai)}</dd></div>`
        : '';
    const actor = receipt.diselesaikan_oleh
        ? `<div><dt>Diserahkan oleh</dt><dd>${html(receipt.diselesaikan_oleh)}</dd></div>`
        : '';
    const lines = receipt.items.map((item) => `<tr>
        <td>${html(item.nama_menu)}</td><td>${Number(item.jumlah)}</td>
        <td class="amount">${money.format(item.harga_satuan)}</td>
        <td class="amount">${money.format(item.subtotal)}</td>
    </tr>`).join('');

    return `<article class="order-receipt">
        <header class="order-receipt-header">
            <p class="order-receipt-brand">Jackrabbit Coffee Bar</p>
            <p class="order-receipt-title">Struk pesanan</p>
        </header>
        <dl class="order-receipt-meta">
            <div><dt>Kode pesanan</dt><dd>${html(receipt.kode_pesanan)}</dd></div>
            <div><dt>Nama pelanggan</dt><dd>${html(receipt.nama_pelanggan)}</dd></div>
            <div><dt>Waktu transaksi</dt><dd>${formatTime(receipt.waktu_transaksi)}</dd></div>
            ${finishTime}${actor}
            <div><dt>Status</dt><dd>Selesai</dd></div>
        </dl>
        <table class="order-receipt-table">
            <thead><tr><th scope="col">Menu</th><th scope="col">Jml</th><th scope="col" class="amount">Harga satuan</th><th scope="col" class="amount">Subtotal</th></tr></thead>
            <tbody>${lines}</tbody>
        </table>
        <p class="order-receipt-total"><span>Total pesanan</span><strong>${money.format(receipt.total)}</strong></p>
    </article>`;
}

async function handleTrackingAction(event) {
    const button = event.target.closest('[data-tracking-action]');
    if (!button || trackingActionInProgress || !token) return;

    const code = button.dataset.trackingCode;
    const operation = button.dataset.trackingAction;
    const finish = operation === 'selesai';
    if (finish && !window.confirm('Pesanan ' + code + ' sudah diserahkan kepada pelanggan?')) return;

    trackingActionInProgress = true;
    if (finish) trackingRevision++;
    renderTracking();

    try {
        const path = config.operasional + '/api/v1/pantau-pesanan/' + encodeURIComponent(code) + '/' + operation;
        const receipt = await api(path, { method: finish ? 'PATCH' : 'GET' });
        if (!token || byId('pos').hidden) return;

        if (finish) {
            trackingOrders = trackingOrders.map((order) =>
                order.kode_pesanan === code ? { ...order, status_operasional: receipt.status_operasional } : order
            );
            notice('Pesanan ' + code + ' selesai. Struk siap dicetak.');
        }
        printableReceipt = receipt;
        byId('receipt-preview').innerHTML = printReceiptMarkup(receipt);
        const dialog = byId('receipt-dialog');
        if (!dialog.open) dialog.showModal();
    } catch (error) {
        if (!byId('pos').hidden) explain(error);
    } finally {
        trackingActionInProgress = false;
        renderTracking();
        if (finish) loadTracking();
    }
}

function printOrderReceipt() {
    if (!printableReceipt || titleBeforePrint !== undefined) return;
    titleBeforePrint = document.title;
    document.title = 'Struk Jackrabbit ' + printableReceipt.kode_pesanan;
    byId('receipt-print-page').innerHTML = printReceiptMarkup(printableReceipt);
    document.body.classList.add('printing-receipt');
    window.print();
}

function finishReceiptPrint() {
    if (titleBeforePrint === undefined) return;
    document.body.classList.remove('printing-receipt');
    byId('receipt-print-page').textContent = '';
    document.title = titleBeforePrint;
    titleBeforePrint = undefined;
}

function renderLedgerRow(sale) {
    const code = html(sale.kode_pesanan);
    const customer = html(sale.nama_pelanggan);
    const time = '<time datetime="' + html(sale.occurred_at) + '">' +
        clock.format(new Date(sale.occurred_at)) + '</time>';
    const status = statusBadge(sale.status_operasional);

    return `<tr>
        <td>
            <strong class="order-code">${code}</strong>
            <div class="ledger-compact">
                <span>${customer}</span>
                <span class="muted">${time} WIB</span>
                ${status}
            </div>
        </td>
        <td class="ledger-wide">${customer}</td>
        <td class="ledger-wide">${time}</td>
        <td class="ledger-wide">${status}</td>
        <td class="amount">${money.format(sale.total)}</td>
        <td class="detail-action">
            <button class="quiet" type="button" data-order="${code}">Lihat detail</button>
        </td>
    </tr>`;
}

function updateLedgerPeriodFields() {
    const mode = byId('ledger-period').value;
    const day = byId('transaction-date');
    const range = byId('ledger-range-fields');
    const year = byId('ledger-year');

    day.disabled = mode !== 'tanggal';
    byId('ledger-single-field').hidden = day.disabled;
    range.disabled = mode !== 'rentang';
    range.hidden = range.disabled;
    year.disabled = mode !== 'tahun';
    byId('ledger-year-field').hidden = year.disabled;
    if (!year.disabled && !year.value) year.value = jakartaDate.format(new Date()).slice(0, 4);
    byId('ledger-end-date').min = byId('ledger-start-date').value;
}

function formatLedgerDate(value) {
    return ledgerDate.format(new Date(value + 'T00:00:00+07:00'));
}

function ledgerSelection() {
    const mode = byId('ledger-period').value;
    if (mode === 'tahun') {
        const year = byId('ledger-year').valueAsNumber;
        return {
            query: '?' + new URLSearchParams({ tanggal_dari: year + '-01-01', tanggal_sampai: year + '-12-31' }),
            label: 'Tahun ' + year,
        };
    }
    if (mode === 'rentang') {
        const startDate = byId('ledger-start-date').value;
        const endDate = byId('ledger-end-date').value;
        return {
            query: '?' + new URLSearchParams({ tanggal_dari: startDate, tanggal_sampai: endDate }),
            label: startDate === endDate ? formatLedgerDate(startDate)
                : formatLedgerDate(startDate) + ' – ' + formatLedgerDate(endDate),
        };
    }

    const date = byId('transaction-date').value;
    return date
        ? { query: '?' + new URLSearchParams({ tanggal: date }), label: formatLedgerDate(date) }
        : ledgerAllDates;
}

async function loadLedger() {
    const version = ++ledgerVersion;
    const { query, label } = ledgerPeriod;
    notice('');
    byId('ledger-period-label').textContent = label;
    const count = byId('ledger-count');
    const total = byId('ledger-total');
    count.textContent = '';
    total.textContent = '—';
    byId('ledger-rows').innerHTML = '<tr><td colspan="6" class="empty">Memuat transaksi…</td></tr>';

    try {
        const items = await api(config.operasional + '/api/v1/pesanan' + query);
        if (version !== ledgerVersion) return;
        count.textContent = items.length + ' transaksi';
        total.textContent = money.format(items.reduce((sum, item) => sum + Number(item.total), 0));
        byId('ledger-rows').innerHTML = items.length
            ? items.map(renderLedgerRow).join('')
            : '<tr><td colspan="6" class="empty">Belum ada transaksi pada periode ini.</td></tr>';
    } catch (error) {
        if (version !== ledgerVersion) return;
        byId('ledger-rows').textContent = '';
        explain(error);
    }
}

function renderOrderHistory(sale) {
    const changes = sale.riwayat_status ?? [];
    const hasGap = (changes[0]?.status_sebelum ?? sale.status_operasional) !== 'menunggu_diproses';
    const entries = [
        { label: 'Pesanan masuk antrean', pelaku: 'Sistem', waktu: sale.received_at },
        ...changes.map((change) => ({
            label: words(change.status_sebelum) + ' → ' + words(change.status_sesudah),
            pelaku: change.pelaku,
            waktu: change.waktu,
        })),
    ];

    const rows = entries.map((entry) =>
        '<li><strong>' + html(entry.label) + '</strong><p class="muted">' +
        html(entry.pelaku) + ' · <time datetime="' + html(entry.waktu) + '">' +
        historyClock.format(new Date(entry.waktu)) + ' WIB</time></p></li>'
    ).join('');

    const note = hasGap ? '<p class="muted">Sebagian perubahan status sebelumnya belum tercatat.</p>' : '';

    return '<section class="status-history" aria-labelledby="status-history-heading">' +
        '<h3 id="status-history-heading">Riwayat status</h3>' + note + '<ol role="list">' + rows + '</ol></section>';
}

async function showOrder(code) {
    try {
        const sale = await api(config.operasional + '/api/v1/pesanan/' + encodeURIComponent(code));
        byId('detail-body').innerHTML = '<div class="detail-meta"><div><p><strong>' +
            html(sale.kode_pesanan) + '</strong> · ' + html(sale.nama_pelanggan) +
            '</p><p class="muted">' + clock.format(new Date(sale.occurred_at)) + ' WIB</p></div>' +
            statusBadge(sale.status_operasional) + '</div>' +
            '<div class="detail-lines">' + sale.items.map((item) => '<div><span>' + Number(item.jumlah) +
                ' × ' + html(item.nama_menu) + '</span><strong>' + money.format(item.subtotal) + '</strong></div>').join('') +
            '</div><div class="total"><span>Total</span><strong>' + money.format(sale.total) + '</strong></div>' +
            renderOrderHistory(sale);
        byId('detail').showModal();
    } catch (error) {
        explain(error);
    }
}

function rememberRestock(draft) {
    restockDraft = draft;
    const key = 'jackrabbit-cp2-restock-' + profile.username;
    if (draft) sessionStorage.setItem(key, JSON.stringify(draft));
    else sessionStorage.removeItem(key);
}

function updateStockControls() {
    byId('reload-stock').disabled = stockBusy;
    byId('stock-filter').disabled = stockBusy;
    if (stockView !== 'petugas') return;

    const select = byId('restock-menu');
    const units = byId('restock-quantity');
    const submit = byId('restock-submit');
    const selected = stockItems.find((item) => item.kode_menu === select.value);

    select.disabled = stockBusy || Boolean(restockDraft) || !stockItems.length;
    units.disabled = select.disabled;
    submit.disabled = stockBusy || (!selected && !restockDraft);
    submit.textContent = restockDraft ? 'Coba simpan lagi' : 'Simpan penambahan';
    byId('restock-current').textContent = selected ? 'Stok tercatat ' + selected.stok + ' unit' : '';
}

function stockState(stock) {
    if (stock === 0) return 'stok_habis';
    return stock <= lowStockLimit ? 'stok_menipis' : 'stok_tersedia';
}

const stockLabels = {
    stok_habis: 'Habis',
    stok_menipis: 'Menipis',
    stok_tersedia: 'Tersedia',
};

function renderStock() {
    const select = byId('restock-menu');
    const chosen = restockDraft?.kode_menu ?? select.value;
    const sorted = [...stockItems].sort((a, b) => a.stok - b.stok || a.nama_menu.localeCompare(b.nama_menu, 'id'));
    const depleted = sorted.filter((item) => item.stok === 0).length;
    const needRestock = sorted.filter((item) => item.stok <= lowStockLimit).length;
    const filter = stockView === 'pemilik' ? byId('stock-filter').value : '';
    const visible = sorted.filter((item) => {
        if (filter === 'perlu') return item.stok <= lowStockLimit;
        return !filter || stockState(item.stok) === filter;
    });
    byId('stock-count').textContent = sorted.length
        ? depleted + ' habis · ' + (needRestock - depleted) + ' menipis'
        : 'Belum ada menu.';
    byId('stock-list').innerHTML = visible.map((item) => {
        const state = stockState(item.stok);
        return `<li class="stock-row">
            <div><strong>${html(item.nama_menu)}</strong><span class="order-code">${html(item.kode_menu)}</span></div>
            <span class="stock-units">${item.stok} unit</span>
            <span class="status-badge" data-state="${state}">${stockLabels[state]}</span>
        </li>`;
    }).join('') || (sorted.length ? '<li class="empty">Tidak ada menu yang cocok dengan filter ini.</li>' : '');

    if (stockView !== 'petugas') return;
    select.innerHTML = '<option value="">Pilih menu</option>' + sorted.map((item) =>
        `<option value="${html(item.kode_menu)}">${html(item.nama_menu)} · ${item.stok} unit</option>`
    ).join('');
    select.value = chosen;
    if (restockDraft) byId('restock-quantity').value = restockDraft.jumlah;
    updateStockControls();
}

async function loadStock() {
    if (!stockView || stockBusy) return;
    stockBusy = true;
    updateStockControls();
    if (!stockItems.length) byId('stock-count').textContent = 'Memuat stok…';

    try {
        const path = stockView === 'petugas' ? '/api/v1/stok/operasional' : '/api/v1/menu';
        stockItems = await api(config.inventori + path);
        renderStock();
        if (restockDraft && !byId('stock').hidden) {
            notice('Hasil penyimpanan sebelumnya belum diketahui. Klik Coba simpan lagi untuk memakai pencatatan yang sama.');
        }
    } catch (error) {
        if (!stockItems.length) byId('stock-count').textContent = '';
        if (!byId('stock').hidden) explain(error);
    } finally {
        stockBusy = false;
        updateStockControls();
    }
}

async function submitRestock(event) {
    event.preventDefault();
    if (stockView !== 'petugas' || stockBusy) return;

    if (!restockDraft) {
        if (!byId('restock-form').reportValidity()) return;
        rememberRestock({
            kode_menu: byId('restock-menu').value,
            jumlah: byId('restock-quantity').valueAsNumber,
            restok_id: crypto.randomUUID(),
        });
    }

    stockBusy = true;
    updateStockControls();
    notice('');

    try {
        const item = await api(config.inventori + '/api/v1/stok/tambah', { method: 'POST', data: restockDraft });
        rememberRestock(null);
        stockItems = [...stockItems.filter((menu) => menu.kode_menu !== item.kode_menu), item];
        byId('restock-menu').value = item.kode_menu;
        byId('restock-quantity').value = '';
        renderStock();
        if (!byId('stock').hidden) notice('Penambahan stok ' + item.nama_menu + ' tersimpan. Stok sekarang ' + item.stok + ' unit.');
    } catch (error) {
        if ([403, 404, 409, 422].includes(error.status)) rememberRestock(null);
        if (!byId('stock').hidden) {
            if (!error.status || error.status >= 500) {
                notice('Hasil penyimpanan belum diketahui. Klik Coba simpan lagi untuk mengecek pencatatan yang sama.', 'error');
            } else {
                explain(error);
            }
        }
    } finally {
        stockBusy = false;
        updateStockControls();
    }
}

function stockHistoryMessage(message) {
    byId('stock-history-rows').innerHTML = '<tr><td class="empty" colspan="5">' + html(message) + '</td></tr>';
}

function renderStockHistoryRow(entry) {
    const label = stockHistoryLabels.get(entry.alasan) ?? words(entry.alasan);
    const time = `<time datetime="${html(entry.waktu)}">${historyClock.format(new Date(entry.waktu))}</time>`;
    const reference = entry.kode_pesanan
        ? `<span class="stock-history-ref order-code">${html(entry.kode_pesanan)}</span>`
        : '';
    const actor = html(entry.oleh);

    return `<tr>
        <td>
            <strong>${html(label)}</strong>${reference}
            <div class="ledger-compact muted"><span>${time} WIB</span><span>${actor}</span></div>
        </td>
        <td class="ledger-wide">${time}</td>
        <td class="ledger-wide">${actor}</td>
        <td class="amount stock-history-delta" data-direction="${entry.perubahan > 0 ? 'tambah' : 'kurang'}">${stockChange.format(entry.perubahan)} unit</td>
        <td class="amount">${Number(entry.stok_sesudah)} unit</td>
    </tr>`;
}

async function loadStockHistory() {
    const code = byId('stock-history-menu').value;
    const version = ++stockHistoryVersion;
    const reload = byId('reload-stock-history');
    const summary = byId('stock-history-summary');
    summary.textContent = '';
    notice('');
    if (!code) {
        reload.disabled = false;
        stockHistoryMessage('Pilih menu untuk melihat riwayat stok.');
        return;
    }

    reload.disabled = true;
    stockHistoryMessage('Memuat riwayat stok…');

    try {
        const path = config.inventori + '/api/v1/menu/' + encodeURIComponent(code);
        const [item, history] = await Promise.all([api(path), api(path + '/riwayat-stok')]);
        if (version !== stockHistoryVersion) return;
        summary.textContent = 'Stok saat ini ' + item.stok + ' unit · ' +
            history.length + (history.length === 50 ? ' catatan terbaru' : ' catatan');
        if (history.length) {
            byId('stock-history-rows').innerHTML = history.map(renderStockHistoryRow).join('');
        } else {
            stockHistoryMessage('Belum ada perubahan stok untuk menu ini.');
        }
    } catch (error) {
        if (version !== stockHistoryVersion || error.status === 401) return;
        stockHistoryMessage('Riwayat stok belum dapat dimuat.');
        explain(error);
    } finally {
        if (version === stockHistoryVersion) reload.disabled = false;
    }
}

async function loadStockHistoryMenus() {
    const version = ++stockHistoryVersion;
    const select = byId('stock-history-menu');
    const reload = byId('reload-stock-history');
    const previous = select.value;
    select.disabled = true;
    reload.disabled = true;
    byId('stock-history-summary').textContent = '';
    stockHistoryMessage('Memuat daftar menu…');

    try {
        const items = await api(config.inventori + '/api/v1/menu');
        if (version !== stockHistoryVersion) return;
        select.innerHTML = '<option value="">Pilih menu</option>' + items.map((item) =>
            `<option value="${html(item.kode_menu)}">${html(item.nama_menu)}</option>`
        ).join('');
        if (!items.length) {
            stockHistoryMessage('Belum ada menu yang bisa ditampilkan.');
            return;
        }

        select.disabled = false;
        select.value = items.some((item) => item.kode_menu === previous) ? previous : items[0].kode_menu;
        await loadStockHistory();
    } catch (error) {
        if (version !== stockHistoryVersion || error.status === 401) return;
        stockHistoryMessage('Daftar menu belum dapat dimuat.');
        explain(error);
    } finally {
        if (version === stockHistoryVersion) reload.disabled = false;
    }
}

function showSection(section) {
    for (const page of ['pos', 'ledger', 'queue', 'stock', 'stock-history']) {
        const active = section === page;
        byId(page).hidden = !active;
        byId('nav-' + page).classList.toggle('active', active);
        byId('nav-' + page).setAttribute('aria-pressed', String(active));
    }
    notice('');

    clearInterval(trackingTimer);
    if (section === 'pos') {
        loadPos();
        loadTracking();
        trackingTimer = setInterval(loadTracking, 5000);
    }
    if (section === 'ledger') loadLedger();
    else ledgerVersion++;
    if (section === 'queue') loadQueue();
    if (section === 'stock') loadStock();
    if (section === 'stock-history') loadStockHistoryMenus();
    else stockHistoryVersion++;
}

async function start() {
    if (config.session !== 'yes') return;

    try {
        const res = await fetch('/cp2/session', { cache: 'no-store' });
        if (!res.ok) {
            signedOut('Sesi kamu berakhir. Masuk kembali untuk melanjutkan.');
            return;
        }
        token = (await res.json()).access_token;
        profile = await api(config.inventori + '/api/v1/saya');
        pendingCode = sessionStorage.getItem('jackrabbit-cp2-pending-' + profile.username);
        checkoutDraft = restoredDraft();

        byId('account-name').textContent = profile.nama || profile.username;
        const roles = profile.peran.map((role) =>
            role === 'petugas-operasional' ? 'Petugas operasional' : words(role)
        );
        byId('account-role').textContent = roles.join(', ') || 'Pegawai';
        byId('account').hidden = false;
        byId('workspace').hidden = false;
        const canSell = profile.scope.includes('pesanan:tulis');
        const canReadOperations = profile.scope.includes('operasional:baca');
        const canManageQueue = canReadOperations && profile.scope.includes('operasional:tulis');
        const canReadLedger = canReadOperations && !canManageQueue;

        const canReadStockHistory = profile.peran.includes('pemilik') && profile.scope.includes('inventori:baca');

        byId('nav-pos').hidden = !canSell;
        byId('nav-queue').hidden = !canManageQueue;
        stockView = canManageQueue ? 'petugas' : canReadStockHistory ? 'pemilik' : undefined;
        const stockTitle = stockView === 'pemilik' ? 'Pantau Stok' : 'Stok Menu';
        byId('nav-stock').hidden = !stockView;
        byId('nav-stock').textContent = stockTitle;
        byId('stock-page-title').textContent = stockTitle;
        byId('restock-form').hidden = stockView !== 'petugas';
        byId('stock-filter-label').hidden = stockView !== 'pemilik';
        byId('nav-ledger').hidden = !canReadLedger;
        byId('nav-stock-history').hidden = !canReadStockHistory;
        byId('navigation').hidden = byId('navigation').querySelectorAll('button:not([hidden])').length < 2;

        if (canManageQueue) {
            const key = 'jackrabbit-cp2-restock-' + profile.username;
            try {
                restockDraft = JSON.parse(sessionStorage.getItem(key));
            } catch {
                rememberRestock(null);
            }
        }

        if (canSell) showSection('pos');
        else if (canManageQueue) showSection('queue');
        else if (canReadLedger) showSection('ledger');
        else if (canReadStockHistory) showSection('stock-history');
        else notice('Akun ini belum memiliki akses ke kasir atau buku transaksi.', 'error');
    } catch (error) {
        if (error.status !== 401) signedOut('Profil belum dapat dimuat. Silakan coba masuk lagi.');
    }
}

byId('nav-pos').addEventListener('click', () => showSection('pos'));
byId('nav-ledger').addEventListener('click', () => showSection('ledger'));
byId('nav-queue').addEventListener('click', () => showSection('queue'));
byId('nav-stock').addEventListener('click', () => showSection('stock'));
byId('nav-stock-history').addEventListener('click', () => showSection('stock-history'));
byId('stock-history-menu').addEventListener('change', loadStockHistory);
byId('reload-stock-history').addEventListener('click', () => {
    if (byId('stock-history-menu').disabled) loadStockHistoryMenus();
    else loadStockHistory();
});
byId('reload-stock').addEventListener('click', loadStock);
byId('stock-filter').addEventListener('change', renderStock);
byId('restock-menu').addEventListener('change', updateStockControls);
byId('restock-form').addEventListener('submit', submitRestock);
byId('reload-menu').addEventListener('click', async () => {
    try {
        await loadMenu();
    } catch (error) {
        explain(error);
    }
});
byId('reload-queue').addEventListener('click', () => loadQueue());
byId('reload-tracking').addEventListener('click', loadTracking);
byId('tracking-list').addEventListener('click', handleTrackingAction);
byId('print-order-receipt').addEventListener('click', printOrderReceipt);
window.addEventListener('afterprint', finishReceiptPrint);
document.addEventListener('visibilitychange', loadTracking);
byId('queue-filters').addEventListener('input', () => {
    if (!byId('reload-queue').disabled) renderQueue();
});
byId('queue-list').addEventListener('click', (event) => {
    const action = event.target.closest('[data-queue-update]');
    if (action) {
        updateQueueStatus(action);
        return;
    }

    const button = event.target.closest('[data-queue-code]');
    if (button) showOrder(button.dataset.queueCode);
});
byId('menu-search').addEventListener('input', renderMenu);
byId('menu-list').addEventListener('click', (event) => {
    const button = event.target.closest('[data-menu]');
    if (button) updateBasket(button.dataset.menu, 1);
});
byId('cart-list').addEventListener('click', (event) => {
    const button = event.target.closest('[data-qty]');
    if (button) updateBasket(button.dataset.code, button.dataset.qty === 'plus' ? 1 : -1);
});
byId('customer-name').addEventListener('input', (event) => event.target.setCustomValidity(''));
byId('sale').addEventListener('submit', submitSale);
byId('dismiss-receipt').addEventListener('click', () => {
    byId('sale-receipt').hidden = true;
    byId('pos-title').focus();
});
byId('cancel-pending').addEventListener('click', cancelPending);
byId('ledger-period').addEventListener('change', updateLedgerPeriodFields);
byId('ledger-start-date').addEventListener('input', updateLedgerPeriodFields);
byId('date-filter').addEventListener('submit', (event) => {
    event.preventDefault();
    if (!event.currentTarget.reportValidity()) return;
    ledgerPeriod = ledgerSelection();
    return loadLedger();
});
byId('clear-date').addEventListener('click', () => {
    byId('date-filter').reset();
    updateLedgerPeriodFields();
    ledgerPeriod = ledgerAllDates;
    return loadLedger();
});
byId('ledger-rows').addEventListener('click', (event) => {
    const button = event.target.closest('[data-order]');
    if (button) showOrder(button.dataset.order);
});
start();
