<?php
// requesters.php - Complete requests management page

// Database connection
$host = '127.0.0.1';
$dbname = 'final_library';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Handle form submissions
$message = '';
$message_type = '';

// Add new request
if (isset($_POST['add_request'])) {
    $requester_id = $_POST['requester_id'];
    $item_name = $_POST['item_name'];
    $purpose = $_POST['purpose'];
    $source = $_POST['source'];
    $request_date = date('Y-m-d H:i:s');
    
    // First check if requester already has a pending or approved request
    $check_sql = "SELECT request_status FROM requesters WHERE id = ? AND request_status IN ('pending', 'approved')";
    $check_stmt = $pdo->prepare($check_sql);
    $check_stmt->execute([$requester_id]);
    $existing_request = $check_stmt->fetch();
    
    if ($existing_request) {
        $message = "This requester already has an active " . $existing_request['request_status'] . " request. Please clear the existing request first.";
        $message_type = "danger";
    } else {
        // Update the specific requester with new request data
        $sql = "UPDATE requesters SET 
                item_requested = ?,
                request_purpose = ?,
                request_date = ?,
                request_status = 'pending',
                request_source = ?,
                last_request_date = ?,
                fulfillment_date = NULL,
                approval_date = NULL
                WHERE id = ?";
        
        $stmt = $pdo->prepare($sql);
        
        if ($stmt->execute([$item_name, $purpose, $request_date, $source, $request_date, $requester_id])) {
            $message = "Request added successfully from " . ucfirst($source) . "!";
            $message_type = "success";
        } else {
            $message = "Error adding request.";
            $message_type = "danger";
        }
    }
}

// Update request status
if (isset($_POST['update_status'])) {
    $requester_id = $_POST['requester_id'];
    $status = $_POST['status'];
    $fulfillment_date = ($status == 'fulfilled') ? date('Y-m-d H:i:s') : null;
    $approval_date = ($status == 'approved') ? date('Y-m-d H:i:s') : null;
    
    $sql = "UPDATE requesters SET 
            request_status = ?, 
            fulfillment_date = ?,
            approval_date = ?
            WHERE id = ?";
    
    $stmt = $pdo->prepare($sql);
    
    if ($stmt->execute([$status, $fulfillment_date, $approval_date, $requester_id])) {
        $message = "Request status updated!";
        $message_type = "success";
    } else {
        $message = "Error updating status.";
        $message_type = "danger";
    }
}

// Clear request
if (isset($_GET['clear'])) {
    $requester_id = $_GET['clear'];
    $sql = "UPDATE requesters SET 
            item_requested = NULL,
            request_purpose = NULL,
            request_date = NULL,
            request_status = NULL,
            fulfillment_date = NULL,
            approval_date = NULL,
            request_source = NULL,
            approved_by = NULL,
            request_notes = NULL
            WHERE id = ?";
    
    $stmt = $pdo->prepare($sql);
    
    if ($stmt->execute([$requester_id])) {
        $message = "Request cleared successfully!";
        $message_type = "success";
    } else {
        $message = "Error clearing request.";
        $message_type = "danger";
    }
}

// Filter by source
$source_filter = isset($_GET['source']) ? $_GET['source'] : 'all';

// Get all requesters with their requests
$sql = "
    SELECT id, requester_id, first_name, last_name, requester_display_name, email, role, department,
           item_requested, request_purpose, request_date, request_status, 
           fulfillment_date, approval_date, priority, item_category, request_source
    FROM requesters 
    WHERE status = 'active'";

// Apply source filter
if ($source_filter != 'all') {
    $sql .= " AND request_source = '" . $source_filter . "'";
}

$sql .= " ORDER BY 
        CASE WHEN request_status = 'pending' THEN 0 ELSE 1 END,
        request_date DESC";

