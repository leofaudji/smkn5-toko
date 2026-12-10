<?php
// File ini tidak memerlukan header/footer karena merupakan halaman mandiri
require_once __DIR__ . '/includes/bootstrap.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= htmlspecialchars(get_setting('app_name', 'Aplikasi Keuangan'), ENT_QUOTES, 'UTF-8') ?></title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="stylesheet" href="<?= base_url('/assets/css/style.css') ?>">
    <?php
    $login_bg_color = get_setting('login_bg_color', '#075E54');
    $login_btn_color = get_setting('login_btn_color', '#25D366');
    ?>
    <style>
        :root {
            --brand-bg-color: <?= htmlspecialchars($login_bg_color) ?>;
            --brand-btn-color: <?= htmlspecialchars($login_btn_color) ?>;
        }
    </style>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            bg: 'var(--brand-bg-color)',
                            btn: 'var(--brand-btn-color)',
                        }
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-white text-slate-900 antialiased">
    <main class="min-h-screen flex bg-white">
        <aside class="hidden lg:flex lg:w-[46%] flex-col justify-between border-r border-slate-200/80 bg-slate-50 px-10 py-9 xl:px-14">
            <div class="flex items-center gap-3">
                <img src="<?= htmlspecialchars(base_url(get_setting('app_logo', 'assets/img/logo.png')), ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars(get_setting('app_name', 'Aplikasi Keuangan'), ENT_QUOTES, 'UTF-8') ?>" class="h-16 w-auto object-contain">
                <div class="min-w-0">
                    <span class="block truncate text-sm font-extrabold tracking-tight text-slate-900"><?= htmlspecialchars(get_setting('app_name', 'Aplikasi Keuangan'), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="text-[11px] font-medium text-slate-500">Sistem Toko & Keuangan</span>
                </div>
            </div>

            <div class="my-auto max-w-lg space-y-8 py-14">
                <div class="space-y-3">
                    <span class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.18em] text-slate-500">
                        <span class="h-2 w-2 rounded-full" style="background-color: var(--brand-bg-color);"></span>
                        Satu ruang kerja terpadu
                    </span>
                    <h1 class="text-3xl font-black leading-tight tracking-tight text-slate-900 xl:text-[36px]">
                        Operasional toko dan keuangan, lebih mudah dikelola.
                    </h1>
                    <p class="text-sm leading-relaxed text-slate-600">
                        Kelola transaksi, persediaan, dan keuangan dalam satu sistem yang saling terhubung dan mudah dipantau.
                    </p>
                </div>

                <div class="divide-y divide-slate-200/80 border-y border-slate-200/80 text-xs">
                    <div class="flex items-start gap-3 py-3.5">
                        <i class="bi bi-receipt-cutoff mt-0.5 shrink-0 text-base" style="color: var(--brand-bg-color);"></i>
                        <div>
                            <div class="font-bold text-slate-900">Transaksi toko terintegrasi</div>
                            <div class="mt-0.5 text-slate-500">Penjualan dan pembelian tercatat dalam alur kerja yang rapi.</div>
                        </div>
                    </div>
                    <div class="flex items-start gap-3 py-3.5">
                        <i class="bi bi-box-seam mt-0.5 shrink-0 text-base" style="color: var(--brand-bg-color);"></i>
                        <div>
                            <div class="font-bold text-slate-900">Stok lebih mudah dipantau</div>
                            <div class="mt-0.5 text-slate-500">Pantau persediaan dan aktivitas barang dari satu tempat.</div>
                        </div>
                    </div>
                    <div class="flex items-start gap-3 py-3.5">
                        <i class="bi bi-bar-chart-line mt-0.5 shrink-0 text-base" style="color: var(--brand-bg-color);"></i>
                        <div>
                            <div class="font-bold text-slate-900">Laporan keuangan terhubung</div>
                            <div class="mt-0.5 text-slate-500">Lihat laporan keuangan yang diperbarui dari transaksi harian.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] font-medium text-slate-500">
                <span>&copy; <?= date('Y') ?> <?= htmlspecialchars(get_setting('app_name', 'Aplikasi Keuangan'), ENT_QUOTES, 'UTF-8') ?></span>
                <span>Akses khusus pengelola dan staf</span>
            </div>
        </aside>

        <section class="flex w-full items-center justify-center bg-white px-6 py-10 sm:px-10 lg:w-[54%]">
            <div class="w-full max-w-[410px]">
                <div class="mb-8">
                    <img src="<?= htmlspecialchars(base_url(get_setting('app_logo', 'assets/img/logo.png')), ENT_QUOTES, 'UTF-8') ?>" alt="" class="mb-5 h-14 w-auto object-contain lg:hidden">
                    <h2 class="mb-1 text-2xl font-black tracking-tight text-slate-900">Masuk ke Akun</h2>
                    <p class="text-sm text-slate-500">Masukkan username dan password untuk melanjutkan.</p>
                </div>

                <?php if (isset($_SESSION['login_error'])): ?>
                    <div class="mb-5 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-3 text-sm font-medium text-rose-700" role="alert">
                        <i class="bi bi-exclamation-circle mt-0.5"></i>
                        <span><?= htmlspecialchars($_SESSION['login_error'], ENT_QUOTES, 'UTF-8'); unset($_SESSION['login_error']); ?></span>
                    </div>
                <?php endif; ?>
                <?php if (isset($_SESSION['login_success'])): ?>
                    <div class="mb-5 flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-sm font-medium text-emerald-700" role="status">
                        <i class="bi bi-check-circle mt-0.5"></i>
                        <span><?= htmlspecialchars($_SESSION['login_success'], ENT_QUOTES, 'UTF-8'); unset($_SESSION['login_success']); ?></span>
                    </div>
                <?php endif; ?>

                <form id="login-form" action="<?= base_url('/login') ?>" method="POST" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                    <div class="space-y-1.5">
                        <label for="username" class="block text-xs font-semibold text-slate-700">Username</label>
                        <div class="relative">
                            <i class="bi bi-person absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400"></i>
                            <input class="w-full rounded-xl border border-slate-300 bg-white py-3 pl-10 pr-4 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-btn focus:ring-2 focus:ring-brand-btn" type="text" id="username" name="username" autocomplete="username" autocapitalize="off" spellcheck="false" placeholder="Masukkan username" required autofocus>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label for="password" class="block text-xs font-semibold text-slate-700">Password</label>
                            <a href="<?= base_url('/forgot') ?>" class="text-xs font-semibold text-brand-btn hover:underline">Lupa password?</a>
                        </div>
                        <div class="relative">
                            <i class="bi bi-lock absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400"></i>
                            <input class="w-full rounded-xl border border-slate-300 bg-white py-3 pl-10 pr-12 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-brand-btn focus:ring-2 focus:ring-brand-btn" type="password" id="password" name="password" autocomplete="current-password" placeholder="Masukkan password" required>
                            <button class="absolute inset-y-0 right-2 flex items-center rounded-lg px-2 text-slate-400 transition hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-brand-btn" type="button" id="togglePassword" title="Tampilkan atau sembunyikan password" aria-label="Tampilkan password">
                                <i class="bi bi-eye text-base"></i>
                            </button>
                        </div>
                    </div>

                    <label class="flex cursor-pointer select-none items-center gap-2 text-xs text-slate-600" for="remember_me">
                        <input class="h-4 w-4 rounded border-slate-300 text-brand-btn focus:ring-brand-btn" type="checkbox" name="remember_me" id="remember_me">
                        <span>Ingat saya di perangkat ini</span>
                    </label>

                    <button id="login-btn" class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-btn px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-brand-btn focus:ring-offset-2" type="submit">
                        <span>Masuk</span>
                        <i class="bi bi-arrow-right"></i>
                    </button>
                </form>

                <div class="mt-7 border-t border-slate-100 pt-4 text-center text-[11px] leading-relaxed text-slate-500">
                    Pastikan Anda masuk menggunakan akun pengelola atau staf yang telah terdaftar.
                </div>
            </div>
        </section>
    </main>
    <script>
        document.getElementById('login-form').addEventListener('submit', function() {
            const loginBtn = document.getElementById('login-btn');
            if (loginBtn) {
                loginBtn.disabled = true;
                loginBtn.innerHTML = `<svg class="animate-spin -ml-1 mr-3 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg> Memproses...`;
            }
        });

        const togglePasswordBtn = document.querySelector('#togglePassword');
        const passwordInput = document.querySelector('#password');
        if (togglePasswordBtn && passwordInput) {
            togglePasswordBtn.addEventListener('click', function() {
                // toggle the type attribute
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                // toggle the eye / eye-slash icon
                const icon = this.querySelector('i');
                icon.classList.toggle('bi-eye');
                icon.classList.toggle('bi-eye-slash');
                this.setAttribute('aria-label', type === 'password' ? 'Tampilkan password' : 'Sembunyikan password');
            });
        }

        // Apply user-defined theme color from localStorage
        (function() {
            const savedColor = localStorage.getItem('theme_color');
            if (savedColor) {
                document.documentElement.style.setProperty('--brand-btn-color', savedColor);
            }
        })();
    </script>
</body>
</html>