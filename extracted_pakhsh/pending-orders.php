<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/jalali.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'سفارشات آماده ارسال';
$currentPage = 'pending-orders';

// Handle AJAX status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    $action = $_POST['action'] ?? '';
    $invoiceId = (int)($_POST['invoice_id'] ?? 0);
    $newStatus = $_POST['status'] ?? '';
    
    if ($action === 'update_status' && $invoiceId && in_array($newStatus, ['confirmed', 'cancelled'])) {
        try {
            $pdo->beginTransaction();
            
            // Get invoice info before update
            $stmt = $pdo->prepare("SELECT i.*, u.id as visitor_id, u.full_name as visitor_name 
                FROM invoices i JOIN users u ON i.user_id = u.id WHERE i.id = ?");
            $stmt->execute([$invoiceId]);
            $invoice = $stmt->fetch();
            
            if (!$invoice) {
                throw new Exception('فاکتور یافت نشد');
            }
            
            // Update status
            $stmt = $pdo->prepare("UPDATE invoices SET status = ? WHERE id = ?");
            $stmt->execute([$newStatus, $invoiceId]);
            
            // If cancelled, deduct points
            if ($newStatus === 'cancelled' && $invoice['total_points'] > 0) {
                // Deduct points from visitor
                $stmt = $pdo->prepare("UPDATE users SET total_points = GREATEST(0, total_points - ?) WHERE id = ?");
                $stmt->execute([$invoice['total_points'], $invoice['visitor_id']]);
                
                // Log point deduction
                $stmt = $pdo->prepare("INSERT INTO point_history (user_id, points, type, description, reference_id) VALUES (?, ?, 'deducted', ?, ?)");
                $stmt->execute([
                    $invoice['visitor_id'], 
                    -$invoice['total_points'], 
                    'لغو سفارش: ' . $invoice['invoice_number'],
                    $invoiceId
                ]);
                
                logActivity($pdo, $user['id'], 'invoice_cancelled', 
                    "فاکتور {$invoice['invoice_number']} لغو شد - {$invoice['total_points']} امتیاز کسر شد از {$invoice['visitor_name']}");
            } else {
                logActivity($pdo, $user['id'], 'invoice_confirmed', "فاکتور {$invoice['invoice_number']} تایید شد");
            }
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => $newStatus === 'confirmed' ? 'تایید شد' : 'لغو شد']);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'عملیات نامعتبر']);
    exit;
}

