<?php
require_once 'auth.php';
require_once '../db.php';

// Get system summary statistics
$stats = [];

// Total users
$stmt = $pdo->query("SELECT COUNT(*) as count FROM users");
$stats['total_users'] = $stmt->fetch()['count'];

// Active users
$stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE status = 'active'");
$stats['active_users'] = $stmt->fetch()['count'];

// Total accounts
$stmt = $pdo->query("SELECT COUNT(*) as count FROM accounts");
$stats['total_accounts'] = $stmt->fetch()['count'];

// Total transactions
$stmt = $pdo->query("SELECT COUNT(*) as count FROM transactions");
$stats['total_transactions'] = $stmt->fetch()['count'];

// Pending transactions count
$stmt = $pdo->query("SELECT COUNT(*) as count FROM transactions WHERE status = 'pending'");
$stats['pending_transactions'] = $stmt->fetch()['count'];

// Failed transactions count
$stmt = $pdo->query("SELECT COUNT(*) as count FROM transactions WHERE status = 'failed'");
$stats['failed_transactions'] = $stmt->fetch()['count'];

// Total transaction volume
$stmt = $pdo->query("SELECT SUM(amount) as total FROM transactions WHERE status = 'completed'");
$result = $stmt->fetch();
$stats['total_volume'] = $result['total'] ?? 0;

// Get latest transactions
$stmt = $pdo->query("
    SELECT t.id, t.t_id, t.amount, t.t_type, t.status, t.created_at, 
           a.account_identifier, u.username, u.email
    FROM transactions t
    JOIN accounts a ON t.account_id = a.id
    JOIN users u ON a.user_id = u.id
    ORDER BY t.created_at DESC
    LIMIT 10
");
$latest_transactions = $stmt->fetchAll();

// Get latest user activities
$stmt = $pdo->query("
    SELECT u.id, u.username, u.email, u.created_at, u.status
    FROM users u
    ORDER BY u.created_at DESC
    LIMIT 8
");
$latest_users = $stmt->fetchAll();

// System health check
$stmt = $pdo->query("SELECT COUNT(*) as inactive FROM accounts WHERE status = 'inactive'");
$inactive_accounts = $stmt->fetch()['inactive'];

$stmt = $pdo->query("SELECT COUNT(*) as need_action FROM accounts WHERE status = 'need_action'");
$need_action_accounts = $stmt->fetch()['need_action'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - System Overview</title>
    <link rel="stylesheet" href="../assets/admin-style.css">
</head>
<body>

<nav class="navbar">
    <div class="navbar-left">
        <div class="brand">🔐 TrustPay Admin</div>
    </div>
    <ul class="nav-menu">
        <li><a href="dashboard.php" class="active">Dashboard</a></li>
        <li><a href="users.php">Users</a></li>
        <li><a href="wallets.php">Wallets</a></li>
        <li><a href="transactions.php">Transactions</a></li>
    </ul>
    <div class="navbar-right">
        <div class="user-info">
            Admin: <strong><?php echo htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8'); ?></strong>
        </div>
        <a href="logout.php" class="logout-btn">Logout</a>
    </div>
</nav>

<div class="container">
    <h1 class="page-title">📊 System Dashboard</h1>

    <!-- Statistics Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Total Users</div>
            <div class="stat-value"><?php echo $stats['total_users']; ?></div>
            <div class="stat-note">Active: <?php echo $stats['active_users']; ?></div>
        </div>

        <div class="stat-card success">
            <div class="stat-label">Total Accounts</div>
            <div class="stat-value"><?php echo $stats['total_accounts']; ?></div>
            <div class="stat-note">Across all users</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Total Transactions</div>
            <div class="stat-value"><?php echo $stats['total_transactions']; ?></div>
            <div class="stat-note">All time records</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Transaction Volume</div>
            <div class="stat-value">$<?php echo number_format($stats['total_volume'], 2); ?></div>
            <div class="stat-note">Completed transactions</div>
        </div>

        <div class="stat-card warning">
            <div class="stat-label">Pending Transactions</div>
            <div class="stat-value"><?php echo $stats['pending_transactions']; ?></div>
            <div class="stat-note">⚠️ Awaiting completion</div>
        </div>

        <div class="stat-card alert">
            <div class="stat-label">Failed Transactions</div>
            <div class="stat-value"><?php echo $stats['failed_transactions']; ?></div>
            <div class="stat-note">🔴 Requires attention</div>
        </div>
    </div>

    <!-- Content Grid -->
    <div class="content-grid">
        <!-- Latest Transactions -->
        <div class="card">
            <div class="card-title">📋 Latest Transactions</div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Transaction ID</th>
                            <th>Amount</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($latest_transactions as $txn): ?>
                        <tr>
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
                            <td><?php echo date('M d, Y H:i', strtotime($txn['created_at'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <a href="transactions.php" class="view-all-link">View All Transactions →</a>
        </div>

        <!-- Latest Users -->
        <div class="card">
            <div class="card-title">👥 Latest User Registrations</div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Status</th>
                            <th>Joined</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($latest_users as $user): ?>
                        <tr>
                            <td>
                                <span class="status-indicator <?php echo ($user['status'] === 'active') ? 'status-active' : 'status-inactive'; ?>"></span>
                                <?php echo htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?>
                            </td>
                            <td><small><?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?></small></td>
                            <td><span class="badge badge-active"><?php echo ucfirst($user['status']); ?></span></td>
                            <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <a href="users.php" class="view-all-link">View All Users →</a>
        </div>
    </div>

    <!-- System Health -->
    <div class="card">
        <div class="card-title">🏥 System Health Status</div>
        <div class="system-health">
            <div class="health-item">
                <span>⚠️ Inactive Accounts:</span>
                <strong><?php echo $inactive_accounts; ?></strong>
            </div>
            <div class="health-item">
                <span>🔧 Accounts Needing Action:</span>
                <strong><?php echo $need_action_accounts; ?></strong>
            </div>
            <div class="health-item">
                <span>✅ System Status:</span>
                <strong>Operational</strong>
            </div>
            <div class="health-item">
                <span>🕐 Last Updated:</span>
                <strong><?php echo date('M d, Y H:i:s'); ?></strong>
            </div>
        </div>
    </div>
</div>

</body>
</html>
