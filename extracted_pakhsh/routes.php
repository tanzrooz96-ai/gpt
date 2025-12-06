<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'مدیریت مسیرها';
$currentPage = 'routes';

$message = '';
$error = '';

// Get regions for dropdown
$regions = $pdo->query("SELECT r.*, c.name as city_name FROM regions r JOIN cities c ON r.city_id = c.id ORDER BY c.name, r.name")->fetchAll();

// Handle CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $region_id = (int)($_POST['region_id'] ?? 0);
        
        if (empty($name)) {
            $error = 'نام مسیر الزامی است';
        } else {
            $stmt = $pdo->prepare("INSERT INTO routes (name, description, region_id) VALUES (?, ?, ?)");
            if ($stmt->execute([$name, $description, $region_id ?: null])) {
                $message = 'مسیر با موفقیت ایجاد شد';
                logActivity($pdo, $user['id'], 'route_created', "مسیر $name ایجاد شد");
            }
        }
    } elseif ($action === 'edit') {
        $id = (int)$_POST['route_id'];
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $region_id = (int)($_POST['region_id'] ?? 0);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $stmt = $pdo->prepare("UPDATE routes SET name = ?, description = ?, region_id = ?, is_active = ? WHERE id = ?");
        if ($stmt->execute([$name, $description, $region_id ?: null, $is_active, $id])) {
            $message = 'مسیر بروزرسانی شد';
            logActivity($pdo, $user['id'], 'route_updated', "مسیر #$id بروزرسانی شد");
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['route_id'];
        // First remove customer assignments
        $pdo->prepare("DELETE FROM customer_routes WHERE route_id = ?")->execute([$id]);
        $stmt = $pdo->prepare("DELETE FROM routes WHERE id = ?");
        if ($stmt->execute([$id])) {
            $message = 'مسیر حذف شد';
            logActivity($pdo, $user['id'], 'route_deleted', "مسیر #$id حذف شد");
        }
    } elseif ($action === 'add_customers') {
        $route_id = (int)$_POST['route_id'];
        $customer_ids = $_POST['customer_ids'] ?? [];
        
        if (!empty($customer_ids)) {
            $added = 0;
            $warnings = [];
            
            foreach ($customer_ids as $cid) {
                $cid = (int)$cid;
                
                // Check if already in route
                $stmt = $pdo->prepare("SELECT id FROM customer_routes WHERE route_id = ? AND customer_id = ?");
                $stmt->execute([$route_id, $cid]);
                if ($stmt->fetch()) continue;
                
                // Check how many routes this customer is in
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM customer_routes WHERE customer_id = ?");
                $stmt->execute([$cid]);
                $routeCount = $stmt->fetchColumn();
                
                if ($routeCount >= 3) {
                    $warnings[] = "مشتری #$cid در ۳ مسیر است";
                    continue;
                }
                
                $stmt = $pdo->prepare("INSERT INTO customer_routes (route_id, customer_id, sort_order) VALUES (?, ?, ?)");
                $stmt->execute([$route_id, $cid, $added]);
                $added++;
                
                if ($routeCount >= 2) {
                    $warnings[] = "هشدار: مشتری #$cid اکنون در ۳ مسیر است";
                }
            }
            
            $message = "$added مشتری به مسیر اضافه شد";
            if (!empty($warnings)) {
                $message .= '. ' . implode('. ', $warnings);
            }
        }
    } elseif ($action === 'remove_customer') {
        $route_id = (int)$_POST['route_id'];
        $customer_id = (int)$_POST['customer_id'];
        
        $stmt = $pdo->prepare("DELETE FROM customer_routes WHERE route_id = ? AND customer_id = ?");
        if ($stmt->execute([$route_id, $customer_id])) {
            $message = 'مشتری از مسیر حذف شد';
        }
    } elseif ($action === 'reorder') {
        $route_id = (int)$_POST['route_id'];
        $order = $_POST['order'] ?? [];
        
        foreach ($order as $i => $cid) {
            $stmt = $pdo->prepare("UPDATE customer_routes SET sort_order = ? WHERE route_id = ? AND customer_id = ?");
            $stmt->execute([$i, $route_id, (int)$cid]);
        }
        
        echo json_encode(['success' => true]);
        exit;
    }
}