// Get invoices from last 10 days
$stmt = $pdo->prepare("
    SELECT i.*, 
        u.full_name as visitor_name, u.visitor_code, u.color_code,
        c.name as customer_name, c.phone as customer_phone, c.address as customer_address,
        (SELECT SUM(ii.quantity) FROM invoice_items ii WHERE ii.invoice_id = i.id) as total_qty
    FROM invoices i
    JOIN users u ON i.user_id = u.id
    JOIN customers c ON i.customer_id = c.id
    WHERE i.created_at >= DATE_SUB(NOW(), INTERVAL 10 DAY)
    ORDER BY i.created_at DESC
");
$stmt->execute();
$invoices = $stmt->fetchAll();

// Get items for all invoices
$invoiceItems = [];
foreach ($invoices as $inv) {
    $stmtItems = $pdo->prepare("SELECT ii.*, p.name as product_name, p.code as product_code, p.price
        FROM invoice_items ii
        JOIN products p ON ii.product_id = p.id
        WHERE ii.invoice_id = ?
        ORDER BY ii.id");
    $stmtItems->execute([$inv['id']]);
    $invoiceItems[$inv['id']] = $stmtItems->fetchAll();
}

// Stats
$pendingCount = 0;
$confirmedCount = 0;
$cancelledCount = 0;
foreach ($invoices as $inv) {
    if ($inv['status'] === 'pending') $pendingCount++;
    elseif ($inv['status'] === 'confirmed') $confirmedCount++;
    elseif ($inv['status'] === 'cancelled') $cancelledCount++;
}

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>📦 سفارشات آماده ارسال</h1>
    <div class="header-actions">
        <button class="btn btn-success" onclick="sendSelectedToWhatsApp()">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
            ارسال انتخابی
        </button>
        <div class="dropdown">
            <button class="btn btn-secondary dropdown-toggle" onclick="toggleDropdown(this)">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                چاپ
            </button>
            <div class="dropdown-menu">
                <a href="#" onclick="printOrders('all')">چاپ همه</a>
                <a href="#" onclick="printOrders('pending')">چاپ تیک‌نخورده‌ها</a>
                <a href="#" onclick="printOrders('confirmed')">چاپ تایید‌شده‌ها</a>
                <a href="#" onclick="printOrders('cancelled')">چاپ لغوشده‌ها</a>
                <a href="#" onclick="printOrders('selected')">چاپ انتخابی</a>
            </div>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="stats-grid" style="margin-bottom: 1.5rem;">
    <div class="stat-card" onclick="filterByStatus('')" style="cursor: pointer;">
        <div class="stat-icon" style="background: var(--primary-light); color: var(--primary);">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/></svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum(count($invoices)) ?></div>
            <div class="stat-label">کل سفارشات</div>
        </div>
    </div>
    
    <div class="stat-card" onclick="filterByStatus('pending')" style="cursor: pointer;">
        <div class="stat-icon" style="background: #fef3c7; color: #d97706;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($pendingCount) ?></div>
            <div class="stat-label">در انتظار</div>
        </div>
    </div>
    
    <div class="stat-card" onclick="filterByStatus('confirmed')" style="cursor: pointer;">
        <div class="stat-icon" style="background: #dcfce7; color: #16a34a;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($confirmedCount) ?></div>
            <div class="stat-label">تایید شده</div>
        </div>
    </div>
    
    <div class="stat-card" onclick="filterByStatus('cancelled')" style="cursor: pointer;">
        <div class="stat-icon" style="background: #fee2e2; color: #dc2626;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($cancelledCount) ?></div>
            <div class="stat-label">لغو شده</div>
        </div>
    </div>
</div>

<!-- Orders List -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">سفارشات ۱۰ روز اخیر</h3>
        <div style="display: flex; gap: 0.5rem; align-items: center;">
            <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)">
                انتخاب همه
            </label>
        </div>
    </div>
    
    <div class="orders-list" id="ordersList">
        <?php if (empty($invoices)): ?>
        <div class="empty-state">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
            <p>سفارشی یافت نشد</p>
        </div>
        <?php else: ?>
        <?php foreach ($invoices as $inv): ?>
        <div class="order-item" data-id="<?= $inv['id'] ?>" data-status="<?= $inv['status'] ?>">
            <div class="order-checkbox">
                <input type="checkbox" class="order-select" value="<?= $inv['id'] ?>">
            </div>
            <div class="order-main" onclick="showOrderDetails(<?= $inv['id'] ?>)">
                <div class="order-customer">
                    <strong><?= htmlspecialchars($inv['customer_name']) ?></strong>
                    <span class="order-qty"><?= toPersianNum($inv['total_qty']) ?> بسته</span>
                </div>
                <div class="order-meta">
                    <span class="visitor-badge" style="background: <?= $inv['color_code'] ?>20; color: <?= $inv['color_code'] ?>; border-color: <?= $inv['color_code'] ?>;">
                        <?= htmlspecialchars($inv['visitor_name']) ?>
                        <?php if ($inv['visitor_code']): ?>
                        <small>(<?= $inv['visitor_code'] ?>)</small>
                        <?php endif; ?>
                    </span>
                    <span class="order-date"><?= toPersianNum(jdate('m/d H:i', strtotime($inv['created_at']))) ?></span>
                </div>
            </div>
            <div class="order-actions">
                <?php if ($inv['status'] === 'pending'): ?>
                <button class="btn btn-sm btn-success" onclick="updateStatus(<?= $inv['id'] ?>, 'confirmed')" title="تایید">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                </button>
                <button class="btn btn-sm btn-danger" onclick="updateStatus(<?= $inv['id'] ?>, 'cancelled')" title="لغو">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
                <?php elseif ($inv['status'] === 'confirmed'): ?>
                <span class="status-badge status-confirmed">✓ تایید شده</span>
                <?php elseif ($inv['status'] === 'cancelled'): ?>
                <span class="status-badge status-cancelled">✗ لغو شده</span>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Order Details Modal -->
<div class="modal" id="orderModal">
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <h3 id="orderModalTitle">جزئیات سفارش</h3>
            <button class="modal-close" onclick="closeModal('orderModal')">&times;</button>
        </div>
        <div class="modal-body" id="orderModalBody">
            <div class="loading-spinner">در حال بارگذاری...</div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-success" onclick="sendCurrentToWhatsApp()" style="background: #25D366;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                واتساپ
            </button>
            <button class="btn btn-secondary" onclick="printCurrentOrder()">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                چاپ
            </button>
            <button class="btn btn-secondary" onclick="closeModal('orderModal')">بستن</button>
        </div>
    </div>
</div>

<!-- Print Template (Hidden) -->
<div id="printTemplate" style="display: none;"></div>

<style>
.orders-list {
    display: flex;
    flex-direction: column;
}

.order-item {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 1rem;
    border-bottom: 1px solid var(--border-color);
    transition: var(--transition);
}

.order-item:hover {
    background: var(--bg-tertiary);
}

.order-item[data-status="confirmed"] {
    background: rgba(34, 197, 94, 0.05);
}

.order-item[data-status="cancelled"] {
    background: rgba(239, 68, 68, 0.05);
    opacity: 0.7;
}

.order-checkbox {
    flex-shrink: 0;
}

.order-checkbox input {
    width: 20px;
    height: 20px;
    cursor: pointer;
}

.order-main {
    flex: 1;
    cursor: pointer;
    min-width: 0;
}

.order-customer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 0.5rem;
}

