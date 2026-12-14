<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Jackrabbit Coffee Bar · Ruang Kerja</title>
    <link rel="stylesheet" href="{{ asset('checkpoint.css') }}">
    <script src="{{ asset('checkpoint.js') }}" type="module"></script>
</head>
<body data-session="{{ session()->has('cp2_token') ? 'yes' : 'no' }}"
    data-inventori="{{ config('cp2.inventori_url') }}" data-operasional="{{ config('cp2.operasional_url') }}">
    <header class="header">
        <a href="/" class="brand"><span class="brand-icon" aria-hidden="true">JR</span>
            <span><strong>Jackrabbit</strong><small>Coffee Bar</small></span>
        </a>
        <div id="account" class="account" hidden>
            <div><strong id="account-name"></strong><small id="account-role"></small></div>
            <form method="post" action="{{ route('cp2.logout') }}">
                @csrf
                <button class="quiet" type="submit">Keluar</button>
            </form>
        </div>
    </header>

    <main>
        <section id="login-panel" class="login" @if(session()->has('cp2_token')) hidden @endif>
            <h1>Masuk ke ruang kerja</h1>
            <p>Gunakan akun kasir, petugas operasional, atau pemilik.</p>
            @if(session('login_error'))
                <div class="notice error" role="alert">{{ session('login_error') }}</div>
            @endif
            <div id="login-notice" class="notice error" role="alert" hidden></div>
            <a class="primary login-button" href="{{ route('cp2.login') }}">Masuk dengan Keycloak <span aria-hidden="true">→</span></a>
        </section>

        <section id="workspace" class="workspace" hidden>
            <nav id="navigation" aria-label="Navigasi ruang kerja">
                <button id="nav-pos" type="button" hidden>Kasir</button>
                <button id="nav-ledger" type="button" hidden>Buku transaksi</button>
                <button id="nav-stock-history" type="button" hidden>Riwayat Stok</button>
                <button id="nav-queue" type="button" hidden>Antrean Operasional</button>
                <button id="nav-stock" type="button" hidden>Stok Menu</button>
            </nav>
            <div id="notice" class="notice" role="status" aria-live="polite" hidden></div>

            <section id="pos" hidden>
                <div class="heading"><h1 id="pos-title" tabindex="-1">Kasir</h1></div>
                <div class="pos-grid">
                    <section class="panel menu-panel" aria-labelledby="menu-title">
                        <div class="panel-heading">
                            <div><h2 id="menu-title">Menu</h2><p class="count" id="menu-count" aria-live="polite"></p></div>
                            <div class="menu-controls">
                                <label class="search"><span class="visually-hidden">Cari menu</span><input id="menu-search" type="search" placeholder="Cari menu"></label>
                                <button class="quiet" id="reload-menu" type="button">Muat ulang menu</button>
                            </div>
                        </div>
                        <div class="catalog-columns" aria-hidden="true">
                            <span>Produk</span><span>Stok</span><span>Harga</span><span></span>
                        </div>
                        <div id="menu-list"></div>
                    </section>
                    <div class="pos-sidebar">
                        <form id="sale" class="panel cart" autocomplete="off" tabindex="-1">
                            <h2>Pesanan saat ini</h2>
                            <div>
                                <label for="customer-name">Nama pelanggan</label>
                                <input id="customer-name" type="text" maxlength="120" required>
                            </div>
                            <div id="cart-list"></div>
                            <div class="total"><span>Total</span><strong id="cart-total">Rp0</strong></div>
                            <button class="primary" id="checkout" type="submit" disabled>Konfirmasi pesanan</button>
                            <button class="quiet" id="cancel-pending" type="button" hidden>Batalkan pesanan tertunda</button>
                        </form>
                        <section id="sale-receipt" class="sale-receipt" aria-labelledby="receipt-title" tabindex="-1" hidden>
                            <div class="receipt-header">
                                <span class="receipt-mark" aria-hidden="true"></span>
                                <div>
                                    <h2 id="receipt-title">Pesanan dikonfirmasi</h2>
                                    <p id="receipt-code" class="order-code"></p>
                                </div>
                            </div>
                            <div class="receipt-body">
                                <dl id="receipt-summary" class="receipt-summary">
                                    <div><dt>Pelanggan</dt><dd id="receipt-customer"></dd></div>
                                    <div><dt>Total</dt><dd id="receipt-total"></dd></div>
                                </dl>
                                <p class="muted">Pesanan akan muncul di Antrean Operasional setelah sinkronisasi.</p>
                                <button id="dismiss-receipt" class="primary receipt-action" type="button">Pesanan baru</button>
                            </div>
                        </section>
                        <section class="panel tracking-panel" aria-labelledby="tracking-title">
                            <div class="panel-heading">
                                <div>
                                    <h2 id="tracking-title">Pantau Pesanan</h2>
                                    <p class="count">Pesanan POS hari ini</p>
                                </div>
                                <button class="quiet" id="reload-tracking" type="button">Muat ulang</button>
                            </div>
                            <p class="tracking-message muted" id="tracking-message" role="status">Memuat status pesanan…</p>
                            <ul class="tracking-list" id="tracking-list" role="list" aria-live="polite"></ul>
                        </section>
                    </div>
                </div>
                <a id="cart-shortcut" class="cart-shortcut" href="#sale" hidden>
                    <span id="cart-shortcut-label"></span>
                    <strong id="cart-shortcut-total"></strong>
                </a>
            </section>

            <section id="queue" hidden>
                <div class="heading">
                    <h1>Antrean Operasional</h1>
                </div>

                <div id="queue-filters" class="queue-filters">
                    <label>
                        Cari pesanan
                        <input id="queue-search" type="search" placeholder="Kode atau nama pelanggan">
                    </label>
                    <label>
                        Status
                        <select id="queue-status">
                            <option value="">Semua status aktif</option>
                            <option value="menunggu_diproses">Menunggu diproses</option>
                            <option value="sedang_diproses">Sedang diproses</option>
                            <option value="siap_diambil">Siap diambil</option>
                        </select>
                    </label>
                    <button class="quiet" id="reload-queue" type="button">Muat ulang</button>
                </div>
                <p class="count queue-count" id="queue-count" role="status"></p>

                <div class="panel" id="queue-list" aria-live="polite"></div>
            </section>
            <section id="stock" hidden>
                <div class="heading"><h1 id="stock-page-title">Stok Menu</h1></div>
                <div class="pos-grid">
                    <section class="panel" aria-labelledby="stock-title">
                        <div class="panel-heading">
                            <div><h2 id="stock-title">Persediaan menu</h2><p class="count" id="stock-count" role="status"></p></div>
                            <div class="stock-controls">
                                <label hidden id="stock-filter-label">
                                    <span class="visually-hidden">Filter kondisi stok</span>
                                    <select id="stock-filter">
                                        <option value="">Semua stok</option>
                                        <option value="perlu">Perlu ditambah</option>
                                        <option value="stok_habis">Habis</option>
                                        <option value="stok_menipis">Menipis</option>
                                    </select>
                                </label>
                                <button class="quiet" id="reload-stock" type="button">Muat ulang</button>
                            </div>
                        </div>
                        <ul class="stock-list" id="stock-list" role="list"></ul>
                    </section>
                    <form class="panel cart" id="restock-form" aria-labelledby="restock-title" hidden>
                        <h2 id="restock-title">Tambah stok</h2>
                        <div>
                            <label for="restock-menu">Menu</label>
                            <select id="restock-menu" required disabled></select>
                            <p class="count" id="restock-current" aria-live="polite"></p>
                        </div>
                        <div>
                            <label for="restock-quantity">Jumlah stok yang diterima</label>
                            <input id="restock-quantity" type="number" inputmode="numeric" min="1" max="10000" step="1" required disabled>
                        </div>
                        <button class="primary" id="restock-submit" type="submit" disabled>Simpan penambahan</button>
                    </form>
                </div>
            </section>
            <section id="ledger" hidden>
                <div class="heading"><h1 id="ledger-heading">Buku transaksi</h1></div>
                <div class="ledger-toolbar">
                    <form id="date-filter" class="filters">
                        <label>
                            Periode
                            <select id="ledger-period">
                                <option value="tanggal">Satu tanggal</option>
                                <option value="rentang">Rentang tanggal</option>
                                <option value="tahun">Tahunan</option>
                            </select>
                        </label>
                        <label id="ledger-single-field">
                            Tanggal transaksi
                            <input id="transaction-date" type="date">
                        </label>
                        <fieldset class="ledger-range" id="ledger-range-fields" hidden disabled>
                            <legend class="visually-hidden">Rentang tanggal transaksi</legend>
                            <label>
                                Dari tanggal
                                <input id="ledger-start-date" type="date" required>
                            </label>
                            <label>
                                Sampai tanggal
                                <input id="ledger-end-date" type="date" required>
                            </label>
                        </fieldset>
                        <label id="ledger-year-field" hidden>
                            Tahun transaksi
                            <input id="ledger-year" type="number" inputmode="numeric" min="1900" max="9999" step="1" required disabled>
                        </label>
                        <button class="primary" type="submit">Terapkan</button>
                        <button class="quiet" id="clear-date" type="button">Semua tanggal</button>
                    </form>
                    <div class="ledger-summary" aria-live="polite" aria-atomic="true">
                        <div class="ledger-summary-period">
                            <strong id="ledger-period-label">Semua tanggal</strong>
                            <p class="count" id="ledger-count"></p>
                        </div>
                        <p class="ledger-summary-total">
                            <span class="count">Total transaksi</span>
                            <strong id="ledger-total">—</strong>
                        </p>
                    </div>
                </div>
                <section class="panel" aria-labelledby="ledger-heading">
                    <div class="table-wrap">
                        <table class="ledger-table">
                            <caption class="visually-hidden">Pesanan yang diterima Layanan Operasional</caption>
                            <thead><tr><th>Pesanan</th><th class="ledger-wide">Pelanggan</th><th class="ledger-wide">Waktu WIB</th><th class="ledger-wide">Status</th><th class="amount">Total</th><th class="detail-action">Detail</th></tr></thead>
                            <tbody id="ledger-rows"></tbody>
                        </table>
                    </div>
                </section>
            </section>
            <section id="stock-history" hidden aria-labelledby="stock-history-title">
                <div class="heading"><h1 id="stock-history-title">Riwayat Stok</h1></div>
                <div class="panel">
                    <div class="panel-heading">
                        <div class="stock-history-controls">
                            <label>
                                Menu
                                <select id="stock-history-menu" disabled>
                                    <option value="">Pilih menu</option>
                                </select>
                            </label>
                            <button class="quiet" id="reload-stock-history" type="button">Muat ulang</button>
                        </div>
                        <p class="count" id="stock-history-summary" role="status"></p>
                    </div>
                    <div class="table-wrap">
                        <table class="ledger-table stock-history-table">
                            <caption class="visually-hidden">Catatan perubahan stok menu dari yang terbaru</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Aktivitas</th>
                                    <th scope="col" class="ledger-wide">Waktu (WIB)</th>
                                    <th scope="col" class="ledger-wide">Dicatat oleh</th>
                                    <th scope="col" class="amount">Perubahan</th>
                                    <th scope="col" class="amount">Stok sesudah</th>
                                </tr>
                            </thead>
                            <tbody id="stock-history-rows">
                                <tr><td class="empty" colspan="5">Pilih menu untuk melihat riwayat stok.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </section>

        <dialog id="detail" aria-labelledby="detail-heading">
            <div class="dialog-head"><h2 id="detail-heading">Detail transaksi</h2>
                <form method="dialog"><button class="quiet" aria-label="Tutup detail">Tutup</button></form>
            </div>
            <div id="detail-body"></div>
        </dialog>
        <dialog id="receipt-dialog" aria-labelledby="receipt-dialog-title">
            <div class="dialog-head">
                <h2 id="receipt-dialog-title">Struk pesanan</h2>
                <form method="dialog"><button class="quiet" type="submit">Tutup</button></form>
            </div>
            <div id="receipt-preview"></div>
            <div class="receipt-print-actions">
                <button class="primary" id="print-order-receipt" type="button">Cetak / Simpan PDF</button>
            </div>
        </dialog>
    </main>
    <div class="receipt-print-page" id="receipt-print-page" aria-hidden="true"></div>
</body>
</html>
