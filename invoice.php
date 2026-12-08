<?php
session_start();
require 'config.php';

// Authentication check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$order_id = intval($_GET['order_id'] ?? 0);
if ($order_id <= 0) {
    die("ID Pesanan tidak valid.");
}

// Fetch order details with gear, customer, and kurir
$stmt = $pdo->prepare("
    SELECT b.*, 
           g.name as gear_name, g.type as gear_type, g.is_gore_tex, g.notes as gear_notes,
           u.name as customer_name, u.phone as customer_phone, u.email as customer_email,
           k.name as kurir_name, k.phone as kurir_phone
    FROM bookings b
    JOIN gears g ON b.gear_id = g.id
    JOIN users u ON b.user_id = u.id
    LEFT JOIN users k ON b.kurir_id = k.id
    WHERE b.id = ?
");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    die("Pesanan tidak ditemukan.");
}

// Authorization check: Must be admin, assigned courier, or the order owner
$currentUserRole = $_SESSION['role'];
$currentUserId = $_SESSION['user_id'];
$isOwner = ($order['user_id'] == $currentUserId);
$isAdmin = ($currentUserRole === 'admin');
$isAssignedKurir = ($currentUserRole === 'kurir' && $order['kurir_id'] == $currentUserId);

if (!$isOwner && !$isAdmin && !$isAssignedKurir) {
    die("Anda tidak memiliki izin untuk melihat invoice ini.");
}

// Parse conditions
$conditions = json_decode($order['conditions'], true) ?? [];

// Fetch treatment pricing for breakdown
$tStmt = $pdo->query("SELECT * FROM treatments");
$treatments = $tStmt->fetchAll(PDO::FETCH_KEY_PAIR ? PDO::FETCH_ASSOC : PDO::FETCH_ASSOC);
$treatmentMap = [];
foreach ($treatments as $t) {
    $treatmentMap[strtolower($t['name'])] = $t['price'];
}

$invoiceNumber = 'INV-ODR-' . date('Y', strtotime($order['created_at'])) . '-' . str_pad($order['id'], 4, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice <?= htmlspecialchars($invoiceNumber) ?> - OutdoorLaundry</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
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
    <style>
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background: white !important;
                color: black !important;
                padding: 0 !important;
            }
            .invoice-card {
                box-shadow: none !important;
                border: 1px solid #e2e8f0 !important;
                border-radius: 0 !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 20px !important;
            }
        }
    </style>
