<?php
session_start();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: index.php");
    exit;
}

// Fetch Stats
$stmt = $pdo->query("SELECT COUNT(*) FROM bookings");
$total_orders = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT SUM(price) FROM bookings WHERE payment_status = 'Paid'");
$total_revenue = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) FROM bookings WHERE status NOT IN ('Selesai')");
$active_orders = $stmt->fetchColumn();

// Fetch All Bookings
$stmt = $pdo->prepare("SELECT b.*, g.name as gear_name, u.name as customer_name, k.name as kurir_name 
                       FROM bookings b 
                       JOIN gears g ON b.gear_id = g.id 
                       JOIN users u ON b.user_id = u.id 
                       LEFT JOIN users k ON b.kurir_id = k.id
                       ORDER BY b.created_at DESC");
$stmt->execute();
$bookings = $stmt->fetchAll();

// Fetch Treatments
$stmt = $pdo->query("SELECT * FROM treatments");
$treatments = $stmt->fetchAll();

// Fetch Users (Kurir & Customer)
$stmt = $pdo->query("SELECT * FROM users WHERE role = 'kurir'");
$kurirs = $stmt->fetchAll();

$stmt = $pdo->query("SELECT * FROM users WHERE role = 'customer'");
$customers = $stmt->fetchAll();

// Fetch Damage Claims
$stmtClaims = $pdo->prepare("
    SELECT c.*, u.name as customer_name, u.phone as customer_phone, u.email as customer_email,
           g.name as gear_name, g.type as gear_type,
           b.status as booking_status, b.price as booking_price, b.created_at as booking_created_at
    FROM claims c 
    JOIN users u ON c.user_id = u.id 
    JOIN gears g ON c.gear_id = g.id 
    JOIN bookings b ON c.booking_id = b.id 
    ORDER BY c.created_at DESC
");
$stmtClaims->execute();
$claims = $stmtClaims->fetchAll();

$pending_claims_count = 0;
$approved_claims_count = 0;
$rejected_claims_count = 0;
foreach ($claims as $cl) {
    if (in_array($cl['status'], ['Pending', 'Under Review'])) {
        $pending_claims_count++;
    } elseif ($cl['status'] === 'Approved') {
        $approved_claims_count++;
    } elseif ($cl['status'] === 'Rejected') {
        $rejected_claims_count++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Outdoor Laundry</title>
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
        
        function switchTab(tabId) {
            document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
            document.querySelectorAll('.tab-btn').forEach(el => {
                el.classList.remove('border-brand-500', 'text-brand-600');
                el.classList.add('border-transparent', 'text-slate-500');
            });
            
            document.getElementById(tabId).classList.remove('hidden');
            document.getElementById('btn-' + tabId).classList.remove('border-transparent', 'text-slate-500');
            document.getElementById('btn-' + tabId).classList.add('border-brand-500', 'text-brand-600');
        }
    </script>
</head>
<body class="bg-slate-50 min-h-screen font-sans text-slate-800">
    <!-- Navbar -->
    <nav class="bg-slate-900 text-white sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex items-center">
                    <span class="font-display font-bold text-xl tracking-tight flex items-center">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="mr-2 text-brand-500"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        Admin<span class="text-slate-400 font-normal ml-1">Panel</span>
                    </span>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="hidden md:flex flex-col items-end mr-2">
                        <span class="text-sm font-semibold"><?= htmlspecialchars($_SESSION['name']) ?></span>
                        <span class="text-[10px] text-brand-400 font-bold uppercase tracking-wider mt-0.5">Administrator</span>
                    </div>
                    <a href="logout.php" class="p-2 text-slate-400 hover:text-white hover:bg-slate-800 rounded-full transition-colors" title="Logout">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        
        <?php if (isset($_GET['success']) && $_GET['success'] === 'claim_updated'): ?>
            <div class="mb-6 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold flex items-center justify-between shadow-sm">
                <div class="flex items-center space-x-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="text-emerald-600"><polyline points="20 6 9 17 4 12"/></svg>
                    <span>Status klaim kerusakan dan solusi kompensasi berhasil disimpan! Customer dapat melihat keputusan ini di dashboard mereka.</span>
                </div>
                <button onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700 font-bold ml-4 text-xs">✕</button>
            </div>
        <?php endif; ?>

        <!-- Statistics Widgets -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <div class="bg-white rounded-[2rem] p-8 shadow-sm border border-slate-200">
                <p class="text-sm font-semibold text-slate-500 mb-1 uppercase tracking-wider">Total Order</p>
                <p class="text-3xl font-display font-bold text-slate-900"><?= number_format($total_orders) ?></p>
            </div>
            <div class="bg-white rounded-[2rem] p-8 shadow-sm border border-slate-200">
                <p class="text-sm font-semibold text-slate-500 mb-1 uppercase tracking-wider">Total Pendapatan (Omzet)</p>
                <p class="text-3xl font-display font-bold text-brand-600">Rp <?= number_format($total_revenue ?: 0, 0, ',', '.') ?></p>
            </div>
            <div class="bg-white rounded-[2rem] p-8 shadow-sm border border-slate-200">
                <p class="text-sm font-semibold text-slate-500 mb-1 uppercase tracking-wider">Order Aktif</p>
                <p class="text-3xl font-display font-bold text-blue-600"><?= number_format($active_orders) ?></p>
            </div>
        </div>

        <!-- Tabs Navigation -->
        <div class="border-b border-slate-200 mb-8">
            <nav class="-mb-px flex space-x-8" aria-label="Tabs">
                <button id="btn-tab-orders" onclick="switchTab('tab-orders')" class="tab-btn border-brand-500 text-brand-600 whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">
                    Manajemen Order
                </button>
                <button id="btn-tab-services" onclick="switchTab('tab-services')" class="tab-btn border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">
                    Manajemen Layanan
                </button>
                <button id="btn-tab-users" onclick="switchTab('tab-users')" class="tab-btn border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">
                    Manajemen User & Kurir
                </button>
                <button id="btn-tab-claims" onclick="switchTab('tab-claims')" class="tab-btn border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm flex items-center space-x-2">
                    <span>Klaim Kerusakan (Claims)</span>
                    <?php if ($pending_claims_count > 0): ?>
                        <span class="bg-rose-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full animate-pulse"><?= $pending_claims_count ?> Perlu Review</span>
                    <?php endif; ?>
                </button>
            </nav>
        </div>

        <!-- TAB: MANAJEMEN ORDER -->
        <div id="tab-orders" class="tab-content">
            <div class="bg-white rounded-[2rem] shadow-sm border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50/80">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Order</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Customer & Info</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Status Pembayaran</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Status Order & Kurir</th>
                                <th class="px-6 py-4 text-right text-xs font-bold text-slate-500 uppercase tracking-wider">Aksi (Update & Assign)</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-slate-100">
                            <?php foreach($bookings as $b): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <div class="font-bold text-slate-900">#ODR-<?= str_pad($b['id'], 4, '0', STR_PAD_LEFT) ?></div>
                                    <div class="text-xs text-slate-500 mt-0.5"><?= date('d M Y', strtotime($b['created_at'])) ?></div>
                                    <a href="invoice.php?order_id=<?= $b['id'] ?>" target="_blank" class="inline-flex items-center text-[11px] font-semibold text-brand-600 hover:text-brand-700 mt-1.5 underline">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-1"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                        Cetak Invoice
                                    </a>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <div class="font-bold text-slate-800"><?= htmlspecialchars($b['customer_name']) ?></div>
                                    <div class="text-xs text-slate-600 mt-1"><?= htmlspecialchars($b['gear_name']) ?> (Qty: <?= $b['quantity'] ?>)</div>
                                    <div class="text-xs text-slate-500 truncate max-w-[200px]" title="<?= htmlspecialchars($b['pickup_address']) ?>">Pickup: <?= htmlspecialchars($b['pickup_date']) ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold text-slate-800 mb-1">Rp <?= number_format($b['price'], 0, ',', '.') ?></div>
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <?php if($b['payment_status'] == 'Paid'): ?>
                                            <span class="px-2.5 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800 uppercase tracking-wider">✓ Paid (<?= htmlspecialchars($b['payment_method']) ?>)</span>
                                            <?php if(!empty($b['payment_proof'])): ?>
                                                <button type="button" onclick="openProofModal('<?= $b['id'] ?>', '#ODR-<?= str_pad($b['id'], 4, '0', STR_PAD_LEFT) ?>', '<?= htmlspecialchars(addslashes($b['customer_name'])) ?>', 'Rp <?= number_format($b['price'], 0, ',', '.') ?>', '<?= htmlspecialchars(addslashes($b['payment_method'])) ?>', '<?= htmlspecialchars(addslashes($b['payment_proof'])) ?>', 'paid')" class="text-[10px] text-blue-600 hover:text-blue-800 underline font-semibold block">Lihat Struk</button>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <?php if(!empty($b['payment_proof'])): ?>
                                                <span class="px-2.5 py-0.5 text-[10px] font-bold rounded-full bg-amber-100 text-amber-800 uppercase tracking-wider animate-pulse">⏳ Butuh Review (<?= htmlspecialchars($b['payment_method']) ?>)</span>
                                                <div class="mt-1.5">
                                                    <button type="button" onclick="openProofModal('<?= $b['id'] ?>', '#ODR-<?= str_pad($b['id'], 4, '0', STR_PAD_LEFT) ?>', '<?= htmlspecialchars(addslashes($b['customer_name'])) ?>', 'Rp <?= number_format($b['price'], 0, ',', '.') ?>', '<?= htmlspecialchars(addslashes($b['payment_method'])) ?>', '<?= htmlspecialchars(addslashes($b['payment_proof'])) ?>', 'pending')" class="text-[11px] bg-brand-500 hover:bg-brand-600 text-white font-bold px-3 py-1 rounded-full shadow-sm flex items-center gap-1">
                                                        <span>👁️ Review Bukti</span>
                                                    </button>
                                                </div>
                                            <?php else: ?>
                                                <span class="px-2.5 py-0.5 text-[10px] font-bold rounded-full bg-slate-100 text-slate-600 uppercase tracking-wider">Unpaid (<?= htmlspecialchars($b['payment_method']) ?>)</span>
                                                <form action="api_tracking.php" method="POST" class="mt-1.5 inline-block">
                                                    <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                                    <input type="hidden" name="action" value="validate_payment">
                                                    <button type="submit" class="text-[10px] bg-slate-800 text-white px-2.5 py-1 rounded-full hover:bg-slate-700 transition-colors font-medium">Validasi Manual</button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-3 py-1 inline-flex text-[11px] leading-5 font-bold rounded-full uppercase tracking-wider bg-slate-100 text-slate-700 mb-2">
                                        <?= htmlspecialchars($b['status']) ?>
                                    </span>
                                    <div class="text-xs text-slate-600">
                                        Kurir: <span class="font-semibold"><?= $b['kurir_name'] ? htmlspecialchars($b['kurir_name']) : '<span class="text-red-500 italic">Belum Di-assign</span>' ?></span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm border-l border-slate-100">
                                    
                                    <!-- Assign Kurir -->
                                    <form action="api_tracking.php" method="POST" class="flex flex-col items-end space-y-2 mb-3 pb-3 border-b border-slate-100">
                                        <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                        <input type="hidden" name="action" value="assign_kurir">
                                        <div class="flex items-center space-x-2">
                                            <select name="kurir_id" required class="text-xs border border-slate-200 rounded px-2 py-1">
                                                <option value="">-- Pilih Kurir --</option>
                                                <?php foreach($kurirs as $k): ?>
                                                    <option value="<?= $k['id'] ?>" <?= $b['kurir_id'] == $k['id'] ? 'selected' : '' ?>><?= htmlspecialchars($k['name']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="text-[10px] bg-blue-600 text-white px-2 py-1 rounded hover:bg-blue-700">Assign</button>
                                        </div>
                                    </form>

                                    <!-- Update Status & Photo -->
                                    <form action="api_tracking.php" method="POST" enctype="multipart/form-data" class="flex flex-col items-end space-y-2">
                                        <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                        <input type="hidden" name="action" value="update_status">
                                        <div class="flex items-center space-x-2 w-full justify-end">
                                            <select name="status" class="text-xs border border-slate-200 rounded px-2 py-1 w-32">
                                                <option value="Diterima Admin" <?= $b['status'] == 'Diterima Admin' ? 'selected' : '' ?>>Diterima Admin</option>
                                                <option value="Dicuci" <?= $b['status'] == 'Dicuci' ? 'selected' : '' ?>>Dicuci</option>
                                                <option value="Drying" <?= $b['status'] == 'Drying' ? 'selected' : '' ?>>Drying</option>
                                                <option value="Re-coating" <?= $b['status'] == 'Re-coating' ? 'selected' : '' ?>>Re-coating</option>
                                                <option value="Selesai Dicuci" <?= $b['status'] == 'Selesai Dicuci' ? 'selected' : '' ?>>Selesai Dicuci</option>
                                                <option value="Selesai Sepenuhnya" <?= $b['status'] == 'Selesai Sepenuhnya' ? 'selected' : '' ?>>Selesai Sepenuhnya</option>
                                            </select>
                                        </div>
                                        <div class="flex items-center justify-end w-full">
                                            <input type="file" name="photo" accept="image/*" class="text-[10px] text-slate-500 w-32 file:mr-2 file:py-1 file:px-2 file:rounded file:border-0 file:text-[10px] file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200">
                                            <button type="submit" class="bg-slate-900 text-white px-3 py-1 rounded text-xs font-bold hover:bg-slate-800 ml-2">Simpan</button>
                                        </div>
                                    </form>

                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB: MANAJEMEN LAYANAN -->
        <div id="tab-services" class="tab-content hidden">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- List -->
                <div class="lg:col-span-2">
                    <div class="bg-white rounded-[2rem] shadow-sm border border-slate-200 overflow-hidden">
                        <table class="min-w-full divide-y divide-slate-200">
                            <thead class="bg-slate-50/80">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase">Nama Treatment</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase">Tipe</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase">Harga</th>
                                    <th class="px-6 py-4 text-right text-xs font-bold text-slate-500 uppercase">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-slate-100">
                                <?php foreach($treatments as $t): ?>
                                <tr>
                                    <td class="px-6 py-4 text-sm font-semibold text-slate-800"><?= htmlspecialchars($t['name']) ?></td>
                                    <td class="px-6 py-4 text-sm text-slate-600"><?= htmlspecialchars($t['type']) ?></td>
                                    <td class="px-6 py-4 text-sm font-bold text-brand-600">Rp <?= number_format($t['price'], 0, ',', '.') ?></td>
                                    <td class="px-6 py-4 text-right flex justify-end items-center space-x-2">
                                        <button onclick="editPrice(<?= $t['id'] ?>, '<?= htmlspecialchars($t['name']) ?>', <?= $t['price'] ?>)" class="bg-blue-50 text-blue-600 hover:bg-blue-100 px-3 py-1.5 rounded-full text-[10px] font-bold transition-colors">Edit Harga</button>
                                        <form action="api_treatments.php" method="POST" onsubmit="return confirm('Hapus treatment ini?');" class="m-0">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="treatment_id" value="<?= $t['id'] ?>">
                                            <button type="submit" class="bg-red-50 text-red-600 hover:bg-red-100 px-3 py-1.5 rounded-full text-[10px] font-bold transition-colors">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <!-- Form -->
                <div class="lg:col-span-1">
                    <div class="bg-white p-8 rounded-[2rem] shadow-sm border border-slate-200">
                        <h2 class="font-display font-bold text-lg mb-4 text-slate-800">Tambah Treatment Baru</h2>
                        <form action="api_treatments.php" method="POST" class="space-y-4">
                            <input type="hidden" name="action" value="create">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Nama Treatment</label>
                                <input type="text" name="name" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Tipe</label>
                                <select name="type" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm">
                                    <option value="Base">Base (Cuci Dasar)</option>
                                    <option value="Condition">Condition (Berdasarkan Kondisi)</option>
                                    <option value="Material">Material (Berdasarkan Bahan)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Harga (Rp)</label>
                                <input type="number" name="price" required min="0" class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm">
                            </div>
                            <button type="submit" class="w-full bg-brand-500 text-white py-3 mt-4 rounded-full font-bold hover:bg-brand-600">Simpan Treatment</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB: MANAJEMEN USER & KURIR -->
        <div id="tab-users" class="tab-content hidden">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- Customers -->
                <div class="bg-white rounded-[2rem] shadow-sm border border-slate-200 overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-100 bg-slate-50">
                        <h2 class="font-bold text-slate-800">Daftar Customer</h2>
                    </div>
                    <div class="p-4 overflow-y-auto max-h-96">
                        <ul class="space-y-3 text-sm">
                            <?php foreach($customers as $c): ?>
                            <li class="p-3 border border-slate-100 rounded-lg bg-white">
                                <div class="font-bold text-slate-800"><?= htmlspecialchars($c['name']) ?></div>
                                <div class="text-slate-500 text-xs"><?= htmlspecialchars($c['email']) ?> | <?= htmlspecialchars($c['phone']) ?></div>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>

                <!-- Kurir -->
                <div>
                    <div class="bg-white rounded-[2rem] shadow-sm border border-slate-200 overflow-hidden mb-6">
                        <div class="px-6 py-4 border-b border-slate-100 bg-blue-50">
                            <h2 class="font-bold text-blue-900">Daftar Akun Kurir</h2>
                        </div>
                        <div class="p-4">
                            <ul class="space-y-3 text-sm">
                                <?php foreach($kurirs as $k): ?>
                                <li class="p-4 border border-blue-100 rounded-2xl bg-white flex justify-between items-center">
                                    <div>
                                        <div class="font-bold text-slate-800"><?= htmlspecialchars($k['name']) ?></div>
                                        <div class="text-slate-500 text-xs"><?= htmlspecialchars($k['phone']) ?></div>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <form action="api_users.php" method="POST">
                                            <input type="hidden" name="action" value="update_kurir_status">
                                            <input type="hidden" name="user_id" value="<?= $k['id'] ?>">
                                            <select name="kurir_status" onchange="this.form.submit()" class="text-[10px] font-bold uppercase rounded-full px-2 py-1 outline-none <?= $k['kurir_status'] == 'active' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-500' ?>">
                                                <option value="active" <?= $k['kurir_status'] == 'active' ? 'selected' : '' ?>>Aktif</option>
                                                <option value="inactive" <?= $k['kurir_status'] == 'inactive' ? 'selected' : '' ?>>Libur</option>
                                            </select>
                                        </form>
                                    </div>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>

                    <div class="bg-white p-8 rounded-[2rem] shadow-sm border border-slate-200">
                        <h2 class="font-display font-bold text-lg mb-4 text-slate-800">Tambah Akun Kurir</h2>
                        <form action="api_users.php" method="POST" class="space-y-4">
                            <input type="hidden" name="action" value="create_kurir">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1 ml-1">Nama Lengkap</label>
                                <input type="text" name="name" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1 ml-1">Email</label>
                                <input type="email" name="email" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1 ml-1">No. HP</label>
                                <input type="text" name="phone" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1 ml-1">Alamat Domisili</label>
                                <textarea name="address" required class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm"></textarea>
                            </div>
                            <div class="text-xs text-amber-600 mb-2 ml-1">* Password default untuk kurir baru adalah: <strong>123456</strong></div>
                            <button type="submit" class="w-full bg-brand-500 text-white py-3 mt-4 rounded-full font-bold hover:bg-brand-600">Daftarkan Kurir</button>
                        </form>
                    </div>
                </div>
        <!-- TAB: MANAJEMEN KLAIM KERUSAKAN (DAMAGE CLAIMS) -->
        <div id="tab-claims" class="tab-content hidden">
            <!-- Summary Stats for Claims -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-1">Total Klaim</p>
                    <p class="text-2xl font-display font-bold text-slate-800"><?= count($claims) ?></p>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-amber-200 bg-amber-50/20 shadow-sm">
                    <div class="flex items-center justify-between mb-1">
                        <p class="text-xs font-bold text-amber-700 uppercase tracking-wider">Perlu Review</p>
                        <?php if($pending_claims_count > 0): ?>
                            <span class="w-2 h-2 rounded-full bg-amber-500 animate-ping"></span>
                        <?php endif; ?>
                    </div>
                    <p class="text-2xl font-display font-bold text-amber-600"><?= $pending_claims_count ?></p>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-emerald-200 bg-emerald-50/20 shadow-sm">
                    <p class="text-xs font-bold text-emerald-700 uppercase tracking-wider mb-1">Disetujui (Approved)</p>
                    <p class="text-2xl font-display font-bold text-emerald-600"><?= $approved_claims_count ?></p>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-rose-200 bg-rose-50/20 shadow-sm">
                    <p class="text-xs font-bold text-rose-700 uppercase tracking-wider mb-1">Ditolak (Rejected)</p>
                    <p class="text-2xl font-display font-bold text-rose-600"><?= $rejected_claims_count ?></p>
                </div>
            </div>

            <!-- Tabel Daftar Klaim -->
            <div class="bg-white rounded-[2rem] shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex flex-wrap justify-between items-center gap-4 bg-slate-50/50">
                    <div>
                        <h2 class="font-display font-bold text-lg text-slate-800">Daftar Pengajuan Klaim Kerusakan Gear</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Kelola kompensasi, evaluasi foto bukti keluhan, dan berikan garansi penanganan kepada customer.</p>
                    </div>
                    <div class="text-xs text-slate-500 font-medium bg-white px-3 py-1.5 rounded-full border border-slate-200">
                        Kebijakan Garansi: <strong class="text-slate-700">Maksimal 2x24 Jam Pasca Selesai</strong>
                    </div>
                </div>

                <?php if (count($claims) === 0): ?>
                    <div class="py-16 text-center space-y-3">
                        <div class="w-16 h-16 rounded-3xl bg-slate-100 text-slate-400 mx-auto flex items-center justify-center">
                            <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        </div>
                        <h4 class="font-bold text-base text-slate-800">Belum Ada Pengajuan Klaim</h4>
                        <p class="text-xs text-slate-500 max-w-sm mx-auto">Semua gear customer dalam kondisi prima atau belum ada laporan kerusakan yang diajukan.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200">
                            <thead class="bg-slate-50/80">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Klaim & Waktu</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Customer & Gear</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Kerusakan & Bukti</th>
                                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Status & Keputusan</th>
                                    <th class="px-6 py-4 text-right text-xs font-bold text-slate-500 uppercase tracking-wider">Tindakan Admin</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-slate-100">
                                <?php foreach($claims as $c): ?>
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                                        <div class="font-bold text-slate-900 font-mono">#CLM-<?= str_pad($c['id'], 4, '0', STR_PAD_LEFT) ?></div>
                                        <div class="text-xs text-brand-600 font-semibold mt-0.5">Order #ODR-<?= str_pad($c['booking_id'], 4, '0', STR_PAD_LEFT) ?></div>
                                        <div class="text-[11px] text-slate-400 mt-1"><?= date('d M Y H:i', strtotime($c['created_at'])) ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                                        <div class="font-bold text-slate-800"><?= htmlspecialchars($c['customer_name']) ?></div>
                                        <div class="text-xs text-slate-500 flex items-center space-x-1 mt-0.5">
                                            <span><?= htmlspecialchars($c['customer_phone']) ?></span>
                                            <?php 
                                            $cleanPhoneNum = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $c['customer_phone']));
                                            $waClaimQuickMsg = urlencode("Halo Kak " . $c['customer_name'] . ", kami dari Admin OutdoorLaundry ingin menindaklanjuti pengajuan klaim garansi #CLM-" . str_pad($c['id'], 4, '0', STR_PAD_LEFT) . " untuk Order #ODR-" . str_pad($c['booking_id'], 4, '0', STR_PAD_LEFT) . " (" . $c['gear_name'] . ").");
                                            ?>
                                            <a href="https://wa.me/<?= $cleanPhoneNum ?>?text=<?= $waClaimQuickMsg ?>" target="_blank" class="text-emerald-600 hover:text-emerald-700 font-bold ml-1 inline-flex items-center" title="Chat Customer di WhatsApp">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                                            </a>
                                        </div>
                                        <div class="text-xs font-semibold text-slate-700 mt-1 bg-slate-100 px-2 py-0.5 rounded inline-block">
                                            <?= htmlspecialchars($c['gear_name']) ?> <span class="text-slate-400 font-normal">(<?= htmlspecialchars($c['gear_type']) ?>)</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-sm max-w-xs">
                                        <span class="inline-block px-2 py-0.5 text-[10px] font-bold rounded bg-slate-200 text-slate-700 uppercase tracking-wider mb-1">
                                            <?= htmlspecialchars($c['claim_category']) ?>
                                        </span>
                                        <p class="text-xs text-slate-600 line-clamp-2 leading-relaxed mb-2" title="<?= htmlspecialchars($c['description']) ?>">
                                            <?= htmlspecialchars($c['description']) ?>
                                        </p>
                                        <?php if (!empty($c['photo_proof'])): ?>
                                            <div class="flex items-center space-x-2">
                                                <img src="<?= htmlspecialchars($c['photo_proof']) ?>" alt="Bukti" class="w-10 h-10 object-cover rounded-lg border border-slate-200 cursor-pointer shadow-sm hover:scale-105 transition-transform" onclick="window.open('<?= htmlspecialchars($c['photo_proof']) ?>', '_blank')">
                                                <button type="button" onclick="window.open('<?= htmlspecialchars($c['photo_proof']) ?>', '_blank')" class="text-[11px] text-blue-600 hover:text-blue-800 underline font-semibold">Lihat Foto</button>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php if($c['status'] === 'Approved'): ?>
                                            <span class="px-2.5 py-1 inline-flex text-xs font-bold rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200">
                                                ✓ Disetujui (Approved)
                                            </span>
                                        <?php elseif($c['status'] === 'Rejected'): ?>
                                            <span class="px-2.5 py-1 inline-flex text-xs font-bold rounded-full bg-rose-100 text-rose-800 border border-rose-200">
                                                ✕ Ditolak (Rejected)
                                            </span>
                                        <?php elseif($c['status'] === 'Under Review'): ?>
                                            <span class="px-2.5 py-1 inline-flex text-xs font-bold rounded-full bg-blue-100 text-blue-800 border border-blue-200">
                                                🔍 Sedang Diinvestigasi
                                            </span>
                                        <?php else: ?>
                                            <span class="px-2.5 py-1 inline-flex text-xs font-bold rounded-full bg-amber-100 text-amber-800 border border-amber-200 animate-pulse">
                                                ⏳ Menunggu Review
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($c['resolution'])): ?>
                                            <div class="text-xs font-semibold text-emerald-700 mt-1.5 truncate max-w-[200px]" title="<?= htmlspecialchars($c['resolution']) ?>">
                                                Solusi: <?= htmlspecialchars($c['resolution']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($c['admin_notes'])): ?>
                                            <div class="text-[11px] text-slate-500 italic mt-0.5 truncate max-w-[200px]" title="<?= htmlspecialchars($c['admin_notes']) ?>">
                                                Note: <?= htmlspecialchars($c['admin_notes']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                                        <button type="button" onclick="openReviewClaimModal(<?= $c['id'] ?>)" class="inline-flex items-center space-x-1.5 bg-brand-500 hover:bg-brand-600 text-white font-bold px-3.5 py-1.5 rounded-full text-xs shadow-sm transition-all">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                                            <span>Review Klaim</span>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <!-- Edit Price Modal -->
    <div id="editPriceModal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-[2rem] p-8 max-w-md w-full shadow-2xl">
            <h2 class="font-display font-bold text-xl mb-2">Edit Harga Treatment</h2>
            <p id="editTreatmentName" class="text-slate-500 text-sm mb-6"></p>
            <form action="api_treatments.php" method="POST" class="space-y-4">
                <input type="hidden" name="action" value="update_price">
                <input type="hidden" name="treatment_id" id="editTreatmentId">
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1 ml-1">Harga Baru (Rp)</label>
                    <input type="number" name="price" id="editTreatmentPrice" required min="0" class="w-full px-5 py-3 bg-slate-50 border border-slate-200 rounded-full text-sm">
                </div>
                <div class="flex justify-end space-x-2 mt-6">
                    <button type="button" onclick="document.getElementById('editPriceModal').classList.add('hidden')" class="px-5 py-2.5 bg-slate-200 text-slate-700 rounded-full text-sm font-bold hover:bg-slate-300">Batal</button>
                    <button type="submit" class="px-5 py-2.5 bg-brand-500 text-white rounded-full text-sm font-bold hover:bg-brand-600">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Review Bukti Pembayaran -->
    <div id="viewProofModal" class="hidden fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-[2rem] p-6 sm:p-8 max-w-xl w-full shadow-2xl max-h-[90vh] overflow-y-auto border border-slate-100">
            <div class="flex justify-between items-start pb-4 border-b border-slate-100 mb-4">
                <div>
                    <h2 class="font-display font-bold text-xl text-slate-800">Review Bukti Pembayaran</h2>
                    <p id="proofOrderCode" class="text-xs font-semibold text-brand-600 mt-0.5"></p>
                </div>
                <button type="button" onclick="closeProofModal()" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center text-sm font-bold">✕</button>
            </div>

            <!-- Detail Pesanan -->
            <div class="grid grid-cols-2 gap-3 bg-slate-50 p-4 rounded-2xl mb-4 text-xs">
                <div>
                    <span class="text-slate-400 font-medium">Customer:</span>
                    <p id="proofCustomer" class="font-bold text-slate-800 text-sm"></p>
                </div>
                <div>
                    <span class="text-slate-400 font-medium">Total Tagihan:</span>
                    <p id="proofAmount" class="font-bold text-brand-600 text-sm"></p>
                </div>
                <div>
                    <span class="text-slate-400 font-medium">Metode:</span>
                    <p id="proofMethod" class="font-semibold text-slate-700"></p>
                </div>
                <div>
                    <span class="text-slate-400 font-medium">Status Saat Ini:</span>
                    <p id="proofStatusText" class="font-semibold text-amber-600"></p>
                </div>
            </div>

            <!-- Preview Gambar Bukti Struk -->
            <div class="mb-6 bg-slate-900 rounded-2xl p-2 flex items-center justify-center overflow-hidden min-h-[220px]">
                <img id="proofImage" src="" alt="Bukti Transfer" class="max-h-80 max-w-full rounded-xl object-contain shadow-md">
            </div>

            <!-- Aksi Validasi / Penolakan (Hanya jika belum Paid) -->
            <div id="proofActionPending" class="space-y-3">
                <form action="api_tracking.php" method="POST">
                    <input type="hidden" name="booking_id" id="proofValidateBookingId">
                    <input type="hidden" name="action" value="validate_payment">
                    <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-3 rounded-full text-sm shadow-md shadow-emerald-600/20 transition-all flex items-center justify-center space-x-2">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        <span>Konfirmasi & Terima Pembayaran (Lunas)</span>
                    </button>
                </form>

                <form action="api_payment.php" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin menolak bukti transfer ini? Customer akan diminta mengunggah ulang.')">
                    <input type="hidden" name="booking_id" id="proofRejectBookingId">
                    <input type="hidden" name="action" value="reject_payment">
                    <div class="flex space-x-2 mt-2">
                        <input type="text" name="reason" placeholder="Alasan penolakan (misal: nominal tidak sesuai / foto buram)" required class="flex-1 px-4 py-2 text-xs bg-slate-50 border border-slate-200 rounded-full outline-none focus:border-red-400">
                        <button type="submit" class="bg-red-50 hover:bg-red-100 text-red-600 font-bold px-4 py-2 rounded-full text-xs transition-colors border border-red-200">Tolak Bukti</button>
                    </div>
                </form>
            </div>

            <div id="proofActionPaid" class="hidden">
                <button type="button" onclick="closeProofModal()" class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-2.5 rounded-full text-sm transition-colors">Tutup</button>
            </div>
        </div>
    </div>

    <!-- Modal Review & Tanggapi Klaim Kerusakan -->
    <div id="reviewClaimModal" class="hidden fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-[2rem] p-6 sm:p-8 max-w-2xl w-full shadow-2xl max-h-[92vh] overflow-y-auto border border-slate-100">
            <div class="flex justify-between items-start pb-4 border-b border-slate-100 mb-5">
                <div>
                    <h2 class="font-display font-bold text-xl text-slate-800">Review & Tindak Lanjut Klaim Kerusakan</h2>
                    <p id="claimModalSubtitle" class="text-xs font-semibold text-brand-600 mt-0.5"></p>
                </div>
                <button type="button" onclick="closeReviewClaimModal()" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center text-sm font-bold">✕</button>
            </div>

            <!-- Detail Laporan Customer -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 p-4 rounded-2xl mb-4 text-xs">
                <div>
                    <span class="text-slate-400 font-medium">Customer:</span>
                    <p id="claimCustomerName" class="font-bold text-slate-800 text-sm mt-0.5"></p>
                    <p id="claimCustomerPhone" class="text-slate-500 font-mono text-[11px]"></p>
                </div>
                <div>
                    <span class="text-slate-400 font-medium">Gear & Order Terkait:</span>
                    <p id="claimGearInfo" class="font-bold text-slate-800 text-sm mt-0.5"></p>
                    <p id="claimOrderCode" class="text-brand-600 font-semibold text-[11px]"></p>
                </div>
                <div class="sm:col-span-2 pt-2 border-t border-slate-200/60">
                    <span class="text-slate-400 font-medium">Kategori & Deskripsi Keluhan:</span>
                    <p id="claimCategoryBadge" class="font-bold text-slate-700 text-xs mt-0.5"></p>
                    <p id="claimDescriptionText" class="text-slate-600 text-xs mt-1 leading-relaxed bg-white p-2.5 rounded-xl border border-slate-200"></p>
                </div>
            </div>

            <!-- Foto Bukti Kerusakan dari Customer -->
            <div class="mb-5 bg-slate-900 rounded-2xl p-2 flex flex-col items-center justify-center overflow-hidden min-h-[200px]">
                <p class="text-[11px] font-semibold text-slate-300 mb-1.5">Foto Bukti Kerusakan dari Customer:</p>
                <img id="claimPhotoProof" src="" alt="Bukti Kerusakan" class="max-h-64 max-w-full rounded-xl object-contain shadow-md">
            </div>

            <!-- Form Keputusan Admin -->
            <form action="api_claims.php" method="POST" class="space-y-4">
                <input type="hidden" name="action" value="update_claim">
                <input type="hidden" name="claim_id" id="reviewClaimIdInput">

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5 ml-1">Status Keputusan Klaim <span class="text-red-500">*</span></label>
                    <select name="status" id="claimStatusSelect" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold outline-none focus:ring-2 focus:ring-brand-500">
                        <option value="Under Review">🔍 Under Review (Sedang Diinvestigasi Tim Teknis)</option>
                        <option value="Approved">✓ Approved (Klaim Disetujui & Diberikan Kompensasi)</option>
                        <option value="Rejected">✕ Rejected (Klaim Ditolak / Tidak Memenuhi Ketentuan)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5 ml-1">Solusi / Kompensasi yang Diberikan</label>
                    <div class="mb-2">
                        <select id="claimResolutionPreset" onchange="applyResolutionPreset(this.value)" class="w-full px-4 py-2 bg-slate-100 border border-slate-200 rounded-lg text-xs text-slate-600 outline-none">
                            <option value="">-- Pilih Rekomendasi Solusi Garansi --</option>
                            <option value="Garansi Cuci Ulang & Re-coating Gratis (Free Re-wash)">Garansi Cuci Ulang & Re-coating Gratis (Free Re-wash)</option>
                            <option value="Perbaikan Ringan / Jahit Ulang Gratis (Free Repair)">Perbaikan Ringan / Jahit Ulang Gratis (Free Repair)</option>
                            <option value="Voucher Diskon Kompensasi Laundry Rp 50.000">Voucher Diskon Kompensasi Laundry Rp 50.000</option>
                            <option value="Penggantian Biaya Perbaikan Eksternal Sesuai Bukti Nota">Penggantian Biaya Perbaikan Eksternal Sesuai Bukti Nota</option>
                            <option value="Klaim Tidak Dapat Diproses: Kerusakan Akibat Kondisi Awal Gear">Klaim Tidak Dapat Diproses: Kerusakan Akibat Kondisi Awal Gear</option>
                        </select>
                    </div>
                    <input type="text" name="resolution" id="claimResolutionInput" placeholder="Misal: Treatment & Cuci Ulang Garansi Gratis atau Voucher Diskon" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold outline-none focus:ring-2 focus:ring-brand-500">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5 ml-1">Catatan Penjelasan Admin (Akan Tampil di Dashboard Customer)</label>
                    <textarea name="admin_notes" id="claimAdminNotesInput" rows="3" placeholder="Tuliskan alasan keputusan atau petunjuk penanganan selanjutnya untuk customer..." class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-2xl text-xs outline-none focus:ring-2 focus:ring-brand-500"></textarea>
                </div>

                <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-3 border-t border-slate-100">
                    <a id="claimWaLink" href="#" target="_blank" class="w-full sm:w-auto inline-flex items-center justify-center space-x-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-bold px-4 py-2.5 rounded-full text-xs transition-colors border border-emerald-200">
                        <span>Hubungi Customer via WA</span>
                    </a>
                    <div class="flex items-center space-x-2 w-full sm:w-auto justify-end">
                        <button type="button" onclick="closeReviewClaimModal()" class="px-5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-full text-xs transition-colors">Batal</button>
                        <button type="submit" class="px-6 py-2.5 bg-brand-500 hover:bg-brand-600 text-white font-bold rounded-full text-xs shadow-md shadow-brand-500/20 transition-all">Simpan Keputusan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        const claimsData = <?= json_encode($claims) ?>;

        function editPrice(id, name, price) {
            document.getElementById('editTreatmentId').value = id;
            document.getElementById('editTreatmentName').innerText = name;
            document.getElementById('editTreatmentPrice').value = price;
            document.getElementById('editPriceModal').classList.remove('hidden');
        }

        function openProofModal(bookingId, orderCode, customerName, amount, method, proofUrl, status) {
            document.getElementById('proofOrderCode').innerText = orderCode;
            document.getElementById('proofCustomer').innerText = customerName;
            document.getElementById('proofAmount').innerText = amount;
            document.getElementById('proofMethod').innerText = method;
            document.getElementById('proofImage').src = proofUrl;

            document.getElementById('proofValidateBookingId').value = bookingId;
            document.getElementById('proofRejectBookingId').value = bookingId;

            if (status === 'paid') {
                document.getElementById('proofStatusText').innerText = 'Sudah Lunas';
                document.getElementById('proofStatusText').className = 'font-semibold text-emerald-600';
                document.getElementById('proofActionPending').classList.add('hidden');
                document.getElementById('proofActionPaid').classList.remove('hidden');
            } else {
                document.getElementById('proofStatusText').innerText = 'Menunggu Validasi';
                document.getElementById('proofStatusText').className = 'font-semibold text-amber-600';
                document.getElementById('proofActionPending').classList.remove('hidden');
                document.getElementById('proofActionPaid').classList.add('hidden');
            }

            document.getElementById('viewProofModal').classList.remove('hidden');
        }

        function closeProofModal() {
            document.getElementById('viewProofModal').classList.add('hidden');
        }

        function openReviewClaimModal(claimId) {
            const claim = claimsData.find(c => c.id == claimId);
            if (!claim) return;

            const claimCode = "#CLM-" + String(claim.id).padStart(4, '0');
            const orderCode = "#ODR-" + String(claim.booking_id).padStart(4, '0');

            document.getElementById('claimModalSubtitle').innerText = `${claimCode} • Diajukan: ${claim.created_at}`;
            document.getElementById('claimCustomerName').innerText = claim.customer_name;
            document.getElementById('claimCustomerPhone').innerText = claim.customer_phone;
            document.getElementById('claimGearInfo').innerText = `${claim.gear_name} (${claim.gear_type})`;
            document.getElementById('claimOrderCode').innerText = orderCode;
            document.getElementById('claimCategoryBadge').innerText = `Kategori: ${claim.claim_category}`;
            document.getElementById('claimDescriptionText').innerText = claim.description || '-';

            document.getElementById('reviewClaimIdInput').value = claim.id;
            document.getElementById('claimStatusSelect').value = claim.status || 'Under Review';
            document.getElementById('claimResolutionInput').value = claim.resolution || '';
            document.getElementById('claimAdminNotesInput').value = claim.admin_notes || '';

            const photoElem = document.getElementById('claimPhotoProof');
            if (claim.photo_proof) {
                photoElem.src = claim.photo_proof;
                photoElem.parentElement.classList.remove('hidden');
            } else {
                photoElem.parentElement.classList.add('hidden');
            }

            const cleanPhone = (claim.customer_phone || '').replace(/^0/, '62').replace(/[^0-9]/g, '');
            const waText = encodeURIComponent(`Halo Kak ${claim.customer_name}, kami dari Admin OutdoorLaundry ingin mengonfirmasi pengajuan klaim garansi ${claimCode} untuk pesanan ${orderCode}.`);
            document.getElementById('claimWaLink').href = `https://wa.me/${cleanPhone}?text=${waText}`;

            document.getElementById('reviewClaimModal').classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function closeReviewClaimModal() {
            document.getElementById('reviewClaimModal').classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        function applyResolutionPreset(val) {
            if (val) {
                document.getElementById('claimResolutionInput').value = val;
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('tab') === 'claims' || urlParams.get('success') === 'claim_updated') {
                switchTab('tab-claims');
            }
        });
    </script>
</body>
</html>
