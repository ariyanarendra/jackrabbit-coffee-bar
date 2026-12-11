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
                <button id="nav-queue" type="button" hidden>Antrean Operasional</button>
            </nav>
            <div id="notice" class="notice" role="status" aria-live="polite" hidden></div>

            <section id="pos" hidden>
                <div class="heading"><h1 id="pos-title" tabindex="-1">Kasir</h1></div>
                <div class="pos-grid">
                    <section class="panel menu-panel" aria-labelledby="menu-title">
                        <div class="panel-heading">
                            <div><h2 id="menu-title">Menu</h2><p class="count" id="menu-count" aria-live="polite"></p></div>
                            <label class="search"><span class="visually-hidden">Cari menu</span><input id="menu-search" type="search" placeholder="Cari menu"></label>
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
            <section id="ledger" hidden>
                <div class="heading"><h1 id="ledger-heading">Buku transaksi</h1></div>
                <div class="ledger-toolbar">
                    <form id="date-filter" class="filters">
                        <label for="transaction-date">Tanggal transaksi</label>
                        <input id="transaction-date" type="date">
                        <button class="primary" type="submit">Terapkan</button>
                        <button class="quiet" id="clear-date" type="button">Semua tanggal</button>
                    </form>
                    <p class="count" id="ledger-count" aria-live="polite"></p>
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
        </section>

        <dialog id="detail" aria-labelledby="detail-heading">
            <div class="dialog-head"><h2 id="detail-heading">Detail transaksi</h2>
                <form method="dialog"><button class="quiet" aria-label="Tutup detail">Tutup</button></form>
            </div>
            <div id="detail-body"></div>
        </dialog>
    </main>
</body>
</html>
