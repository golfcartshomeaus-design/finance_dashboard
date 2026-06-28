<?php
require_once 'auth.php';
require_once '../db.php';

$message = '';
$error = '';

// Handle transaction status update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $error = 'Security token mismatch. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $transaction_id = (int)($_POST['transaction_id'] ?? 0);

        if ($action === 'update_status' && $transaction_id > 0) {
            $new_status = $_POST['new_status'] ?? 'pending';

            if (in_array($new_status, ['pending', 'completed', 'failed'])) {
                $stmt = $pdo->prepare("UPDATE transactions SET status = ? WHERE id = ?");
                if ($stmt->execute([$new_status, $transaction_id])) {
                    $message = "Transaction status updated to: " . strtoupper($new_status);
                    file_put_contents('../logs/admin_actions.log', 
                        date('Y-m-d H:i:s') . " | Admin {$_SESSION['username']} updated transaction #$transaction_id to $new_status\n", 
                        FILE_APPEND);
                }
            }
        }

        if ($action === 'add_note' && $transaction_id > 0) {
            $note = trim($_POST['admin_note'] ?? '');
            if (!empty($note)) {
                $stmt = $pdo->prepare("UPDATE transactions SET t_note = CONCAT(IFNULL(t_note, ''), '\n[ADMIN NOTE - " . date('Y-m-d H:i:s') . "] " . htmlspecialchars($note) . "') WHERE id = ?");
                if ($stmt->execute([$transaction_id])) {
                    $message = "Note added successfully!";
                    file_put_contents('../logs/admin_actions.log', 
                        date('Y-m-d H:i:s') . " | Admin {$_SESSION['username']} added note to transaction #$transaction_id\n", 
                        FILE_APPEND);
                }
            }
        }
    }
}

// Get filters
$status_filter = $_GET['status'] ?? '';
$type_filter = $_GET['type'] ?? '';
$sort_by = $_GET['sort'] ?? 'created_at';
$sort_order = $_GET['order'] ?? 'DESC';
$page = (int)($_GET['page'] ?? 1);
$per_page = 25;
$offset = ($page - 1) * $per_page;

// Build query
$where_clauses = [];
$params = [];

if (!empty($status_filter)) {
    $where_clauses[] = "t.status = ?";
    $params[] = $status_filter;
}

if (!empty($type_filter)) {
    $where_clauses[] = "t.t_type = ?";
    $params[] = $type_filter;
}

$where_clause = !empty($where_clauses) ? " WHERE " . implode(" AND ", $where_clauses) : "";

// Count total
$count_query = "SELECT COUNT(*) as count FROM transactions t" . $where_clause;
$stmt = $pdo->prepare($count_query);
$stmt->execute($params);
$total = $stmt->fetch()['count'];
$pages = ceil($total / $per_page);

// Valid sort columns
$valid_sorts = ['id', 't_id', 'amount', 'status', 't_type', 'created_at'];
$sort_by = in_array($sort_by, $valid_sorts) ? $sort_by : 'created_at';
$sort_order = strtoupper($sort_order) === 'ASC' ? 'ASC' : 'DESC';

// Get transactions
$query = "
    SELECT t.*, a.account_identifier, u.username, u.email
    FROM transactions t
    JOIN accounts a ON t.account_id = a.id
    JOIN users u ON a.user_id = u.id
    " . $where_clause . "
    ORDER BY t." . $sort_by . " " . $sort_order . "
    LIMIT ? OFFSET ?
";

$stmt = $pdo->prepare($query);
$params[] = $per_page;
$params[] = $offset;
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// Get statistics
$stats = [];
$stmt = $pdo->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
        SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END) as completed_volume
    FROM transactions