$requesters = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Get all requesters for dropdown (only those without active requests)
$dropdown_requesters = $pdo->query("
    SELECT id, requester_id, first_name, last_name, requester_display_name, email, role, department, request_status
    FROM requesters 
    WHERE status = 'active' 
    AND (request_status IS NULL OR request_status = 'rejected' OR request_status = 'fulfilled')
    ORDER BY requester_display_name
")->fetchAll(PDO::FETCH_ASSOC);

// Get statistics by source
$stats_by_source = $pdo->query("
    SELECT 
        request_source,
        COUNT(*) as total,
        SUM(CASE WHEN request_status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN request_status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN request_status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN request_status = 'fulfilled' THEN 1 ELSE 0 END) as fulfilled
    FROM requesters 
    WHERE request_status IS NOT NULL AND request_source IS NOT NULL
    GROUP BY request_source
")->fetchAll(PDO::FETCH_ASSOC);

// Get overall statistics
$stats = $pdo->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN request_status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN request_status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN request_status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN request_status = 'fulfilled' THEN 1 ELSE 0 END) as fulfilled
    FROM requesters 
    WHERE request_status IS NOT NULL
")->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Multi-Source Requests Management</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            padding: 20px;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .header {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        h1 {
            color: #333;
            margin-bottom: 10px;
        }
        
        .subtitle {
            color: #666;
            font-size: 14px;
        }
        
        .alert {
            padding: 12px 20px;
            border-radius: 4px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .card {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .card-title {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 15px;
            color: #333;
            border-bottom: 2px solid #007bff;
            padding-bottom: 10px;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
            color: #555;
            font-weight: bold;
        }
        
        input[type="text"],
        select,
        textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        
        textarea {
            height: 100px;
            resize: vertical;
        }
        
        button {
            background: #007bff;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
        }
        
        button:hover {
            background: #0056b3;
        }
        
        .source-buttons {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .source-btn {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            color: white;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .source-btn.all {
            background: #6c757d;
        }
        
        .source-btn.clinic {
            background: #28a745;
        }
        
        .source-btn.library {
            background: #007bff;
        }
        
        .source-btn.event {
            background: #fd7e14;
        }
        
        .source-btn:hover {
            opacity: 0.8;
        }
        
        .source-btn.active {
            transform: scale(1.05);
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }
        
        .source-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: bold;
            color: white;
        }
        
        .source-clinic {
            background: #28a745;
        }
        
        .source-library {
            background: #007bff;
        }
        
        .source-event {
            background: #fd7e14;
        }
        
        .table-container {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #f8f9fa;
            padding: 12px;
            text-align: left;
            font-weight: bold;
            color: #333;
            border-bottom: 2px solid #dee2e6;
            position: sticky;
            top: 0;
        }
        
        td {
            padding: 12px;
            border-bottom: 1px solid #dee2e6;
            vertical-align: middle;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
            display: inline-block;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-approved {
            background: #d4edda;
            color: #155724;
        }
        
        .status-rejected {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-fulfilled {
            background: #d1ecf1;
            color: #0c5460;
        }
        
        .no-status {
            background: #e9ecef;
            color: #495057;
        }
        
        .action-form {
            display: inline-block;
            margin-right: 5px;
        }
        
        select.status-select {
            width: 100px;
            padding: 4px;
            font-size: 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        .btn-clear {
            background: #ffc107;
            color: #212529;
            border: none;
            padding: 4px 8px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-clear:hover {
            background: #e0a800;
        }
        
        .filter-section {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 15px;
        }
        
        .filter-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }
        
        .filter-btn {
            background: #e9ecef;
            color: #495057;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
        }
        
        .filter-btn:hover {
            background: #dee2e6;
        }
        
        .filter-btn.active {
            background: #007bff;
            color: white;
        }
        
        .info-text {
            font-size: 12px;
            color: #6c757d;
            margin-top: 4px;
        }
        
        .badge {
            display: inline-block;
            padding: 3px 6px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: bold;
            margin-left: 5px;
        }
        
        .badge-role {
            background: #17a2b8;
            color: white;
        }
        
        .badge-dept {
            background: #6c757d;
            color: white;
        }
        
        .empty-request {
            color: #999;
            font-style: italic;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 15px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .stat-header {
            font-weight: bold;
            margin-bottom: 10px;
            padding-bottom: 5px;
            border-bottom: 2px solid;
        }
        
        .stat-clinic .stat-header {
            color: #28a745;
            border-bottom-color: #28a745;
        }
        
        .stat-library .stat-header {
            color: #007bff;
            border-bottom-color: #007bff;
        }
        
        .stat-event .stat-header {
            color: #fd7e14;
            border-bottom-color: #fd7e14;
        }
        
        .stat-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
            font-size: 14px;
        }
        
        .stat-number {
            font-weight: bold;
        }
        
        .summary-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .summary-item {
            text-align: center;
            padding: 15px;
            border-radius: 4px;
        }

        .requester-option {
            padding: 5px;
        }
        
        .requester-option small {
            color: #666;
            font-size: 11px;
        }
        
        .requester-name {
            font-weight: bold;
            color: #333;
        }
        
        .requester-email {
            font-size: 11px;
            color: #666;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📋 Multi-Source Requests Management System</h1>
            <p class="subtitle">Manage requests from Clinic, Library, and Event Management</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Source Filter Buttons -->
        <div class="source-buttons">
            <a href="?source=all" class="source-btn all <?php echo $source_filter == 'all' ? 'active' : ''; ?>">
                📊 All Sources
            </a>
            <a href="?source=clinic" class="source-btn clinic <?php echo $source_filter == 'clinic' ? 'active' : ''; ?>">
                🏥 Clinic
            </a>
            <a href="?source=library" class="source-btn library <?php echo $source_filter == 'library' ? 'active' : ''; ?>">
                📚 Library
            </a>
            <a href="?source=event" class="source-btn event <?php echo $source_filter == 'event' ? 'active' : ''; ?>">
                🎉 Event Management
            </a>
        </div>

        <!-- Statistics Summary -->
        <div class="stats-grid">
            <!-- Clinic Stats -->
            <div class="stat-card stat-clinic">
                <div class="stat-header">🏥 Clinic</div>
                <?php 
                $clinic_stats = array_filter($stats_by_source, function($s) { return $s['request_source'] == 'clinic'; });
                $clinic_stats = reset($clinic_stats) ?: ['total'=>0, 'pending'=>0, 'approved'=>0, 'rejected'=>0, 'fulfilled'=>0];
                ?>
                <div class="stat-row"><span>Total:</span> <span class="stat-number"><?php echo $clinic_stats['total']; ?></span></div>
                <div class="stat-row"><span>Pending:</span> <span class="stat-number"><?php echo $clinic_stats['pending']; ?></span></div>
                <div class="stat-row"><span>Approved:</span> <span class="stat-number"><?php echo $clinic_stats['approved']; ?></span></div>
                <div class="stat-row"><span>Fulfilled:</span> <span class="stat-number"><?php echo $clinic_stats['fulfilled']; ?></span></div>
            </div>
            
            <!-- Library Stats -->
            <div class="stat-card stat-library">
                <div class="stat-header">📚 Library</div>
                <?php 
                $library_stats = array_filter($stats_by_source, function($s) { return $s['request_source'] == 'library'; });
                $library_stats = reset($library_stats) ?: ['total'=>0, 'pending'=>0, 'approved'=>0, 'rejected'=>0, 'fulfilled'=>0];
                ?>
                <div class="stat-row"><span>Total:</span> <span class="stat-number"><?php echo $library_stats['total']; ?></span></div>
                <div class="stat-row"><span>Pending:</span> <span class="stat-number"><?php echo $library_stats['pending']; ?></span></div>
                <div class="stat-row"><span>Approved:</span> <span class="stat-number"><?php echo $library_stats['approved']; ?></span></div>
                <div class="stat-row"><span>Fulfilled:</span> <span class="stat-number"><?php echo $library_stats['fulfilled']; ?></span></div>
            </div>
            
            <!-- Event Management Stats -->
            <div class="stat-card stat-event">
                <div class="stat-header">🎉 Event Management</div>
                <?php 
                $event_stats = array_filter($stats_by_source, function($s) { return $s['request_source'] == 'event'; });
                $event_stats = reset($event_stats) ?: ['total'=>0, 'pending'=>0, 'approved'=>0, 'rejected'=>0, 'fulfilled'=>0];
                ?>
                <div class="stat-row"><span>Total:</span> <span class="stat-number"><?php echo $event_stats['total']; ?></span></div>
                <div class="stat-row"><span>Pending:</span> <span class="stat-number"><?php echo $event_stats['pending']; ?></span></div>
                <div class="stat-row"><span>Approved:</span> <span class="stat-number"><?php echo $event_stats['approved']; ?></span></div>
                <div class="stat-row"><span>Fulfilled:</span> <span class="stat-number"><?php echo $event_stats['fulfilled']; ?></span></div>
            </div>
        </div>

        <!-- Add New Request Form -->
        <div class="card">
            <div class="card-title">➕ Add New Request</div>
            <form method="POST" id="requestForm">
                <div class="form-group">
                    <label>Select Requester *</label>
                    <select name="requester_id" id="requester_id" required>
                        <option value="">-- Select Requester --</option>
                        <?php foreach ($dropdown_requesters as $requester): ?>
                            <option value="<?php echo $requester['id']; ?>" class="requester-option">
                                <?php echo htmlspecialchars($requester['requester_display_name']); ?> 
                                (<?php echo htmlspecialchars($requester['requester_id']); ?>) - 
                                <?php echo htmlspecialchars($requester['role']); ?>
                                <?php if ($requester['department']): ?>
                                    [<?php echo htmlspecialchars($requester['department']); ?>]
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="info-text">Select a requester from the list (only requesters with no active requests are shown)</div>
                </div>
                
                <div class="form-group">
                    <label>Request Source *</label>
                    <select name="source" id="source" required>
                        <option value="">-- Select Source --</option>
                        <option value="clinic">🏥 Clinic</option>
                        <option value="library">📚 Library</option>
                        <option value="event">🎉 Event Management</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Item Name *</label>
                    <input type="text" name="item_name" id="item_name" placeholder="e.g., Medical equipment, Book, Event supplies, etc." required>
                </div>
                
                <div class="form-group">
                    <label>Purpose *</label>
                    <textarea name="purpose" id="purpose" placeholder="Why is this item needed?" required></textarea>
                </div>
                
                <button type="submit" name="add_request" id="submitBtn">Submit Request</button>
            </form>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <h3>Filter by Status:</h3>
            <div class="filter-buttons">
                <button class="filter-btn active" onclick="filterRequests('all')">All</button>
                <button class="filter-btn" onclick="filterRequests('pending')">Pending</button>
                <button class="filter-btn" onclick="filterRequests('approved')">Approved</button>
                <button class="filter-btn" onclick="filterRequests('rejected')">Rejected</button>
                <button class="filter-btn" onclick="filterRequests('fulfilled')">Fulfilled</button>
                <button class="filter-btn" onclick="filterRequests('no_status')">No Request</button>
            </div>
        </div>

        <!-- Requests List -->
        <div class="card">
            <div class="card-title">📋 Requests List <?php echo $source_filter != 'all' ? '- ' . ucfirst($source_filter) : ''; ?></div>
            
            <?php if (empty($requesters)): ?>
                <p style="text-align: center; color: #666; padding: 20px;">No requesters found.</p>
            <?php else: ?>
                <div class="table-container">
                    <table id="requestsTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Source</th>
                                <th>Requester</th>
                                <th>Role/Dept</th>
                                <th>Item Requested</th>
                                <th>Purpose</th>
                                <th>Request Date</th>
                                <th>Status</th>
                                <th>Fulfillment</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($requesters as $requester): 
                                $status = $requester['request_status'] ?? 'no_status';
                                $source = $requester['request_source'] ?? 'unknown';
                            ?>
                                <tr data-status="<?php echo $status; ?>" data-source="<?php echo $source; ?>">
                                    <td>#<?php echo $requester['id']; ?></td>
                                    <td>
                                        <?php if ($source == 'clinic'): ?>
                                            <span class="source-badge source-clinic">🏥 Clinic</span>
                                        <?php elseif ($source == 'library'): ?>
                                            <span class="source-badge source-library">📚 Library</span>
                                        <?php elseif ($source == 'event'): ?>
                                            <span class="source-badge source-event">🎉 Event</span>
                                        <?php else: ?>
                                            <span class="source-badge" style="background: #6c757d;">❓ Unknown</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="requester-name"><?php echo htmlspecialchars($requester['requester_display_name'] ?? ($requester['first_name'] . ' ' . $requester['last_name'])); ?></div>
                                        <small><?php echo htmlspecialchars($requester['requester_id']); ?></small>
                                        <div class="requester-email"><?php echo htmlspecialchars($requester['email']); ?></div>
                                    </td>
                                    <td>
                                        <span class="badge badge-role"><?php echo htmlspecialchars($requester['role']); ?></span>
                                        <?php if ($requester['department']): ?>
                                            <br>
                                            <small><?php echo htmlspecialchars($requester['department']); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($requester['item_requested']): ?>
                                            <strong><?php echo htmlspecialchars($requester['item_requested']); ?></strong>
                                        <?php else: ?>
                                            <span class="empty-request">No item requested</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($requester['request_purpose']): ?>
                                            <?php echo htmlspecialchars(substr($requester['request_purpose'], 0, 50)) . (strlen($requester['request_purpose']) > 50 ? '...' : ''); ?>
                                        <?php else: ?>
                                            <span class="empty-request">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($requester['request_date']): ?>
                                            <?php echo date('M d, Y', strtotime($requester['request_date'])); ?>
                                            <br>
                                            <small><?php echo date('H:i', strtotime($requester['request_date'])); ?></small>
                                        <?php else: ?>
                                            <span class="empty-request">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($requester['request_status']): ?>
                                            <span class="status-badge status-<?php echo $requester['request_status']; ?>">
                                                <?php echo ucfirst($requester['request_status']); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="status-badge no-status">No Request</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($requester['fulfillment_date']): ?>
                                            <?php echo date('M d, Y', strtotime($requester['fulfillment_date'])); ?>
                                        <?php else: ?>
                                            <span class="empty-request">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($requester['request_status']): ?>
                                            <!-- Update Status Form -->
                                            <form method="POST" class="action-form">
                                                <input type="hidden" name="requester_id" value="<?php echo $requester['id']; ?>">
                                                <select name="status" class="status-select" onchange="this.form.submit()">
                                                    <option value="pending" <?php echo $requester['request_status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                    <option value="approved" <?php echo $requester['request_status'] == 'approved' ? 'selected' : ''; ?>>Approved</option>
                                                    <option value="rejected" <?php echo $requester['request_status'] == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                                    <option value="fulfilled" <?php echo $requester['request_status'] == 'fulfilled' ? 'selected' : ''; ?>>Fulfilled</option>
                                                </select>
                                                <input type="hidden" name="update_status" value="1">
                                            </form>
                                            
                                            <!-- Clear Button -->
                                            <a href="?clear=<?php echo $requester['id']; ?>&source=<?php echo $source_filter; ?>" 
                                               class="btn-clear" 
                                               onclick="return confirm('Are you sure you want to clear this request?')">Clear</a>
                                        <?php else: ?>
                                            <span class="empty-request">No actions</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Overall Summary -->
        <div class="card">
            <div class="card-title">📊 Overall Statistics</div>
            <div class="summary-stats">
                <div class="summary-item" style="background: #f8f9fa;">
                    <div class="stat-number" style="color: #007bff;"><?php echo $stats['total'] ?? 0; ?></div>
                    <div class="stat-label">Total Requests</div>
                </div>
                <div class="summary-item" style="background: #fff3cd;">
                    <div class="stat-number" style="color: #856404;"><?php echo $stats['pending'] ?? 0; ?></div>
                    <div class="stat-label">Pending</div>
                </div>
                <div class="summary-item" style="background: #d4edda;">
                    <div class="stat-number" style="color: #155724;"><?php echo $stats['approved'] ?? 0; ?></div>
                    <div class="stat-label">Approved</div>
                </div>
                <div class="summary-item" style="background: #f8d7da;">
                    <div class="stat-number" style="color: #721c24;"><?php echo $stats['rejected'] ?? 0; ?></div>
                    <div class="stat-label">Rejected</div>
                </div>
                <div class="summary-item" style="background: #d1ecf1;">
                    <div class="stat-number" style="color: #0c5460;"><?php echo $stats['fulfilled'] ?? 0; ?></div>
                    <div class="stat-label">Fulfilled</div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Filter requests by status
        function filterRequests(status) {
            const rows = document.querySelectorAll('#requestsTable tbody tr');
            const buttons = document.querySelectorAll('.filter-btn');
            
            // Update active button
            buttons.forEach(btn => {
                btn.classList.remove('active');
                if (btn.textContent.toLowerCase().includes(status) || 
                    (status === 'all' && btn.textContent === 'All')) {
                    btn.classList.add('active');
                }
            });
            
            // Filter rows
            rows.forEach(row => {
                if (status === 'all') {
                    row.style.display = '';
                } else {
                    const rowStatus = row.getAttribute('data-status');
                    if (rowStatus === status) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                }
            });
        }

        // Auto-hide alerts after 3 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 3000);
    </script>
</body>
</html>