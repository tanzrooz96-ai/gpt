<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'مدیریت کارمندان';
$currentPage = 'users';

// Handle form submissions
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $fullName = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role = $_POST['role'] ?? 'visitor';
        $colorCode = $_POST['color_code'] ?? '#3b82f6';
        $visitorCode = trim($_POST['visitor_code'] ?? '');
        
        // Only admin can create supervisors
        if ($role === 'supervisor' && $user['role'] !== 'admin') {
            $error = 'شما مجوز ایجاد سوپروایزر را ندارید';
        } elseif (empty($username) || empty($password) || empty($fullName)) {
            $error = 'لطفاً همه فیلدهای الزامی را پر کنید';
        } else {
            // Check if username exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                $error = 'این نام کاربری قبلاً استفاده شده است';
            } else {
                // Handle profile image upload
                $profileImage = null;
                if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
                    $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
                    if (in_array($_FILES['profile_image']['type'], $allowedTypes)) {
                        $ext = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
                        $filename = uniqid('profile_') . '.' . $ext;
                        $uploadPath = 'assets/uploads/profiles/' . $filename;
                        if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $uploadPath)) {
                            $profileImage = $filename; // Store only filename
                        }
                    }
                }
                
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, password, full_name, phone, role, color_code, visitor_code, profile_image) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                
                if ($stmt->execute([$username, $hashedPassword, $fullName, $phone, $role, $colorCode, $visitorCode, $profileImage])) {
                    $message = 'کارمند با موفقیت اضافه شد';
                    logActivity($pdo, $user['id'], 'user_created', 'کارمند جدید ایجاد شد: ' . $fullName);
                } else {
                    $error = 'خطا در ثبت اطلاعات';
                }
            }
        }
    } elseif ($action === 'edit') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role = $_POST['role'] ?? 'visitor';
        $colorCode = $_POST['color_code'] ?? '#3b82f6';
        $visitorCode = trim($_POST['visitor_code'] ?? '');
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $gpsEnabled = isset($_POST['gps_enabled']) ? 1 : 0;
        
        // Only admin can edit supervisors
        $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $targetUser = $stmt->fetch();
        
        if ($targetUser && $targetUser['role'] === 'supervisor' && $user['role'] !== 'admin') {
            $error = 'شما مجوز ویرایش سوپروایزر را ندارید';
        } else {
            $sql = "UPDATE users SET full_name = ?, phone = ?, role = ?, color_code = ?, visitor_code = ?, is_active = ?, gps_enabled = ?";
            $params = [$fullName, $phone, $role, $colorCode, $visitorCode, $isActive, $gpsEnabled];
            
            // Update password if provided
            if (!empty($_POST['password'])) {
                $sql .= ", password = ?";
                $params[] = password_hash($_POST['password'], PASSWORD_DEFAULT);
            }
            
            // Handle profile image
            if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
                $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
                if (in_array($_FILES['profile_image']['type'], $allowedTypes)) {
                    $ext = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
                    $filename = uniqid('profile_') . '.' . $ext;
                    $uploadPath = 'assets/uploads/profiles/' . $filename;
                    if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $uploadPath)) {
                        $sql .= ", profile_image = ?";
                        $params[] = $uploadPath;
                    }
                }
            }
            
            $sql .= " WHERE id = ?";
            $params[] = $userId;
            
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute($params)) {
                $message = 'اطلاعات با موفقیت بروزرسانی شد';
                logActivity($pdo, $user['id'], 'user_updated', 'کارمند ویرایش شد: ' . $fullName);
            } else {
                $error = 'خطا در بروزرسانی';
            }
        }
    } elseif ($action === 'delete') {
        $userId = (int)($_POST['user_id'] ?? 0);
        
        // Cannot delete self
        if ($userId === $user['id']) {
            $error = 'نمی‌توانید حساب خود را حذف کنید';
        } else {
            $stmt = $pdo->prepare("SELECT role, full_name FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $targetUser = $stmt->fetch();
            
            if ($targetUser && $targetUser['role'] === 'admin') {
                $error = 'حساب مدیر قابل حذف نیست';
            } elseif ($targetUser && $targetUser['role'] === 'supervisor' && $user['role'] !== 'admin') {
                $error = 'شما مجوز حذف سوپروایزر را ندارید';
            } else {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                if ($stmt->execute([$userId])) {
                    $message = 'کارمند با موفقیت حذف شد';
                    logActivity($pdo, $user['id'], 'user_deleted', 'کارمند حذف شد: ' . $targetUser['full_name']);
                } else {
                    $error = 'خطا در حذف';
                }
            }
        }
    }
}

