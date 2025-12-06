<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

$auth = new Auth($pdo);
$auth->requireAuth();
$auth->requireRole(['admin', 'supervisor']);

$user = $auth->getUser();
$pageTitle = 'مدیریت کالاها';
$currentPage = 'products';

$message = '';
$error = '';

// Handle CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $code = trim($_POST['code'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $brand = trim($_POST['brand'] ?? '');
        $unit = $_POST['unit'] ?? 'عدد';
        $price = (float)($_POST['price'] ?? 0);
        $stock = (int)($_POST['stock'] ?? 0);
        $min_stock = (int)($_POST['min_stock'] ?? 10);
        $points = (int)($_POST['points'] ?? 1);
        $is_featured = isset($_POST['is_featured']) ? 1 : 0;
        
        if (empty($name)) {
            $error = 'نام کالا الزامی است';
        } else {
            // Handle image upload
            $image = null;
            if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
                $allowed = ['image/jpeg', 'image/png', 'image/webp'];
                if (in_array($_FILES['image']['type'], $allowed)) {
                    $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                    $filename = 'product_' . uniqid() . '.' . $ext;
                    $uploadPath = 'assets/uploads/products/' . $filename;
                    @mkdir('assets/uploads/products', 0755, true);
                    if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
                        $image = $uploadPath;
                    }
                }
            }
            
            $stmt = $pdo->prepare("INSERT INTO products (name, code, category, brand, unit, price, stock, min_stock, points, is_featured, image) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if ($stmt->execute([$name, $code, $category, $brand, $unit, $price, $stock, $min_stock, $points, $is_featured, $image])) {
                $message = 'کالا با موفقیت اضافه شد';
                logActivity($pdo, $user['id'], 'product_created', "کالا $name ایجاد شد");
            } else {
                $error = 'خطا در ثبت';
            }
        }
    } elseif ($action === 'edit') {
        $id = (int)$_POST['product_id'];
        $name = trim($_POST['name'] ?? '');
        $code = trim($_POST['code'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $brand = trim($_POST['brand'] ?? '');
        $unit = $_POST['unit'] ?? 'عدد';
        $price = (float)($_POST['price'] ?? 0);
        $stock = (int)($_POST['stock'] ?? 0);
        $min_stock = (int)($_POST['min_stock'] ?? 10);
        $points = (int)($_POST['points'] ?? 1);
        $is_featured = isset($_POST['is_featured']) ? 1 : 0;
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        $sql = "UPDATE products SET name = ?, code = ?, category = ?, brand = ?, unit = ?, price = ?, stock = ?, min_stock = ?, points = ?, is_featured = ?, is_active = ?";
        $params = [$name, $code, $category, $brand, $unit, $price, $stock, $min_stock, $points, $is_featured, $is_active];
        
        // Handle image
        if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
            $allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if (in_array($_FILES['image']['type'], $allowed)) {
                $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $filename = 'product_' . uniqid() . '.' . $ext;
                $uploadPath = 'assets/uploads/products/' . $filename;
                @mkdir('assets/uploads/products', 0755, true);
                if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
                    $sql .= ", image = ?";
                    $params[] = $uploadPath;
                }
            }
        }
        
        $sql .= " WHERE id = ?";
        $params[] = $id;
        
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute($params)) {
            $message = 'کالا بروزرسانی شد';
            logActivity($pdo, $user['id'], 'product_updated', "کالا #$id بروزرسانی شد");
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['product_id'];
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
        if ($stmt->execute([$id])) {
            $message = 'کالا حذف شد';
            logActivity($pdo, $user['id'], 'product_deleted', "کالا #$id حذف شد");
        }
    } elseif ($action === 'update_stock') {
        $id = (int)$_POST['product_id'];
        $stock = (int)$_POST['new_stock'];
        $stmt = $pdo->prepare("UPDATE products SET stock = ? WHERE id = ?");
        if ($stmt->execute([$stock, $id])) {
            $message = 'موجودی بروزرسانی شد';
        }
    } elseif ($action === 'import') {
        $importData = $_POST['import_data'] ?? '';
        $format = $_POST['format'] ?? 'json';
        
        try {
            $products = [];
            if ($format === 'json') {
                $decoded = json_decode($importData, true);
                if (isset($decoded['products'])) {
                    $products = $decoded['products'];
                } else {
                    $products = $decoded;
                }
                if (!is_array($products)) throw new Exception('فرمت JSON نامعتبر');
            } else {
                // CSV format
                $lines = explode("\n", trim($importData));
                foreach ($lines as $line) {
                    $parts = str_getcsv($line);
                    if (count($parts) >= 1 && !empty(trim($parts[0]))) {
                        $products[] = [
                            'name' => trim($parts[0] ?? ''),
                            'code' => trim($parts[1] ?? ''),
                            'category' => trim($parts[2] ?? ''),
                            'brand' => trim($parts[3] ?? ''),
                            'unit' => trim($parts[4] ?? 'عدد'),
                            'price' => (int)trim($parts[5] ?? 0),
                            'stock' => (int)trim($parts[6] ?? 0),
                            'min_stock' => (int)trim($parts[7] ?? 10),
                            'points' => (int)trim($parts[8] ?? 1)
                        ];
                    }
                }
            }
            
            $imported = 0;
            foreach ($products as $p) {
                if (empty($p['name'])) continue;
                
                $stmt = $pdo->prepare("INSERT INTO products (name, code, category, brand, unit, price, stock, min_stock, points) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $p['name'],
                    $p['code'] ?? '',
                    $p['category'] ?? '',
                    $p['brand'] ?? '',
                    $p['unit'] ?? 'عدد',
                    (int)($p['price'] ?? 0),
                    (int)($p['stock'] ?? 0),
                    (int)($p['min_stock'] ?? 10),
                    (int)($p['points'] ?? 1)
                ]);
                $imported++;
            }
            
            $message = toPersianNum($imported) . ' کالا با موفقیت وارد شد';
            logActivity($pdo, $user['id'], 'products_imported', $imported . ' کالا وارد شد');
        } catch (Exception $e) {
            $error = 'خطا در پردازش: ' . $e->getMessage();
        }
    }
}

