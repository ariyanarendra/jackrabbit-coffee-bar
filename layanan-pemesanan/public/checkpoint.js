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
let ledgerVersion = 0;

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
    byId('detail').close();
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

async function loadLedger() {
    const version = ++ledgerVersion;
    const date = byId('transaction-date').value;
    const query = date ? '?' + new URLSearchParams({ tanggal: date }) : '';
    byId('ledger-rows').innerHTML = '<tr><td colspan="6" class="empty">Memuat transaksi…</td></tr>';

    try {
        const items = await api(config.operasional + '/api/v1/pesanan' + query);
        if (version !== ledgerVersion) return;
        byId('ledger-count').textContent = items.length + ' transaksi';
        byId('ledger-rows').innerHTML = items.length
            ? items.map(renderLedgerRow).join('')
            : '<tr><td colspan="6" class="empty">Belum ada transaksi pada tanggal ini.</td></tr>';
    } catch (error) {
        if (version !== ledgerVersion) return;
        byId('ledger-count').textContent = '';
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

function showSection(section) {
    byId('pos').hidden = section !== 'pos';
    byId('ledger').hidden = section !== 'ledger';
    byId('queue').hidden = section !== 'queue';
    byId('nav-pos').classList.toggle('active', section === 'pos');
    byId('nav-ledger').classList.toggle('active', section === 'ledger');
    byId('nav-pos').setAttribute('aria-pressed', String(section === 'pos'));
    byId('nav-ledger').setAttribute('aria-pressed', String(section === 'ledger'));
    byId('nav-queue').classList.toggle('active', section === 'queue');
    byId('nav-queue').setAttribute('aria-pressed', String(section === 'queue'));
    notice('');

    if (section === 'pos') loadPos();
    if (section === 'ledger') loadLedger();
    if (section === 'queue') loadQueue();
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

        byId('navigation').hidden = [canSell, canManageQueue, canReadLedger].filter(Boolean).length < 2;
        byId('nav-pos').hidden = !canSell;
        byId('nav-queue').hidden = !canManageQueue;
        byId('nav-ledger').hidden = !canReadLedger;

        if (canSell) showSection('pos');
        else if (canManageQueue) showSection('queue');
        else if (canReadLedger) showSection('ledger');
        else notice('Akun ini belum memiliki akses ke kasir atau buku transaksi.', 'error');
    } catch (error) {
        if (error.status !== 401) signedOut('Profil belum dapat dimuat. Silakan coba masuk lagi.');
    }
}

byId('nav-pos').addEventListener('click', () => showSection('pos'));
byId('nav-ledger').addEventListener('click', () => showSection('ledger'));
byId('nav-queue').addEventListener('click', () => showSection('queue'));
byId('reload-queue').addEventListener('click', () => loadQueue());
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
byId('date-filter').addEventListener('submit', (event) => {
    event.preventDefault();
    loadLedger();
});
byId('clear-date').addEventListener('click', () => {
    byId('date-filter').reset();
    loadLedger();
});
byId('ledger-rows').addEventListener('click', (event) => {
    const button = event.target.closest('[data-order]');
    if (button) showOrder(button.dataset.order);
});
start();