</head>
<body class="bg-slate-100 min-h-screen py-8 px-4 font-sans text-slate-800">

    <!-- Top Action Bar (Hidden on Print) -->
    <div class="max-w-4xl mx-auto mb-6 flex flex-wrap items-center justify-between gap-4 no-print">
        <a href="<?= $isAdmin ? 'dashboard_admin.php' : ($isAssignedKurir ? 'dashboard_kurir.php' : 'dashboard_customer.php') ?>" class="inline-flex items-center text-sm font-semibold text-slate-600 hover:text-brand-600 transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-2"><path d="m15 18-6-6 6-6"/></svg>
            Kembali ke Dashboard
        </a>
        <div class="flex items-center space-x-3">
            <button onclick="window.print()" class="bg-brand-500 hover:bg-brand-600 text-white font-bold text-sm px-5 py-2.5 rounded-full shadow-md shadow-brand-500/20 flex items-center transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect width="12" height="8" x="6" y="14"/></svg>
                Cetak / Simpan PDF
            </button>
        </div>
    </div>

    <!-- Invoice Sheet -->
    <div class="invoice-card max-w-4xl mx-auto bg-white rounded-3xl shadow-xl shadow-slate-200/50 p-8 sm:p-12 border border-slate-200/80">
        
        <!-- Header -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center pb-8 border-b-2 border-slate-100 gap-6">
            <div class="flex items-center space-x-3">
                <div class="w-12 h-12 rounded-2xl bg-brand-500 text-white flex items-center justify-center font-bold shadow-md shadow-brand-500/30">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>
                </div>
                <div>
                    <h1 class="font-display font-extrabold text-2xl text-slate-900 tracking-tight">Outdoor<span class="text-brand-500">Laundry</span></h1>
                    <p class="text-xs text-slate-400 font-medium tracking-wide">Professional Outdoor Gear Care & Waterproof Treatment</p>
                </div>
            </div>

            <div class="text-left sm:text-right">
                <span class="inline-block px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider <?= $order['payment_status'] === 'Paid' ? 'bg-emerald-100 text-emerald-700 border border-emerald-200' : 'bg-amber-100 text-amber-700 border border-amber-200' ?>">
                    <?= $order['payment_status'] === 'Paid' ? '✓ LUNAS (PAID)' : 'BELUM LUNAS (UNPAID)' ?>
                </span>
                <p class="font-display font-bold text-slate-800 text-lg mt-1"><?= htmlspecialchars($invoiceNumber) ?></p>
                <p class="text-xs text-slate-400">Tanggal: <?= date('d F Y', strtotime($order['created_at'])) ?></p>
            </div>
        </div>

        <!-- Meta Information Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-6 py-8 border-b border-slate-100 text-sm">
            <div>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">Informasi Pelanggan</p>
                <p class="font-bold text-slate-800"><?= htmlspecialchars($order['customer_name']) ?></p>
                <p class="text-slate-600 text-xs mt-0.5"><?= htmlspecialchars($order['customer_phone'] ?? '-') ?></p>
                <p class="text-slate-500 text-xs mt-0.5"><?= htmlspecialchars($order['customer_email']) ?></p>
            </div>

            <div>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">Jadwal Penjemputan</p>
                <p class="font-semibold text-slate-800">Tanggal: <?= date('d M Y', strtotime($order['pickup_date'])) ?></p>
                <p class="text-slate-600 text-xs mt-0.5">Waktu: <span class="font-medium text-brand-600"><?= htmlspecialchars($order['pickup_time'] ?? '08.00 - 10.00') ?></span></p>
                <p class="text-slate-500 text-xs mt-0.5">Kurir: <?= htmlspecialchars($order['kurir_name'] ?? 'Menunggu penugasan') ?></p>
            </div>

            <div>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">Metode & Status Pembayaran</p>
                <p class="font-semibold text-slate-800"><?= htmlspecialchars($order['payment_method']) ?></p>
                <p class="text-xs mt-0.5 font-medium <?= $order['payment_status'] === 'Paid' ? 'text-emerald-600' : 'text-amber-600' ?>">
                    Status: <?= htmlspecialchars($order['payment_status']) ?>
                </p>
                <?php if ($order['promo_code']): ?>
                    <p class="text-xs text-emerald-600 font-semibold mt-0.5">Kode Promo: <?= htmlspecialchars($order['promo_code']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Alamat Details -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 py-6 border-b border-slate-100 text-xs">
            <div class="bg-slate-50 p-4 rounded-2xl border border-slate-100">
                <p class="font-bold text-slate-600 uppercase tracking-wider mb-1">📍 Alamat Penjemputan (Pickup):</p>
                <p class="text-slate-700 leading-relaxed"><?= nl2br(htmlspecialchars($order['pickup_address'])) ?></p>
            </div>
            <div class="bg-slate-50 p-4 rounded-2xl border border-slate-100">
                <p class="font-bold text-slate-600 uppercase tracking-wider mb-1">📦 Alamat Pengantaran (Delivery):</p>
                <p class="text-slate-700 leading-relaxed"><?= nl2br(htmlspecialchars($order['delivery_address'])) ?></p>
            </div>
        </div>

        <!-- Table of Services -->
        <div class="py-6 border-b-2 border-slate-100">
            <h3 class="font-display font-bold text-sm text-slate-800 uppercase tracking-wider mb-4">Rincian Layanan & Perawatan</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-slate-400 text-xs uppercase tracking-wider">
                            <th class="pb-3">Item & Layanan</th>
                            <th class="pb-3 text-center">Tipe Gear</th>
                            <th class="pb-3 text-center">Qty</th>
                            <th class="pb-3 text-right">Perawatan Khusus</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        <tr>
                            <td class="py-4">
                                <p class="font-bold text-slate-900"><?= htmlspecialchars($order['gear_name']) ?></p>
                                <p class="text-xs text-slate-500">Pencucian Professional Outdoor + Proteksi Kain</p>
                                <?php if ($order['is_gore_tex']): ?>
                                    <span class="inline-block mt-1 text-[10px] font-bold bg-slate-900 text-white px-2 py-0.5 rounded-full">Gore-Tex Re-Coating Included</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 text-center">
                                <span class="text-xs font-semibold bg-brand-50 text-brand-700 px-2.5 py-1 rounded-full uppercase"><?= htmlspecialchars($order['gear_type']) ?></span>
                            </td>
                            <td class="py-4 text-center font-semibold">
                                <?= intval($order['quantity'] ?? 1) ?>
                            </td>
                            <td class="py-4 text-right">
                                <?php if (!empty($conditions)): ?>
                                    <div class="flex flex-wrap justify-end gap-1">
                                        <?php foreach ($conditions as $c): ?>
                                            <span class="text-xs bg-slate-100 text-slate-600 px-2 py-0.5 rounded"><?= htmlspecialchars(ucfirst($c)) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400">Standard Wash</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Total Calculation -->
        <div class="pt-6 pb-8 border-b border-slate-100 flex flex-col sm:flex-row justify-between items-start gap-6">
            <div class="max-w-xs text-xs text-slate-500 space-y-1">
                <p class="font-bold text-slate-700">Catatan Khusus Gear:</p>
                <p class="italic text-slate-600"><?= htmlspecialchars($order['gear_notes'] ?: 'Tidak ada catatan khusus.') ?></p>
                <p class="mt-2 text-[11px] text-slate-400">* Status proses saat ini: <strong class="text-brand-600"><?= htmlspecialchars($order['status']) ?></strong></p>
            </div>

            <div class="w-full sm:w-72 space-y-2 text-sm">
                <?php if ($order['promo_code']): ?>
                <div class="flex justify-between text-xs text-emerald-600 font-semibold">
                    <span>Diskon Promo (<?= htmlspecialchars($order['promo_code']) ?>)</span>
                    <span>10% OFF</span>
                </div>
                <?php endif; ?>
                <div class="flex justify-between items-center pt-2 border-t-2 border-slate-900">
                    <span class="font-display font-extrabold text-base text-slate-900">TOTAL AKHIR</span>
                    <span class="font-display font-black text-xl text-brand-600">Rp <?= number_format($order['price'], 0, ',', '.') ?></span>
                </div>
            </div>
        </div>

        <!-- Footer / Terms & Warranty -->
        <div class="pt-6 text-xs text-slate-400 leading-relaxed flex flex-col sm:flex-row justify-between items-center gap-4">
            <div>
                <p class="font-semibold text-slate-600 mb-0.5">Garansi Kepuasan Pelanggan:</p>
                <p>Garansi cuci ulang gratis 2x24 jam jika masih berbau atau kotor. Layanan pelanggan WhatsApp: 0812-3456-7890.</p>
            </div>
            <div class="text-right sm:text-right shrink-0">
                <p class="font-mono text-[10px] text-slate-300">OutdoorLaundry ID • Struk Digital Resmi</p>
            </div>
        </div>

    </div>

</body>
</html>