// Filters
$search = $_GET['search'] ?? '';
$category_filter = $_GET['category'] ?? '';
$brand_filter = $_GET['brand'] ?? '';
$stock_filter = $_GET['stock'] ?? '';

// Get categories and brands for filters
$categories = $pdo->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
$brands = $pdo->query("SELECT DISTINCT brand FROM products WHERE brand IS NOT NULL AND brand != '' ORDER BY brand")->fetchAll(PDO::FETCH_COLUMN);

// Build query
$where = "1=1";
$params = [];

if ($search) {
    $where .= " AND (name LIKE ? OR code LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($category_filter) {
    $where .= " AND category = ?";
    $params[] = $category_filter;
}

if ($brand_filter) {
    $where .= " AND brand = ?";
    $params[] = $brand_filter;
}

if ($stock_filter === 'low') {
    $where .= " AND stock <= min_stock";
} elseif ($stock_filter === 'out') {
    $where .= " AND stock = 0";
}

$stmt = $pdo->prepare("SELECT * FROM products WHERE $where ORDER BY is_featured DESC, category, name");
$stmt->execute($params);
$products = $stmt->fetchAll();

// Stats
$stats = $pdo->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active,
    SUM(CASE WHEN stock <= min_stock THEN 1 ELSE 0 END) as low_stock,
    SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END) as out_of_stock,
    SUM(stock * price) as inventory_value
    FROM products")->fetch();

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>مدیریت کالاها</h1>
    <div class="page-actions">
        <button class="btn btn-secondary" onclick="openModal('importModal')">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                <polyline points="17 8 12 3 7 8"/>
                <line x1="12" y1="3" x2="12" y2="15"/>
            </svg>
            ورود دسته‌ای
        </button>
        <button class="btn btn-primary" onclick="openModal('addModal')">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 5v14M5 12h14"/>
            </svg>
            افزودن کالا
        </button>
    </div>
</div>

<?php if ($message): ?>
<div class="alert alert-success"><?= $message ?></div>
<?php endif; ?>

<?php if ($error): ?>
<div class="alert alert-danger"><?= $error ?></div>
<?php endif; ?>

