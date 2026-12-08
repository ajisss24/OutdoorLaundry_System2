<?php
session_start();
require 'config.php';

// Ensure user is logged in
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
    // 1. CUSTOMER UPLOAD BUKTI PEMBAYARAN (QRIS / TRANSFER BANK)
    // ==========================================
    if ($action === 'upload_proof') {
        $booking_id = intval($_POST['booking_id'] ?? 0);
        $user_id = $_SESSION['user_id'];

        if ($booking_id <= 0) {
            header("Location: dashboard_customer.php?error=invalid_order");
            exit;
        }

        // Verify booking belongs to this customer
        $stmt = $pdo->prepare("SELECT id, payment_method, price FROM bookings WHERE id = ? AND user_id = ?");
        $stmt->execute([$booking_id, $user_id]);
        $booking = $stmt->fetch();

        if (!$booking) {
            header("Location: dashboard_customer.php?error=unauthorized");
            exit;
        }

        if (!isset($_FILES['payment_proof']) || $_FILES['payment_proof']['error'] !== UPLOAD_ERR_OK) {
            header("Location: dashboard_customer.php?error=upload_failed");
            exit;
        }

        $file = $_FILES['payment_proof'];

        // Validate file size (max 5MB)
        if ($file['size'] > 5 * 1024 * 1024) {
            header("Location: dashboard_customer.php?error=file_too_large");
            exit;
        }

        // Validate extension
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

        // Ensure directory exists
        $uploadDir = 'uploads/payments/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filename = 'pay_' . $booking_id . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $destination = $uploadDir . $filename;

        if (move_uploaded_file($file['tmp_name'], $destination)) {
            // Update booking with payment proof
            $update = $pdo->prepare("UPDATE bookings SET payment_proof = ? WHERE id = ?");
            $update->execute([$destination, $booking_id]);

            // Add tracking log
            $method = $booking['payment_method'] ?? 'Transfer Bank';
            $log = $pdo->prepare("INSERT INTO tracking_logs (booking_id, status, description, photo_proof) VALUES (?, 'Payment Proof Uploaded', ?, ?)");
            $logDesc = "Bukti pembayaran ($method) berhasil diunggah oleh customer. Menunggu verifikasi admin.";
            $log->execute([$booking_id, $logDesc, $destination]);

            header("Location: dashboard_customer.php?success=payment_uploaded");
            exit;
        } else {
            header("Location: dashboard_customer.php?error=upload_failed");
            exit;
        }
    }

    // ==========================================
    // 2. ADMIN REJECT BUKTI PEMBAYARAN
    // ==========================================
    if ($action === 'reject_payment' && $_SESSION['role'] === 'admin') {
        $booking_id = intval($_POST['booking_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? 'Bukti transfer tidak terbaca atau nominal tidak sesuai.');

        if ($booking_id > 0) {
            // Remove previous proof so customer can re-upload
            $stmt = $pdo->prepare("UPDATE bookings SET payment_proof = NULL, payment_status = 'Unpaid' WHERE id = ?");
            $stmt->execute([$booking_id]);

            // Add tracking log
            $log = $pdo->prepare("INSERT INTO tracking_logs (booking_id, status, description) VALUES (?, 'Payment Rejected', ?)");
            $logDesc = "Bukti pembayaran ditolak oleh admin. Alasan: " . $reason;
            $log->execute([$booking_id, $logDesc]);

            header("Location: dashboard_admin.php?success=payment_rejected");
            exit;
        }
        header("Location: dashboard_admin.php?error=invalid_order");
        exit;
    }
}

header("Location: index.php");
exit;
?>
