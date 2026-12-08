<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false)) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Sesi Anda telah berakhir. Silakan login kembali.']);
        exit;
    }
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $rawInput = file_get_contents('php://input');
    $jsonData = json_decode($rawInput, true);

    $action = $_POST['action'] ?? ($jsonData['action'] ?? null);

    // 1. Single Gear Creation (Preserved for backward compatibility)
    if ($action === 'create') {
        $user_id = $_SESSION['user_id'];
        
        // Verify user exists to avoid Integrity Constraint Violation
        $checkUser = $pdo->prepare("SELECT id FROM users WHERE id = ?");
        $checkUser->execute([$user_id]);
        if (!$checkUser->fetch()) {
            session_destroy();
            header("Location: login.php?error=session_invalid");
            exit;
        }

        $name = trim($_POST['name'] ?? '');
        $type = trim($_POST['type'] ?? '');
        $is_gore_tex = isset($_POST['is_gore_tex']) ? 1 : 0;
        $notes = trim($_POST['notes'] ?? '');

        if ($name === '' || $type === '') {
            header("Location: dashboard_customer.php?error=empty_fields");
            exit;
        }

        $stmt = $pdo->prepare("INSERT INTO gears (user_id, name, type, is_gore_tex, notes) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $name, $type, $is_gore_tex, $notes]);

        header("Location: dashboard_customer.php?success=gear_added");
        exit;
    }

    // 2. Batch Gear Creation (Tambah Banyak Gear)
    if ($action === 'create_batch') {
        header('Content-Type: application/json; charset=utf-8');
        $user_id = $_SESSION['user_id'];

        // Verify user exists
        $checkUser = $pdo->prepare("SELECT id FROM users WHERE id = ?");
        $checkUser->execute([$user_id]);
        if (!$checkUser->fetch()) {
            session_destroy();
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'message' => 'Sesi tidak valid. Silakan login kembali.'
            ]);
            exit;
        }

        // Get items from JSON payload or standard POST array
        $items = [];
        if (!empty($jsonData['gears']) && is_array($jsonData['gears'])) {
            $items = $jsonData['gears'];
        } elseif (!empty($_POST['gears']) && is_array($_POST['gears'])) {
            $items = $_POST['gears'];
        }

        if (empty($items)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Tidak ada item gear yang dikirim untuk disimpan.'
            ]);
            exit;
        }

        // Validate each item individually
        $validatedItems = [];
        $errors = [];

        foreach ($items as $idx => $item) {
            $itemNum = $idx + 1;
            $name = isset($item['name']) ? trim($item['name']) : '';
            $type = isset($item['type']) ? trim($item['type']) : '';
            $is_gore_tex = (!empty($item['is_gore_tex']) && ($item['is_gore_tex'] == 1 || $item['is_gore_tex'] === true || $item['is_gore_tex'] === '1')) ? 1 : 0;
            $notes = isset($item['notes']) ? trim($item['notes']) : '';

            if ($name === '') {
                $errors[] = "Item #{$itemNum}: Nama gear wajib diisi.";
            }
            if ($type === '') {
                $errors[] = "Item #{$itemNum}: Tipe gear wajib dipilih.";
            }

            $validatedItems[] = [
                'name' => $name,
                'type' => $type,
                'is_gore_tex' => $is_gore_tex,
                'notes' => $notes
            ];
        }

        if (!empty($errors)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => implode(' ', $errors),
                'errors' => $errors
            ]);
            exit;
        }

        // Process batch insertion within a Database Transaction
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO gears (user_id, name, type, is_gore_tex, notes) VALUES (?, ?, ?, ?, ?)");
            foreach ($validatedItems as $item) {
                $stmt->execute([
                    $user_id,
                    $item['name'],
                    $item['type'],
                    $item['is_gore_tex'],
                    $item['notes']
                ]);
            }

            $pdo->commit();

            echo json_encode([
                'success' => true,
                'message' => "Berhasil menambahkan " . count($validatedItems) . " gear ke koleksi Anda.",
                'count' => count($validatedItems)
            ]);
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menyimpan gear: ' . $e->getMessage()
            ]);
            exit;
        }
    }

    // 3. Edit / Update Gear
    if ($action === 'update') {
        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false);
        $user_id = $_SESSION['user_id'];
        $gear_id = $_POST['gear_id'] ?? ($jsonData['gear_id'] ?? null);

        if (!$gear_id) {
            if ($isAjax) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'ID Gear tidak ditemukan.']);
                exit;
            }
            header("Location: dashboard_customer.php?error=gear_not_found");
            exit;
        }

        // Verify gear ownership
        $stmt = $pdo->prepare("SELECT id FROM gears WHERE id = ? AND user_id = ?");
        $stmt->execute([$gear_id, $user_id]);
        if (!$stmt->fetch()) {
            if ($isAjax) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki akses ke gear ini.']);
                exit;
            }
            header("Location: dashboard_customer.php?error=unauthorized");
            exit;
        }

        $name = trim($_POST['name'] ?? ($jsonData['name'] ?? ''));
        $type = trim($_POST['type'] ?? ($jsonData['type'] ?? ''));
        $is_gore_tex = isset($_POST['is_gore_tex']) || !empty($jsonData['is_gore_tex']) ? 1 : 0;
        $notes = trim($_POST['notes'] ?? ($jsonData['notes'] ?? ''));

        if ($name === '' || $type === '') {
            if ($isAjax) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Nama dan jenis gear wajib diisi.']);
                exit;
            }
            header("Location: dashboard_customer.php?error=empty_fields");
            exit;
        }

        $updateStmt = $pdo->prepare("UPDATE gears SET name = ?, type = ?, is_gore_tex = ?, notes = ? WHERE id = ? AND user_id = ?");
        $updateStmt->execute([$name, $type, $is_gore_tex, $notes, $gear_id, $user_id]);

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'message' => 'Gear berhasil diperbarui!']);
            exit;
        }

        header("Location: dashboard_customer.php?success=gear_updated");
        exit;
    }

    // 4. Delete Gear
    if ($action === 'delete') {
        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false);
        $user_id = $_SESSION['user_id'];
        $gear_id = $_POST['gear_id'] ?? ($jsonData['gear_id'] ?? null);

        if (!$gear_id) {
            if ($isAjax) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'ID Gear tidak ditemukan.']);
                exit;
            }
            header("Location: dashboard_customer.php?error=gear_not_found");
            exit;
        }

        // Verify gear ownership
        $stmt = $pdo->prepare("SELECT id, name FROM gears WHERE id = ? AND user_id = ?");
        $stmt->execute([$gear_id, $user_id]);
        $gear = $stmt->fetch();
        if (!$gear) {
            if ($isAjax) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki akses ke gear ini.']);
                exit;
            }
            header("Location: dashboard_customer.php?error=unauthorized");
            exit;
        }

        // Check if gear is in active bookings
        $chkStmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE gear_id = ? AND status NOT IN ('Selesai', 'Selesai Sepenuhnya', 'Dibatalkan')");
        $chkStmt->execute([$gear_id]);
        if ($chkStmt->fetchColumn() > 0) {
            if ($isAjax) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Gear tidak dapat dihapus karena masih terikat dalam pesanan aktif.']);
                exit;
            }
            header("Location: dashboard_customer.php?error=gear_active_order");
            exit;
        }

        $delStmt = $pdo->prepare("DELETE FROM gears WHERE id = ? AND user_id = ?");
        $delStmt->execute([$gear_id, $user_id]);

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'message' => 'Gear berhasil dihapus.']);
            exit;
        }

        header("Location: dashboard_customer.php?success=gear_deleted");
        exit;
    }
}
?>