<!-- Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon" style="background: var(--primary-light); color: var(--primary);">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="m7.5 4.27 9 5.15M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/>
                <path d="m3.3 7 8.7 5 8.7-5M12 22V12"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($stats['total']) ?></div>
            <div class="stat-label">کل کالاها</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: #dcfce7; color: #16a34a;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                <path d="m9 11 3 3L22 4"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($stats['active']) ?></div>
            <div class="stat-label">فعال</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: #fef3c7; color: #d97706;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/>
                <path d="M12 9v4M12 17h.01"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($stats['low_stock']) ?></div>
            <div class="stat-label">موجودی کم</div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-icon" style="background: #fee2e2; color: #dc2626;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="10"/>
                <path d="m15 9-6 6M9 9l6 6"/>
            </svg>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= toPersianNum($stats['out_of_stock']) ?></div>
            <div class="stat-label">ناموجود</div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card filter-card">
    <form method="GET" class="filter-form">
        <div class="form-group">
            <input type="text" name="search" class="form-control" placeholder="جستجو نام یا کد..." value="<?= htmlspecialchars($search) ?>">
        </div>
        <div class="form-group">
            <select name="category" class="form-control">
                <option value="">همه دسته‌ها</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?= htmlspecialchars($cat) ?>" <?= $category_filter === $cat ? 'selected' : '' ?>><?= $cat ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <select name="brand" class="form-control">
                <option value="">همه برندها</option>
                <?php foreach ($brands as $b): ?>
                <option value="<?= htmlspecialchars($b) ?>" <?= $brand_filter === $b ? 'selected' : '' ?>><?= $b ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <select name="stock" class="form-control">
                <option value="">وضعیت موجودی</option>
                <option value="low" <?= $stock_filter === 'low' ? 'selected' : '' ?>>موجودی کم</option>
                <option value="out" <?= $stock_filter === 'out' ? 'selected' : '' ?>>ناموجود</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">فیلتر</button>
        <a href="products.php" class="btn btn-secondary">پاک کردن</a>
    </form>
</div>