.order-customer strong {
    font-size: 1rem;
}

.order-qty {
    background: var(--primary);
    color: white;
    padding: 0.25rem 0.75rem;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
}

.order-meta {
    display: flex;
    align-items: center;
    gap: 1rem;
    font-size: 0.85rem;
}

.visitor-badge {
    padding: 0.25rem 0.75rem;
    border-radius: 20px;
    border: 1px solid;
    font-size: 0.8rem;
}

.order-date {
    color: var(--text-muted);
}

.order-actions {
    display: flex;
    gap: 0.5rem;
    flex-shrink: 0;
}

.status-badge {
    padding: 0.5rem 1rem;
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 600;
}

.status-confirmed {
    background: rgba(34, 197, 94, 0.15);
    color: #16a34a;
}

.status-cancelled {
    background: rgba(239, 68, 68, 0.15);
    color: #dc2626;
}

.dropdown {
    position: relative;
}

.dropdown-menu {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    background: var(--bg-secondary);
    border: 1px solid var(--border-color);
    border-radius: var(--radius);
    box-shadow: var(--shadow-lg);
    min-width: 180px;
    z-index: 100;
}

.dropdown.open .dropdown-menu {
    display: block;
}

.dropdown-menu a {
    display: block;
    padding: 0.75rem 1rem;
    color: var(--text-primary);
    text-decoration: none;
    border-bottom: 1px solid var(--border-color);
}

.dropdown-menu a:last-child {
    border-bottom: none;
}

.dropdown-menu a:hover {
    background: var(--bg-tertiary);
}