// Fetch routes
$routes = $pdo->query("SELECT r.*, 
    reg.name as region_name, 
    c.name as city_name,
    (SELECT COUNT(*) FROM customer_routes WHERE route_id = r.id) as customer_count
    FROM routes r
    LEFT JOIN regions reg ON r.region_id = reg.id
    LEFT JOIN cities c ON reg.city_id = c.id
    ORDER BY r.name")->fetchAll();

// If viewing a specific route
$viewRoute = null;
$routeCustomers = [];
if (isset($_GET['view'])) {
    $routeId = (int)$_GET['view'];
    $stmt = $pdo->prepare("SELECT r.*, reg.name as region_name, c.name as city_name
        FROM routes r
        LEFT JOIN regions reg ON r.region_id = reg.id
        LEFT JOIN cities c ON reg.city_id = c.id
        WHERE r.id = ?");
    $stmt->execute([$routeId]);
    $viewRoute = $stmt->fetch();
    
    if ($viewRoute) {
        $stmt = $pdo->prepare("SELECT cust.*, cr.sort_order, cr.id as assignment_id
            FROM customers cust
            JOIN customer_routes cr ON cust.id = cr.customer_id
            WHERE cr.route_id = ?
            ORDER BY cr.sort_order");
        $stmt->execute([$routeId]);
        $routeCustomers = $stmt->fetchAll();
    }
}

// Get available customers for adding
$availableCustomers = $pdo->query("SELECT c.*, r.name as region_name, ci.name as city_name
    FROM customers c
    LEFT JOIN regions r ON c.region_id = r.id
    LEFT JOIN cities ci ON r.city_id = ci.id
    WHERE c.is_active = 1
    ORDER BY c.name")->fetchAll();

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>مدیریت مسیرها</h1>
    <button class="btn btn-primary" onclick="openModal('addModal')">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M12 5v14M5 12h14"/>
        </svg>
        افزودن مسیر
    </button>
</div>

<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<?php if ($viewRoute): ?>
<!-- Route Detail View -->
<div class="card route-detail">
    <div class="route-header">
        <div>
            <h2><?= htmlspecialchars($viewRoute['name']) ?></h2>
            <p><?= $viewRoute['city_name'] ?? '' ?> <?= $viewRoute['region_name'] ? '- ' . $viewRoute['region_name'] : '' ?></p>
            <?php if ($viewRoute['description']): ?>
            <p class="description"><?= htmlspecialchars($viewRoute['description']) ?></p>
            <?php endif; ?>
        </div>
        <div class="route-actions">
            <a href="routes.php" class="btn btn-secondary">بازگشت</a>
            <button class="btn btn-primary" onclick="openAddCustomersModal(<?= $viewRoute['id'] ?>)">افزودن مشتری</button>
        </div>
    </div>
    
    <div class="customers-list" id="sortableList">
        <?php if (empty($routeCustomers)): ?>
        <div class="empty-state">
            <p>هنوز مشتری‌ای به این مسیر اضافه نشده است</p>
        </div>
        <?php else: ?>
        <?php foreach ($routeCustomers as $i => $c): ?>
        <div class="customer-item" data-id="<?= $c['id'] ?>">
            <div class="drag-handle">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/>
                    <circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/>
                    <circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>
                </svg>
            </div>
            <span class="order-num"><?= toPersianNum($i + 1) ?></span>
            <div class="customer-color" style="background-color: var(--status-<?= $c['color_status'] ?>);"></div>
            <div class="customer-info">
                <div class="customer-name"><?= htmlspecialchars($c['name']) ?></div>
                <div class="customer-address"><?= htmlspecialchars(mb_substr($c['address'] ?? '', 0, 40)) ?></div>
            </div>
            <div class="customer-phone"><?= $c['phone'] ?: '-' ?></div>
            <form method="POST" class="remove-form">
                <input type="hidden" name="action" value="remove_customer">
                <input type="hidden" name="route_id" value="<?= $viewRoute['id'] ?>">
                <input type="hidden" name="customer_id" value="<?= $c['id'] ?>">
                <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('حذف از مسیر؟')">حذف</button>
            </form>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php else: ?>
<!-- Routes List -->
<div class="routes-grid">
    <?php foreach ($routes as $r): ?>
    <div class="route-card">
        <div class="route-icon">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="6" cy="19" r="3"/>
                <path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/>
                <circle cx="18" cy="5" r="3"/>
            </svg>
        </div>
        <div class="route-content">
            <h3><?= htmlspecialchars($r['name']) ?></h3>
            <p class="route-region">
                <?= $r['city_name'] ?? '' ?> <?= $r['region_name'] ? '- ' . $r['region_name'] : '' ?>
            </p>
            <div class="route-stats">
                <span class="stat">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                    </svg>
                    <?= toPersianNum($r['customer_count']) ?> مشتری
                </span>
                <span class="badge badge-<?= $r['is_active'] ? 'success' : 'secondary' ?>">
                    <?= $r['is_active'] ? 'فعال' : 'غیرفعال' ?>
                </span>
            </div>
        </div>
        <div class="route-actions">
            <a href="?view=<?= $r['id'] ?>" class="btn btn-sm btn-primary">مشاهده</a>
            <button class="btn btn-sm btn-secondary" onclick="editRoute(<?= htmlspecialchars(json_encode($r)) ?>)">ویرایش</button>
            <button class="btn btn-sm btn-danger" onclick="deleteRoute(<?= $r['id'] ?>, '<?= htmlspecialchars($r['name']) ?>')">حذف</button>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Add Route Modal -->
<div class="modal" id="addModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>افزودن مسیر جدید</h3>
            <button class="modal-close" onclick="closeModal('addModal')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="add">
            <div class="modal-body">
                <div class="form-group">
                    <label>نام مسیر *</label>
                    <input type="text" name="name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>منطقه</label>
                    <select name="region_id" class="form-control">
                        <option value="">انتخاب کنید</option>
                        <?php foreach ($regions as $r): ?>
                        <option value="<?= $r['id'] ?>"><?= $r['city_name'] ?> - <?= $r['name'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>توضیحات</label>
                    <textarea name="description" class="form-control" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">ذخیره</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Route Modal -->
<div class="modal" id="editModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>ویرایش مسیر</h3>
            <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="route_id" id="edit_id">
            <div class="modal-body">
                <div class="form-group">
                    <label>نام مسیر *</label>
                    <input type="text" name="name" id="edit_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>منطقه</label>
                    <select name="region_id" id="edit_region_id" class="form-control">
                        <option value="">انتخاب کنید</option>
                        <?php foreach ($regions as $r): ?>
                        <option value="<?= $r['id'] ?>"><?= $r['city_name'] ?> - <?= $r['name'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>توضیحات</label>
                    <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
                </div>
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_active" id="edit_is_active" value="1">
                        <span>فعال</span>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">بروزرسانی</button>
            </div>
        </form>
    </div>
</div>

<!-- Add Customers Modal -->
<div class="modal" id="addCustomersModal">
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <h3>افزودن مشتری به مسیر</h3>
            <button class="modal-close" onclick="closeModal('addCustomersModal')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="add_customers">
            <input type="hidden" name="route_id" id="add_customers_route_id">
            <div class="modal-body">
                <div class="form-group">
                    <input type="text" id="customerSearch" class="form-control" placeholder="جستجو مشتری..." onkeyup="filterCustomers()">
                </div>
                <div class="customers-select-list" id="customersList">
                    <?php foreach ($availableCustomers as $c): ?>
                    <label class="customer-select-item" data-search="<?= htmlspecialchars($c['name'] . ' ' . $c['phone'] . ' ' . ($c['region_name'] ?? '')) ?>">
                        <input type="checkbox" name="customer_ids[]" value="<?= $c['id'] ?>">
                        <div class="customer-color" style="background-color: var(--status-<?= $c['color_status'] ?>);"></div>
                        <div class="customer-info">
                            <div class="customer-name"><?= htmlspecialchars($c['name']) ?></div>
                            <div class="customer-region"><?= $c['city_name'] ?? '' ?> <?= $c['region_name'] ? '- ' . $c['region_name'] : '' ?></div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('addCustomersModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">افزودن انتخاب‌شده‌ها</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Form -->
<form id="deleteForm" method="POST" style="display: none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="route_id" id="delete_id">
</form>

<script>
function editRoute(r) {
    document.getElementById('edit_id').value = r.id;
    document.getElementById('edit_name').value = r.name;
    document.getElementById('edit_region_id').value = r.region_id || '';
    document.getElementById('edit_description').value = r.description || '';
    document.getElementById('edit_is_active').checked = r.is_active == 1;
    openModal('editModal');
}

function deleteRoute(id, name) {
    if (confirm(`آیا از حذف مسیر "${name}" اطمینان دارید؟`)) {
        document.getElementById('delete_id').value = id;
        document.getElementById('deleteForm').submit();
    }
}

function openAddCustomersModal(routeId) {
    document.getElementById('add_customers_route_id').value = routeId;
    // Uncheck all
    document.querySelectorAll('#customersList input[type="checkbox"]').forEach(cb => cb.checked = false);
    openModal('addCustomersModal');
}

function filterCustomers() {
    const search = document.getElementById('customerSearch').value.toLowerCase();
    document.querySelectorAll('.customer-select-item').forEach(item => {
        const text = item.dataset.search.toLowerCase();
        item.style.display = text.includes(search) ? '' : 'none';
    });
}

// Drag and drop for reordering
<?php if ($viewRoute): ?>
const list = document.getElementById('sortableList');
let draggedItem = null;

list.addEventListener('dragstart', e => {
    draggedItem = e.target.closest('.customer-item');
    draggedItem.classList.add('dragging');
});

list.addEventListener('dragend', e => {
    draggedItem.classList.remove('dragging');
    saveOrder();
});

list.addEventListener('dragover', e => {
    e.preventDefault();
    const afterElement = getDragAfterElement(list, e.clientY);
    if (afterElement == null) {
        list.appendChild(draggedItem);
    } else {
        list.insertBefore(draggedItem, afterElement);
    }
});

function getDragAfterElement(container, y) {
    const items = [...container.querySelectorAll('.customer-item:not(.dragging)')];
    return items.reduce((closest, child) => {
        const box = child.getBoundingClientRect();
        const offset = y - box.top - box.height / 2;
        if (offset < 0 && offset > closest.offset) {
            return { offset, element: child };
        }
        return closest;
    }, { offset: Number.NEGATIVE_INFINITY }).element;
}

function saveOrder() {
    const items = [...list.querySelectorAll('.customer-item')];
    const order = items.map(item => item.dataset.id);
    
    fetch('routes.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=reorder&route_id=<?= $viewRoute['id'] ?>&order=${order.join(',')}`
    });
    
    // Update numbers
    items.forEach((item, i) => {
        item.querySelector('.order-num').textContent = (i + 1).toString();
    });
}

// Make items draggable
document.querySelectorAll('.customer-item').forEach(item => {
    item.draggable = true;
});
<?php endif; ?>
</script>

<style>
:root {
    --status-white: #f3f4f6;
    --status-green: #22c55e;
    --status-yellow: #eab308;
    --status-orange: #f97316;
    --status-red: #ef4444;
    --status-purple: #a855f7;
}

.routes-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 1rem;
}

.route-card {
    background: var(--card-bg);
    border-radius: 12px;
    padding: 1.5rem;
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.route-icon {
    width: 50px;
    height: 50px;
    border-radius: 12px;
    background: var(--primary-light);
    color: var(--primary);
    display: flex;
    align-items: center;
    justify-content: center;
}

.route-content h3 {
    margin: 0 0 0.25rem;
}

.route-region {
    color: var(--text-secondary);
    font-size: 0.875rem;
    margin: 0;
}

.route-stats {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-top: 0.5rem;
}

.route-stats .stat {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.route-actions {
    display: flex;
    gap: 0.5rem;
    margin-top: auto;
}

/* Route Detail */
.route-detail {
    padding: 1.5rem;
}

.route-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid var(--border-color);
}

.route-header h2 {
    margin: 0 0 0.25rem;
}

.route-header p {
    margin: 0;
    color: var(--text-secondary);
}

.route-header .description {
    margin-top: 0.5rem;
}

.customers-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.customer-item {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 1rem;
    background: var(--bg-secondary);
    border-radius: 8px;
    cursor: move;
}

.customer-item.dragging {
    opacity: 0.5;
}

.drag-handle {
    color: var(--text-secondary);
    cursor: grab;
}

.order-num {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background: var(--primary);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.75rem;
    font-weight: 600;
}

.customer-color {
    width: 8px;
    height: 40px;
    border-radius: 4px;
}

.customer-info {
    flex: 1;
}

.customer-name {
    font-weight: 500;
}

.customer-address, .customer-region {
    font-size: 0.8rem;
    color: var(--text-secondary);
}

.customer-phone {
    direction: ltr;
    color: var(--text-secondary);
}

.empty-state {
    text-align: center;
    padding: 3rem;
    color: var(--text-secondary);
}

/* Add Customers Modal */
.customers-select-list {
    max-height: 400px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.customer-select-item {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.75rem;
    background: var(--bg-secondary);
    border-radius: 8px;
    cursor: pointer;
    transition: background 0.2s;
}

.customer-select-item:hover {
    background: var(--border-color);
}

.customer-select-item input[type="checkbox"] {
    width: 18px;
    height: 18px;
}

.checkbox-label {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
}

@media (max-width: 768px) {
    .route-header {
        flex-direction: column;
        gap: 1rem;
    }
    .route-header .route-actions {
        width: 100%;
    }
}
</style>

<?php require_once 'includes/footer.php'; ?>