<!-- Products Table -->
<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>کالا</th>
                    <th>کد</th>
                    <th>دسته</th>
                    <th>برند</th>
                    <th>قیمت</th>
                    <th>موجودی</th>
                    <th>امتیاز</th>
                    <th>وضعیت</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($products as $p): ?>
                <tr class="<?= $p['stock'] <= $p['min_stock'] ? 'low-stock-row' : '' ?>">
                    <td>
                        <div class="product-cell">
                            <?php if ($p['image']): ?>
                            <img src="<?= $p['image'] ?>" alt="" class="product-thumb">
                            <?php else: ?>
                            <div class="product-thumb placeholder">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                    <circle cx="9" cy="9" r="2"/>
                                    <path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>
                                </svg>
                            </div>
                            <?php endif; ?>
                            <div>
                                <div class="product-name">
                                    <?= htmlspecialchars($p['name']) ?>
                                    <?php if ($p['is_featured']): ?>
                                    <span class="badge badge-warning">ویژه</span>
                                    <?php endif; ?>
                                </div>
                                <div class="product-unit"><?= $p['unit'] ?></div>
                            </div>
                        </div>
                    </td>
                    <td><code><?= htmlspecialchars($p['code'] ?: '-') ?></code></td>
                    <td><?= htmlspecialchars($p['category'] ?: '-') ?></td>
                    <td><?= htmlspecialchars($p['brand'] ?: '-') ?></td>
                    <td><?= toPersianNum(formatNumber($p['price'])) ?> تومان</td>
                    <td>
                        <div class="stock-cell">
                            <span class="<?= $p['stock'] == 0 ? 'text-danger' : ($p['stock'] <= $p['min_stock'] ? 'text-warning' : '') ?>">
                                <?= toPersianNum($p['stock']) ?>
                            </span>
                            <button class="btn btn-xs btn-secondary" onclick="updateStock(<?= $p['id'] ?>, <?= $p['stock'] ?>, '<?= htmlspecialchars($p['name']) ?>')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>
                                </svg>
                            </button>
                        </div>
                    </td>
                    <td><?= toPersianNum($p['points']) ?></td>
                    <td>
                        <span class="badge badge-<?= $p['is_active'] ? 'success' : 'secondary' ?>">
                            <?= $p['is_active'] ? 'فعال' : 'غیرفعال' ?>
                        </span>
                    </td>
                    <td>
                        <div class="action-buttons">
                            <button class="btn btn-sm btn-secondary" onclick="editProduct(<?= htmlspecialchars(json_encode($p)) ?>)">ویرایش</button>
                            <button class="btn btn-sm btn-danger" onclick="deleteProduct(<?= $p['id'] ?>, '<?= htmlspecialchars($p['name']) ?>')">حذف</button>
                        </div>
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
            <h3>افزودن کالای جدید</h3>
            <button class="modal-close" onclick="closeModal('addModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>نام کالا *</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>کد کالا</label>
                        <input type="text" name="code" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>دسته‌بندی</label>
                        <input type="text" name="category" class="form-control" list="categories">
                        <datalist id="categories">
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?= htmlspecialchars($cat) ?>">
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="form-group">
                        <label>برند</label>
                        <input type="text" name="brand" class="form-control" list="brands">
                        <datalist id="brands">
                            <?php foreach ($brands as $b): ?>
                            <option value="<?= htmlspecialchars($b) ?>">
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="form-group">
                        <label>واحد</label>
                        <select name="unit" class="form-control">
                            <option value="عدد">عدد</option>
                            <option value="بسته">بسته</option>
                            <option value="کارتن">کارتن</option>
                            <option value="شرینک">شرینک</option>
                            <option value="کیلو">کیلو</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>قیمت (تومان)</label>
                        <input type="number" name="price" class="form-control" min="0">
                    </div>
                    <div class="form-group">
                        <label>موجودی</label>
                        <input type="number" name="stock" class="form-control" min="0" value="0">
                    </div>
                    <div class="form-group">
                        <label>حداقل موجودی</label>
                        <input type="number" name="min_stock" class="form-control" min="0" value="10">
                    </div>
                    <div class="form-group">
                        <label>امتیاز</label>
                        <input type="number" name="points" class="form-control" min="0" value="1">
                    </div>
                    <div class="form-group">
                        <label>تصویر</label>
                        <input type="file" name="image" class="form-control" accept="image/*">
                    </div>
                    <div class="form-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="is_featured" value="1">
                            <span>کالای ویژه</span>
                        </label>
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
            <h3>ویرایش کالا</h3>
            <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="product_id" id="edit_id">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label>نام کالا *</label>
                        <input type="text" name="name" id="edit_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>کد کالا</label>
                        <input type="text" name="code" id="edit_code" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>دسته‌بندی</label>
                        <input type="text" name="category" id="edit_category" class="form-control" list="categories">
                    </div>
                    <div class="form-group">
                        <label>برند</label>
                        <input type="text" name="brand" id="edit_brand" class="form-control" list="brands">
                    </div>
                    <div class="form-group">
                        <label>واحد</label>
                        <select name="unit" id="edit_unit" class="form-control">
                            <option value="عدد">عدد</option>
                            <option value="بسته">بسته</option>
                            <option value="کارتن">کارتن</option>
                            <option value="شرینک">شرینک</option>
                            <option value="کیلو">کیلو</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>قیمت (تومان)</label>
                        <input type="number" name="price" id="edit_price" class="form-control" min="0">
                    </div>
                    <div class="form-group">
                        <label>موجودی</label>
                        <input type="number" name="stock" id="edit_stock" class="form-control" min="0">
                    </div>
                    <div class="form-group">
                        <label>حداقل موجودی</label>
                        <input type="number" name="min_stock" id="edit_min_stock" class="form-control" min="0">
                    </div>
                    <div class="form-group">
                        <label>امتیاز</label>
                        <input type="number" name="points" id="edit_points" class="form-control" min="0">
                    </div>
                    <div class="form-group">
                        <label>تصویر جدید</label>
                        <input type="file" name="image" class="form-control" accept="image/*">
                    </div>
                    <div class="form-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="is_featured" id="edit_is_featured" value="1">
                            <span>کالای ویژه</span>
                        </label>
                    </div>
                    <div class="form-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="is_active" id="edit_is_active" value="1">
                            <span>فعال</span>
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

