<?php
require_once 'auth.php';
require_once '../db.php';

$message = '';
$error = '';

// Handle wallet operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $error = 'Security token mismatch. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';

        // Add/Update system wallet
        if ($action === 'save_wallet') {
            $wallet_id = (int)($_POST['wallet_id'] ?? 0);
            $token_name = trim($_POST['token_name'] ?? '');
            $wallet_address = trim($_POST['wallet_address'] ?? '');

            if (empty($token_name) || empty($wallet_address)) {
                $error = 'Token name and wallet address are required.';
            } else {
                if ($wallet_id > 0) {
                    // Update
                    $stmt = $pdo->prepare("UPDATE system_wallets SET token_name = ?, wallet_address = ? WHERE wallet_id = ?");
                    if ($stmt->execute([$token_name, $wallet_address, $wallet_id])) {
                        $message = 'System wallet updated successfully!';
                        file_put_contents('../logs/admin_actions.log', 
                            date('Y-m-d H:i:s') . " | Admin {$_SESSION['username']} updated system wallet #$wallet_id\n", 
                            FILE_APPEND);
                    }
                } else {
                    // Insert
                    $stmt = $pdo->prepare("INSERT INTO system_wallets (token_name, wallet_address) VALUES (?, ?)");
                    if ($stmt->execute([$token_name, $wallet_address])) {
                        $message = 'System wallet added successfully!';
                        file_put_contents('../logs/admin_actions.log', 
                            date('Y-m-d H:i:s') . " | Admin {$_SESSION['username']} added new system wallet\n", 
                            FILE_APPEND);
                    }
                }
            }
        }

        // Toggle account wallet status
        if ($action === 'toggle_account_wallet') {
            $account_id = (int)($_POST['account_id'] ?? 0);
            $new_status = $_POST['new_status'] ?? 'active';

            if ($account_id > 0) {
                $stmt = $pdo->prepare("UPDATE accounts SET status = ? WHERE id = ?");
                if ($stmt->execute([$new_status, $account_id])) {
                    $message = "Account wallet status updated to: $new_status";
                    file_put_contents('../logs/admin_actions.log', 
                        date('Y-m-d H:i:s') . " | Admin {$_SESSION['username']} toggled account #$account_id to $new_status\n", 
                        FILE_APPEND);
                }
            }
        }
    }
}

// Get all system wallets
$stmt = $pdo->query("SELECT * FROM system_wallets ORDER BY created_at DESC");
$system_wallets = $stmt->fetchAll();