// Fetch users
$sql = "SELECT u.*, 
        (SELECT COUNT(*) FROM visits WHERE user_id = u.id) as visit_count,
        (SELECT COUNT(*) FROM invoices WHERE user_id = u.id) as invoice_count
        FROM users u WHERE 1=1";

if ($user['role'] === 'supervisor') {
    $sql .= " AND u.role = 'visitor'";
}

$sql .= " ORDER BY u.role ASC, u.full_name ASC";
$users = $pdo->query($sql)->fetchAll();

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>مدیریت کارمندان</h1>
    <button class="btn btn-primary" onclick="openAddModal()">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M12 5v14M5 12h14"/>
        </svg>
        افزودن کارمند
    </button>
</div>

<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div class="search-box" style="max-width: 300px;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="8"/>
                <path d="m21 21-4.35-4.35"/>
            </svg>
            <input type="text" id="searchInput" placeholder="جستجو..." onkeyup="filterTable()">
        </div>
    </div>
    <div class="table-responsive">
        <table class="table" id="usersTable">
            <thead>
                <tr>
                    <th>کارمند</th>
                    <th>نام کاربری</th>
                    <th>نقش</th>
                    <th>کد ویزیتور</th>
                    <th>ویزیت‌ها</th>
                    <th>فاکتورها</th>
                    <th>امتیاز</th>
                    <th>وضعیت</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                <tr data-search="<?= htmlspecialchars($u['full_name'] . ' ' . $u['username'] . ' ' . $u['phone']) ?>">
                    <td>
                        <div class="user-cell">
                            <div class="avatar" style="background-color: <?= htmlspecialchars($u['color_code']) ?>">
                                <?php if ($u['profile_image']): ?>
                                <img src="<?= htmlspecialchars($u['profile_image']) ?>" alt="">
                                <?php else: ?>
                                <?= mb_substr($u['full_name'], 0, 1) ?>
                                <?php endif; ?>
                            </div>
                            <div>
                                <div class="user-name"><?= htmlspecialchars($u['full_name']) ?></div>
                                <div class="user-phone"><?= htmlspecialchars($u['phone'] ?? '') ?></div>
                            </div>
                        </div>
                    </td>
                    <td><?= htmlspecialchars($u['username']) ?></td>
                    <td>
                        <span class="badge badge-<?= $u['role'] === 'admin' ? 'danger' : ($u['role'] === 'supervisor' ? 'warning' : 'primary') ?>">
                            <?= $u['role'] === 'admin' ? 'مدیر' : ($u['role'] === 'supervisor' ? 'سوپروایزر' : 'ویزیتور') ?>
                        </span>
                    </td>
                    <td><?= htmlspecialchars($u['visitor_code'] ?: '-') ?></td>
                    <td><?= toPersianNum(formatNumber($u['visit_count'])) ?></td>
                    <td><?= toPersianNum(formatNumber($u['invoice_count'])) ?></td>
                    <td><?= toPersianNum(formatNumber($u['total_points'])) ?></td>
                    <td>
                        <span class="badge badge-<?= $u['is_active'] ? 'success' : 'secondary' ?>">
                            <?= $u['is_active'] ? 'فعال' : 'غیرفعال' ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($u['role'] !== 'admin' || $user['role'] === 'admin'): ?>
                        <div class="action-buttons">
                            <button class="btn btn-sm btn-secondary" onclick='openEditModal(<?= json_encode($u) ?>)'>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                </svg>
                            </button>
                            <?php if ($u['id'] !== $user['id'] && $u['role'] !== 'admin'): ?>
                            <button class="btn btn-sm btn-danger" onclick="confirmDelete(<?= $u['id'] ?>, '<?= htmlspecialchars($u['full_name']) ?>')">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                </svg>
                            </button>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Modal -->