<!-- Stock Update Modal -->
<div class="modal" id="stockModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>بروزرسانی موجودی</h3>
            <button class="modal-close" onclick="closeModal('stockModal')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="update_stock">
            <input type="hidden" name="product_id" id="stock_product_id">
            <div class="modal-body">
                <p id="stock_product_name"></p>
                <div class="form-group">
                    <label>موجودی جدید</label>
                    <input type="number" name="new_stock" id="stock_new" class="form-control" min="0" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('stockModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">ذخیره</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Form -->
<form id="deleteForm" method="POST" style="display: none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="product_id" id="delete_id">
</form>

<script>
function editProduct(p) {
    document.getElementById('edit_id').value = p.id;
    document.getElementById('edit_name').value = p.name;
    document.getElementById('edit_code').value = p.code || '';
    document.getElementById('edit_category').value = p.category || '';
    document.getElementById('edit_brand').value = p.brand || '';
    document.getElementById('edit_unit').value = p.unit;
    document.getElementById('edit_price').value = p.price;
    document.getElementById('edit_stock').value = p.stock;
    document.getElementById('edit_min_stock').value = p.min_stock;
    document.getElementById('edit_points').value = p.points;
    document.getElementById('edit_is_featured').checked = p.is_featured == 1;
    document.getElementById('edit_is_active').checked = p.is_active == 1;
    openModal('editModal');
}

function deleteProduct(id, name) {
    if (confirm(`آیا از حذف "${name}" اطمینان دارید؟`)) {
        document.getElementById('delete_id').value = id;
        document.getElementById('deleteForm').submit();
    }
}

function updateStock(id, current, name) {
    document.getElementById('stock_product_id').value = id;
    document.getElementById('stock_product_name').textContent = name;
    document.getElementById('stock_new').value = current;
    openModal('stockModal');
}
</script>

<style>
.filter-card {
    margin-bottom: 1.5rem;
    padding: 1rem;
}

.filter-form {
    display: flex;
    gap: 1rem;
    flex-wrap: wrap;
    align-items: flex-end;
}

.filter-form .form-group {
    flex: 1;
    min-width: 150px;
    margin: 0;
}

.product-cell {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.product-thumb {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    object-fit: cover;
}

.product-thumb.placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--bg-secondary);
    color: var(--text-secondary);
}

.product-name {
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.product-unit {
    font-size: 0.8rem;
    color: var(--text-secondary);
}

.stock-cell {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.btn-xs {
    padding: 0.25rem 0.5rem;
    font-size: 0.75rem;
}

.low-stock-row {
    background: rgba(234, 179, 8, 0.1);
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

.text-danger { color: var(--danger); }
.text-warning { color: #d97706; }

@media (max-width: 768px) {
    .form-grid {
        grid-template-columns: 1fr;
    }
}

.import-help {
    background: var(--bg-tertiary);
    padding: 1rem;
    border-radius: var(--radius);
    margin-top: 1rem;
    font-size: 0.85rem;
}

.import-help h4 {
    margin-bottom: 0.5rem;
    color: var(--primary);
}

.import-help code {
    background: var(--bg-secondary);
    padding: 0.2rem 0.5rem;
    border-radius: 4px;
    font-size: 0.8rem;
}
</style>

<!-- Import Modal -->
<div class="modal" id="importModal">
    <div class="modal-content modal-lg">
        <div class="modal-header">
            <h3>ورود دسته‌ای کالاها</h3>
            <button class="modal-close" onclick="closeModal('importModal')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="import">
            <div class="modal-body">
                <div class="form-group">
                    <label>فرمت داده</label>
                    <select name="format" id="importFormat" class="form-control">
                        <option value="json">JSON</option>
                        <option value="csv">CSV</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>داده‌ها</label>
                    <textarea name="import_data" id="importData" class="form-control" rows="12" placeholder='[{"name":"نوشابه زمزم","code":"ZAM-001","category":"نوشابه","brand":"زمزم","unit":"عدد","price":25000,"stock":100}]'></textarea>
                </div>
                <div class="import-help">
                    <h4>راهنما</h4>
                    <p><strong>JSON:</strong> آرایه از آبجکت‌ها با فیلدهای: name (الزامی), code, category, brand, unit, price, stock, min_stock, points</p>
                    <p><strong>CSV:</strong> هر سطر یک کالا: <code>نام,کد,دسته‌بندی,برند,واحد,قیمت,موجودی,حداقل موجودی,امتیاز</code></p>
                    <p style="margin-top:0.5rem;">
                        <a href="samples/products-sample.json" target="_blank">📥 دانلود نمونه JSON</a> | 
                        <a href="samples/products-sample.csv" target="_blank">📥 دانلود نمونه CSV</a>
                    </p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('importModal')">انصراف</button>
                <button type="submit" class="btn btn-primary">ورود کالاها</button>
            </div>
        </form>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
