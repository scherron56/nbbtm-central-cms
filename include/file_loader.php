<?php
//file_loader.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/document_binary.php';
require_once __DIR__ . '/ministry_document_access.php';
requireDocumentAccess();

$documentId = isset($_GET['document_id']) ? (int)$_GET['document_id'] : 0;

if ($documentId <= 0) {
    http_response_code(400);
    die('Invalid Document ID.');
}

$scope = isMember() ? " AND entity_type IN ('member', 'ministry')" : '';
$stmt = $db->prepare("SELECT document_name, document_mime, document_size, document_data, entity_type, entity_id FROM document_lib WHERE document_id = ?" . $scope);
$stmt->bind_param("i", $documentId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);
    die('Document not found.');
}

$document = $result->fetch_assoc();
$stmt->close();
if ($document['entity_type'] === 'ministry' && !canViewMinistryDocuments($db, (int)$document['entity_id'])) {
    http_response_code(403);
    exit('You do not have access to this group document.');
}
$docName = $document['document_name'];
$docMime = $document['document_mime'];
$docData = $document['document_data'];
if (isDocxDocument($docName, $docMime)) {
    $docData = normalizeDocxData($docData);
    $docMime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
}

// Render inline for browser previewing
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . ($docMime ?: 'application/octet-stream'));
header('Content-Disposition: inline; filename="' . addcslashes(basename($docName), "\"\\") . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
if ($docData !== null) {
    header('Content-Length: ' . strlen($docData));
}

echo $docData;
exit;