<?php
session_start();
require_once __DIR__ . '/config.php';

// Authentication check
if (!isset($_SESSION['user_id'])) {
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false)) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Sesi berakhir. Silakan login kembali.']);
        exit;
    }
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ==========================================
    // 1. CUSTOMER SUBMIT DAMAGE CLAIM
    // ==========================================
    if ($action === 'create_claim') {
        if ($_SESSION['role'] !== 'customer') {
            header("Location: index.php");
            exit;
        }

        $user_id = $_SESSION['user_id'];
        $booking_id = intval($_POST['booking_id'] ?? 0);
        $claim_category = trim($_POST['claim_category'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($booking_id <= 0 || empty($claim_category) || empty($description)) {
            header("Location: dashboard_customer.php?error=empty_claim_fields");
            exit;
        }

        // Verify booking belongs to this user & fetch gear_id
        $stmt = $pdo->prepare("SELECT id, gear_id, status FROM bookings WHERE id = ? AND user_id = ?");
        $stmt->execute([$booking_id, $user_id]);
        $booking = $stmt->fetch();

        if (!$booking) {
            header("Location: dashboard_customer.php?error=unauthorized");
            exit;
        }

        $gear_id = $booking['gear_id'];

        // Validate Photo Upload
        if (!isset($_FILES['photo_proof']) || $_FILES['photo_proof']['error'] !== UPLOAD_ERR_OK) {
            header("Location: dashboard_customer.php?error=claim_photo_required");
            exit;
        }

        $file = $_FILES['photo_proof'];

        // Check file size (max 5MB)
        if ($file['size'] > 5 * 1024 * 1024) {
            header("Location: dashboard_customer.php?error=file_too_large");
            exit;
        }

        // Check extension
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) {
            header("Location: dashboard_customer.php?error=invalid_format");
            exit;
        }

        // Validate MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($mime, $allowedMimes)) {
            header("Location: dashboard_customer.php?error=invalid_format");
            exit;
        }

        $uploadDir = 'uploads/claims/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filename = 'claim_' . $booking_id . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $destination = $uploadDir . $filename;

        if (move_uploaded_file($file['tmp_name'], $destination)) {
            // Insert claim
            $insertClaim = $pdo->prepare("
                INSERT INTO claims (booking_id, user_id, gear_id, claim_category, description, photo_proof, status) 
                VALUES (?, ?, ?, ?, ?, ?, 'Pending')
            ");
            $insertClaim->execute([$booking_id, $user_id, $gear_id, $claim_category, $description, $destination]);
            $claim_id = $pdo->lastInsertId();

            // Insert tracking log
            $logDesc = "Customer mengajukan klaim garansi (#CLM-" . str_pad($claim_id, 4, '0', STR_PAD_LEFT) . "): Kategori $claim_category. Menunggu investigasi admin.";
            $log = $pdo->prepare("INSERT INTO tracking_logs (booking_id, status, description, photo_proof) VALUES (?, 'Claim Submitted', ?, ?)");
            $log->execute([$booking_id, $logDesc, $destination]);

            header("Location: dashboard_customer.php?success=claim_submitted");
            exit;
        } else {
            header("Location: dashboard_customer.php?error=upload_failed");
            exit;
        }
    }

    // ==========================================
    // 2. ADMIN UPDATE CLAIM STATUS & RESOLUTION
    // ==========================================
    if ($action === 'update_claim' && $_SESSION['role'] === 'admin') {
        $claim_id = intval($_POST['claim_id'] ?? 0);
        $status = $_POST['status'] ?? 'Under Review';
        $admin_notes = trim($_POST['admin_notes'] ?? '');
        $resolution = trim($_POST['resolution'] ?? '');

        if ($claim_id <= 0) {
            header("Location: dashboard_admin.php?error=invalid_claim");
            exit;
        }

        // Fetch claim details
        $stmt = $pdo->prepare("SELECT booking_id, claim_category FROM claims WHERE id = ?");
        $stmt->execute([$claim_id]);
        $claim = $stmt->fetch();

        if (!$claim) {
            header("Location: dashboard_admin.php?error=claim_not_found");
            exit;
        }

        $update = $pdo->prepare("UPDATE claims SET status = ?, admin_notes = ?, resolution = ? WHERE id = ?");
        $update->execute([$status, $admin_notes, $resolution, $claim_id]);

        // Insert tracking log
        $statusLabel = ($status === 'Approved') ? 'Klaim Disetujui' : (($status === 'Rejected') ? 'Klaim Ditolak' : 'Klaim Sedang Diinvestigasi');
        $desc = "Status Klaim #CLM-" . str_pad($claim_id, 4, '0', STR_PAD_LEFT) . " diperbarui menjadi '$statusLabel'. " . ($resolution ? "Solusi: $resolution. " : '') . ($admin_notes ? "Catatan: $admin_notes" : '');

        $log = $pdo->prepare("INSERT INTO tracking_logs (booking_id, status, description) VALUES (?, ?, ?)");
        $log->execute([$claim['booking_id'], 'Claim ' . $status, $desc]);

        header("Location: dashboard_admin.php?success=claim_updated");
        exit;
    }
}

header("Location: index.php");
exit;
?>
