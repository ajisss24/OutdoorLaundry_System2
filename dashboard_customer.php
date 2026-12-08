<?php
session_start();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'customer') {
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Fetch Gears
$stmt = $pdo->prepare("SELECT * FROM gears WHERE user_id = ?");
$stmt->execute([$user_id]);
$gears = $stmt->fetchAll();

// Fetch Bookings
$stmt = $pdo->prepare("SELECT b.*, g.name as gear_name FROM bookings b JOIN gears g ON b.gear_id = g.id WHERE b.user_id = ? ORDER BY b.created_at DESC");
$stmt->execute([$user_id]);
$bookings = $stmt->fetchAll();

// Fetch Treatments
$stmt = $pdo->prepare("SELECT * FROM treatments");
$stmt->execute();
$treatments = $stmt->fetchAll();

// Fetch Tracking Logs for customer bookings
$stmtLogs = $pdo->prepare("SELECT t.*, u.name as kurir_name, u.phone as kurir_phone 
                           FROM tracking_logs t 
                           JOIN bookings b ON t.booking_id = b.id 
                           LEFT JOIN users u ON b.kurir_id = u.id 
                           WHERE b.user_id = ? 
                           ORDER BY t.created_at ASC");
$stmtLogs->execute([$user_id]);
$allTrackingLogs = $stmtLogs->fetchAll();

// Fetch Damage Claims for customer
$stmtClaims = $pdo->prepare("
    SELECT c.*, b.status as booking_status, g.name as gear_name, g.type as gear_type
    FROM claims c
    JOIN bookings b ON c.booking_id = b.id
    JOIN gears g ON c.gear_id = g.id
    WHERE c.user_id = ?
    ORDER BY c.created_at DESC
");
$stmtClaims->execute([$user_id]);
$claims = $stmtClaims->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Dashboard - Outdoor Laundry</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&family=Poppins:wght@500;700;800&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        display: ['Poppins', 'sans-serif'],
                    },
                    colors: {
                        brand: {
                            50: '#FFF8F5',
                            100: '#FDF4F0',
                            500: '#F05023',
                            600: '#D9451D',
                            700: '#B83512',
                            900: '#7A2209',
                        }
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-slate-50 min-h-screen font-sans text-slate-800">
    <!-- Navbar -->
    <nav class="bg-white/80 backdrop-blur-md border-b border-slate-200 sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex items-center">
                    <span class="font-display font-bold text-xl text-brand-500 tracking-tight flex items-center">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="mr-2"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>
                        OutdoorLaundry
                    </span>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="hidden md:flex flex-col items-end mr-2">
                        <span class="text-sm font-semibold text-slate-800"><?= htmlspecialchars($_SESSION['name']) ?></span>
                        <span class="text-xs text-brand-600 font-bold bg-brand-50 px-3 py-1 rounded-full mt-0.5 border border-brand-100">Customer</span>
                    </div>
                    <a href="logout.php" class="p-2 text-slate-500 hover:text-red-600 hover:bg-red-50 rounded-full transition-colors" title="Logout">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        
        <?php if (isset($_GET['success'])): ?>
            <div id="statusAlert" class="mb-6 p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl flex items-center justify-between shadow-sm">
                <div class="flex items-center space-x-3">
                    <div class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center font-bold text-sm">✓</div>
                    <p class="text-sm font-semibold">
                        <?php 
                        if ($_GET['success'] == 'gear_added') echo "Satu gear baru berhasil ditambahkan ke koleksi Anda!";
                        elseif ($_GET['success'] == 'batch_added') echo "Semua perlengkapan outdoor berhasil disimpan ke koleksi Anda!";
                        elseif ($_GET['success'] == 'gear_updated') echo "Data gear berhasil diperbarui!";
                        elseif ($_GET['success'] == 'gear_deleted') echo "Gear berhasil dihapus dari koleksi Anda.";
                        elseif ($_GET['success'] == 'payment_uploaded') echo "Bukti pembayaran berhasil diunggah! Admin akan segera memverifikasi transaksi Anda.";
                        elseif ($_GET['success'] == 'claim_submitted') echo "Pengajuan klaim kerusakan berhasil dikirim! Tim teknis kami akan meninjau dan merespons dalam 1x24 jam.";
                        else echo "Aksi berhasil diproses!";
                        ?>
                    </p>
                </div>
                <button onclick="document.getElementById('statusAlert').remove()" class="text-emerald-500 hover:text-emerald-700 text-sm font-bold p-1">✕</button>
            </div>
        <?php elseif (isset($_GET['error'])): ?>
            <div id="statusAlert" class="mb-6 p-4 bg-red-50 border border-red-200 text-red-800 rounded-2xl flex items-center justify-between shadow-sm">
                <div class="flex items-center space-x-3">
                    <div class="w-8 h-8 rounded-full bg-red-100 text-red-600 flex items-center justify-center font-bold text-sm">!</div>
                    <p class="text-sm font-semibold">
                        <?php 
                        if ($_GET['error'] == 'empty_fields') echo "Mohon lengkapi semua kolom yang wajib diisi.";
                        elseif ($_GET['error'] == 'empty_claim_fields') echo "Mohon pilih pesanan, kategori kerusakan, dan isi deskripsi detail kerusakan.";
                        elseif ($_GET['error'] == 'claim_photo_required') echo "Foto bukti kerusakan wajib dilampirkan agar klaim dapat diproses.";
                        elseif ($_GET['error'] == 'gear_active_order') echo "Gear ini tidak dapat dihapus karena masih terikat dalam pesanan aktif yang sedang diproses.";
                        elseif ($_GET['error'] == 'file_too_large') echo "Ukuran file bukti pembayaran atau klaim terlalu besar (Maksimal 5MB).";
                        elseif ($_GET['error'] == 'invalid_format') echo "Format file tidak didukung. Mohon gunakan format gambar JPG, PNG, atau WEBP.";
                        elseif ($_GET['error'] == 'upload_failed') echo "Gagal mengunggah file bukti. Silakan coba lagi.";
                        elseif ($_GET['error'] == 'unauthorized') echo "Anda tidak memiliki akses ke data tersebut.";
                        else echo "Terjadi kesalahan pada permintaan Anda.";
                        ?>
                    </p>
                </div>
                <button onclick="document.getElementById('statusAlert').remove()" class="text-red-500 hover:text-red-700 text-sm font-bold p-1">✕</button>
            </div>
        <?php endif; ?>
        
        <!-- Welcome Hero -->
        <div class="bg-brand-500 rounded-[2.5rem] p-10 mb-8 relative overflow-hidden shadow-xl shadow-brand-500/20">
            <div class="absolute top-0 right-0 -mt-10 -mr-10 text-brand-700 opacity-50">
                <svg xmlns="http://www.w3.org/2000/svg" width="200" height="200" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round"><path d="m8 3 4 8 5-5 5 15H2L8 3z"/></svg>
            </div>
            <div class="relative z-10">
                <h1 class="font-display text-3xl font-bold text-white mb-2">Halo, <?= htmlspecialchars(explode(' ', $_SESSION['name'])[0]) ?>! 👋</h1>
                <p class="text-brand-100 max-w-xl">Siap untuk petualangan berikutnya? Pastikan gear outdoor kesayanganmu selalu dalam kondisi bersih, wangi, dan lapisan pelindungnya terjaga.</p>
            </div>
        </div>

        <!-- Basic Features Row -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-10">
            <div class="bg-white p-5 rounded-3xl shadow-sm border border-slate-100 flex items-center hover:-translate-y-1 hover:shadow-md transition-all duration-300">
                <div class="bg-amber-100 p-3 rounded-xl text-amber-600 mr-4">
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                </div>
                <div>
                    <p class="text-[10px] text-slate-400 uppercase font-bold tracking-wider mb-0.5">Membership</p>
                    <p class="text-sm font-semibold text-slate-800 leading-tight">Silver Member<br><span class="text-xs font-normal text-slate-500">5% Discount</span></p>
                </div>
            </div>
            <div class="bg-white p-5 rounded-3xl shadow-sm border border-slate-100 flex items-center cursor-pointer hover:-translate-y-1 hover:shadow-md transition-all duration-300" onclick="document.getElementById('edukasiModal').classList.remove('hidden')">
                <div class="bg-brand-50 p-3 rounded-xl text-brand-600 mr-4">
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg> 
                </div>
                <div>
                    <p class="text-[10px] text-slate-400 uppercase font-bold tracking-wider mb-0.5">Edukasi</p>
                    <p class="text-sm font-semibold text-slate-800 leading-tight">Tips Perawatan<br><span class="text-xs font-normal text-slate-500">Baca artikel</span></p>
                </div>
            </div>
            <div class="bg-white p-5 rounded-3xl shadow-sm border border-slate-100 flex items-center hover:-translate-y-1 hover:shadow-md transition-all duration-300">
                <div class="bg-blue-50 p-3 rounded-xl text-blue-500 mr-4">
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>
                </div>
                <div>
                    <p class="text-[10px] text-slate-400 uppercase font-bold tracking-wider mb-0.5">Eco Impact</p>
                    <p class="text-sm font-semibold text-slate-800 leading-tight">12L Water Saved<br><span class="text-xs font-normal text-slate-500">Go Green</span></p>
                </div>
            </div>
            <div class="bg-white p-5 rounded-3xl shadow-sm border border-slate-100 flex items-center cursor-pointer hover:-translate-y-1 hover:shadow-md transition-all duration-300 group" onclick="openClaimModal()">
                <div class="bg-slate-100 group-hover:bg-brand-50 group-hover:text-brand-600 p-3 rounded-xl text-slate-600 mr-4 transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                </div>
                <div>
                    <div class="flex items-center space-x-1.5">
                        <p class="text-[10px] text-slate-400 uppercase font-bold tracking-wider mb-0.5">Proteksi</p>
                        <?php if (count($claims) > 0): ?>
                            <span class="inline-block bg-brand-500 text-white text-[9px] font-extrabold px-1.5 py-0.2 rounded-full"><?= count($claims) ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="text-sm font-semibold text-slate-800 leading-tight">Damage Claim<br><span class="text-xs font-normal text-slate-500">Lapor kondisi</span></p>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Left Column: Gears & Tracking -->
            <div class="lg:col-span-2 space-y-8">
                <!-- My Gears -->
                <div class="bg-white rounded-[2rem] shadow-sm border border-slate-100 p-8">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="font-display text-xl font-bold text-slate-800 flex items-center">
                            <div class="w-8 h-8 rounded-lg bg-brand-50 flex items-center justify-center mr-3 text-brand-600">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.38 3.46 16 2a8 8 0 0 1-8 8 8 8 0 0 1-8 8l-1.46 4.38a2 2 0 0 0 2.54 2.54L5 20.38A8 8 0 0 1 22 16a8 8 0 0 1-8-8l1.46-4.38a2 2 0 0 0-2.54-2.54Z"/></svg>
                            </div>
                            Koleksi Gear
                        </h2>
                        <button onclick="openGearModal('choices')" class="bg-brand-50 text-brand-600 px-5 py-2.5 rounded-full text-sm font-bold hover:bg-brand-100 transition-colors border border-brand-100">+ Tambah Gear</button>
                    </div>
                    <?php if (count($gears) == 0): ?>
                        <div class="p-6 text-center border-2 border-dashed border-slate-200 rounded-2xl bg-slate-50/50">
                            <p class="text-slate-500 text-sm mb-3">Belum ada gear. Silakan daftarkan perlengkapan outdoor Anda.</p>
                            <button type="button" onclick="openGearModal('choices')" class="inline-flex items-center text-xs font-bold text-brand-600 hover:text-brand-700 bg-brand-50 hover:bg-brand-100 border border-brand-200 px-4 py-2 rounded-full transition-colors">+ Tambah Gear Sekarang</button>
                        </div>
                    <?php else: ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <?php foreach($gears as $g): ?>
                            <div class="border border-slate-100 p-5 rounded-2xl flex justify-between items-start bg-slate-50/50 hover:bg-slate-50 transition-all hover:shadow-sm">
                                <div class="flex-1 pr-3">
                                    <h3 class="font-bold text-slate-800 text-base"><?= htmlspecialchars($g['name']) ?></h3>
                                    <p class="text-xs font-semibold text-brand-600 mt-0.5 uppercase tracking-wide"><?= htmlspecialchars($g['type']) ?></p>
                                    <p class="text-xs text-slate-500 mt-2 mb-3 leading-relaxed"><?= htmlspecialchars($g['notes'] ?: 'Tidak ada catatan tambahan.') ?></p>
                                    
                                    <div class="flex flex-wrap items-center gap-3 pt-2.5 border-t border-slate-200/60">
                                        <button type="button" onclick="openHistoryModal(<?= $g['id'] ?>)" class="inline-flex items-center text-xs font-bold text-blue-600 hover:text-blue-800 transition-colors">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-1"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                            Riwayat
                                        </button>
                                        <button type="button" onclick='openEditGearModal(<?= json_encode($g) ?>)' class="inline-flex items-center text-xs font-bold text-amber-600 hover:text-amber-700 transition-colors">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-1"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>
                                            Edit
                                        </button>
                                        <button type="button" onclick="confirmDeleteGear(<?= $g['id'] ?>, '<?= htmlspecialchars(addslashes($g['name'])) ?>')" class="inline-flex items-center text-xs font-bold text-red-500 hover:text-red-700 transition-colors">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-1"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                                <?php if($g['is_gore_tex']): ?>
                                    <span class="bg-slate-800 text-white text-[10px] font-bold px-2.5 py-1 rounded-full uppercase tracking-wider shrink-0 shadow-sm">Gore-Tex</span>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Bookings Tracking -->
                <div class="bg-white rounded-[2rem] shadow-sm border border-slate-100 p-8">
                    <div class="mb-6 flex items-center">
                        <div class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center mr-3 text-blue-600">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="16" height="16" x="4" y="4" rx="2"/><rect width="6" height="6" x="9" y="9" rx="1"/><path d="M15 2v2"/><path d="M15 20v2"/><path d="M2 15h2"/><path d="M2 9h2"/><path d="M20 15h2"/><path d="M20 9h2"/><path d="M9 2v2"/><path d="M9 20v2"/></svg>
                        </div>
                        <h2 class="font-display text-xl font-bold text-slate-800">Booking & Tracking</h2>
                    </div>
                    <?php if (count($bookings) == 0): ?>
                        <div class="text-center py-8">
                            <p class="text-slate-400 text-sm">Belum ada pesanan aktif saat ini.</p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-4">
                            <?php foreach($bookings as $b): ?>
                            <div class="border border-slate-200/80 p-5 rounded-2xl bg-white hover:border-brand-500/30 hover:shadow-md transition-all duration-300">
                                <div class="flex flex-wrap justify-between items-start gap-2 mb-3">
                                    <div>
                                        <div class="flex items-center space-x-2">
                                            <span class="text-xs font-extrabold text-brand-600 bg-brand-50 px-2.5 py-0.5 rounded-md border border-brand-100">#ODR-<?= str_pad($b['id'], 4, '0', STR_PAD_LEFT) ?></span>
                                            <h3 class="font-bold text-slate-800 text-base"><?= htmlspecialchars($b['gear_name']) ?></h3>
                                        </div>
                                        <p class="text-[11px] text-slate-400 mt-1">Dibuat: <?= date('d M Y H:i', strtotime($b['created_at'])) ?> • Pickup: <?= htmlspecialchars($b['pickup_date']) ?> (<?= htmlspecialchars($b['pickup_time'] ?? '08.00-10.00') ?>)</p>
                                    </div>
                                    <span class="text-xs font-bold px-3 py-1 rounded-full <?= in_array($b['status'], ['Selesai', 'Selesai Sepenuhnya']) ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>">
                                        <?= htmlspecialchars($b['status']) ?>
                                    </span>
                                </div>

                                <!-- Payment Status & Action Row -->
                                <div class="bg-slate-50 p-3 rounded-xl border border-slate-100 mb-3 flex flex-wrap justify-between items-center gap-3">
                                    <div class="flex items-center space-x-2 flex-wrap">
                                        <span class="text-xs text-slate-500 font-medium">Metode: <strong class="text-slate-700"><?= htmlspecialchars($b['payment_method']) ?></strong></span>
                                        <span class="text-slate-300">•</span>
                                        <?php if($b['payment_status'] === 'Paid'): ?>
                                            <span class="text-xs font-bold text-emerald-700 bg-emerald-100 px-2.5 py-0.5 rounded-full">✓ LUNAS</span>
                                        <?php elseif(!empty($b['payment_proof'])): ?>
                                            <span class="text-xs font-bold text-amber-700 bg-amber-100 px-2.5 py-0.5 rounded-full flex items-center">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 mr-1.5 animate-pulse"></span>
                                                Menunggu Verifikasi Admin
                                            </span>
                                            <button type="button" onclick='openPaymentModal(<?= json_encode($b) ?>)' class="text-[11px] text-blue-600 hover:text-blue-800 underline font-semibold ml-1">Ganti Bukti</button>
                                        <?php else: ?>
                                            <span class="text-xs font-bold text-red-600 bg-red-100 px-2.5 py-0.5 rounded-full">Belum Bayar</span>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Trigger Bayar / Upload jika Unpaid dan belum upload -->
                                    <?php if($b['payment_status'] !== 'Paid' && empty($b['payment_proof'])): ?>
                                        <?php if($b['payment_method'] === 'QRIS'): ?>
                                            <button type="button" onclick='openPaymentModal(<?= json_encode($b) ?>)' class="bg-brand-500 hover:bg-brand-600 text-white font-bold text-xs px-3.5 py-1.5 rounded-full shadow-sm shadow-brand-500/20 transition-all flex items-center space-x-1.5">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M7 7h.01"/><path d="M17 7h.01"/><path d="M7 17h.01"/><path d="M17 17h.01"/></svg>
                                                <span>Bayar via QRIS</span>
                                            </button>
                                        <?php elseif($b['payment_method'] === 'Transfer Bank'): ?>
                                            <button type="button" onclick='openPaymentModal(<?= json_encode($b) ?>)' class="bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs px-3.5 py-1.5 rounded-full shadow-sm transition-all flex items-center space-x-1.5">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
                                                <span>Upload Struk Transfer</span>
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>

                                <div class="flex flex-wrap justify-between items-center gap-3 pt-3 border-t border-slate-100">
                                    <div class="text-xs text-slate-500">
                                        <span>Total:</span> <span class="font-bold text-slate-900 text-sm">Rp <?= number_format($b['price'], 0, ',', '.') ?></span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <button type="button" onclick="openTrackingModal(<?= $b['id'] ?>)" class="inline-flex items-center text-xs font-bold bg-blue-50 text-blue-700 hover:bg-blue-100 border border-blue-200 px-3 py-1.5 rounded-full transition-colors">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-1.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                            Lacak & Foto Bukti
                                        </button>
                                        <a href="invoice.php?order_id=<?= $b['id'] ?>" target="_blank" class="inline-flex items-center text-xs font-bold bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 px-3 py-1.5 rounded-full transition-colors">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                            Invoice
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Column: Booking Form -->
            <div class="lg:col-span-1">
                <div class="bg-white rounded-[2rem] shadow-lg shadow-slate-200/40 border border-slate-100 p-8 mb-8 relative overflow-hidden">
                    <div class="absolute top-0 left-0 w-full h-2 bg-brand-500"></div>
                    <h2 class="font-display text-xl font-bold text-slate-800 mb-6">Buat Pesanan Baru</h2>
                    <form action="api_bookings.php" method="POST" id="bookingForm" class="space-y-5">
                        <input type="hidden" name="action" value="create">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">Pilih Gear</label>
                            <select name="gear_id" id="gearSelect" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                                <option value="">-- Pilih --</option>
                                <?php foreach($gears as $g): ?>
                                    <option value="<?= $g['id'] ?>" data-goretex="<?= $g['is_gore_tex'] ?>"><?= htmlspecialchars($g['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-2">Tanggal Pickup</label>
                                <input type="date" name="pickup_date" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-2">Jumlah (Qty)</label>
                                <input type="number" name="quantity" id="quantityInput" min="1" value="1" required onchange="calculatePrice()" class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">Jam Pickup</label>
                            <select name="pickup_time" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                                <option value="08.00-10.00">08.00 - 10.00</option>
                                <option value="10.00-12.00">10.00 - 12.00</option>
                                <option value="13.00-15.00">13.00 - 15.00</option>
                                <option value="15.00-17.00">15.00 - 17.00</option>
                                <option value="18.00-20.00">18.00 - 20.00</option>
                            </select>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-3">Kondisi Gear <span class="text-xs font-normal text-slate-500 ml-1">(Pilih yang sesuai)</span></label>
                            <div class="grid grid-cols-2 gap-3" id="conditionCheckboxes">
                                <?php 
                                foreach($treatments as $t) {
                                    if ($t['type'] == 'Condition') {
                                        $val = strtolower(explode(' ', trim($t['name']))[0]); // e.g., 'Deodorizing' -> 'deodorizing'
                                        if (strpos(strtolower($t['name']), 'mud') !== false) $val = 'lumpur';
                                        if (strpos(strtolower($t['name']), 'fungal') !== false) $val = 'jamur';
                                        if (strpos(strtolower($t['name']), 'deodorizing') !== false) $val = 'bau';
                                        if (strpos(strtolower($t['name']), 'quick') !== false) $val = 'basah';

                                        echo '<label class="flex items-center p-3 border border-slate-200 rounded-xl cursor-pointer hover:bg-slate-50 transition-colors">
                                            <input type="checkbox" name="conditions[]" value="'.$val.'" data-price="'.$t['price'].'" data-name="'.$t['name'].'" class="mr-2.5 w-4 h-4 text-brand-600 focus:ring-brand-500 border-slate-300 rounded condition-cb" onchange="calculatePrice()">
                                            <span class="text-sm font-medium text-slate-700">'.ucfirst($val).'</span>
                                        </label>';
                                    }
                                }
                                ?>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-2">Alamat Pickup & Pengiriman</label>
                            <textarea name="pickup_address" required rows="2" placeholder="Alamat lengkap penjemputan" class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all mb-2"></textarea>
                            <textarea name="delivery_address" required rows="2" placeholder="Alamat lengkap pengiriman kembali" class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all"></textarea>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-2">Metode Pembayaran</label>
                                <select name="payment_method" class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all font-medium text-slate-700">
                                    <option value="QRIS">QRIS (GoPay, OVO, Dana, BCA, dll)</option>
                                    <option value="Transfer Bank">Transfer Bank (BCA / Mandiri)</option>
                                    <option value="Tunai (COD)">Tunai / Bayar di Tempat (COD)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-2">Promo Code <span class="text-xs font-normal text-slate-500">(Opsional)</span></label>
                                <input type="text" name="promo_code" id="promoCodeInput" placeholder="Contoh: OUTDOOR10" oninput="calculatePrice()" class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all uppercase">
                            </div>
                        </div>

                        <div class="bg-gradient-to-br from-brand-50 to-brand-100/50 p-4 rounded-xl border border-brand-100 mt-4">
                            <p class="text-xs font-bold text-brand-700 uppercase tracking-wider mb-2">Rincian Pembayaran</p>
                            <p id="recommendationText" class="text-sm text-brand-900 font-medium mb-3">Pilih gear dan kondisi untuk melihat rekomendasi.</p>
                            <div class="flex justify-between items-end border-t border-brand-200/60 pt-3">
                                <span class="text-sm text-slate-600">Estimasi Total <span id="promoLabel" class="text-xs font-bold text-green-600 ml-2 hidden">(Diskon 10%)</span></span>
                                <span class="text-lg font-bold text-brand-700">Rp <span id="priceDisplay">0</span></span>
                            </div>
                            <input type="hidden" name="price" id="priceInput" value="0">
                        </div>

                        <button type="submit" class="w-full bg-slate-900 text-white py-4 rounded-full hover:bg-slate-800 transition-all transform hover:-translate-y-0.5 font-bold text-sm shadow-lg shadow-slate-900/20 mt-4">Konfirmasi Pesanan</button>
                    </form>
                </div>

                <!-- Marketplace Dummy -->
                <div class="bg-white rounded-lg shadow-sm p-6 border border-slate-200 mb-8">
                   <h3 class="font-bold text-slate-800 mb-4 border-b pb-2">Marketplace (Sewa & Beli)</h3>
                   <ul class="space-y-3 text-sm">
                     <li class="flex justify-between items-center bg-slate-50 p-2 rounded border border-slate-100">
                       <span>Sewa Carrier 60L (Weekend)</span>
                       <span class="font-bold text-green-700">Rp 50rb</span>
                     </li>
                     <li class="flex justify-between items-center bg-slate-50 p-2 rounded border border-slate-100">
                       <span>Beli Nikwax Tech Wash</span>
                       <span class="font-bold text-green-700">Rp 120rb</span>
                     </li>
                     <li class="flex justify-between items-center bg-slate-50 p-2 rounded border border-slate-100">
                       <span>Bundle: Cuci + Re-coating</span>
                       <span class="font-bold text-green-700">Rp 100rb</span>
                     </li>
                   </ul>
                </div>

                <!-- Community Reviews Dummy -->
                <div class="bg-white rounded-lg shadow-sm p-6 border border-slate-200">
                   <h3 class="font-bold text-slate-800 mb-4 border-b pb-2">Community Reviews</h3>
                   <div class="space-y-4 text-sm">
                     <div class="bg-slate-50 p-3 rounded border border-slate-100">
                       <div class="flex items-center text-amber-500 mb-1">
                         <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                         <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                         <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                         <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                         <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                       </div>
                       <p class="text-slate-700">"Carrier saya yang bau lumpur Semeru jadi wangi banget! Re-coating Gore-Tex nya juga juara."</p>
                       <p class="text-xs text-slate-500 mt-2 font-medium">- Budi, Pendaki Aktif</p>
                     </div>
                   </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal Dialog: Tambah Gear & Pilihan Aksi -->
    <div id="gearModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm hidden flex items-center justify-center z-50 p-4 transition-all duration-300">
        <div id="gearModalDialog" class="bg-white rounded-[2rem] p-6 sm:p-8 max-w-4xl w-full shadow-2xl transition-all duration-300 max-h-[90vh] overflow-y-auto relative border border-slate-100">
            
            <!-- VIEW 1: PILIHAN AKSI (3 KOTAK SEJAJAR) -->
            <div id="modalView_choices">
                <div class="flex items-start justify-between pb-4 border-b border-slate-100">
                    <div>
                        <h2 class="font-display text-2xl font-bold text-slate-800">Pilih Aksi</h2>
                        <p class="text-sm text-slate-500 mt-1">Pilih cara yang sesuai dengan kebutuhan gear-mu.</p>
                    </div>
                    <button type="button" onclick="closeGearModal()" class="w-10 h-10 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition-colors" title="Tutup Modal">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                    </button>
                </div>

                <!-- 3 Kotak Fitur Sejajar (Desktop: 3 kolom sejajar, Mobile: 1 kolom tersusun vertikal) -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-5 py-6">
                    <!-- Kotak 1: Tambah Banyak Gear (Kiri) -->
                    <div class="bg-white rounded-3xl p-6 border-2 border-slate-100 hover:border-brand-500/40 hover:shadow-xl hover:shadow-brand-500/10 transition-all duration-300 flex flex-col justify-between group">
                        <div>
                            <div class="w-14 h-14 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center mb-5 group-hover:scale-105 group-hover:bg-brand-500 group-hover:text-white transition-all duration-300 shadow-sm border border-brand-100">
                                <!-- Ikon Tumpukan / Banyak Perlengkapan (Layers) -->
                                <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/>
                                    <path d="m22 12.5-8.58 3.91a2 2 0 0 1-1.66 0L2 12.5"/>
                                    <path d="m22 17.5-8.58 3.91a2 2 0 0 1-1.66 0L2 17.5"/>
                                </svg>
                            </div>
                            <h3 class="font-display text-lg font-bold text-slate-800 mb-2">Tambah Banyak Gear</h3>
                            <p class="text-xs text-slate-500 leading-relaxed mb-6">Daftarkan beberapa perlengkapan outdoor sekaligus dalam satu proses.</p>
                        </div>
                        <button type="button" onclick="switchGearView('batch')" class="w-full bg-brand-500 hover:bg-brand-600 text-white font-bold py-3 px-4 rounded-full text-sm transition-all shadow-md shadow-brand-500/20 flex items-center justify-center space-x-2">
                            <span>Tambah Banyak Gear</span>
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    </div>

                    <!-- Kotak 2: Tambah Satu Gear (Tengah) -->
                    <div class="bg-white rounded-3xl p-6 border-2 border-slate-100 hover:border-orange-500/40 hover:shadow-xl hover:shadow-orange-500/10 transition-all duration-300 flex flex-col justify-between group">
                        <div>
                            <div class="w-14 h-14 rounded-2xl bg-orange-50 text-orange-600 flex items-center justify-center mb-5 group-hover:scale-105 group-hover:bg-orange-500 group-hover:text-white transition-all duration-300 shadow-sm border border-orange-100">
                                <!-- Ikon Satu Barang / Backpack / Package -->
                                <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="m7.5 4.27 9 5.15"/>
                                    <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/>
                                    <path d="m3.3 7 8.7 5 8.7-5"/>
                                    <path d="M12 22V12"/>
                                </svg>
                            </div>
                            <h3 class="font-display text-lg font-bold text-slate-800 mb-2">Tambah Satu Gear</h3>
                            <p class="text-xs text-slate-500 leading-relaxed mb-6">Daftarkan satu perlengkapan baru ke dalam koleksi gear-mu.</p>
                        </div>
                        <button type="button" onclick="switchGearView('single')" class="w-full bg-brand-500 hover:bg-brand-600 text-white font-bold py-3 px-4 rounded-full text-sm transition-all shadow-md shadow-brand-500/20 flex items-center justify-center space-x-2">
                            <span>Tambah Satu Gear</span>
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    </div>

                    <!-- Kotak 3: Pesan Laundry (Kanan) -->
                    <div class="bg-white rounded-3xl p-6 border-2 border-slate-100 hover:border-blue-500/40 hover:shadow-xl hover:shadow-blue-500/10 transition-all duration-300 flex flex-col justify-between group">
                        <div>
                            <div class="w-14 h-14 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mb-5 group-hover:scale-105 group-hover:bg-blue-600 group-hover:text-white transition-all duration-300 shadow-sm border border-blue-100">
                                <!-- Ikon Pemesanan Layanan / Pakaian Outdoor -->
                                <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/>
                                    <path d="M3 6h18"/>
                                    <path d="M16 10a4 4 0 0 1-8 0"/>
                                </svg>
                            </div>
                            <h3 class="font-display text-lg font-bold text-slate-800 mb-2">Pesan Laundry</h3>
                            <p class="text-xs text-slate-500 leading-relaxed mb-6">Pilih gear yang sudah terdaftar untuk membuat pesanan laundry.</p>
                        </div>
                        <button type="button" onclick="switchGearView('order')" class="w-full bg-slate-900 hover:bg-slate-800 text-white font-bold py-3 px-4 rounded-full text-sm transition-all shadow-md shadow-slate-900/20 flex items-center justify-center space-x-2">
                            <span>Pesan Laundry</span>
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 flex justify-end">
                    <button type="button" onclick="closeGearModal()" class="px-5 py-2.5 bg-slate-100 text-slate-600 rounded-full text-sm font-bold hover:bg-slate-200 transition-colors">Tutup</button>
                </div>
            </div>

            <!-- VIEW 2: FORM TAMBAH BANYAK GEAR -->
            <div id="modalView_batch" class="hidden">
                <div class="flex items-center justify-between pb-4 mb-4 border-b border-slate-100">
                    <div class="flex items-center space-x-3">
                        <button type="button" onclick="switchGearView('choices')" class="w-10 h-10 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center transition-colors" title="Kembali ke Pilihan">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                        </button>
                        <div>
                            <h2 class="font-display text-xl font-bold text-slate-800">Tambah Banyak Gear</h2>
                            <p class="text-xs text-slate-500">Daftarkan beberapa perlengkapan outdoor sekaligus dalam satu proses.</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeGearModal()" class="w-10 h-10 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition-colors" title="Tutup">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                    </button>
                </div>

                <div id="batchAlert" class="hidden mb-4 p-3.5 rounded-2xl text-xs font-semibold"></div>

                <form id="batchGearForm" onsubmit="event.preventDefault(); submitBatchGears();" class="space-y-4">
                    <div id="batchItemsContainer" class="space-y-4 max-h-[50vh] overflow-y-auto pr-1">
                        <!-- Dynamic items are rendered here -->
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center gap-3">
                        <button type="button" onclick="addBatchItem()" class="w-full sm:w-auto bg-brand-50 hover:bg-brand-100 text-brand-600 border border-brand-200 px-5 py-2.5 rounded-full text-sm font-bold transition-all flex items-center justify-center space-x-2">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                            <span>+ Tambah Item</span>
                        </button>
                        <div class="flex items-center space-x-2.5 w-full sm:w-auto justify-end">
                            <button type="button" onclick="switchGearView('choices')" class="px-5 py-2.5 bg-slate-100 text-slate-700 rounded-full text-sm font-bold hover:bg-slate-200 transition-colors">Kembali</button>
                            <button type="submit" id="btnSaveBatchGears" class="px-6 py-2.5 bg-brand-500 hover:bg-brand-600 text-white rounded-full text-sm font-bold shadow-md shadow-brand-500/20 transition-all flex items-center justify-center space-x-2">
                                <svg id="spinnerSaveBatch" class="hidden animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                <span id="btnSaveBatchText">Simpan Semua Gear</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- VIEW 3: FORM TAMBAH SATU GEAR -->
            <div id="modalView_single" class="hidden">
                <div class="flex items-center justify-between pb-4 mb-4 border-b border-slate-100">
                    <div class="flex items-center space-x-3">
                        <button type="button" onclick="switchGearView('choices')" class="w-10 h-10 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center transition-colors" title="Kembali ke Pilihan">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                        </button>
                        <div>
                            <h2 class="font-display text-xl font-bold text-slate-800">Tambah Satu Gear</h2>
                            <p class="text-xs text-slate-500">Daftarkan satu perlengkapan baru ke dalam koleksi gear-mu.</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeGearModal()" class="w-10 h-10 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition-colors" title="Tutup">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                    </button>
                </div>

                <form action="api_gears.php" method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="create">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Nama Gear (Misal: Consina 60L) <span class="text-red-500">*</span></label>
                        <input type="text" name="name" required placeholder="Nama perlengkapan outdoor" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm focus:ring-2 focus:ring-brand-500 outline-none transition-all">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Tipe Gear <span class="text-red-500">*</span></label>
                        <select name="type" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm focus:ring-2 focus:ring-brand-500 outline-none transition-all">
                            <option value="Carrier">Carrier</option>
                            <option value="Tenda">Tenda</option>
                            <option value="Sleeping Bag">Sleeping Bag</option>
                            <option value="Jaket">Jaket</option>
                            <option value="Sepatu">Sepatu</option>
                        </select>
                    </div>
                    <div>
                        <label class="flex items-center text-sm font-semibold text-slate-700 cursor-pointer p-3 bg-slate-50 rounded-2xl border border-slate-200 hover:bg-slate-100/50 transition-colors">
                            <input type="checkbox" name="is_gore_tex" value="1" class="w-4 h-4 text-brand-600 rounded border-slate-300 focus:ring-brand-500 mr-2.5">
                            Material Gore-Tex?
                        </label>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Catatan Tambahan <span class="text-xs font-normal text-slate-400">(Opsional)</span></label>
                        <textarea name="notes" rows="2" placeholder="Catatan kondisi, warna, dll" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm focus:ring-2 focus:ring-brand-500 outline-none transition-all"></textarea>
                    </div>
                    <div class="flex justify-end space-x-2.5 pt-4 border-t border-slate-100 mt-6">
                        <button type="button" onclick="switchGearView('choices')" class="px-5 py-2.5 bg-slate-100 text-slate-700 rounded-full text-sm font-bold hover:bg-slate-200 transition-colors">Kembali</button>
                        <button type="button" onclick="closeGearModal()" class="px-5 py-2.5 bg-slate-200 text-slate-700 rounded-full text-sm font-bold hover:bg-slate-300 transition-colors">Batal</button>
                        <button type="submit" class="px-6 py-2.5 bg-brand-500 text-white rounded-full text-sm font-bold hover:bg-brand-600 shadow-md shadow-brand-500/20 transition-all">Simpan Gear</button>
                    </div>
                </form>
            </div>

            <!-- VIEW 4: PESAN LAUNDRY -->
            <div id="modalView_order" class="hidden">
                <div class="flex items-center justify-between pb-4 mb-4 border-b border-slate-100">
                    <div class="flex items-center space-x-3">
                        <button type="button" onclick="switchGearView('choices')" class="w-10 h-10 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center transition-colors" title="Kembali ke Pilihan">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                        </button>
                        <div>
                            <h2 class="font-display text-xl font-bold text-slate-800">Pesan Laundry</h2>
                            <p class="text-xs text-slate-500">Pilih gear yang sudah terdaftar untuk membuat pesanan laundry.</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeGearModal()" class="w-10 h-10 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 hover:text-slate-800 flex items-center justify-center transition-colors" title="Tutup">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                    </button>
                </div>

                <?php if (count($gears) == 0): ?>
                    <!-- State: Tidak ada gear terdaftar -->
                    <div class="py-8 text-center space-y-4">
                        <div class="w-16 h-16 rounded-3xl bg-amber-50 text-amber-600 mx-auto flex items-center justify-center border border-amber-200 shadow-sm">
                            <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        </div>
                        <div>
                            <h4 class="font-bold text-base text-slate-800">Belum Ada Gear Terdaftar</h4>
                            <p class="text-xs text-slate-500 max-w-md mx-auto mt-1 leading-relaxed">Untuk memesan layanan laundry, Anda perlu memilih gear yang sudah terdaftar di koleksi. Daftarkan gear outdoor Anda terlebih dahulu.</p>
                        </div>
                        <div class="flex flex-col sm:flex-row justify-center gap-3 pt-3">
                            <button type="button" onclick="switchGearView('single')" class="bg-brand-500 hover:bg-brand-600 text-white font-bold px-5 py-2.5 rounded-full text-xs shadow-md shadow-brand-500/20 transition-all">+ Tambah Satu Gear</button>
                            <button type="button" onclick="switchGearView('batch')" class="bg-brand-50 hover:bg-brand-100 text-brand-700 border border-brand-200 font-bold px-5 py-2.5 rounded-full text-xs transition-all">+ Tambah Banyak Gear</button>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- State: Ada gear terdaftar -->
                    <div>
                        <p class="text-xs text-slate-600 mb-3 font-semibold">Pilih gear yang ingin dicuci untuk langsung mengisi formulir pesanan:</p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-h-64 overflow-y-auto pr-1 mb-4">
                            <?php foreach($gears as $g): ?>
                            <div class="border border-slate-200 bg-slate-50/60 hover:bg-brand-50/30 hover:border-brand-300 p-4 rounded-2xl flex items-center justify-between transition-all group">
                                <div class="pr-3">
                                    <h4 class="text-sm font-bold text-slate-800 group-hover:text-brand-600 transition-colors"><?= htmlspecialchars($g['name']) ?></h4>
                                    <div class="flex items-center space-x-2 mt-1">
                                        <span class="text-[10px] font-bold text-brand-600 uppercase bg-brand-50 px-2 py-0.5 rounded-full border border-brand-100"><?= htmlspecialchars($g['type']) ?></span>
                                        <?php if ($g['is_gore_tex']): ?>
                                            <span class="text-[10px] font-bold text-slate-700 uppercase bg-slate-200 px-2 py-0.5 rounded-full">Gore-Tex</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($g['notes'])): ?>
                                        <p class="text-[11px] text-slate-400 mt-1 line-clamp-1"><?= htmlspecialchars($g['notes']) ?></p>
                                    <?php endif; ?>
                                </div>
                                <button type="button" onclick="selectGearAndProceed(<?= $g['id'] ?>)" class="bg-slate-900 hover:bg-brand-600 text-white text-xs font-bold px-4 py-2 rounded-full transition-all shadow-sm shrink-0 flex items-center space-x-1">
                                    <span>Pilih</span>
                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                                </button>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="pt-4 border-t border-slate-100 flex justify-between items-center">
                            <button type="button" onclick="switchGearView('choices')" class="px-5 py-2.5 bg-slate-100 text-slate-700 rounded-full text-sm font-bold hover:bg-slate-200 transition-colors">Kembali</button>
                            <button type="button" onclick="proceedToBookingForm()" class="px-5 py-2.5 bg-slate-900 text-white rounded-full text-sm font-bold hover:bg-slate-800 transition-colors">Langsung ke Formulir Booking</button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <!-- Edukasi Modal -->
    <div id="edukasiModal" class="fixed inset-0 bg-black/50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg p-6 max-w-md w-full shadow-xl">
            <h2 class="text-lg font-bold text-slate-800 mb-4 flex items-center">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-2 text-green-700"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg> 
                Tips Perawatan Gore-Tex
            </h2>
            <div class="text-sm text-slate-600 space-y-3">
                <p><strong>1. Jangan gunakan deterjen biasa.</strong> Deterjen biasa dapat merusak lapisan DWR (Durable Water Repellent) pada jaket Anda.</p>
                <p><strong>2. Hindari pelembut pakaian.</strong> Pelembut dapat menyumbat pori-pori membran Gore-Tex sehingga mengurangi sirkulasi udara.</p>
                <p><strong>3. Keringkan dengan suhu rendah.</strong> Panas sedang membantu mengaktifkan kembali lapisan DWR setelah dicuci.</p>
            </div>
            <div class="mt-6 flex justify-end">
                <button onclick="document.getElementById('edukasiModal').classList.add('hidden')" class="bg-slate-800 text-white px-4 py-2 rounded text-sm hover:bg-slate-900">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- Gear History Modal -->
    <div id="historyModal" class="fixed inset-0 bg-black/50 hidden flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg p-6 max-w-2xl w-full shadow-xl max-h-[80vh] flex flex-col">
            <h2 class="text-lg font-bold text-slate-800 mb-4 flex items-center border-b pb-2">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-2 text-blue-600"><path d="M12 2v20"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg> 
                Riwayat Perawatan Gear
            </h2>
            <div id="historyContent" class="overflow-y-auto flex-1 text-sm text-slate-700 space-y-4 pr-2">
                <!-- Dynamically populated via JS -->
            </div>
            <div class="mt-4 pt-4 border-t flex justify-end">
                <button onclick="document.getElementById('historyModal').classList.add('hidden')" class="bg-slate-800 text-white px-4 py-2 rounded text-sm hover:bg-slate-900 font-bold">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL EDIT GEAR -->
    <div id="editGearModal" class="hidden fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-[2rem] p-6 sm:p-8 max-w-lg w-full shadow-2xl border border-slate-100 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center pb-4 mb-4 border-b border-slate-100">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>
                    </div>
                    <div>
                        <h2 class="font-display font-bold text-xl text-slate-800">Edit Perlengkapan Gear</h2>
                        <p class="text-xs text-slate-500">Perbarui informasi gear outdoor Anda</p>
                    </div>
                </div>
                <button type="button" onclick="closeEditGearModal()" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center text-sm font-bold">✕</button>
            </div>

            <form action="api_gears.php" method="POST" class="space-y-4">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="gear_id" id="editGearId">

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Nama Gear</label>
                    <input type="text" name="name" id="editGearName" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Tipe Perlengkapan</label>
                    <select name="type" id="editGearType" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                        <option value="Carrier">Carrier / Tas Gunung</option>
                        <option value="Tenda">Tenda Camping</option>
                        <option value="Sleeping Bag">Sleeping Bag</option>
                        <option value="Jaket Waterproof">Jaket Waterproof / Windproof</option>
                        <option value="Sepatu Gunung">Sepatu Gunung</option>
                        <option value="Flysheet">Flysheet / Tarp</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>

                <div class="p-4 bg-slate-50 rounded-2xl border border-slate-100">
                    <label class="flex items-center space-x-3 cursor-pointer">
                        <input type="checkbox" name="is_gore_tex" id="editGearGoreTex" value="1" class="w-5 h-5 text-brand-600 focus:ring-brand-500 border-slate-300 rounded">
                        <div>
                            <span class="text-sm font-bold text-slate-800">Berbahan Gore-Tex / Waterproof Membrane</span>
                            <p class="text-xs text-slate-500">Centang jika gear membutuhkan treatment re-coating waterproofing khusus.</p>
                        </div>
                    </label>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Catatan Tambahan (Opsional)</label>
                    <textarea name="notes" id="editGearNotes" rows="2" placeholder="Kondisi atau instruksi khusus..." class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all"></textarea>
                </div>

                <div class="flex justify-end space-x-3 pt-3 border-t border-slate-100">
                    <button type="button" onclick="closeEditGearModal()" class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-full text-sm font-bold transition-colors">Batal</button>
                    <button type="submit" class="px-6 py-2.5 bg-brand-500 hover:bg-brand-600 text-white rounded-full text-sm font-bold shadow-md shadow-brand-500/20 transition-all">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL PEMBAYARAN (QRIS & TRANSFER BANK DENGAN UPLOAD BUKTI) -->
    <div id="paymentModal" class="hidden fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-[2rem] p-6 sm:p-8 max-w-lg w-full shadow-2xl border border-slate-100 max-h-[92vh] overflow-y-auto">
            <div class="flex justify-between items-center pb-4 mb-4 border-b border-slate-100">
                <div>
                    <h2 class="font-display font-bold text-xl text-slate-800" id="paymentModalTitle">Pembayaran Pesanan</h2>
                    <p class="text-xs text-slate-500 mt-0.5" id="paymentModalSubTitle">Order #ODR-0000</p>
                </div>
                <button type="button" onclick="closePaymentModal()" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center text-sm font-bold">✕</button>
            </div>

            <!-- TAMPILAN KARTU QRIS (Opsi 1: QRIS Manual / Statis) -->
            <div id="qrisCard" class="hidden mb-6">
                <div class="bg-gradient-to-b from-white to-slate-50 rounded-2xl border-2 border-red-500/30 overflow-hidden shadow-lg p-5 text-center relative">
                    <!-- National QRIS Header Banner -->
                    <div class="bg-red-600 text-white py-1.5 px-4 rounded-xl mb-4 flex items-center justify-between shadow-sm">
                        <span class="font-display font-extrabold text-sm tracking-wider">QRIS</span>
                        <span class="text-[10px] uppercase font-bold tracking-widest text-red-100">STANDAR PEMBAYARAN NASIONAL</span>
                    </div>

                    <p class="font-bold text-slate-800 text-sm tracking-wide">OUTDOOR LAUNDRY INDONESIA</p>
                    <p class="text-[10px] text-slate-400 font-mono mt-0.5">NMID: ID1020260987654</p>

                    <!-- QR Code Graphic -->
                    <div class="my-4 inline-block bg-white p-3 rounded-2xl border-2 border-slate-900 shadow-sm relative">
                        <svg class="w-48 h-48 mx-auto" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <rect width="100" height="100" fill="white"/>
                            <!-- Top-Left Finder -->
                            <rect x="6" y="6" width="24" height="24" rx="3" fill="#0f172a"/>
                            <rect x="11" y="11" width="14" height="14" rx="2" fill="white"/>
                            <rect x="15" y="15" width="6" height="6" rx="1" fill="#0f172a"/>
                            <!-- Top-Right Finder -->
                            <rect x="70" y="6" width="24" height="24" rx="3" fill="#0f172a"/>
                            <rect x="75" y="11" width="14" height="14" rx="2" fill="white"/>
                            <rect x="79" y="15" width="6" height="6" rx="1" fill="#0f172a"/>
                            <!-- Bottom-Left Finder -->
                            <rect x="6" y="70" width="24" height="24" rx="3" fill="#0f172a"/>
                            <rect x="11" y="75" width="14" height="14" rx="2" fill="white"/>
                            <rect x="15" y="79" width="6" height="6" rx="1" fill="#0f172a"/>
                            <!-- Data Dots -->
                            <rect x="36" y="10" width="4" height="4" fill="#0f172a"/>
                            <rect x="44" y="10" width="4" height="4" fill="#0f172a"/>
                            <rect x="52" y="10" width="4" height="4" fill="#0f172a"/>
                            <rect x="60" y="10" width="4" height="4" fill="#0f172a"/>
                            <rect x="36" y="18" width="8" height="4" fill="#0f172a"/>
                            <rect x="52" y="18" width="4" height="8" fill="#0f172a"/>
                            <rect x="10" y="36" width="4" height="8" fill="#0f172a"/>
                            <rect x="18" y="44" width="8" height="4" fill="#0f172a"/>
                            <rect x="36" y="36" width="6" height="6" fill="#0f172a"/>
                            <rect x="46" y="36" width="8" height="4" fill="#0f172a"/>
                            <rect x="58" y="36" width="6" height="6" fill="#0f172a"/>
                            <rect x="70" y="36" width="4" height="8" fill="#0f172a"/>
                            <rect x="82" y="36" width="8" height="4" fill="#0f172a"/>
                            <rect x="36" y="48" width="4" height="8" fill="#0f172a"/>
                            <rect x="44" y="52" width="12" height="4" fill="#0f172a"/>
                            <rect x="60" y="48" width="6" height="6" fill="#0f172a"/>
                            <rect x="70" y="48" width="8" height="4" fill="#0f172a"/>
                            <rect x="82" y="52" width="8" height="4" fill="#0f172a"/>
                            <rect x="10" y="58" width="8" height="4" fill="#0f172a"/>
                            <rect x="22" y="58" width="4" height="8" fill="#0f172a"/>
                            <rect x="36" y="64" width="8" height="4" fill="#0f172a"/>
                            <rect x="48" y="60" width="6" height="8" fill="#0f172a"/>
                            <rect x="60" y="64" width="4" height="8" fill="#0f172a"/>
                            <rect x="72" y="64" width="8" height="4" fill="#0f172a"/>
                            <rect x="84" y="64" width="6" height="6" fill="#0f172a"/>
                            <rect x="36" y="76" width="4" height="8" fill="#0f172a"/>
                            <rect x="44" y="80" width="8" height="4" fill="#0f172a"/>
                            <rect x="56" y="76" width="8" height="8" fill="#0f172a"/>
                            <rect x="68" y="80" width="4" height="8" fill="#0f172a"/>
                            <rect x="76" y="76" width="8" height="4" fill="#0f172a"/>
                            <rect x="88" y="80" width="4" height="8" fill="#0f172a"/>
                            <rect x="40" y="88" width="8" height="4" fill="#0f172a"/>
                            <rect x="52" y="88" width="4" height="4" fill="#0f172a"/>
                            <rect x="64" y="88" width="8" height="4" fill="#0f172a"/>
                            <rect x="80" y="88" width="8" height="4" fill="#0f172a"/>
                            <!-- Center Logo -->
                            <rect x="42" y="42" width="16" height="16" rx="3" fill="#ea580c"/>
                            <text x="50" y="53" font-size="6" font-family="sans-serif" font-weight="bold" fill="white" text-anchor="middle">QRIS</text>
                        </svg>
                    </div>

                    <div class="bg-brand-50 p-3 rounded-xl border border-brand-100 mb-3 text-center">
                        <span class="text-xs text-brand-700 font-medium">Nominal tagihan:</span>
                        <p class="font-display font-extrabold text-xl text-brand-600 mt-0.5" id="qrisAmountDisplay">Rp 0</p>
                    </div>

                    <div class="flex items-center justify-center space-x-2 text-[10px] text-slate-500 font-semibold uppercase tracking-wider">
                        <span>BCA</span> • <span>Mandiri</span> • <span>GoPay</span> • <span>OVO</span> • <span>DANA</span> • <span>ShopeePay</span>
                    </div>
                </div>
            </div>

            <!-- TAMPILAN REKENING TRANSFER BANK -->
            <div id="bankTransferCard" class="hidden mb-6 space-y-3">
                <div class="bg-slate-50 p-4 rounded-2xl border border-slate-200">
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-2">Pilihan Rekening Pembayaran:</p>
                    
                    <div class="space-y-2.5">
                        <div class="bg-white p-3 rounded-xl border border-slate-200 flex justify-between items-center">
                            <div>
                                <span class="text-xs font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded">Bank BCA</span>
                                <p class="font-mono font-bold text-slate-800 text-sm mt-1">8820-1928-3344</p>
                                <p class="text-[11px] text-slate-400">a.n. PT Outdoor Laundry Indonesia</p>
                            </div>
                            <button type="button" onclick="navigator.clipboard.writeText('882019283344'); alert('Nomor rekening BCA disalin!')" class="text-xs font-bold text-brand-600 hover:text-brand-700 bg-brand-50 px-2.5 py-1.5 rounded-lg border border-brand-100">Salin</button>
                        </div>

                        <div class="bg-white p-3 rounded-xl border border-slate-200 flex justify-between items-center">
                            <div>
                                <span class="text-xs font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded">Bank Mandiri</span>
                                <p class="font-mono font-bold text-slate-800 text-sm mt-1">132-00-9876543-2</p>
                                <p class="text-[11px] text-slate-400">a.n. PT Outdoor Laundry Indonesia</p>
                            </div>
                            <button type="button" onclick="navigator.clipboard.writeText('1320098765432'); alert('Nomor rekening Mandiri disalin!')" class="text-xs font-bold text-brand-600 hover:text-brand-700 bg-brand-50 px-2.5 py-1.5 rounded-lg border border-brand-100">Salin</button>
                        </div>
                    </div>
                </div>

                <div class="bg-brand-50 p-3 rounded-xl border border-brand-100 text-center">
                    <span class="text-xs text-brand-700 font-medium">Nominal yang harus ditransfer:</span>
                    <p class="font-display font-extrabold text-xl text-brand-600 mt-0.5" id="bankAmountDisplay">Rp 0</p>
                </div>
            </div>

            <!-- FORM UPLOAD BUKTI STRUK PEMBAYARAN -->
            <form action="api_payment.php" method="POST" enctype="multipart/form-data" class="space-y-4">
                <input type="hidden" name="action" value="upload_proof">
                <input type="hidden" name="booking_id" id="paymentBookingId">

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Unggah Foto / Screenshot Bukti Pembayaran</label>
                    <div class="border-2 border-dashed border-slate-200 hover:border-brand-500 rounded-2xl p-4 text-center bg-slate-50 transition-colors cursor-pointer relative">
                        <input type="file" name="payment_proof" accept="image/*" required id="paymentProofInput" onchange="previewPaymentFile(this)" class="absolute inset-0 opacity-0 cursor-pointer w-full h-full">
                        <div id="uploadPrompt" class="space-y-1">
                            <svg class="mx-auto h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <p class="text-xs font-bold text-slate-700">Pilih foto struk / screenshot transaksi</p>
                            <p class="text-[11px] text-slate-400">Format: JPG, PNG, atau WEBP (Maks 5MB)</p>
                        </div>
                        <p id="fileNamePreview" class="text-xs font-bold text-brand-600 hidden truncate"></p>
                    </div>
                </div>

                <div class="pt-2">
                    <button type="submit" class="w-full bg-slate-900 hover:bg-slate-800 text-white font-bold py-3.5 rounded-full text-sm shadow-md transition-all flex items-center justify-center space-x-2">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
                        <span>Kirim Bukti Pembayaran</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL TRACKING REAL-TIME & FOTO BUKTI KURIR -->
    <div id="trackingModal" class="hidden fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-[2rem] p-6 sm:p-8 max-w-lg w-full shadow-2xl border border-slate-100 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center pb-4 mb-4 border-b border-slate-100">
                <div>
                    <h2 class="font-display font-bold text-xl text-slate-800">Riwayat Pelacakan & Bukti</h2>
                    <p class="text-xs font-semibold text-brand-600 mt-0.5" id="trackingModalOrderCode">Order #ODR-0000</p>
                </div>
                <button type="button" onclick="closeTrackingModal()" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center text-sm font-bold">✕</button>
            </div>

            <!-- Courier Contact Info (if assigned) -->
            <div id="trackingCourierBox" class="hidden mb-4 p-3.5 bg-blue-50 border border-blue-100 rounded-2xl flex items-center justify-between text-xs">
                <div>
                    <span class="text-blue-500 font-semibold">Kurir Bertugas:</span>
                    <p id="trackingCourierName" class="font-bold text-slate-800 text-sm"></p>
                </div>
                <a id="trackingCourierWaLink" href="#" target="_blank" class="inline-flex items-center text-xs font-bold bg-emerald-500 hover:bg-emerald-600 text-white px-3 py-1.5 rounded-full shadow-sm transition-colors">
                    <span>Chat WA Kurir</span>
                </a>
            </div>

            <!-- Stepper Timeline Logs -->
            <div id="trackingTimeline" class="space-y-6 relative border-l-2 border-brand-200 ml-4 pl-6 my-6 text-sm">
                <!-- Dynamically populated via JS -->
            </div>

            <div class="pt-4 border-t border-slate-100">
                <button type="button" onclick="closeTrackingModal()" class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-2.5 rounded-full text-sm transition-colors">Tutup</button>
            </div>
        </div>
    </div>

    <!-- 4. MODAL PROTEKSI & DAMAGE CLAIM (LAPOR KONDISI) -->
    <div id="claimModal" class="hidden fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-[2rem] p-6 sm:p-8 max-w-2xl w-full shadow-2xl border border-slate-100 max-h-[92vh] overflow-y-auto">
            <!-- Modal Header -->
            <div class="flex justify-between items-start pb-4 border-b border-slate-100 mb-5">
                <div class="flex items-center space-x-3">
                    <div class="w-12 h-12 rounded-2xl bg-brand-50 text-brand-600 flex items-center justify-center font-bold shadow-sm border border-brand-100">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                    </div>
                    <div>
                        <h2 class="font-display font-bold text-xl text-slate-800">Proteksi & Garansi: Damage Claim</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Mekanisme resmi penanganan keluhan dan klaim kerusakan gear outdoor.</p>
                    </div>
                </div>
                <button type="button" onclick="closeClaimModal()" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center text-sm font-bold">✕</button>
            </div>

            <!-- Tab Buttons -->
            <div class="flex border-b border-slate-200 mb-6 space-x-4">
                <button type="button" id="tabBtn_claimNew" onclick="switchClaimTab('new')" class="pb-3 text-sm font-bold border-b-2 border-brand-500 text-brand-600 transition-all flex items-center space-x-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                    <span>Ajukan Klaim Baru</span>
                </button>
                <button type="button" id="tabBtn_claimList" onclick="switchClaimTab('list')" class="pb-3 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 transition-all flex items-center space-x-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" x2="8" y1="13" y2="13"/><line x1="16" x2="8" y1="17" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                    <span>Status & Riwayat Klaim</span>
                    <?php if (count($claims) > 0): ?>
                        <span class="bg-brand-50 text-brand-600 border border-brand-200 text-xs px-2 py-0.5 rounded-full font-bold"><?= count($claims) ?></span>
                    <?php endif; ?>
                </button>
            </div>

            <!-- TAB 1: FORM PENGAJUAN KLAIM BARU -->
            <div id="tabContent_claimNew" class="space-y-6">
                <!-- Kebijakan Klaim Resmi Laundry Outdoor -->
                <div class="bg-gradient-to-br from-brand-50 to-orange-50/60 p-4 rounded-2xl border border-brand-200/80 text-xs text-slate-700 space-y-2">
                    <div class="flex items-center space-x-2 text-brand-700 font-bold uppercase tracking-wider">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
                        <span>Kebijakan Garansi & Batasan Klaim Resmi:</span>
                    </div>
                    <ul class="list-disc list-inside space-y-1 text-slate-600 pl-1 leading-relaxed">
                        <li><strong>Batas Waktu Pengajuan:</strong> Maksimal <strong>2x24 jam</strong> setelah gear diterima kembali dari kurir / status selesai.</li>
                        <li><strong>Cakupan Garansi:</strong> Kerusakan fisik baru akibat proses mesin cuci, robekan baru, luntur kimiawi tak terduga, jahitan lepas selama penanganan, atau aksesori/buckle hilang.</li>
                        <li><strong>Pengecualian:</strong> Keausan normal (<em>wear and tear</em> lama), delaminasi bahan yang sudah rapuh sebelum dicuci, noda jamur akut yang sudah merusak serat kain sebelum masuk laundry (sudah terdokumentasi).</li>
                        <li><strong>Bentuk Kompensasi:</strong> Garansi perbaikan/jahit gratis oleh teknisi gear, cuci ulang gratis, atau voucher kompensasi penggantian sesuai evaluasi tim teknis.</li>
                    </ul>
                </div>

                <!-- Formulir Klaim -->
                <form action="api_claims.php" method="POST" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="action" value="create_claim">

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Pilih Pesanan & Gear Terkait</label>
                        <?php if (count($bookings) === 0): ?>
                            <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-500 italic">
                                Belum ada pesanan aktif atau selesai untuk diajukan klaim.
                            </div>
                        <?php else: ?>
                            <select name="booking_id" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-xs font-semibold focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all text-slate-700">
                                <option value="">-- Pilih Pesanan Terkait --</option>
                                <?php foreach($bookings as $b): ?>
                                    <option value="<?= $b['id'] ?>">#ODR-<?= str_pad($b['id'], 4, '0', STR_PAD_LEFT) ?> • <?= htmlspecialchars($b['gear_name']) ?> (Status: <?= htmlspecialchars($b['status']) ?> - <?= date('d M Y', strtotime($b['created_at'])) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Kategori Kerusakan</label>
                        <select name="claim_category" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-xs font-semibold focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all text-slate-700">
                            <option value="">-- Pilih Kategori Kerusakan --</option>
                            <option value="Robekan / Kain Terkoyak">Robekan / Kain Terkoyak</option>
                            <option value="Lapisan Waterproofing Mengelupas">Lapisan Waterproofing Mengelupas / Rusak</option>
                            <option value="Jahitan atau Webbing Lepas">Jahitan atau Tali Webbing Lepas</option>
                            <option value="Resleting Macet atau Patah">Resleting Macet atau Patah</option>
                            <option value="Noda / Perubahan Warna Tak Wajar">Noda Residu / Perubahan Warna Tak Wajar</option>
                            <option value="Aksesoris / Bagian Gear Hilang">Aksesoris / Buckle / Tali Hilang</option>
                            <option value="Bau Masih Tertinggal">Bau Lumpur/Apek Masih Tertinggal (Belum Bersih)</option>
                            <option value="Lainnya">Lainnya</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Deskripsi Detail Kerusakan & Kronologi</label>
                        <textarea name="description" rows="3" required placeholder="Jelaskan secara detail bagian gear mana yang rusak, kondisi saat diterima, dan kronologi penemuan kerusakan..." class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-xs focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all"></textarea>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Unggah Foto Bukti Kerusakan</label>
                        <div class="border-2 border-dashed border-slate-200 hover:border-brand-500 rounded-2xl p-4 text-center bg-slate-50 transition-colors cursor-pointer relative">
                            <input type="file" name="photo_proof" accept="image/*" required id="claimPhotoInput" onchange="previewClaimPhoto(this)" class="absolute inset-0 opacity-0 cursor-pointer w-full h-full">
                            <div id="claimUploadPrompt" class="space-y-1">
                                <svg class="mx-auto h-8 w-8 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                <p class="text-xs font-bold text-slate-700">Pilih foto bukti kerusakan gear (Close-up & Tampak Luas)</p>
                                <p class="text-[11px] text-slate-400">Format: JPG, PNG, atau WEBP (Maksimal 5MB)</p>
                            </div>
                            <p id="claimFileNamePreview" class="text-xs font-bold text-brand-600 hidden truncate"></p>
                        </div>
                    </div>

                    <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 text-xs text-slate-600">
                        <label class="flex items-start space-x-2.5 cursor-pointer">
                            <input type="checkbox" required class="w-4 h-4 text-brand-600 focus:ring-brand-500 border-slate-300 rounded mt-0.5">
                            <span>Saya menyatakan bahwa kerusakan ini terjadi setelah penanganan laundry dan data yang diberikan adalah benar untuk diperiksa oleh tim investigasi OutdoorLaundry.</span>
                        </label>
                    </div>

                    <button type="submit" class="w-full bg-brand-500 hover:bg-brand-600 text-white font-bold py-3.5 rounded-full text-sm shadow-md shadow-brand-500/20 transition-all flex items-center justify-center space-x-2">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
                        <span>Kirim Pengajuan Klaim</span>
                    </button>
                </form>
            </div>

            <!-- TAB 2: DAFTAR & STATUS KLAIM SAYA -->
            <div id="tabContent_claimList" class="hidden space-y-4">
                <?php if (count($claims) === 0): ?>
                    <div class="py-12 text-center space-y-3">
                        <div class="w-16 h-16 rounded-3xl bg-slate-100 text-slate-400 mx-auto flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        </div>
                        <h4 class="font-bold text-base text-slate-800">Belum Ada Pengajuan Klaim</h4>
                        <p class="text-xs text-slate-500 max-w-sm mx-auto">Jika ada kendala atau kerusakan pada gear setelah proses pencucian, Anda dapat mengajukannya di tab Ajukan Klaim Baru.</p>
                        <button type="button" onclick="switchClaimTab('new')" class="inline-flex items-center text-xs font-bold text-brand-600 hover:text-brand-700 bg-brand-50 px-4 py-2 rounded-full border border-brand-200 transition-colors">+ Ajukan Klaim Sekarang</button>
                    </div>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach($claims as $c): ?>
                        <div class="border border-slate-200 rounded-2xl p-5 bg-slate-50/40 hover:bg-white hover:shadow-sm transition-all duration-300">
                            <div class="flex flex-wrap justify-between items-start gap-2 mb-3">
                                <div>
                                    <div class="flex items-center space-x-2">
                                        <span class="text-xs font-extrabold text-slate-800 bg-slate-200 px-2 py-0.5 rounded-md font-mono">#CLM-<?= str_pad($c['id'], 4, '0', STR_PAD_LEFT) ?></span>
                                        <span class="text-xs font-bold text-brand-600">Order #ODR-<?= str_pad($c['booking_id'], 4, '0', STR_PAD_LEFT) ?></span>
                                        <span class="text-slate-300">•</span>
                                        <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($c['gear_name']) ?></span>
                                    </div>
                                    <p class="text-[11px] text-slate-400 mt-1">Diajukan: <?= date('d M Y H:i', strtotime($c['created_at'])) ?> • Kategori: <strong class="text-slate-600"><?= htmlspecialchars($c['claim_category']) ?></strong></p>
                                </div>

                                <!-- Status Badge -->
                                <?php if($c['status'] === 'Approved'): ?>
                                    <span class="px-3 py-1 text-xs font-bold rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200 flex items-center">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1.5"></span>
                                        ✓ Klaim Disetujui
                                    </span>
                                <?php elseif($c['status'] === 'Rejected'): ?>
                                    <span class="px-3 py-1 text-xs font-bold rounded-full bg-red-100 text-red-800 border border-red-200 flex items-center">
                                        <span class="w-1.5 h-1.5 rounded-full bg-red-500 mr-1.5"></span>
                                        ✕ Klaim Ditolak
                                    </span>
                                <?php elseif($c['status'] === 'Under Review'): ?>
                                    <span class="px-3 py-1 text-xs font-bold rounded-full bg-blue-100 text-blue-800 border border-blue-200 flex items-center">
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500 mr-1.5 animate-pulse"></span>
                                        🔍 Sedang Diinvestigasi
                                    </span>
                                <?php else: ?>
                                    <span class="px-3 py-1 text-xs font-bold rounded-full bg-amber-100 text-amber-800 border border-amber-200 flex items-center">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 mr-1.5 animate-pulse"></span>
                                        ⏳ Menunggu Review Admin
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Deskripsi Kerusakan -->
                            <div class="bg-white p-3 rounded-xl border border-slate-100 text-xs text-slate-700 mb-3">
                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Deskripsi Kerusakan:</p>
                                <p class="leading-relaxed"><?= nl2br(htmlspecialchars($c['description'])) ?></p>
                            </div>

                            <!-- Foto Bukti -->
                            <?php if (!empty($c['photo_proof'])): ?>
                                <div class="mb-3">
                                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Foto Bukti Kerusakan:</p>
                                    <img src="<?= htmlspecialchars($c['photo_proof']) ?>" alt="Bukti Kerusakan" class="h-28 w-auto rounded-xl object-cover border border-slate-200 cursor-pointer shadow-sm hover:opacity-90" onclick="window.open('<?= htmlspecialchars($c['photo_proof']) ?>', '_blank')">
                                </div>
                            <?php endif; ?>

                            <!-- Tanggapan Admin / Investigasi -->
                            <?php if (!empty($c['admin_notes']) || !empty($c['resolution'])): ?>
                                <div class="bg-slate-100/80 p-3.5 rounded-xl border border-slate-200 text-xs space-y-1.5 mb-2">
                                    <p class="font-bold text-slate-800 flex items-center text-[11px] uppercase tracking-wider">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="mr-1 text-brand-600"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 14 14"/></svg>
                                        Tanggapan Resmi Tim Investigasi:
                                    </p>
                                    <?php if (!empty($c['resolution'])): ?>
                                        <p class="text-emerald-700 font-semibold bg-emerald-50 p-2 rounded-lg border border-emerald-200">
                                            Solusi / Kompensasi: <?= htmlspecialchars($c['resolution']) ?>
                                        </p>
                                    <?php endif; ?>
                                    <?php if (!empty($c['admin_notes'])): ?>
                                        <p class="text-slate-600 italic">
                                            Catatan: <?= htmlspecialchars($c['admin_notes']) ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <!-- WhatsApp Konsultasi Klaim -->
                            <div class="flex justify-end pt-2 border-t border-slate-200/60">
                                <?php 
                                $waClaimMsg = urlencode("Halo CS OutdoorLaundry, saya ingin menanyakan progres klaim kerusakan gear saya (#CLM-" . str_pad($c['id'], 4, '0', STR_PAD_LEFT) . ") untuk Order #ODR-" . str_pad($c['booking_id'], 4, '0', STR_PAD_LEFT) . " (" . $c['gear_name'] . ").");
                                ?>
                                <a href="https://wa.me/6281234567890?text=<?= $waClaimMsg ?>" target="_blank" class="inline-flex items-center text-xs font-bold text-emerald-600 hover:text-emerald-700 bg-emerald-50 px-3 py-1.5 rounded-full transition-colors border border-emerald-100">
                                    <span>Konsultasi Klaim via WA</span>
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="pt-4 border-t border-slate-100 mt-6">
                <button type="button" onclick="closeClaimModal()" class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-2.5 rounded-full text-sm transition-colors">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Smart Recommendation Logic -->
    <script>
        const dbTreatments = <?= json_encode($treatments) ?>;
        const bookingsData = <?= json_encode($bookings) ?>;
        const trackingLogsData = <?= json_encode($allTrackingLogs) ?>;
        
        // Setup initial prices
        let basePrice = 50000;
        let goretexPrice = 25000;
        
        dbTreatments.forEach(t => {
            if(t.type === 'Base') basePrice = parseInt(t.price);
            if(t.type === 'Material' && t.name.toLowerCase().includes('gore-tex')) goretexPrice = parseInt(t.price);
        });

        function calculatePrice() {
            let finalPrice = basePrice;
            let recommendations = [];
            
            const gearSelect = document.getElementById('gearSelect');
            if (gearSelect.selectedIndex === 0) {
                document.getElementById('priceDisplay').innerText = "0";
                document.getElementById('priceInput').value = 0;
                document.getElementById('recommendationText').innerText = "Pilih gear dan kondisi untuk melihat rekomendasi.";
                return;
            }

            const selectedOption = gearSelect.options[gearSelect.selectedIndex];
            const isGoreTex = selectedOption ? selectedOption.dataset.goretex === "1" : false;
            
            let qty = parseInt(document.getElementById('quantityInput').value) || 1;

            const checkboxes = document.querySelectorAll('.condition-cb:checked');
            
            checkboxes.forEach(cb => {
                finalPrice += parseInt(cb.dataset.price);
                recommendations.push(cb.dataset.name);
            });

            if (isGoreTex) {
                finalPrice += goretexPrice;
                recommendations.push('Gore-Tex Re-coating');
            }

            if (recommendations.length === 0) {
                let baseName = dbTreatments.find(t => t.type === 'Base')?.name || 'Standard Wash';
                recommendations.push(baseName);
            }

            finalPrice = finalPrice * qty;

            const promoCode = document.getElementById('promoCodeInput').value.toUpperCase();
            const promoLabel = document.getElementById('promoLabel');
            if (promoCode === 'OUTDOOR10') {
                finalPrice = finalPrice - (finalPrice * 0.10);
                promoLabel.classList.remove('hidden');
            } else {
                promoLabel.classList.add('hidden');
            }

            document.getElementById('priceDisplay').innerText = finalPrice.toLocaleString('id-ID');
            document.getElementById('priceInput').value = finalPrice;
            document.getElementById('recommendationText').innerText = recommendations.join(' + ') + (qty > 1 ? ` (x${qty})` : '');
        }

        document.getElementById('gearSelect').addEventListener('change', calculatePrice);
        calculatePrice(); // initial call

        // Gear History Function
        function openHistoryModal(gearId) {
            const content = document.getElementById('historyContent');
            const history = bookingsData.filter(b => b.gear_id == gearId);
            
            if (history.length === 0) {
                content.innerHTML = '<p class="text-center italic text-slate-500 py-4">Belum ada riwayat pencucian untuk gear ini.</p>';
            } else {
                let html = '';
                history.forEach(b => {
                    html += `
                    <div class="bg-slate-50 border border-slate-200 p-4 rounded-lg">
                        <div class="flex justify-between items-center mb-2">
                            <span class="font-bold text-slate-800">Order #ODR-${String(b.id).padStart(4, '0')}</span>
                            <span class="text-xs font-bold px-2 py-1 rounded bg-slate-200 text-slate-700">${b.status}</span>
                        </div>
                        <p class="text-xs text-slate-500 mb-1">Dibuat: ${b.created_at}</p>
                        <p class="text-sm">Kondisi: <span class="font-semibold">${b.conditions}</span></p>
                        <p class="text-sm font-bold text-brand-600 mt-2">Biaya: Rp ${parseInt(b.price).toLocaleString('id-ID')}</p>
                    </div>`;
                });
                content.innerHTML = html;
            }
            document.getElementById('historyModal').classList.remove('hidden');
        }

        // ==========================================
        // FITUR TAMBAH GEAR & MODAL PILIHAN AKSI
        // ==========================================

        function openGearModal(view = 'choices') {
            const modal = document.getElementById('gearModal');
            if (!modal) return;
            switchGearView(view);
            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');

            // Inisialisasi minimal 2 baris item saat pertama kali membuka Tambah Banyak Gear
            const container = document.getElementById('batchItemsContainer');
            if (container && container.children.length === 0) {
                addBatchItem();
                addBatchItem();
            }
        }

        function closeGearModal() {
            const modal = document.getElementById('gearModal');
            if (!modal) return;
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        function switchGearView(viewName) {
            const views = ['choices', 'batch', 'single', 'order'];
            views.forEach(v => {
                const el = document.getElementById('modalView_' + v);
                if (el) el.classList.add('hidden');
            });

            const target = document.getElementById('modalView_' + viewName);
            if (target) {
                target.classList.remove('hidden');
            }

            // Sesuaikan ukuran dialog berdasarkan tampilan aktif
            const modalDialog = document.getElementById('gearModalDialog');
            if (modalDialog) {
                if (viewName === 'choices') {
                    modalDialog.className = "bg-white rounded-[2rem] p-6 sm:p-8 max-w-4xl w-full shadow-2xl transition-all duration-300 max-h-[90vh] overflow-y-auto relative border border-slate-100";
                } else if (viewName === 'batch') {
                    modalDialog.className = "bg-white rounded-[2rem] p-6 sm:p-8 max-w-3xl w-full shadow-2xl transition-all duration-300 max-h-[90vh] overflow-y-auto relative border border-slate-100";
                    // Pastikan ada item di formulir batch jika sebelumnya kosong
                    const container = document.getElementById('batchItemsContainer');
                    if (container && container.children.length === 0) {
                        addBatchItem();
                        addBatchItem();
                    }
                } else if (viewName === 'order') {
                    modalDialog.className = "bg-white rounded-[2rem] p-6 sm:p-8 max-w-2xl w-full shadow-2xl transition-all duration-300 max-h-[90vh] overflow-y-auto relative border border-slate-100";
                } else {
                    modalDialog.className = "bg-white rounded-[2rem] p-6 sm:p-8 max-w-md w-full shadow-2xl transition-all duration-300 max-h-[90vh] overflow-y-auto relative border border-slate-100";
                }
            }
        }

        // Penanganan klik backdrop dan tombol ESC
        const gearModalElem = document.getElementById('gearModal');
        if (gearModalElem) {
            gearModalElem.addEventListener('click', function(e) {
                if (e.target === this) {
                    closeGearModal();
                }
            });
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const gearModal = document.getElementById('gearModal');
                if (gearModal && !gearModal.classList.contains('hidden')) {
                    closeGearModal();
                }
                const historyModal = document.getElementById('historyModal');
                if (historyModal && !historyModal.classList.contains('hidden')) {
                    historyModal.classList.add('hidden');
                }
                const edukasiModal = document.getElementById('edukasiModal');
                if (edukasiModal && !edukasiModal.classList.contains('hidden')) {
                    edukasiModal.classList.add('hidden');
                }
            }
        });

        // ------------------------------------------
        // Manajemen Item Dinamis: Tambah Banyak Gear
        // ------------------------------------------

        function addBatchItem() {
            const container = document.getElementById('batchItemsContainer');
            if (!container) return;

            const itemIndex = container.children.length;
            const itemNum = itemIndex + 1;

            const card = document.createElement('div');
            card.className = "batch-item-card border border-slate-200 bg-slate-50/60 hover:bg-slate-50/90 rounded-2xl p-4 sm:p-5 transition-all relative";
            card.innerHTML = `
                <div class="flex justify-between items-center mb-3">
                    <span class="batch-item-badge text-xs font-bold text-brand-700 bg-brand-50 px-3 py-1 rounded-full border border-brand-100">Item #${itemNum}</span>
                    <button type="button" onclick="removeBatchItem(this)" class="batch-remove-btn text-xs font-bold text-red-500 hover:text-red-700 flex items-center transition-colors">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-1"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
                        Hapus Item
                    </button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 mb-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Gear <span class="text-red-500">*</span></label>
                        <input type="text" name="name" required placeholder="Misal: Consina 60L, Tenda Naturehike" class="batch-name w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                        <p class="batch-item-error text-[11px] text-red-500 font-medium mt-1 hidden"></p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Tipe Gear <span class="text-red-500">*</span></label>
                        <select name="type" required class="batch-type w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                            <option value="Carrier">Carrier</option>
                            <option value="Tenda">Tenda</option>
                            <option value="Sleeping Bag">Sleeping Bag</option>
                            <option value="Jaket">Jaket</option>
                            <option value="Sepatu">Sepatu</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5 items-center">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Tambahan <span class="text-xs font-normal text-slate-400">(Opsional)</span></label>
                        <input type="text" name="notes" placeholder="Warna, kelengkapan, atau kondisi fisik" class="batch-notes w-full px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-xs focus:ring-2 focus:ring-brand-500 focus:border-brand-500 outline-none transition-all">
                    </div>
                    <div class="flex items-center pt-1 sm:pt-4">
                        <label class="flex items-center text-xs font-semibold text-slate-700 cursor-pointer">
                            <input type="checkbox" name="is_gore_tex" value="1" class="batch-goretex w-4 h-4 text-brand-600 rounded border-slate-300 focus:ring-brand-500 mr-2">
                            Material Gore-Tex?
                        </label>
                    </div>
                </div>
            `;
            container.appendChild(card);
            updateBatchItemNumbers();
        }

        function removeBatchItem(btn) {
            const container = document.getElementById('batchItemsContainer');
            if (!container) return;

            if (container.children.length <= 1) {
                alert('Minimal harus ada 1 item perlengkapan pada formulir.');
                return;
            }

            const card = btn.closest('.batch-item-card');
            if (card) {
                card.remove();
                updateBatchItemNumbers();
            }
        }

        function updateBatchItemNumbers() {
            const container = document.getElementById('batchItemsContainer');
            if (!container) return;

            const cards = container.querySelectorAll('.batch-item-card');
            cards.forEach((card, idx) => {
                const badge = card.querySelector('.batch-item-badge');
                if (badge) badge.innerText = `Item #${idx + 1}`;
            });
        }

        // ------------------------------------------
        // Pengiriman Data Batch ke Backend PHP
        // ------------------------------------------

        async function submitBatchGears() {
            const container = document.getElementById('batchItemsContainer');
            const alertBox = document.getElementById('batchAlert');
            if (!container || !alertBox) return;

            alertBox.classList.add('hidden');
            alertBox.innerText = '';

            // Bersihkan error validasi sebelumnya
            container.querySelectorAll('.batch-item-error').forEach(el => {
                el.innerText = '';
                el.classList.add('hidden');
            });
            container.querySelectorAll('.batch-name').forEach(el => {
                el.classList.remove('border-red-400', 'bg-red-50/40');
            });

            const cards = container.querySelectorAll('.batch-item-card');
            if (cards.length === 0) {
                alertBox.className = "mb-4 p-3.5 bg-red-50 border border-red-200 text-red-700 text-xs rounded-xl font-medium";
                alertBox.innerText = "Silakan tambahkan minimal 1 item gear.";
                alertBox.classList.remove('hidden');
                return;
            }

            let items = [];
            let hasError = false;

            cards.forEach((card, idx) => {
                const itemNum = idx + 1;
                const nameInput = card.querySelector('.batch-name');
                const typeSelect = card.querySelector('.batch-type');
                const goretexCheckbox = card.querySelector('.batch-goretex');
                const notesInput = card.querySelector('.batch-notes');
                const errorEl = card.querySelector('.batch-item-error');

                const name = nameInput.value.trim();
                const type = typeSelect.value.trim();
                const isGoreTex = goretexCheckbox.checked ? 1 : 0;
                const notes = notesInput.value.trim();

                if (!name) {
                    hasError = true;
                    nameInput.classList.add('border-red-400', 'bg-red-50/40');
                    if (errorEl) {
                        errorEl.innerText = `Nama gear untuk Item #${itemNum} wajib diisi.`;
                        errorEl.classList.remove('hidden');
                    }
                }

                items.push({
                    name: name,
                    type: type,
                    is_gore_tex: isGoreTex,
                    notes: notes
                });
            });

            if (hasError) {
                alertBox.className = "mb-4 p-3.5 bg-red-50 border border-red-200 text-red-700 text-xs rounded-2xl font-semibold";
                alertBox.innerText = "Mohon lengkapi nama gear pada item yang ditandai merah sebelum menyimpan.";
                alertBox.classList.remove('hidden');
                return;
            }

            // Nonaktifkan tombol untuk mencegah double submission
            const btnSave = document.getElementById('btnSaveBatchGears');
            const spinner = document.getElementById('spinnerSaveBatch');
            const btnText = document.getElementById('btnSaveBatchText');

            btnSave.disabled = true;
            btnSave.classList.add('opacity-75', 'cursor-not-allowed');
            spinner.classList.remove('hidden');
            btnText.innerText = "Menyimpan ke Database...";

            try {
                const response = await fetch('api_gears.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        action: 'create_batch',
                        gears: items
                    })
                });

                const result = await response.json();

                if (response.ok && result.success) {
                    alertBox.className = "mb-4 p-3.5 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs rounded-2xl font-bold flex items-center";
                    alertBox.innerHTML = `
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="mr-2 text-emerald-600"><polyline points="20 6 9 17 4 12"/></svg>
                        <span>${result.message}</span>
                    `;
                    alertBox.classList.remove('hidden');

                    setTimeout(() => {
                        window.location.href = 'dashboard_customer.php?success=batch_added';
                    }, 800);
                } else {
                    alertBox.className = "mb-4 p-3.5 bg-red-50 border border-red-200 text-red-700 text-xs rounded-2xl font-semibold";
                    alertBox.innerText = result.message || 'Gagal menyimpan data gear.';
                    alertBox.classList.remove('hidden');

                    btnSave.disabled = false;
                    btnSave.classList.remove('opacity-75', 'cursor-not-allowed');
                    spinner.classList.add('hidden');
                    btnText.innerText = "Simpan Semua Gear";
                }
            } catch (err) {
                console.error(err);
                alertBox.className = "mb-4 p-3.5 bg-red-50 border border-red-200 text-red-700 text-xs rounded-2xl font-semibold";
                alertBox.innerText = "Terjadi gangguan koneksi ke server saat menyimpan gear.";
                alertBox.classList.remove('hidden');

                btnSave.disabled = false;
                btnSave.classList.remove('opacity-75', 'cursor-not-allowed');
                spinner.classList.add('hidden');
                btnText.innerText = "Simpan Semua Gear";
            }
        }

        // ------------------------------------------
        // Integrasi Pesan Laundry dari Modal
        // ------------------------------------------

        function selectGearAndProceed(gearId) {
            closeGearModal();
            const gearSelect = document.getElementById('gearSelect');
            if (gearSelect) {
                gearSelect.value = gearId;
                calculatePrice();

                const bookingForm = document.getElementById('bookingForm');
                if (bookingForm) {
                    bookingForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    bookingForm.parentElement.classList.add('ring-4', 'ring-brand-500', 'transition-all', 'duration-500');
                    setTimeout(() => {
                        bookingForm.parentElement.classList.remove('ring-4', 'ring-brand-500');
                    }, 2200);
                }
            }
        }

        function proceedToBookingForm() {
            closeGearModal();
            const bookingForm = document.getElementById('bookingForm');
            if (bookingForm) {
                bookingForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
                const gearSelect = document.getElementById('gearSelect');
                if (gearSelect) gearSelect.focus();
            }
        }

        // ==========================================
        // FITUR CRUD GEAR: EDIT & HAPUS
        // ==========================================

        function openEditGearModal(gear) {
            if (!gear) return;
            document.getElementById('editGearId').value = gear.id;
            document.getElementById('editGearName').value = gear.name;
            document.getElementById('editGearType').value = gear.type;
            document.getElementById('editGearGoreTex').checked = (gear.is_gore_tex == 1 || gear.is_gore_tex === true);
            document.getElementById('editGearNotes').value = gear.notes || '';
            document.getElementById('editGearModal').classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closeEditGearModal() {
            document.getElementById('editGearModal').classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        function confirmDeleteGear(gearId, gearName) {
            if (confirm(`Apakah Anda yakin ingin menghapus "${gearName}" dari koleksi gear Anda?`)) {
                // Submit via hidden form to api_gears.php
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = 'api_gears.php';

                const actionInput = document.createElement('input');
                actionInput.type = 'hidden';
                actionInput.name = 'action';
                actionInput.value = 'delete';
                form.appendChild(actionInput);

                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = 'gear_id';
                idInput.value = gearId;
                form.appendChild(idInput);

                document.body.appendChild(form);
                form.submit();
            }
        }

        // ==========================================
        // FITUR PEMBAYARAN (QRIS & TRANSFER BANK)
        // ==========================================

        function openPaymentModal(booking) {
            if (!booking) return;
            document.getElementById('paymentBookingId').value = booking.id;
            const formattedPrice = "Rp " + parseInt(booking.price).toLocaleString('id-ID');
            const code = "#ODR-" + String(booking.id).padStart(4, '0');

            document.getElementById('paymentModalSubTitle').innerText = `${code} • ${booking.gear_name}`;

            const qrisCard = document.getElementById('qrisCard');
            const bankCard = document.getElementById('bankTransferCard');

            if (booking.payment_method === 'QRIS') {
                document.getElementById('paymentModalTitle').innerText = 'Pembayaran via QRIS';
                document.getElementById('qrisAmountDisplay').innerText = formattedPrice;
                qrisCard.classList.remove('hidden');
                bankCard.classList.add('hidden');
            } else {
                document.getElementById('paymentModalTitle').innerText = 'Pembayaran Transfer Bank';
                document.getElementById('bankAmountDisplay').innerText = formattedPrice;
                qrisCard.classList.add('hidden');
                bankCard.classList.remove('hidden');
            }

            // Reset upload file preview
            document.getElementById('paymentProofInput').value = '';
            document.getElementById('uploadPrompt').classList.remove('hidden');
            document.getElementById('fileNamePreview').classList.add('hidden');
            document.getElementById('fileNamePreview').innerText = '';

            document.getElementById('paymentModal').classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closePaymentModal() {
            document.getElementById('paymentModal').classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        function previewPaymentFile(input) {
            if (input.files && input.files[0]) {
                const fileName = input.files[0].name;
                const preview = document.getElementById('fileNamePreview');
                const prompt = document.getElementById('uploadPrompt');

                preview.innerText = '✓ Terpilih: ' + fileName;
                preview.classList.remove('hidden');
                prompt.classList.add('hidden');
            }
        }

        // ==========================================
        // FITUR TRACKING REAL-TIME & FOTO BUKTI KURIR
        // ==========================================

        function openTrackingModal(bookingId) {
            const order = bookingsData.find(b => b.id == bookingId);
            const orderCode = "#ODR-" + String(bookingId).padStart(4, '0');
            document.getElementById('trackingModalOrderCode').innerText = orderCode + (order ? ` • ${order.gear_name}` : '');

            // Courier Box
            const courierBox = document.getElementById('trackingCourierBox');
            if (order && order.kurir_name) {
                document.getElementById('trackingCourierName').innerText = order.kurir_name;
                const waLink = document.getElementById('trackingCourierWaLink');
                if (order.kurir_phone) {
                    let cleanPhone = String(order.kurir_phone).replace(/[^0-9]/g, '');
                    if (cleanPhone.startsWith('0')) cleanPhone = '62' + cleanPhone.substring(1);
                    const waText = encodeURIComponent(`Halo Mas/Mbak Kurir (${order.kurir_name}), saya customer OutdoorLaundry untuk Order ${orderCode}.`);
                    waLink.href = `https://wa.me/${cleanPhone}?text=${waText}`;
                    waLink.classList.remove('hidden');
                } else {
                    waLink.classList.add('hidden');
                }
                courierBox.classList.remove('hidden');
            } else {
                courierBox.classList.add('hidden');
            }

            // Filter tracking logs for this booking
            const logs = trackingLogsData.filter(l => l.booking_id == bookingId);
            const container = document.getElementById('trackingTimeline');

            if (logs.length === 0) {
                container.innerHTML = '<p class="text-slate-400 italic text-xs py-4">Belum ada riwayat pelacakan untuk pesanan ini.</p>';
            } else {
                let html = '';
                logs.forEach((item, index) => {
                    const isLatest = (index === logs.length - 1);
                    const circleBg = isLatest ? 'bg-brand-500 text-white ring-4 ring-brand-100' : 'bg-slate-200 text-slate-600';
                    const titleColor = isLatest ? 'text-brand-600 font-bold' : 'text-slate-800 font-semibold';

                    let photoHtml = '';
                    if (item.photo_proof) {
                        photoHtml = `
                        <div class="mt-2.5 p-2 bg-slate-50 border border-slate-200 rounded-xl inline-block">
                            <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1 flex items-center">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-1"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                                Foto Bukti
                            </p>
                            <img src="${item.photo_proof}" alt="Bukti Foto" class="max-h-48 rounded-lg object-cover cursor-pointer hover:opacity-90 shadow-sm border border-slate-100" onclick="window.open('${item.photo_proof}', '_blank')">
                        </div>`;
                    }

                    html += `
                    <div class="relative group">
                        <!-- Dot on timeline -->
                        <div class="absolute -left-[31px] top-0.5 w-6 h-6 rounded-full ${circleBg} flex items-center justify-center text-[10px] font-bold">
                            ${index + 1}
                        </div>
                        <div class="flex items-baseline justify-between">
                            <h4 class="${titleColor} text-sm">${item.status}</h4>
                            <span class="text-[11px] text-slate-400 font-mono">${item.created_at}</span>
                        </div>
                        <p class="text-xs text-slate-600 mt-0.5 leading-relaxed">${item.description || '-'}</p>
                        ${photoHtml}
                    </div>`;
                });
                container.innerHTML = html;
            }

            document.getElementById('trackingModal').classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closeTrackingModal() {
            document.getElementById('trackingModal').classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        // ==========================================
        // FITUR PROTEKSI & DAMAGE CLAIM
        // ==========================================

        function openClaimModal(defaultTab = 'new') {
            switchClaimTab(defaultTab);
            document.getElementById('claimModal').classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closeClaimModal() {
            document.getElementById('claimModal').classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        function switchClaimTab(tab) {
            const btnNew = document.getElementById('tabBtn_claimNew');
            const btnList = document.getElementById('tabBtn_claimList');
            const contentNew = document.getElementById('tabContent_claimNew');
            const contentList = document.getElementById('tabContent_claimList');

            if (tab === 'list') {
                btnList.classList.add('border-brand-500', 'text-brand-600');
                btnList.classList.remove('border-transparent', 'text-slate-500');
                btnNew.classList.remove('border-brand-500', 'text-brand-600');
                btnNew.classList.add('border-transparent', 'text-slate-500');

                contentList.classList.remove('hidden');
                contentNew.classList.add('hidden');
            } else {
                btnNew.classList.add('border-brand-500', 'text-brand-600');
                btnNew.classList.remove('border-transparent', 'text-slate-500');
                btnList.classList.remove('border-brand-500', 'text-brand-600');
                btnList.classList.add('border-transparent', 'text-slate-500');

                contentNew.classList.remove('hidden');
                contentList.classList.add('hidden');
            }
        }

        function previewClaimPhoto(input) {
            if (input.files && input.files[0]) {
                const fileName = input.files[0].name;
                const preview = document.getElementById('claimFileNamePreview');
                const prompt = document.getElementById('claimUploadPrompt');

                preview.innerText = '✓ Foto terpilih: ' + fileName;
                preview.classList.remove('hidden');
                prompt.classList.add('hidden');
            }
        }

        // Auto-open modal bayar / klaim jika ada parameter redirect
        document.addEventListener('DOMContentLoaded', () => {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('success') === 'order_created' && urlParams.get('order_id')) {
                const newOrderId = urlParams.get('order_id');
                const createdOrder = bookingsData.find(b => b.id == newOrderId);
                if (createdOrder && createdOrder.payment_status !== 'Paid' && (createdOrder.payment_method === 'QRIS' || createdOrder.payment_method === 'Transfer Bank')) {
                    setTimeout(() => {
                        openPaymentModal(createdOrder);
                    }, 400);
                }
            } else if (urlParams.get('success') === 'claim_submitted') {
                setTimeout(() => {
                    openClaimModal('list');
                }, 400);
            }
        });
    </script>
</body>
</html>