.order-details-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.detail-item {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

.detail-label {
    font-size: 0.85rem;
    color: var(--text-muted);
}

.detail-value {
    font-weight: 600;
}

.items-table {
    width: 100%;
    border-collapse: collapse;
}

.items-table th, .items-table td {
    padding: 0.75rem;
    text-align: right;
    border-bottom: 1px solid var(--border-color);
}

.items-table th {
    background: var(--bg-tertiary);
    font-weight: 600;
}

@media print {
    .no-print, .sidebar, header, .page-header, .stats-grid, .card-header {
        display: none !important;
    }
    
    body {
        background: white !important;
    }
    
    .card {
        box-shadow: none !important;
        border: none !important;
    }
}

@media (max-width: 768px) {
    .order-customer {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.5rem;
    }
    
    .order-meta {
        flex-wrap: wrap;
    }
    
    .order-details-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
// Store orders data for client-side operations
const ordersData = <?= json_encode($invoices) ?>;
const invoiceItemsData = <?= json_encode($invoiceItems) ?>;
let currentOrderId = null;
let currentOrderItems = [];

// Toggle dropdown
function toggleDropdown(btn) {
    btn.closest('.dropdown').classList.toggle('open');
}

// Close dropdowns on click outside
document.addEventListener('click', e => {
    if (!e.target.closest('.dropdown')) {
        document.querySelectorAll('.dropdown.open').forEach(d => d.classList.remove('open'));
    }
});

// Filter by status
function filterByStatus(status) {
    document.querySelectorAll('.order-item').forEach(item => {
        if (!status || item.dataset.status === status) {
            item.style.display = '';
        } else {
            item.style.display = 'none';
        }
    });
}

// Toggle select all
function toggleSelectAll(checkbox) {
    document.querySelectorAll('.order-select').forEach(cb => {
        if (cb.closest('.order-item').style.display !== 'none') {
            cb.checked = checkbox.checked;
        }
    });
}

// Update order status
async function updateStatus(invoiceId, status) {
    const confirmMsg = status === 'confirmed' 
        ? 'آیا این سفارش را تایید می‌کنید؟' 
        : 'آیا این سفارش را لغو می‌کنید؟ (امتیاز ویزیتور کسر خواهد شد)';
    
    if (!confirm(confirmMsg)) return;
    
    const fd = new FormData();
    fd.append('ajax', '1');
    fd.append('action', 'update_status');
    fd.append('invoice_id', invoiceId);
    fd.append('status', status);
    
    try {
        const res = await fetch('pending-orders.php', { method: 'POST', body: fd });
        const data = await res.json();
        
        if (data.success) {
            // Update UI
            const item = document.querySelector(`.order-item[data-id="${invoiceId}"]`);
            item.dataset.status = status;
            
            const actionsDiv = item.querySelector('.order-actions');
            if (status === 'confirmed') {
                actionsDiv.innerHTML = '<span class="status-badge status-confirmed">✓ تایید شده</span>';
                item.style.background = 'rgba(34, 197, 94, 0.05)';
            } else {
                actionsDiv.innerHTML = '<span class="status-badge status-cancelled">✗ لغو شده</span>';
                item.style.background = 'rgba(239, 68, 68, 0.05)';
                item.style.opacity = '0.7';
            }
            
            showToast(data.message, 'success');
        } else {
            showToast(data.message || 'خطا', 'error');
        }
    } catch (e) {
        showToast('خطا در اتصال', 'error');
    }
}

// Show order details
async function showOrderDetails(invoiceId) {
    currentOrderId = invoiceId;
    const modal = document.getElementById('orderModal');
    const body = document.getElementById('orderModalBody');
    
    modal.classList.add('active');
    body.innerHTML = '<div class="loading-spinner">در حال بارگذاری...</div>';
    
    // Find order in data
    const order = ordersData.find(o => o.id == invoiceId);
    if (!order) {
        body.innerHTML = '<p class="text-danger">سفارش یافت نشد</p>';
        return;
    }
    
    // Fetch items
    try {
        const res = await fetch(`api/products.php?invoice_id=${invoiceId}`);
        const data = await res.json();
        
        let itemsHtml = '';
        let totalQty = 0;
        if (data.success && data.items) {
            data.items.forEach((item, idx) => {
                totalQty += parseInt(item.quantity);
                itemsHtml += `<tr>
                    <td>${idx + 1}</td>
                    <td>${item.product_name}</td>
                    <td>${item.quantity}</td>
                </tr>`;
            });
        }
        
        body.innerHTML = `
            <div class="order-details-grid">
                <div class="detail-item">
                    <span class="detail-label">شماره فاکتور</span>
                    <span class="detail-value">${order.invoice_number}</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">تاریخ</span>
                    <span class="detail-value">${order.created_at}</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">مشتری</span>
                    <span class="detail-value">${order.customer_name}</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">تلفن</span>
                    <span class="detail-value">${order.customer_phone || 'ندارد'}</span>
                </div>
                <div class="detail-item" style="grid-column: span 2;">
                    <span class="detail-label">آدرس</span>
                    <span class="detail-value">${order.customer_address || 'ندارد'}</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">ویزیتور</span>
                    <span class="detail-value">${order.visitor_name} ${order.visitor_code ? '(' + order.visitor_code + ')' : ''}</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">وضعیت</span>
                    <span class="detail-value">${order.status === 'pending' ? 'در انتظار' : (order.status === 'confirmed' ? 'تایید شده' : 'لغو شده')}</span>
                </div>
            </div>
            <h4 style="margin-bottom: 1rem;">کالاها (${totalQty} بسته)</h4>
            <table class="items-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>کالا</th>
                        <th>تعداد</th>
                    </tr>
                </thead>
                <tbody>${itemsHtml}</tbody>
            </table>
        `;
    } catch (e) {
        body.innerHTML = '<p class="text-danger">خطا در بارگذاری</p>';
    }
}

// Send current order to WhatsApp
async function sendCurrentToWhatsApp() {
    if (!currentOrderId) return;
    
    const order = ordersData.find(o => o.id == currentOrderId);
    if (!order) return;
    
    // Get items for this order
    const items = invoiceItemsData[currentOrderId] || [];
    sendOrderToWhatsApp(order, items);
}

// Send order to WhatsApp
function sendOrderToWhatsApp(order, items = []) {
    // Build items text
    let itemsText = '';
    if (items.length > 0) {
        items.forEach((item, idx) => {
            itemsText += `\n${idx + 1}. ${item.product_name} x ${item.quantity}`;
        });
    } else {
        // If no items provided, try to get from data
        const orderItems = invoiceItemsData[order.id] || [];
        orderItems.forEach((item, idx) => {
            itemsText += `\n${idx + 1}. ${item.product_name} x ${item.quantity}`;
        });
    }
    
    const text = `*سفارش جدید*
--------------------------------
شماره: ${order.invoice_number}
مشتری: ${order.customer_name}
تلفن: ${order.customer_phone || '-'}
آدرس: ${order.customer_address || '-'}
--------------------------------
کالاها:${itemsText}
--------------------------------
مجموع: ${order.total_qty} بسته
ویزیتور: ${order.visitor_name} ${order.visitor_code ? '(' + order.visitor_code + ')' : ''}
--------------------------------
پخش برادران 3`;
    
    window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, '_blank');
}

// Send selected orders to WhatsApp
function sendSelectedToWhatsApp() {
    const selected = Array.from(document.querySelectorAll('.order-select:checked'))
        .map(cb => ordersData.find(o => o.id == cb.value))
        .filter(o => o);
    
    if (selected.length === 0) {
        alert('لطفاً حداقل یک سفارش انتخاب کنید');
        return;
    }
    
    let text = `*لیست سفارشات* (${selected.length} سفارش)\n================================\n`;
    
    selected.forEach((order, idx) => {
        const items = invoiceItemsData[order.id] || [];
        let itemsText = '';
        items.forEach((item, i) => {
            itemsText += `   - ${item.product_name} x ${item.quantity}\n`;
        });
        
        text += `
${idx + 1}. ${order.customer_name}
   تلفن: ${order.customer_phone || '-'}
   آدرس: ${order.customer_address || '-'}
   کالاها:
${itemsText}   مجموع: ${order.total_qty} بسته
   ویزیتور: ${order.visitor_name}
--------------------------------
`;
    });
    
    text += `\nپخش برادران 3`;
    
    window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, '_blank');
}

