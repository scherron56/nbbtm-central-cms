<?php
// ministry_api.php
require_once 'config/db.php';
require_once 'include/auth.php'; // Load authentication & session helpers
require_once __DIR__ . '/include/document_binary.php';
require_once __DIR__ . '/include/ministry_document_access.php';

ob_start();

$action = $_REQUEST['action'] ?? '';

try {
    /* ==========================================================================
       1. GET GROUP TYPES (Read-Only)
       ========================================================================== */
    if ($action === 'get_group_types') {
        $result = $db->query("SELECT min_grp_type_id, min_grp_type_desc FROM min_group_type ORDER BY min_grp_type_desc ASC");
        $types = ($result && $result->num_rows > 0) ? $result->fetch_all(MYSQLI_ASSOC) : [];

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'success', 'data' => $types], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /* ==========================================================================
       2. GET ALL COMMITTEES (Read-Only)
       ========================================================================== */
    if ($action === 'get_committees') {
        $filter_type = isset($_GET['filter_type']) && $_GET['filter_type'] !== '' ? (int)$_GET['filter_type'] : '';
        
        if ($filter_type !== '') {
            $stmt = $db->prepare("SELECT c.*, g.min_grp_type_desc 
                                  FROM ministry_committee c 
                                  LEFT JOIN min_group_type g ON c.min_comm_type_id = g.min_grp_type_id 
                                  WHERE c.min_comm_type_id = ? 
                                  ORDER BY c.min_comm_name ASC");
            $stmt->bind_param("i", $filter_type);
            $stmt->execute();
            $result = $stmt->get_result();
            $committees = ($result && $result->num_rows > 0) ? $result->fetch_all(MYSQLI_ASSOC) : [];
            $stmt->close();
        } else {
            $result = $db->query("SELECT c.*, g.min_grp_type_desc 
                                  FROM ministry_committee c 
                                  LEFT JOIN min_group_type g ON c.min_comm_type_id = g.min_grp_type_id 
                                  ORDER BY c.min_comm_name ASC");
            $committees = ($result && $result->num_rows > 0) ? $result->fetch_all(MYSQLI_ASSOC) : [];
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'success', 'data' => $committees], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /* ==========================================================================
       3. GET SINGLE COMMITTEE (Read-Only)
       ========================================================================== */
    if ($action === 'get_committee') {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        
        if ($id > 0) {
            $stmt = $db->prepare("SELECT * FROM ministry_committee WHERE min_comm_id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $data = $result ? $result->fetch_assoc() : null;
            $stmt->close();
            
            ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'success', 'data' => $data]);
        } else {
            ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Invalid ID specified']);
        }
        exit;
    }

    /* ==========================================================================
       4. GET MEMBERS ROSTER (Read-Only)
       ========================================================================== */
    if ($action === 'get_members') {
        $min_comm_id = isset($_GET['min_comm_id']) ? (int)$_GET['min_comm_id'] : 0;
        
        if ($min_comm_id > 0) {
            $stmt = $db->prepare("
                SELECT c.first_name, c.last_name, c.phone_1, c.c_email, r.role_desc 
                FROM member_alliance mm
                JOIN contacts c ON mm.contact_id = c.contact_id
                LEFT JOIN roles r ON mm.role_id = r.role_id
                WHERE mm.min_comm_id = ? AND mm.is_active = 1
                ORDER BY c.last_name ASC, c.first_name ASC
            ");
            $stmt->bind_param("i", $min_comm_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $members = ($result && $result->num_rows > 0) ? $result->fetch_all(MYSQLI_ASSOC) : [];
            $stmt->close();

            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'success', 'data' => $members], JSON_INVALID_UTF8_SUBSTITUTE);
        } else {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Invalid Ministry / Committee ID provided'], JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }

    if ($action === 'get_ministry_documents') {
        $ministryId = (int)($_GET['id'] ?? 0);
        if ($ministryId <= 0) {
            http_response_code(400);
            throw new InvalidArgumentException('Invalid Ministry / Committee ID provided.');
        }
        if (!canViewMinistryDocuments($db, $ministryId)) {
            ob_clean();
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 'error',
                'message' => 'Sign in as an active member of this group or an authorized staff member to view its documents.',
            ]);
            exit;
        }

        $stmt = $db->prepare("
            SELECT document_id, document_short_name, document_name, document_mime, document_size, uploaded_at
            FROM document_lib
            WHERE entity_type = 'ministry' AND entity_id = ?
            ORDER BY uploaded_at DESC, document_id DESC
        ");
        $stmt->bind_param('i', $ministryId);
        $stmt->execute();
        $documents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'success', 'data' => $documents], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action === 'upload_ministry_documents') {
        requireEditor();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            throw new InvalidArgumentException('Document uploads require a POST request.');
        }

        $ministryId = (int)($_POST['min_comm_id'] ?? 0);
        $stmt = $db->prepare('SELECT min_comm_id FROM ministry_committee WHERE min_comm_id = ?');
        $stmt->bind_param('i', $ministryId);
        $stmt->execute();
        $groupExists = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$groupExists) {
            http_response_code(404);
            throw new InvalidArgumentException('Ministry, committee, or operation not found.');
        }

        $files = $_FILES['documents'] ?? null;
        if (!$files || !is_array($files['name'] ?? null)) {
            throw new InvalidArgumentException('Select one or more documents to upload.');
        }
        $fileCount = count($files['name']);
        if ($fileCount < 1 || $fileCount > 10) {
            throw new InvalidArgumentException('Select between 1 and 10 documents per upload.');
        }

        $rawLabel = $_POST['document_label'] ?? '';
        if (!is_string($rawLabel)) {
            throw new InvalidArgumentException('The document label must be text.');
        }
        $label = trim($rawLabel);
        if (mb_strlen($label) > 50) {
            throw new InvalidArgumentException('The document label must be 50 characters or fewer.');
        }

        $allowedMimeTypes = [
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'odt' => 'application/vnd.oasis.opendocument.text',
            'rtf' => 'application/rtf',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
        ];
        $preparedFiles = [];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        for ($i = 0; $i < $fileCount; $i++) {
            $uploadError = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadError !== UPLOAD_ERR_OK) {
                $message = match ($uploadError) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'A selected document exceeds the server upload limit.',
                    UPLOAD_ERR_PARTIAL => 'A selected document was only partially uploaded. Please try again.',
                    UPLOAD_ERR_NO_FILE => 'Select one or more documents to upload.',
                    default => 'A selected document could not be uploaded.',
                };
                throw new InvalidArgumentException($message);
            }

            $originalName = basename(str_replace('\\', '/', (string)$files['name'][$i]));
            $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $temporaryPath = (string)$files['tmp_name'][$i];
            $size = (int)$files['size'][$i];
            if ($originalName === '' || mb_strlen($originalName) > 256 || preg_match('/[\x00-\x1F\x7F]/', $originalName)
                || $size <= 0 || !isset($allowedMimeTypes[$extension])) {
                throw new InvalidArgumentException('Documents must have a filename of 256 characters or fewer and use a supported document format.');
            }

            $detectedMime = $finfo->file($temporaryPath);
            $mimeType = $allowedMimeTypes[$extension];
            $validMimeTypes = match ($extension) {
                'pdf' => ['application/pdf'],
                'png' => ['image/png'],
                'jpg', 'jpeg' => ['image/jpeg'],
                'txt' => ['text/plain'],
                'csv' => ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'],
                'rtf' => ['application/rtf', 'text/rtf', 'text/plain'],
                'doc', 'xls', 'ppt' => [$mimeType, 'application/x-ole-storage', 'application/octet-stream'],
                default => [$mimeType, 'application/zip', 'application/octet-stream'],
            };
            if (!is_uploaded_file($temporaryPath) || !is_string($detectedMime) || !in_array($detectedMime, $validMimeTypes, true)) {
                throw new InvalidArgumentException("The selected file '{$originalName}' does not match its document type.");
            }

            if (in_array($extension, ['docx', 'xlsx', 'pptx', 'odt'], true)) {
                $archive = new ZipArchive();
                if ($archive->open($temporaryPath) !== true) {
                    throw new InvalidArgumentException("The selected file '{$originalName}' is not a valid office document.");
                }
                $requiredEntry = match ($extension) {
                    'docx' => 'word/document.xml',
                    'xlsx' => 'xl/workbook.xml',
                    'pptx' => 'ppt/presentation.xml',
                    'odt' => 'mimetype',
                };
                $validArchive = $archive->locateName($requiredEntry) !== false;
                if ($extension === 'odt' && $validArchive) {
                    $validArchive = $archive->getFromName('mimetype') === 'application/vnd.oasis.opendocument.text';
                }
                $archive->close();
                if (!$validArchive) {
                    throw new InvalidArgumentException("The selected file '{$originalName}' is not a valid office document.");
                }
            }

            $documentData = file_get_contents($temporaryPath);
            if ($documentData === false) {
                throw new RuntimeException("The selected file '{$originalName}' could not be read.");
            }
            if ($extension === 'docx') {
                $documentData = normalizeDocxData($documentData);
            }

            $shortName = $label !== ''
                ? $label
                : mb_substr(pathinfo($originalName, PATHINFO_FILENAME), 0, 50);
            $preparedFiles[] = [
                'short_name' => $shortName,
                'name' => $originalName,
                'mime' => $mimeType,
                'data' => $documentData,
                'size' => strlen($documentData),
            ];
        }

        try {
            $db->begin_transaction();
            foreach ($preparedFiles as $file) {
                $stmt = $db->prepare("
                    INSERT INTO document_lib
                        (entity_type, entity_id, document_short_name, document_name, document_mime, document_size, document_data, uploaded_at)
                    VALUES ('ministry', ?, ?, ?, ?, ?, ?, NOW())
                ");
                $nullData = null;
                $stmt->bind_param('isssib', $ministryId, $file['short_name'], $file['name'], $file['mime'], $file['size'], $nullData);
                if (!$stmt->send_long_data(5, $file['data'])) {
                    throw new RuntimeException('The document data could not be transferred to storage.');
                }
                $stmt->execute();
                $documentId = $db->insert_id;
                $stmt->close();

                $verify = $db->prepare('SELECT OCTET_LENGTH(document_data) AS stored_size FROM document_lib WHERE document_id = ?');
                $verify->bind_param('i', $documentId);
                $verify->execute();
                $storedDocument = $verify->get_result()->fetch_assoc();
                $verify->close();
                if (!$storedDocument || (int)$storedDocument['stored_size'] !== $file['size']) {
                    throw new RuntimeException('A document was truncated while being saved. Please try again.');
                }
            }
            $db->commit();
        } catch (Throwable $exception) {
            $db->rollback();
            throw $exception;
        }

        ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'success', 'message' => count($preparedFiles) . ' document(s) uploaded successfully.']);
        exit;
    }

    if ($action === 'delete_ministry_document') {
        requireEditor();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            throw new InvalidArgumentException('Document deletion requires a POST request.');
        }
        $ministryId = (int)($_POST['min_comm_id'] ?? 0);
        $documentId = (int)($_POST['document_id'] ?? 0);
        if ($ministryId <= 0 || $documentId <= 0) {
            http_response_code(400);
            throw new InvalidArgumentException('Select a valid document.');
        }
        $stmt = $db->prepare("DELETE FROM document_lib WHERE document_id = ? AND entity_type = 'ministry' AND entity_id = ?");
        $stmt->bind_param('ii', $documentId, $ministryId);
        $stmt->execute();
        $deleted = $stmt->affected_rows;
        $stmt->close();
        if ($deleted === 0) {
            http_response_code(404);
            throw new InvalidArgumentException('The selected document was not found for this group.');
        }

        ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'success', 'message' => 'Document deleted successfully.']);
        exit;
    }

    /* ==========================================================================
       5. CREATE OR UPDATE COMMITTEE (Admin Only)
       ========================================================================== */
    if ($action === 'save_committee') {
        requireAdmin(); // Enforce admin permissions

        $comm_id = !empty($_POST['min_comm_id']) ? (int)$_POST['min_comm_id'] : null;
        $type_id = !empty($_POST['min_comm_type_id']) ? (int)$_POST['min_comm_type_id'] : null;
        $name    = trim($_POST['min_comm_name'] ?? '');
        $desc    = trim($_POST['description'] ?? '');
        $mission = trim($_POST['mission_purpose'] ?? '');
        $active  = isset($_POST['is_active']) ? 1 : 0;

        if (empty($name) || empty($type_id)) {
            ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Committee Name and Group Type are required']);
            exit;
        }

        if ($comm_id) {
            $stmt = $db->prepare("UPDATE ministry_committee 
                                  SET min_comm_type_id = ?, min_comm_name = ?, description = ?, mission_purpose = ?, is_active = ? 
                                  WHERE min_comm_id = ?");
            $stmt->bind_param("isssii", $type_id, $name, $desc, $mission, $active, $comm_id);
            $stmt->execute();
            $stmt->close();
            
            ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'success', 'message' => 'Committee updated successfully']);
        } else {
            $stmt = $db->prepare("INSERT INTO ministry_committee (min_comm_type_id, min_comm_name, description, mission_purpose, is_active) 
                                  VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("isssi", $type_id, $name, $desc, $mission, $active);
            $stmt->execute();
            $stmt->close();
            
            ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'success', 'message' => 'Committee added successfully']);
        }
        exit;
    }

    /* ==========================================================================
       6. DELETE COMMITTEE (Admin Only)
       ========================================================================== */
    if ($action === 'delete_committee') {
        requireAdmin(); // Enforce admin permissions

        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

        if ($id > 0) {
            $db->begin_transaction();
            try {
                $documentStmt = $db->prepare("DELETE FROM document_lib WHERE entity_type = 'ministry' AND entity_id = ?");
                $documentStmt->bind_param('i', $id);
                $documentStmt->execute();
                $documentStmt->close();

                $stmt = $db->prepare("DELETE FROM ministry_committee WHERE min_comm_id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
                $db->commit();
            } catch (Throwable $exception) {
                $db->rollback();
                throw $exception;
            }

            ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'success', 'message' => 'Committee deleted successfully']);
        } else {
            ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Invalid ID provided for deletion']);
        }
        exit;
    }

    ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'message' => 'Invalid action requested']);
    exit;

} catch (Throwable $e) {
    ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    $status = http_response_code();
    if ($status < 400) {
        $status = $e instanceof InvalidArgumentException ? 400 : 500;
    }
    http_response_code($status);
    if ($status >= 500) {
        error_log('ministry_api: ' . $e->getMessage());
    }
    $message = $e instanceof InvalidArgumentException
        ? $e->getMessage()
        : 'The request could not be completed.';
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}
?>