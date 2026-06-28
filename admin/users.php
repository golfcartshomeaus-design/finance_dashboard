<?php
require_once 'auth.php';
require_once '../db.php';

$message = '';
$error = '';

// Handle user status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $error = 'Security token mismatch. Please try again.';
    } else {
        $action = $_POST['action'];
        $user_id = (int)($_POST['user_id'] ?? 0);

        if ($action === 'toggle_status' && $user_id > 0) {
            $stmt = $pdo->prepare("SELECT status FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();

            if ($user) {
                $new_status = ($user['status'] === 'active') ? 'inactive' : 'active';
                $stmt = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
                if ($stmt->execute([$new_status, $user_id])) {
                    $message = "User status updated to: $new_status";
                    // Log action
                    file_put_contents('../logs/admin_actions.log', 
                        date('Y-m-d H:i:s') . " | Admin {$_SESSION['username']} toggled user #$user_id to $new_status\n", 
                        FILE_APPEND);
                }
            }
        }

        // Handle sending email
        if ($action === 'send_email' && $user_id > 0) {
            $stmt = $pdo->prepare("SELECT email, username FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();

            if ($user) {
                $email_subject = $_POST['email_subject'] ?? 'Message from TrustPay Admin';
                $email_body = $_POST['email_body'] ?? '';
                
                if (!empty($email_body)) {
                    $headers = "From: noreply@trustpay.com\r\n";
                    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
                    
                    $html_body = "<html><body>";
                    $html_body .= "<p>Hello " . htmlspecialchars($user['username']) . ",</p>";
                    $html_body .= "<p>" . nl2br(htmlspecialchars($email_body)) . "</p>";
                    $html_body .= "<p>---<br/>TrustPay Admin System</p>";
                    $html_body .= "</body></html>";

                    if (mail($user['email'], $email_subject, $html_body, $headers)) {
                        $message = "Email sent successfully to " . htmlspecialchars($user['email']);
                        file_put_contents('../logs/admin_actions.log', 
                            date('Y-m-d H:i:s') . " | Admin {$_SESSION['username']} sent email to user #$user_id\n", 
                            FILE_APPEND);
                    } else {
                        $error = "Failed to send email. Check server configuration.";
                    }
                } else {
                    $error = "Email body cannot be empty.";
                }
            }
        }
    }
}

// Get all users with pagination
$page = (int)($_GET['page'] ?? 1);
$per_page = 20;
$offset = ($page - 1) * $per_page;

// Search filter
$search = $_GET['search'] ?? '';
$search_query = '';
if (!empty($search)) {
    $search_query = " WHERE username LIKE ? OR email LIKE ? OR phone LIKE ?";
}

$stmt = $pdo->query("SELECT COUNT(*) as count FROM users" . 
    (!empty($search) ? " WHERE username LIKE '%$search%' OR email LIKE '%$search%'" : ''));
$total = $stmt->fetch()['count'];
$pages = ceil($total / $per_page);

$query = "SELECT * FROM users" . $search_query . " ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($query);
if (!empty($search)) {
    $stmt->execute(["%$search%", "%$search%", "%$search%", $per_page, $offset]);
} else {
    $stmt->execute([$per_page, $offset]);
}
$users = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Admin Panel</title>
    <link rel="stylesheet" href="../assets/admin-style.css">
    <style>
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            animation: fadeIn 0.3s;
        }

        .modal.active { display: block; }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 30px;
            border-radius: 8px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
            animation: slideIn 0.3s;
        }

        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes slideIn { from { transform: translateY(-50px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }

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
            color: #333;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 120px;
            font-family: Arial, sans-serif;
        }

        .btn-group {
            display: flex;
            gap: 10px;
            justify-content: center;
        }

        .btn-primary, .btn-secondary {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            transition: 0.3s;
        }

        .btn-primary {
            background: #00bcd4;
            color: white;
        }

        .btn-primary:hover { background: #0097a7; }

        .btn-secondary {
            background: #f0f0f0;
            color: #333;
        }

        .btn-secondary:hover { background: #e0e0e0; }

        .search-box {
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
        }

        .search-box input {
            flex: 1;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }

        .search-box button {
            padding: 10px 20px;
            background: #00bcd4;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            transition: 0.3s;
        }

        .btn-toggle { background: #ffc107; color: white; }
        .btn-toggle:hover { background: #e0a800; }

        .btn-email { background: #17a2b8; color: white; }
        .btn-email:hover { background: #138496; }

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
    </style>
</head>
<body>

<nav class="navbar">
    <div class="navbar-left">
        <div class="brand">🔐 TrustPay Admin</div>
    </div>
    <ul class="nav-menu">
        <li><a href="dashboard.php">Dashboard</a></li>
        <li><a href="users.php" class="active">Users</a></li>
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
    <h1 class="page-title">👥 User Management</h1>

    <?php if ($message): ?>
    <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <!-- Search Box -->
    <div class="search-box">
        <input type="text" id="searchInput" placeholder="Search by username, email, or phone...">
        <button onclick="performSearch()">Search</button>
    </div>

    <!-- Users Table -->
    <div class="card">
        <div class="card-title">📋 All Users (<?php echo $total; ?> total)</div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Status</th>
                        <th>Joined</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?php echo $user['id']; ?></td>
                        <td><?php echo htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($user['phone'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>
                            <span class="badge <?php echo ($user['status'] === 'active') ? 'badge-success' : 'badge-failed'; ?>">
                                <?php echo ucfirst($user['status']); ?>
                            </span>
                        </td>
                        <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                        <td>
                            <div class="action-buttons">
                                <button class="btn-sm btn-toggle" onclick="toggleUserStatus(<?php echo $user['id']; ?>)">
                                    <?php echo ($user['status'] === 'active') ? '🔒 Disable' : '🔓 Enable'; ?>
                                </button>
                                <button class="btn-sm btn-email" onclick="openEmailModal(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8'); ?>')">
                                    ✉️ Email
                                </button>
                                <button class="btn-sm" style="background: #6c757d; color: white;" onclick="viewUserDetails(<?php echo $user['id']; ?>)">
                                    👁️ View
                                </button>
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
                <a href="?page=<?php echo $i; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>"
                   class="<?php echo ($i === $page) ? 'active' : ''; ?>">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Email Modal -->
<div id="emailModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeEmailModal()">&times;</span>
        <h2>Send Email to User</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
            <input type="hidden" name="user_id" id="modal_user_id" value="">
            <input type="hidden" name="action" value="send_email">

            <div class="form-group">
                <label>To:</label>
                <input type="text" id="modal_user_email" readonly>
            </div>

            <div class="form-group">
                <label>Subject:</label>
                <input type="text" name="email_subject" value="Message from TrustPay Admin" required>
            </div>

            <div class="form-group">
                <label>Message:</label>
                <textarea name="email_body" required placeholder="Enter your message here..."></textarea>
            </div>

            <div class="btn-group">
                <button type="submit" class="btn-primary">Send Email</button>
                <button type="button" class="btn-secondary" onclick="closeEmailModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- Toggle Status Modal -->
<div id="toggleModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeToggleModal()">&times;</span>
        <h2>Confirm Status Change</h2>
        <p>Are you sure you want to change this user's status?</p>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
            <input type="hidden" name="user_id" id="toggle_user_id" value="">
            <input type="hidden" name="action" value="toggle_status">

            <div class="btn-group">
                <button type="submit" class="btn-primary">Confirm</button>
                <button type="button" class="btn-secondary" onclick="closeToggleModal()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEmailModal(userId, userEmail) {
    document.getElementById('modal_user_id').value = userId;
    document.getElementById('modal_user_email').value = userEmail;
    document.getElementById('emailModal').classList.add('active');
}

function closeEmailModal() {
    document.getElementById('emailModal').classList.remove('active');
}

function toggleUserStatus(userId) {
    document.getElementById('toggle_user_id').value = userId;
    document.getElementById('toggleModal').classList.add('active');
}

function closeToggleModal() {
    document.getElementById('toggleModal').classList.remove('active');
}

function performSearch() {
    const search = document.getElementById('searchInput').value;
    window.location.href = '?search=' + encodeURIComponent(search) + '&page=1';
}

function viewUserDetails(userId) {
    // Redirect to detail page (create a details.php page for this)
    alert('User ID: ' + userId + ' - Detail page coming soon');
}

window.onclick = function(event) {
    const emailModal = document.getElementById('emailModal');
    const toggleModal = document.getElementById('toggleModal');
    if (event.target === emailModal) {
        emailModal.classList.remove('active');
    }
    if (event.target === toggleModal) {
        toggleModal.classList.remove('active');
    }
}
</script>

</body>
</html>
