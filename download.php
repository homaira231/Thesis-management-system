<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/helpers.php';

$user = require_login();
$type = $_GET['type'] ?? '';
$id   = (int)($_GET['id'] ?? 0);

if ($id <= 0 || !in_array($type, ['proposal', 'document', 'thesis', 'task'], true)) {
    http_response_code(400);
    exit('Invalid file request.');
}

$filePath = null;
$downloadName = null;
$groupId = null;

if ($type === 'proposal') {
    $stmt = db()->prepare("SELECT p.group_id, p.file_path, p.file_name FROM proposals p WHERE p.id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $groupId = (int)$row['group_id'];
        $filePath = $row['file_path'];
        $downloadName = $row['file_name'];
    }
} elseif ($type === 'document') {
    $stmt = db()->prepare("SELECT d.group_id, d.file_path, d.file_name FROM documents d WHERE d.id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $groupId = (int)$row['group_id'];
        $filePath = $row['file_path'];
        $downloadName = $row['file_name'];
    }
} elseif ($type === 'thesis') {
    $stmt = db()->prepare("SELECT id, final_thesis_path, final_thesis_name FROM research_groups WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $groupId = (int)$row['id'];
        $filePath = $row['final_thesis_path'];
        $downloadName = $row['final_thesis_name'];
    }
} elseif ($type === 'task') {
    $stmt = db()->prepare("SELECT group_id, submission_file_path, submission_file_name FROM tasks WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $groupId = (int)$row['group_id'];
        $filePath = $row['submission_file_path'];
        $downloadName = $row['submission_file_name'];
    }
}

if (!$filePath || !$groupId) {
    http_response_code(404);
    exit('File record not found.');
}

// Privacy & Authorization check
$allowed = false;
if ($user['role'] === 'admin') {
    $allowed = true;
} elseif ($user['role'] === 'student') {
    $chk = db()->prepare("SELECT 1 FROM group_members WHERE group_id = ? AND student_id = ? AND status = 'accepted'");
    $chk->execute([$groupId, $user['id']]);
    $allowed = (bool)$chk->fetchColumn();
} elseif ($user['role'] === 'supervisor') {
    $chk = db()->prepare("SELECT 1 FROM research_groups WHERE id = ? AND supervisor_id = ?");
    $chk->execute([$groupId, $user['id']]);
    $allowed = (bool)$chk->fetchColumn();
} elseif ($user['role'] === 'examiner') {
    $chk = db()->prepare("
        SELECT 1 FROM defense_examiners de
        JOIN defense_schedules ds ON ds.id = de.defense_id
        WHERE ds.group_id = ? AND de.examiner_id = ?
    ");
    $chk->execute([$groupId, $user['id']]);
    $allowed = (bool)$chk->fetchColumn();
}

if (!$allowed) {
    http_response_code(403);
    exit('Access denied: You are not authorized to download this research file.');
}

$fullPath = realpath(UPLOAD_PATH . '/' . $filePath);
$baseUpload = realpath(UPLOAD_PATH);
if (!$fullPath || !$baseUpload || !str_starts_with($fullPath, $baseUpload) || !is_file($fullPath)) {
    http_response_code(404);
    exit('File not found on disk.');
}

log_audit($user['id'], $user['full_name'], $user['role'], 'file_downloaded', $type, $id, $downloadName);

$mime = mime_content_type($fullPath) ?: 'application/octet-stream';
header('Content-Description: File Transfer');
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName ?: basename($fullPath)) . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
exit;
