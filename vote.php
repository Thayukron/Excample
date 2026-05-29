<?php
// vote.php — รับและบันทึกการโหวต (AJAX endpoint)
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$candidate_id = intval($_POST['candidate_id'] ?? 0);
$category_id  = intval($_POST['category_id'] ?? 0);

if (!$candidate_id || !$category_id) {
    echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ถูกต้อง']);
    exit;
}

$voter_ip      = getClientIP();
$voter_session = session_id();

try {
    // ตรวจสอบว่า candidate และ category มีอยู่จริงและ active
    $stmt = $pdo->prepare("SELECT id FROM candidates WHERE id = ? AND category_id = ? AND is_active = 1");
    $stmt->execute([$candidate_id, $category_id]);
    if (!$stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'ไม่พบผู้สมัครนี้']);
        exit;
    }

    // ตรวจสอบว่าโหวตไปแล้วหรือยัง (1 IP = 1 โหวตต่อ category)
    $stmt = $pdo->prepare("SELECT id FROM votes WHERE category_id = ? AND voter_ip = ?");
    $stmt->execute([$category_id, $voter_ip]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'คุณได้โหวตในหมวดนี้ไปแล้ว']);
        exit;
    }

    // เริ่ม transaction
    $pdo->beginTransaction();

    // บันทึกโหวต
    $stmt = $pdo->prepare("INSERT INTO votes (candidate_id, category_id, voter_ip, voter_session) VALUES (?, ?, ?, ?)");
    $stmt->execute([$candidate_id, $category_id, $voter_ip, $voter_session]);

    // เพิ่มนับ
    $stmt = $pdo->prepare("UPDATE candidates SET vote_count = vote_count + 1 WHERE id = ?");
    $stmt->execute([$candidate_id]);

    $pdo->commit();

    // ดึงคะแนนล่าสุดในหมวด
    $stmt = $pdo->prepare("SELECT id, name, vote_count FROM candidates WHERE category_id = ? AND is_active = 1 ORDER BY vote_count DESC");
    $stmt->execute([$category_id]);
    $results = $stmt->fetchAll();

    $total = array_sum(array_column($results, 'vote_count'));

    echo json_encode([
        'success'  => true,
        'message'  => 'โหวตสำเร็จ! ขอบคุณที่ร่วมโหวต 🎉',
        'results'  => $results,
        'total'    => $total,
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด กรุณาลองใหม่']);
}