// Print orders
function printOrders(filter) {
    let orders;
    
    if (filter === 'selected') {
        orders = Array.from(document.querySelectorAll('.order-select:checked'))
            .map(cb => ordersData.find(o => o.id == cb.value))
            .filter(o => o);
    } else if (filter === 'all') {
        orders = ordersData;
    } else {
        orders = ordersData.filter(o => o.status === filter);
    }
    
    if (orders.length === 0) {
        alert('سفارشی برای چاپ یافت نشد');
        return;
    }
    
    // Create print content
    let html = `
        <html dir="rtl">
        <head>
            <style>
                body { font-family: Tahoma, sans-serif; padding: 20px; font-size: 12px; }
                .order { border: 1px solid #ddd; padding: 15px; margin-bottom: 15px; page-break-inside: avoid; }
                .order-header { display: flex; justify-content: space-between; border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 10px; }
                .items-table { width: 100%; border-collapse: collapse; margin: 10px 0; }
                .items-table th, .items-table td { border: 1px solid #ddd; padding: 5px 8px; text-align: right; }
                .items-table th { background: #f5f5f5; }
                h2 { text-align: center; margin-bottom: 20px; }
                .total { font-weight: bold; margin-top: 10px; }
            </style>
        </head>
        <body>
            <h2>لیست سفارشات - پخش برادران ۳</h2>
    `;
    
    orders.forEach(order => {
        const items = invoiceItemsData[order.id] || [];
        let itemsHtml = '';
        items.forEach((item, idx) => {
            itemsHtml += `<tr>
                <td>${idx + 1}</td>
                <td>${item.product_name}</td>
                <td>${item.quantity}</td>
            </tr>`;
        });
        
        html += `
            <div class="order">
                <div class="order-header">
                    <div><strong>${order.customer_name}</strong> | ${order.customer_phone || '-'}</div>
                    <div>شماره: ${order.invoice_number}</div>
                </div>
                <div>آدرس: ${order.customer_address || 'بدون آدرس'}</div>
                <div>ویزیتور: ${order.visitor_name} ${order.visitor_code ? '(' + order.visitor_code + ')' : ''}</div>
                <table class="items-table">
                    <thead>
                        <tr><th>#</th><th>کالا</th><th>تعداد</th></tr>
                    </thead>
                    <tbody>${itemsHtml}</tbody>
                </table>
                <div class="total">مجموع: ${order.total_qty} بسته</div>
            </div>
        `;
    });
    
    html += '</body></html>';
    
    const printWindow = window.open('', '_blank');
    printWindow.document.write(html);
    printWindow.document.close();
    printWindow.print();
}

// Print current order
function printCurrentOrder() {
    if (!currentOrderId) return;
    // Select current order checkbox temporarily
    const cb = document.querySelector(`.order-select[value="${currentOrderId}"]`);
    if (cb) {
        const wasChecked = cb.checked;
        cb.checked = true;
        printOrders('selected');
        cb.checked = wasChecked;
    }
}

// Close modal
function closeModal(id) {
    document.getElementById(id).classList.remove('active');
}

// Toast notification
function showToast(message, type = 'info') {
    const container = document.getElementById('toastContainer') || createToastContainer();
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `<span>${message}</span>`;
    container.appendChild(toast);
    
    setTimeout(() => toast.remove(), 3000);
}

function createToastContainer() {
    const container = document.createElement('div');
    container.id = 'toastContainer';
    container.className = 'toast-container';
    document.body.appendChild(container);
    return container;
}

// Click outside modal to close
document.querySelectorAll('.modal').forEach(modal => {
    modal.addEventListener('click', e => {
        if (e.target === modal) closeModal(modal.id);
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>