<div class="modal" id="addModal">
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <h3>افزودن کارمند جدید</h3>
            <button class="modal-close" onclick="closeModal('addModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>نام کامل *</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>نام کاربری *</label>
                        <input type="text" name="username" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>رمز عبور *</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>شماره تماس</label>
                        <input type="tel" name="phone" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>نقش</label>
                        <select name="role" class="form-control">
                            <option value="visitor">ویزیتور</option>
                            <?php if ($user['role'] === 'admin'): ?>
                            <option value="supervisor">سوپروایزر</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>کد ویزیتور</label>
                        <input type="text" name="visitor_code" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>رنگ اختصاصی</label>
                        <input type="color" name="color_code" class="form-control" value="#3b82f6" style="height: 45px;">
                    </div>
                    <div class="form-group">
                        <label>عکس پروفایل</label>
                        <input type="file" name="profile_image" class="form-control" accept="image/*">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">ذخیره</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal" id="editModal">
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <h3>ویرایش کارمند</h3>
            <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="user_id" id="edit_user_id">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>نام کامل *</label>
                        <input type="text" name="full_name" id="edit_full_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>رمز عبور جدید</label>
                        <input type="password" name="password" class="form-control" placeholder="خالی بگذارید اگر نمی‌خواهید تغییر دهید">
                    </div>
                    <div class="form-group">
                        <label>شماره تماس</label>
                        <input type="tel" name="phone" id="edit_phone" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>نقش</label>
                        <select name="role" id="edit_role" class="form-control">
                            <option value="visitor">ویزیتور</option>
                            <?php if ($user['role'] === 'admin'): ?>
                            <option value="supervisor">سوپروایزر</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>کد ویزیتور</label>
                        <input type="text" name="visitor_code" id="edit_visitor_code" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>رنگ اختصاصی</label>
                        <input type="color" name="color_code" id="edit_color_code" class="form-control" style="height: 45px;">
                    </div>
                    <div class="form-group">
                        <label>عکس پروفایل</label>
                        <input type="file" name="profile_image" class="form-control" accept="image/*">
                    </div>
                    <div class="form-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="is_active" id="edit_is_active" value="1">
                            <span>فعال</span>
                        </label>
                    </div>
                    <div class="form-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="gps_enabled" id="edit_gps_enabled" value="1">
                            <span>ثبت GPS</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">بروزرسانی</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Form -->
<form id="deleteForm" method="POST" style="display: none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="user_id" id="delete_user_id">
</form>

<script>
function openAddModal() {
    document.getElementById('addModal').classList.add('active');
}

function openEditModal(user) {
    document.getElementById('edit_user_id').value = user.id;
    document.getElementById('edit_full_name').value = user.full_name;
    document.getElementById('edit_phone').value = user.phone || '';
    document.getElementById('edit_role').value = user.role;
    document.getElementById('edit_visitor_code').value = user.visitor_code || '';
    document.getElementById('edit_color_code').value = user.color_code || '#3b82f6';
    document.getElementById('edit_is_active').checked = user.is_active == 1;
    document.getElementById('edit_gps_enabled').checked = user.gps_enabled == 1;
    document.getElementById('editModal').classList.add('active');
}

function closeModal(id) {
    document.getElementById(id).classList.remove('active');
}

function confirmDelete(userId, name) {
    if (confirm('آیا از حذف "' + name + '" اطمینان دارید؟')) {
        document.getElementById('delete_user_id').value = userId;
        document.getElementById('deleteForm').submit();
    }
}

function filterTable() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const rows = document.querySelectorAll('#usersTable tbody tr');
    rows.forEach(row => {
        const text = row.dataset.search.toLowerCase();
        row.style.display = text.includes(search) ? '' : 'none';
    });
}

// Close modal on outside click
document.querySelectorAll('.modal').forEach(modal => {
    modal.addEventListener('click', e => {
        if (e.target === modal) closeModal(modal.id);
    });
});
</script>

<style>
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
}

.user-cell {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    overflow: hidden;
}

.avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.user-name {
    font-weight: 500;
}

.user-phone {
    font-size: 0.8rem;
    color: var(--text-secondary);
}

.action-buttons {
    display: flex;
    gap: 0.5rem;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 1rem;
}

.checkbox-label {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
}

.checkbox-label input[type="checkbox"] {
    width: 18px;
    height: 18px;
}

@media (max-width: 768px) {
    .form-grid {
        grid-template-columns: 1fr;
    }
    
    .page-header {
        flex-direction: column;
        gap: 1rem;
        align-items: stretch;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