");
$stats = $stmt->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaction Management - Admin Panel</title>
    <link rel="stylesheet" href="../assets/admin-style.css">
    <style>
        .filters-section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-weight: 600;
            font-size: 13px;
            margin-bottom: 5px;
            color: #333;
        }

        .filter-group select, .filter-group input {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 13px;
        }

        .filter-buttons {
            display: flex;
            gap: 10px;
        }

        .btn-filter {
            padding: 10px 20px;
            background: #00bcd4;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            transition: 0.3s;
        }

        .btn-filter:hover { background: #0097a7; }

        .btn-reset {
            padding: 10px 20px;
            background: #f0f0f0;
            color: #333;
            border: 1px solid #ddd;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            transition: 0.3s;
        }

        .btn-reset:hover { background: #e0e0e0; }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            border-left: 4px solid #00bcd4;
        }

        .stat-card.success { border-left-color: #28a745; }
        .stat-card.warning { border-left-color: #ffc107; }
        .stat-card.danger { border-left-color: #dc3545; }

        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: #1a1a2e;
        }

        .stat-label {
            font-size: 12px;
            color: #999;
            margin-top: 5px;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }

        .modal.active { display: block; }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 30px;
            border-radius: 8px;
            width: 90%;
            max-width: 600px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
        }

        .close-modal {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }

        .close-modal:hover { color: black; }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
        }

        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }

        .btn-group {
            display: flex;
            gap: 10px;
            justify-content: center;
        }

        .btn-primary {
            background: #00bcd4;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
        }

        .btn-primary:hover { background: #0097a7; }

        .btn-secondary {
            background: #f0f0f0;
            color: #333;
            padding: 10px 20px;
            border: 1px solid #ddd;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
        }

        .btn-secondary:hover { background: #e0e0e0; }

        .action-buttons {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }

        .btn-sm {
            padding: 6px 10px;
            font-size: 11px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            transition: 0.3s;
        }

        .btn-update { background: #17a2b8; color: white; }
        .btn-update:hover { background: #138496; }

        .btn-note { background: #6c757d; color: white; }
        .btn-note:hover { background: #5a6268; }

        .sort-indicator {
            font-size: 12px;
            margin-left: 5px;
        }

        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 20px;
        }

        .pagination a, .pagination span {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-decoration: none;
            color: #00bcd4;
        }

        .pagination a:hover { background: #f0f0f0; }
        .pagination .active { background: #00bcd4; color: white; }

        .transaction-detail {
            background: #f8f9fa;
            padding: 12px;
            border-radius: 4px;
            margin: 10px 0;
            font-size: 13px;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }

        .detail-label { font-weight: 600; }
    </style>
</head>
<body>

<nav class="navbar">
    <div class="navbar-left">
        <div class="brand">🔐 TrustPay Admin</div>
    </div>
    <ul class="nav-menu">
        <li><a href="dashboard.php">Dashboard</a></li>
        <li><a href="users.php">Users</a></li>
        <li><a href="wallets.php">Wallets</a></li>
        <li><a href="transactions.php" class="active">Transactions</a></li>
    </ul>
    <div class="navbar-right">
        <div class="user-info">
            Admin: <strong><?php echo htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8'); ?></strong>
        </div>
        <a href="logout.php" class="logout-btn">Logout</a>
    </div>
</nav>

<div class="container">
    <h1 class="page-title">💳 Transaction Management</h1>

    <?php if ($message): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-value"><?php echo $stats['total']; ?></div>
            <div class="stat-label">Total Transactions</div>
        </div>
        <div class="stat-card success">
            <div class="stat-value"><?php echo $stats['completed']; ?></div>
            <div class="stat-label">Completed</div>
        </div>
        <div class="stat-card warning">
            <div class="stat-value"><?php echo $stats['pending']; ?></div>
            <div class="stat-label">Pending</div>
        </div>
        <div class="stat-card danger">
            <div class="stat-value"><?php echo $stats['failed']; ?></div>
            <div class="stat-label">Failed</div>
        </div>
        <div class="stat-card">
            <div class="stat-value">$<?php echo number_format($stats['completed_volume'], 2); ?></div>
            <div class="stat-label">Completed Volume</div>
        </div>
    </div>

    <!-- Filters -->
    <div class="filters-section">
        <h3 style="margin-top: 0;">🔍 Filters & Sort</h3>
        <form method="GET" style="display: contents;">
            <div class="filter-row">
                <div class="filter-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="">All Statuses</option>
                        <option value="pending" <?php echo ($status_filter === 'pending') ? 'selected' : ''; ?>>Pending</option>
                        <option value="completed" <?php echo ($status_filter === 'completed') ? 'selected' : ''; ?>>Completed</option>
                        <option value="failed" <?php echo ($status_filter === 'failed') ? 'selected' : ''; ?>>Failed</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Type</label>
                    <select name="type">
                        <option value="">All Types</option>
                        <option value="deposit" <?php echo ($type_filter === 'deposit') ? 'selected' : ''; ?>>Deposit</option>
                        <option value="withdrawal" <?php echo ($type_filter === 'withdrawal') ? 'selected' : ''; ?>>Withdrawal</option>
                        <option value="payment" <?php echo ($type_filter === 'payment') ? 'selected' : ''; ?>>Payment</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Sort By</label>
                    <select name="sort">
                        <option value="created_at" <?php echo ($sort_by === 'created_at') ? 'selected' : ''; ?>>Date</option>
                        <option value="amount" <?php echo ($sort_by === 'amount') ? 'selected' : ''; ?>>Amount</option>
                        <option value="status" <?php echo ($sort_by === 'status') ? 'selected' : ''; ?>>Status</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Order</label>
                    <select name="order">
                        <option value="DESC" <?php echo ($sort_order === 'DESC') ? 'selected' : ''; ?>>Newest First</option>
                        <option value="ASC" <?php echo ($sort_order === 'ASC') ? 'selected' : ''; ?>>Oldest First</option>
                    </select>
                </div>
            </div>

            <div class="filter-buttons">
                <button type="submit" class="btn-filter">🔎 Apply Filters</button>
                <a href="transactions.php" class="btn-reset">🔄 Reset</a>
            </div>
        </form>
    </div>

    <!-- Transactions Table -->
    <div class="card">
        <div class="card-title">📋 Transactions (<?php echo $total; ?> total)</div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Transaction ID</th>
                        <th>Amount</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>User</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $txn): ?>
                    <tr>
                        <td><?php echo $txn['id']; ?></td>
                        <td><small><?php echo htmlspecialchars(substr($txn['t_id'], 0, 12), ENT_QUOTES, 'UTF-8'); ?>...</small></td>
                        <td><strong>$<?php echo number_format($txn['amount'], 2); ?></strong></td>
                        <td><?php echo ucfirst($txn['t_type']); ?></td>
                        <td>
                            <?php 
                            $status_class = 'badge-pending';
                            if ($txn['status'] === 'completed') $status_class = 'badge-success';
                            if ($txn['status'] === 'failed') $status_class = 'badge-failed';
                            ?>
                            <span class="badge <?php echo $status_class; ?>"><?php echo ucfirst($txn['status']); ?></span>
                        </td>
                        <td><?php echo htmlspecialchars($txn['username'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo date('M d, Y H:i', strtotime($txn['created_at'])); ?></td>
                        <td>
                            <div class="action-buttons">
                                <button class="btn-sm btn-update" onclick="openUpdateModal(<?php echo $txn['id']; ?>, '<?php echo $txn['status']; ?>')">Update</button>
                                <button class="btn-sm btn-note" onclick="openNoteModal(<?php echo $txn['id']; ?>, '<?php echo htmlspecialchars($txn['t_id'], ENT_QUOTES, 'UTF-8'); ?>')">Note</button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($pages > 1): ?>
        <div class="pagination">
            <?php for ($i = 1; $i <= $pages; $i++): ?>
                <a href="?page=<?php echo $i; ?>&status=<?php echo urlencode($status_filter); ?>&type=<?php echo urlencode($type_filter); ?>&sort=<?php echo urlencode($sort_by); ?>&order=<?php echo urlencode($sort_order); ?>"
                   class="<?php echo ($i === $page) ? 'active' : ''; ?>">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Update Status Modal -->
<div id="updateModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeUpdateModal()">&times;</span>
        <h2>Update Transaction Status</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
            <input type="hidden" name="action" value="update_status">
            <input type="hidden" name="transaction_id" id="modal_txn_id" value="">

            <div class="form-group">
                <label>New Status</label>
                <select name="new_status" required>
                    <option value="pending">Pending</option>
                    <option value="completed">Completed</option>
                    <option value="failed">Failed</option>
                </select>
            </div>

            <div class="btn-group">
                <button type="submit" class="btn-primary">Update Status</button>
                <button type="button" class="btn-secondary" onclick="closeUpdateModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- Add Note Modal -->
<div id="noteModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeNoteModal()">&times;</span>
        <h2>Add Admin Note</h2>
        <div class="transaction-detail">
            <div class="detail-row">
                <span class="detail-label">Transaction ID:</span>
                <span id="modal_note_txn_id"></span>
            </div>
        </div>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
            <input type="hidden" name="action" value="add_note">
            <input type="hidden" name="transaction_id" id="modal_note_txn_id_hidden" value="">

            <div class="form-group">
                <label>Admin Note</label>
                <textarea name="admin_note" placeholder="Enter your note here..." required></textarea>
            </div>

            <div class="btn-group">
                <button type="submit" class="btn-primary">Add Note</button>
                <button type="button" class="btn-secondary" onclick="closeNoteModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
function openUpdateModal(transactionId, currentStatus) {
    document.getElementById('modal_txn_id').value = transactionId;
    document.querySelector('#updateModal select').value = currentStatus;
    document.getElementById('updateModal').classList.add('active');
}

function closeUpdateModal() {
    document.getElementById('updateModal').classList.remove('active');
}

function openNoteModal(transactionId, transactionIdDisplay) {
    document.getElementById('modal_note_txn_id').textContent = transactionIdDisplay;
    document.getElementById('modal_note_txn_id_hidden').value = transactionId;
    document.getElementById('noteModal').classList.add('active');
}

function closeNoteModal() {
    document.getElementById('noteModal').classList.remove('active');
}

window.onclick = function(event) {
    const updateModal = document.getElementById('updateModal');
    const noteModal = document.getElementById('noteModal');
    if (event.target === updateModal) {
        updateModal.classList.remove('active');
    }
    if (event.target === noteModal) {
        noteModal.classList.remove('active');
    }
}
</script>

</body>
</html>
