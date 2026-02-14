<?php
// api/requesters.php - POST API endpoint for creating requests

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Only POST requests are accepted.'
    ]);
    exit();
}

// Database connection
$host = '127.0.0.1';
$dbname = 'final_library';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed: ' . $e->getMessage()
    ]);
    exit();
}

// Get JSON input
$raw_input = file_get_contents('php://input');
$input = json_decode($raw_input, true);

// If JSON parsing failed, try POST data
if (!$input) {
    $input = $_POST;
}

// If still no data, check if it's URL-encoded string
if (!$input && $raw_input) {
    parse_str($raw_input, $input);
}

// Validate required fields
$required_fields = ['requester_id', 'item_name', 'purpose', 'source'];
$missing_fields = [];

foreach ($required_fields as $field) {
    if (!isset($input[$field]) || trim($input[$field]) === '') {
        $missing_fields[] = $field;
    }
}

if (!empty($missing_fields)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Missing required fields: ' . implode(', ', $missing_fields)
    ]);
    exit();
}

// Validate source
$valid_sources = ['clinic', 'library', 'event', 'online', 'in_person', 'phone', 'email'];
if (!in_array($input['source'], $valid_sources)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid source. Must be one of: ' . implode(', ', $valid_sources)
    ]);
    exit();
}

try {
    // Begin transaction
    $pdo->beginTransaction();
    
    $requester_id = $input['requester_id'];
    $item_name = trim($input['item_name']);
    $purpose = trim($input['purpose']);
    $source = $input['source'];
    $request_date = date('Y-m-d H:i:s');
    
    // First, check if requester exists and is active
    $check_requester_sql = "SELECT id, requester_id, first_name, last_name, request_status 
                           FROM requesters 
                           WHERE id = ? AND status = 'active'";
    $check_requester_stmt = $pdo->prepare($check_requester_sql);
    $check_requester_stmt->execute([$requester_id]);
    $requester = $check_requester_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$requester) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Requester not found or is inactive'
        ]);
        exit();
    }
    
    // Check if requester already has a pending or approved request
    $check_sql = "SELECT request_status FROM requesters 
                  WHERE id = ? AND request_status IN ('pending', 'approved')";
    $check_stmt = $pdo->prepare($check_sql);
    $check_stmt->execute([$requester_id]);
    $existing_request = $check_stmt->fetch();
    
    if ($existing_request) {
        $pdo->rollBack();
        http_response_code(409); // Conflict
        echo json_encode([
            'success' => false,
            'message' => 'This requester already has an active ' . $existing_request['request_status'] . ' request. Please clear the existing request first.',
            'current_status' => $existing_request['request_status']
        ]);
        exit();
    }
    
    // Update the specific requester with new request data
    $sql = "UPDATE requesters SET 
            item_requested = ?,
            request_purpose = ?,
            request_date = ?,
            request_status = 'pending',
            request_source = ?,
            last_request_date = ?,
            fulfillment_date = NULL,
            approval_date = NULL,
            approved_by = NULL,
            request_notes = NULL
            WHERE id = ?";
    
    $stmt = $pdo->prepare($sql);
    $success = $stmt->execute([$item_name, $purpose, $request_date, $source, $request_date, $requester_id]);
    
    if ($success) {
        // Get the updated requester data
        $select_sql = "SELECT id, requester_id, first_name, last_name, requester_display_name, 
                              email, role, department, item_requested, request_purpose, 
                              request_date, request_status, request_source
                       FROM requesters 
                       WHERE id = ?";
        $select_stmt = $pdo->prepare($select_sql);
        $select_stmt->execute([$requester_id]);
        $updated_requester = $select_stmt->fetch(PDO::FETCH_ASSOC);
        
        $pdo->commit();
        
        http_response_code(201); // Created
        echo json_encode([
            'success' => true,
            'message' => 'Request added successfully from ' . ucfirst($source) . '!',
            'data' => [
                'request_id' => $updated_requester['id'],
                'requester_id' => $updated_requester['requester_id'],
                'requester_name' => $updated_requester['requester_display_name'],
                'requester_email' => $updated_requester['email'],
                'requester_role' => $updated_requester['role'],
                'requester_department' => $updated_requester['department'],
                'item_requested' => $updated_requester['item_requested'],
                'purpose' => $updated_requester['request_purpose'],
                'request_date' => $updated_requester['request_date'],
                'status' => $updated_requester['request_status'],
                'source' => $updated_requester['request_source']
            ]
        ]);
    } else {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Error adding request.'
        ]);
    }
    
} catch(PDOException $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
    exit();
}
?>