// Get all user accounts with wallet info
$stmt = $pdo->query("
    SELECT a.id, a.user_id, a.account_identifier, a.account_type, a.status, 
           u.username, u.email, COUNT(t.id) as transaction_count
    FROM accounts a
    JOIN users u ON a.user_id = u.id
    LEFT JOIN transactions t ON a.id = t.account_id
    GROUP BY a.id
    ORDER BY a.last_updated DESC
    LIMIT 50
");
$account_wallets = $stmt->fetchAll();

// Statistics
$stmt = $pdo->query("SELECT COUNT(*) as count, status FROM accounts GROUP BY status");
$wallet_stats = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wallet Management - Admin Panel</title>
    <link rel="stylesheet" href="../assets/admin-style.css">
    <style>
        .wallet-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px; }
        
        @media (max-width: 1024px) {
            .wallet-grid { grid-template-columns: 1fr; }
        }

        .form-container {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #333;
        }

        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }

        .btn-submit {
            background: #00bcd4;
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            transition: 0.3s;
            width: 100%;
        }

        .btn-submit:hover { background: #0097a7; }

        .wallet-list {
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .wallet-item {
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .wallet-item:last-child { border-bottom: none; }

        .wallet-info h4 {
            margin: 0 0 5px 0;
            color: #1a1a2e;
        }

        .wallet-info p {
            margin: 0;
            font-size: 12px;
            color: #999;
            word-break: break-all;
        }

        .wallet-actions {
            display: flex;
            gap: 8px;
        }

        .btn-sm {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            transition: 0.3s;
        }

        .btn-edit { background: #17a2b8; color: white; }
        .btn-edit:hover { background: #138496; }

        .btn-delete { background: #dc3545; color: white; }
        .btn-delete:hover { background: #c82333; }

        .account-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px;
            border-bottom: 1px solid #f0f0f0;
        }

        .account-row:last-child { border-bottom: none; }

        .account-info { flex: 1; }
        .account-info h5 { margin: 0 0 3px 0; color: #1a1a2e; }
        .account-info p { margin: 0; font-size: 12px; color: #999; }

        .account-type-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            margin-right: 8px;
        }

        .type-bank { background: #e3f2fd; color: #1976d2; }
        .type-crypto { background: #f3e5f5; color: #7b1fa2; }
        .type-digital { background: #e0f2f1; color: #00796b; }

        .status-toggle {
            display: flex;
            gap: 8px;
        }

        .status-btn {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: 0.3s;
        }

        .status-active { background: #28a745; color: white; }
        .status-inactive { background: #6c757d; color: white; }
        .status-need { background: #ffc107; color: black; }

        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat-box {
            background: white;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        .stat-box-value {
            font-size: 24px;
            font-weight: bold;
            color: #00bcd4;
        }

        .stat-box-label {
            font-size: 12px;
            color: #999;
            margin-top: 5px;
        }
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
        <li><a href="wallets.php" class="active">Wallets</a></li>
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
    <h1 class="page-title">💰 Wallet Management</h1>

    <?php if ($message): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stats-row">
        <div class="stat-box">
            <div class="stat-box-value"><?php echo array_sum($wallet_stats); ?></div>
            <div class="stat-box-label">Total Accounts</div>
        </div>
        <div class="stat-box">
            <div class="stat-box-value"><?php echo $wallet_stats['active'] ?? 0; ?></div>
            <div class="stat-box-label">Active</div>
        </div>
        <div class="stat-box">
            <div class="stat-box-value"><?php echo $wallet_stats['inactive'] ?? 0; ?></div>
            <div class="stat-box-label">Inactive</div>
        </div>
        <div class="stat-box">
            <div class="stat-box-value"><?php echo $wallet_stats['need_action'] ?? 0; ?></div>
            <div class="stat-box-label">Needs Action</div>
        </div>
    </div>

    <!-- System Wallets -->
    <div class="wallet-grid">
        <!-- Add/Edit System Wallet Form -->
        <div class="form-container">
            <h2 style="margin-top: 0;">➕ Add/Update System Wallet</h2>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                <input type="hidden" name="action" value="save_wallet">
                <input type="hidden" name="wallet_id" id="wallet_id" value="">

                <div class="form-group">
                    <label>Token Name *</label>
                    <input type="text" name="token_name" id="token_name" placeholder="e.g., Bitcoin, Ethereum" required>
                </div>

                <div class="form-group">
                    <label>Wallet Address *</label>
                    <textarea name="wallet_address" id="wallet_address" placeholder="Paste wallet address here" required></textarea>
                </div>

                <button type="submit" class="btn-submit">💾 Save Wallet</button>
            </form>
        </div>

        <!-- System Wallets List -->
        <div>
            <h2 style="margin-top: 0;">📋 System Wallets</h2>
            <div class="wallet-list">
                <?php if (empty($system_wallets)): ?>
                    <div class="wallet-item" style="justify-content: center;">
                        <p style="color: #999;">No system wallets configured yet.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($system_wallets as $wallet): ?>
                    <div class="wallet-item">
                        <div class="wallet-info">
                            <h4><?php echo htmlspecialchars($wallet['token_name']); ?></h4>
                            <p><?php echo htmlspecialchars(substr($wallet['wallet_address'], 0, 30)) . '...'; ?></p>
                            <small style="color: #aaa;">Added: <?php echo date('M d, Y', strtotime($wallet['created_at'])); ?></small>
                        </div>
                        <div class="wallet-actions">
                            <button class="btn-sm btn-edit" onclick="editWallet(<?php echo $wallet['wallet_id']; ?>, '<?php echo htmlspecialchars($wallet['token_name'], ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($wallet['wallet_address'], ENT_QUOTES, 'UTF-8'); ?>')">Edit</button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- User Account Wallets -->
    <div class="card" style="margin-top: 30px;">
        <div class="card-title">🏦 User Account Wallets Management</div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Account ID</th>
                        <th>Type</th>
                        <th>Account Name</th>
                        <th>User</th>
                        <th>Transactions</th>
                        <th>Current Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($account_wallets as $account): ?>
                    <tr>
                        <td><?php echo $account['id']; ?></td>
                        <td>
                            <?php 
                            $type_class = 'type-digital';
                            if ($account['account_type'] === 'bank') $type_class = 'type-bank';
                            if ($account['account_type'] === 'crypto') $type_class = 'type-crypto';
                            ?>
                            <span class="account-type-badge <?php echo $type_class; ?>">
                                <?php echo ucfirst($account['account_type']); ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($account['account_identifier'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($account['username'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo $account['transaction_count']; ?></td>
                        <td>
                            <span class="badge <?php echo ($account['status'] === 'active') ? 'badge-success' : ($account['status'] === 'inactive' ? 'badge-failed' : 'badge-pending'); ?>">
                                <?php echo ucfirst($account['status']); ?>
                            </span>
                        </td>
                        <td>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                <input type="hidden" name="action" value="toggle_account_wallet">
                                <input type="hidden" name="account_id" value="<?php echo $account['id']; ?>">
                                <input type="hidden" name="new_status" value="<?php echo ($account['status'] === 'active') ? 'inactive' : 'active'; ?>">
                                <button type="submit" class="btn-sm <?php echo ($account['status'] === 'active') ? 'status-inactive' : 'status-active'; ?>">
                                    <?php echo ($account['status'] === 'active') ? '🔒 Disable' : '🔓 Enable'; ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function editWallet(walletId, tokenName, walletAddress) {
    document.getElementById('wallet_id').value = walletId;
    document.getElementById('token_name').value = tokenName;
    document.getElementById('wallet_address').value = walletAddress;
    document.querySelector('.form-container').scrollIntoView({ behavior: 'smooth' });
}

function clearForm() {
    document.getElementById('wallet_id').value = '';
    document.getElementById('token_name').value = '';
    document.getElementById('wallet_address').value = '';
}
</script>

</body>
</html>
