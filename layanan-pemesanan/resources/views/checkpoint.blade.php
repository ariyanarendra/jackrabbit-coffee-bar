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
            <div class="login-identity">
                <span class="login-mark" aria-hidden="true">JR</span>
                <span>Jackrabbit Coffee Bar</span>
            </div>
            <div class="login-content">
                <h1>Masuk ke ruang kerja</h1>
                <p>Gunakan akun pegawai untuk membuka kasir atau buku transaksi.</p>
                @if(session('login_error'))
                    <p class="notice error" role="alert">{{ session('login_error') }}</p>
                @endif
                <div id="login-notice" class="notice error" role="alert" hidden></div>
                <a class="primary login-button" href="{{ route('cp2.login') }}">Masuk dengan Keycloak <span aria-hidden="true">→</span></a>
            </div>
        </section>

        <section id="workspace" class="workspace" hidden>
            <nav id="navigation" aria-label="Navigasi ruang kerja">
                <button id="nav-pos" type="button" hidden>Kasir</button>
                <button id="nav-ledger" type="button" hidden>Buku transaksi</button>
            </nav>
            <div id="notice" class="notice" role="status" aria-live="polite" hidden></div>

            <section id="pos" hidden>
                <div class="heading"><div><h1>Kasir</h1><p>Pilih menu dan konfirmasi pesanan.</p></div></div>
                <div class="pos-grid">
                    <section class="panel menu-panel" aria-labelledby="menu-title">
                        <div class="panel-heading">
                            <div><h2 id="menu-title">Menu</h2><p id="menu-count" aria-live="polite"></p></div>
                            <label class="search"><span class="visually-hidden">Cari menu</span><input id="menu-search" type="search" placeholder="Cari nama atau kode menu"></label>
                        </div>
                        <div id="menu-list" class="menu-list"></div>
                    </section>
                    <form id="sale" class="panel cart" autocomplete="off">
                        <h2>Pesanan saat ini</h2>
                        <label for="customer-name">Nama pelanggan</label>
                        <input id="customer-name" type="text" maxlength="120" placeholder="Contoh Ari" required>
                        <div id="cart-list"></div>
                        <div class="total"><span>Total</span><strong id="cart-total">Rp0</strong></div>
                        <button class="primary" id="checkout" type="submit" disabled>Konfirmasi pesanan</button>
                        <button class="quiet" id="cancel-pending" type="button" hidden>Batalkan pesanan tertunda</button>
                    </form>
                </div>
            </section>

            <section id="ledger" hidden>
                <div class="heading"><div><h1>Buku transaksi</h1><p>Pesanan terkonfirmasi yang diterima Layanan Operasional.</p></div></div>
                <section class="panel ledger-panel" aria-labelledby="ledger-heading">
                    <div class="panel-heading">
                        <div><h2 id="ledger-heading">Daftar transaksi</h2><p id="ledger-count" aria-live="polite"></p></div>
                        <form id="date-filter" class="filters">
                            <label for="transaction-date">Tanggal transaksi</label>
                            <input id="transaction-date" type="date">
                            <button class="primary" type="submit">Terapkan</button>
                            <button class="quiet" id="clear-date" type="button">Semua tanggal</button>
                        </form>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <caption class="visually-hidden">Pesanan yang diterima Layanan Operasional</caption>
                            <thead><tr><th>Pesanan</th><th>Pelanggan</th><th>Waktu WIB</th><th>Status</th><th>Total</th><th>Detail</th></tr></thead>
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
